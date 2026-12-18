<?php
// This file is part of Stack - http://stack.maths.ed.ac.uk/
//
// Stack is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Stack is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Stack.  If not, see <http://www.gnu.org/licenses/>.

/**
 * This script handles the various deploy/undeploy actions from questiontestrun.php.
 *
 * @package    qtype_stack
 * @copyright  2012 the Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

define('NO_OUTPUT_BUFFERING', true);

require_once(__DIR__ . '/../../../config.php');

require_once($CFG->libdir . '/questionlib.php');
require_once(__DIR__ . '/locallib.php');


// Get the parameters from the URL.
$questionid = required_param('questionid', PARAM_INT);
[$qversion, $questionid] = get_latest_question_version($questionid);

// Load the necessary data.
$questiondata = $DB->get_record('question', ['id' => $questionid], '*', MUST_EXIST);
$question = question_bank::load_question($questionid);

// Process any other URL parameters, and do require_login.
[$context, $seed, $urlparams] = qtype_stack_setup_question_test_page($question);
$PAGE->set_context($context);

// Check permissions.
question_require_capability_on($questiondata, 'edit');
require_sesskey();

// Initialise $PAGE.
$nexturl = new moodle_url('/question/type/stack/questiontestrun.php', $urlparams, 'variants-pane');
$nexturl->param('hidetests', 1);
$PAGE->set_url($nexturl); // Since this script always ends in a redirect.
$PAGE->set_heading($COURSE->fullname);
$PAGE->set_pagelayout('popup');

require_login();
// Deploying lots of variants is time consuming, and we need a progress bar in some cases.
$numforprogressbar = 10;

/**
 * Run tests on a given seed and report whether they passed.
 * @param mixed $question
 * @param mixed $seed
 * @param mixed $context
 * @return bool whether all tests passed.
 */
function testseed($question, $seed, $context) {
    $deployhalt = optional_param('deployhalt', null, PARAM_TEXT);
    if (!isset($deployhalt)) {
        return true;
    }
    $testscases = question_bank::get_qtype('stack')->load_question_tests($question->id);
    // Exectue the tests.
    $testresults = [];
    foreach ($testscases as $key => $testcase) {
        $testresults[$key] = $testcase->test_question($question->id, $seed, $context);
        if (!$testresults[$key]->passed()) {
            return false;
        }
    }
    return true;
}

/**
 * Redirect after a deployment test failure.
 *
 * @param moodle_url $nexturl
 * @param int $seed the seed whose tests failed.
 * @param int $numberdeployed number of variants deployed before the failure.
 * @return void
 */
function deploy_test_failure(moodle_url $nexturl, $seed, $numberdeployed) {
    $nexturl->param('seed', $seed);
    $nexturl->param('deployfeedback', stack_string('deploymanysuccess', ['no' => $numberdeployed]));
    $nexturl->param('deployfeedbackerr', stack_string('stackInstall_testsuite_fail'));
    redirect($nexturl);
}

// Process deploy if applicable.
$deploy = optional_param('deploy', null, PARAM_INT);
$deploybtn = optional_param('deploysinglebtn', null, PARAM_TEXT);
if (!is_null($deploy) && $deploybtn) {
    if (!testseed($question, $deploy, $context)) {
        deploy_test_failure($nexturl, $deploy, 0);
    }
    $question->deploy_variant($deploy);
    $nexturl->param('seed', $deploy);
    redirect($nexturl);
}

// Process undeploy if applicable.
$undeploy = optional_param('undeploy', null, PARAM_INT);
if (!is_null($undeploy)) {
    $question->undeploy_variant($undeploy);
    // As we redirect, switch to the undeployed variant, so it easy to re-deploy if you just made a mistake.
    $nexturl->param('seed', $undeploy);
    redirect($nexturl);
}

// Process undeploy selected if applicable.
$undeployselected = optional_param('deleteselectedbtn', null, PARAM_TEXT);
if (!is_null($undeployselected)) {
    $remainingseeds = [];
    foreach ($question->deployedseeds as $deployedseed) {
        $selected = optional_param("selectvariant-{$deployedseed}", null, PARAM_TEXT);
        if (!isset($selected)) {
            $remainingseeds[] = $deployedseed;
        }
    }
    if ($remainingseeds !== $question->deployedseeds) {
        question_bank::get_qtype('stack')->set_deployed_variants($questionid, $remainingseeds);
    }
    $nexturl->param('seed', $seed);
    redirect($nexturl);
}

// Process undeployall if applicable.
$undeploy = optional_param('undeployall', null, PARAM_INT);
if (!is_null($undeploy) && $question->deployedseeds) {
    $lastdeployedseed = end($question->deployedseeds);
    question_bank::get_qtype('stack')->set_deployed_variants($questionid, []);
    $nexturl->param('seed', $lastdeployedseed);
    redirect($nexturl);
}
$listbtn = optional_param('deployfromlistbtn', null, PARAM_TEXT);
$systbtn = optional_param('deploysystbtn', null, PARAM_TEXT);
$manybtn = optional_param('deploymanybtn', null, PARAM_TEXT);
// Process undeployall if applicable.
$deployfromlist = optional_param('deployfromlist', null, PARAM_TEXT);
$deploysystematic = optional_param('deploysystematic', null, PARAM_INT);
$deploysystematicfrom = optional_param('deploysystematicfrom', null, PARAM_INT);
$deploysystematicto = optional_param('deploysystematicto', null, PARAM_INT);
$usefromtofeature = false;
if (
    ($deployfromlist && $listbtn) ||
    ($deploysystematicfrom && $deploysystematicto && $systbtn)
) {
    // Check data integrity.
    $dataproblem = false;

    if ($deployfromlist && $listbtn) {
        $deploytxt = optional_param('deployfromlist', null, PARAM_TEXT);
        $baseseeds = explode("\n", trim($deploytxt));
    } else {
        $baseseeds = range($deploysystematicfrom, $deploysystematicto);
        $usefromtofeature = true;
    }

    $newseeds = [];
    foreach ($baseseeds as $newseed) {
        // Now also explode over commas.
        $newseed = explode(",", trim($newseed));
        foreach ($newseed as $seed) {
            // Clean up whitespace.
            // Force the entry to be a positive integer.
            if (trim($seed) !== '') {
                $seed = (int) (trim($seed));
                if ($seed <= 0) {
                    $dataproblem = true;
                } else {
                    $newseeds[] = (string) ($seed);
                }
            }
        }
    }

    // No action to take?
    if ($newseeds === $question->deployedseeds) {
        redirect($nexturl);
    }

    if (count($newseeds) > 100) {
        $nexturl->param('deployfeedbackerr', stack_string('deploymanyerror', ['err' => count($newseeds)]));
        redirect($nexturl);
    }

    // Check the entries are all different.
    if (count($newseeds) !== count(array_flip($newseeds))) {
        // TO-DO: specific feedback for each error.
        $dataproblem = true;
    }

    if ($dataproblem) {
        $nexturl->param('deployfeedbackerr', stack_string('deployfromlisterror'));
        redirect($nexturl);
    }

    $existingseeds = $question->deployedseeds;

    // If deploying a list and user has selected to delete existing variants,
    // replace the deployed variants with the list. Otherwise add new entries
    // to the existing variants.
    $deleteexisting = optional_param('deleteexisting', null, PARAM_TEXT);
    if ($deleteexisting && $listbtn) {
        $targetseeds = $newseeds;
    } else {
        $targetseeds = array_merge($existingseeds, array_diff($newseeds, $existingseeds));
    }

    // Deploy all new variants.
    $numberdeployed = 0;
    $newseeds = array_values(array_diff($targetseeds, $existingseeds));
    $deployhalt = optional_param('deployhalt', null, PARAM_TEXT);
    $newcount = count($newseeds);

    // Output something if we need a progress bar.
    // (We have 10+ variants and we are running the tests.)
    if ($newcount >= $numforprogressbar && isset($deployhalt)) {
        echo $OUTPUT->header();
        flush();
        $a = ['total' => $newcount, 'done' => 0];
        $progressevery = (int) min(max(1, $newcount / 500), 100);
        $pbar = new progress_bar('deployedprogress', 500, true);
    }

    foreach ($newseeds as $seed) {
        if (!testseed($question, $seed, $context)) {
            if ($deleteexisting && $listbtn) {
                // Retain only the requested seeds before the failing seed.
                $deployedseeds = array_slice($targetseeds, 0, array_search($seed, $targetseeds));
            } else {
                $deployedseeds = array_merge($existingseeds, array_slice($newseeds, 0, $numberdeployed));
            }
            if ($deployedseeds !== $existingseeds) {
                question_bank::get_qtype('stack')->set_deployed_variants($questionid, $deployedseeds);
            }
            deploy_test_failure($nexturl, $seed, $numberdeployed);
        }
        $numberdeployed++;
        if ($newcount >= $numforprogressbar && isset($deployhalt)) {
            $a['done'] += 1;
            if ($a['done'] % $progressevery == 0 || $a['done'] == $a['total']) {
                core_php_time_limit::raise(60);
                $pbar->update($a['done'], $a['total'], get_string('deployedprogress', 'qtype_stack', $a));
            }
        }
    }
    if ($targetseeds !== $existingseeds) {
        question_bank::get_qtype('stack')->set_deployed_variants($questionid, $targetseeds);
    }
    $nexturl->param('deployfeedback', stack_string('deploymanysuccess', ['no' => $numberdeployed]));
    redirect($nexturl);
}

$deploy = optional_param('deploymany', null, PARAM_INT);
$deploytxt = optional_param('deploymany', null, PARAM_TEXT);
$starttime = time();
// The number of seconds we devote to deploying before moving on.  Prevents system hangging.
// Note, in "safe mode" the set time limit function has no effect.
$maxtime = 180;

core_php_time_limit::raise($maxtime); // Prevent PHP timeouts.
gc_collect_cycles(); // Because PHP's default memory management is rubbish.

if (!is_null($deploy) && $manybtn) {
    if (0 == $deploy) {
        $nexturl->param('deployfeedbackerr', stack_string('deploymanyerror', ['err' => $deploytxt]));
        redirect($nexturl);
    }

    if ($deploy > 100) {
        $nexturl->param('deployfeedbackerr', stack_string('deploytoomanyerror'));
        redirect($nexturl);
    }

    $maxfailedattempts = 10;
    $failedattempts = 0;
    $numberdeployed = 0;
    $errmessage = [];
    $allok = true;
    $existingseeds = $question->deployedseeds;
    $newseeds = [];

    // Output something if we need a progress bar.
    if ($deploy >= $numforprogressbar) {
        echo $OUTPUT->header();
        flush();
        $a = ['total' => $deploy, 'done' => 0];
        $progressevery = (int) min(max(1, $deploy / 500), 100);
        $pbar = new progress_bar('deployedprogress', 500, true);
    }

    while ($failedattempts < $maxfailedattempts && $numberdeployed < $deploy && time() - $starttime < $maxtime) {
        // Genrate a new seed.
        $seed = mt_rand();
        $variantdeployed = false;

        // Reload the question to ensure any new deployed version is included.
        $question = question_bank::load_question($questionid);
        $question->seed = (int) $seed;
        $quba = question_engine::make_questions_usage_by_activity('qtype_stack', $context);
        $quba->set_preferred_behaviour('adaptive');
        $slot = $quba->add_question($question, $question->defaultmark);
        $quba->start_question($slot);

        // Do not deploy questions with runtime errors (could be from s_assert).
        if (!empty($question->runtimeerrors)) {
            $errmessage['deployruntimeerr'] = stack_string('deployruntimeerr', ['no' => $seed]);
            $allok = false;
            continue;
        }

        foreach (array_merge($existingseeds, $newseeds) as $deployedseed) {
            $qn = question_bank::load_question($questionid);
            $qn->seed = (int) $deployedseed;
            $cn = $qn->get_context();
            $qunote = question_engine::make_questions_usage_by_activity('qtype_stack', $cn);
            $qunote->set_preferred_behaviour('adaptive');
            $slotnote = $qunote->add_question($qn, $qn->defaultmark);
            $qunote->start_question($slotnote);

            // Check if the question note has already been deployed.
            if ($qn->get_question_summary() == $question->get_question_summary()) {
                $variantdeployed = true;
                $failedattempts++;
            }
        }

        if (!$variantdeployed) {
            // Load the list of test cases.
            $testscases = question_bank::get_qtype('stack')->load_question_tests($question->id);
            // Exectue the tests.
            $testresults = [];
            $allpassed = true;
            if (!testseed($question, $seed, $context)) {
                if ($newseeds) {
                    question_bank::get_qtype('stack')->set_deployed_variants(
                        $questionid,
                        array_merge($existingseeds, $newseeds)
                    );
                }
                deploy_test_failure($nexturl, $seed, $numberdeployed);
            }

            $newseeds[] = $seed;
            $numberdeployed++;
            flush();
        }
        if ($deploy >= $numforprogressbar) {
            $a['done'] += 1;
            if ($a['done'] % $progressevery == 0 || $a['done'] == $a['total']) {
                core_php_time_limit::raise(60);
                $pbar->update($a['done'], $a['total'], get_string('deployedprogress', 'qtype_stack', $a));
            }
        }
    }

    if ($newseeds) {
        question_bank::get_qtype('stack')->set_deployed_variants(
            $questionid,
            array_merge($existingseeds, $newseeds)
        );
    }

    // If we quit the while loop early we should set progress to 100%.
    if ($deploy >= $numforprogressbar) {
        $pbar->update($a['total'], $a['total'], get_string('deployedprogress', 'qtype_stack', $a));
    }

    $message = stack_string('deploymanysuccess', ['no' => $numberdeployed]);
    $nexturl->param('deployfeedback', $message);
    $nexturl->param('seed', $seed);

    if ($failedattempts >= $maxfailedattempts) {
        $allok = false;
        $errmessage[] = stack_string('deploymanynonew');
        $nexturl->param('deployfeedbackerr', implode(' ', $errmessage));
        if ($deploy < $numforprogressbar) {
            redirect($nexturl);
        }
    }
    if (time() - $starttime >= $maxtime) {
        $allok = false;
        $errmessage[] = stack_string('deployoutoftime', ['time' => time() - $starttime]);
        $nexturl->param('deployfeedbackerr', implode(' ', $errmessage));
        if ($deploy < $numforprogressbar) {
            redirect($nexturl);
        }
    }

    if ($deploy >= $numforprogressbar) {
        \core\notification::success(stack_string('deploymanysuccess', ['no' => $numberdeployed]));
        if (!$allok) {
            echo html_writer::tag('p', implode(' ', $errmessage), ['class' => 'overallresult fail']);
        }
        echo $OUTPUT->continue_button($nexturl);
        echo $OUTPUT->footer();
        exit;
    }
    redirect($nexturl);
}

redirect($nexturl);
