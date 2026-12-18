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
 * This script makes automatic bulk updates to the content of questions
 * when the STACK syntax has been changed, e.g. @...@ to {@...@}.
 *
 * If you have a very large number of questions to process, the output
 * from this script can overload your web browser. In that case, there
 * is an un-documented feature. Add preview=0 at the end of the URL.
 *
 * @package    qtype_stack
 * @copyright  2012 the Open University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_OUTPUT_BUFFERING', true);

require_once(__DIR__ . '/../../../../config.php');

require_once($CFG->libdir . '/questionlib.php');
require_once(__DIR__ . '/../locallib.php');
require_once(__DIR__ . '/../stack/utils.class.php');
require_once(__DIR__ . '/../stack/bulktester.class.php');

// Get the parameters from the URL.
$contextid = required_param('contextid', PARAM_INT);
$confirm = optional_param('confirm', false, PARAM_BOOL);
$preview = optional_param('preview', true, PARAM_BOOL);

// Login and check permissions.
$context = context::instance_by_id($contextid);
require_login();
require_capability('moodle/site:config', $context);
$PAGE->set_url('/question/type/stack/adminui/replacedollars.php', ['contextid' => $context->id]);
$PAGE->set_context($context);
$title = stack_string('replacedollarstitle', $context->get_context_name());
$PAGE->set_title($title);

if ($context->contextlevel == CONTEXT_MODULE) {
    // Calling $PAGE->set_context should be enough, but it seems that it is not.
    // Therefore, we get the right $cm and $course, and set things up ourselves.
    $cm = get_coursemodule_from_id(false, $context->instanceid, 0, false, MUST_EXIST);
    $PAGE->set_cm($cm, $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST));
}

// Load the necessary data.
$categories = qbank_managecategories\helper::question_category_options([$context]);
$categories = reset($categories);

$bulktester = new stack_bulk_tester();
$qtype = question_bank::get_qtype('stack');
$fixer = new qtype_stack_dollar_fixer($preview);
$questionfields = ['questiontext', 'generalfeedback'];
$qtypestackfields = ['specificfeedback', 'prtcorrect', 'prtpartiallycorrect', 'prtincorrect', 'questionnote'];
$prtnodefields = ['truefeedback', 'falsefeedback'];
$qafields = ['questionsummary', 'rightanswer', 'responsesummary'];
$anychanges = false;

// Display.
echo $OUTPUT->header();
echo $OUTPUT->heading($title);

// This page could be long-running, if you have a course with many questions, so release the session.
core\session\manager::write_close();

foreach ($categories as $key => $category) {
    [$categoryid] = explode(',', $key);
    echo $OUTPUT->heading($category, 3);

    $questionids = $bulktester->stack_questions_in_category($categoryid);
    echo html_writer::tag('p', stack_string('replacedollarscount', count($questionids)));

    foreach (array_keys($questionids) as $questionid) {
        $question = question_bank::load_question($questionid);
        $questiondefinitionchanges = false;
        echo $OUTPUT->heading(format_string($question->name), 4);

        // Prevent time-outs.
        core_php_time_limit::raise(30);

        // Fields in the question table.
        $changes = false;
        foreach ($questionfields as $field) {
            $changes = $fixer->fix_question_field($question, $field) || $changes;
        }
        $questiondefinitionchanges = $questiondefinitionchanges || $changes;
        $anychanges = $anychanges || $changes;

        // Fields in the qtype_stack_options table.
        $stackoptions = $DB->get_record('qtype_stack_options', ['questionid' => $question->id], '*', MUST_EXIST);
        $changes = false;
        foreach ($qtypestackfields as $field) {
            $changes = $fixer->fix_question_field($stackoptions, $field) || $changes;
        }
        $questiondefinitionchanges = $questiondefinitionchanges || $changes;
        $anychanges = $anychanges || $changes;

        // Fields in the qtype_stack_prt_nodes table.
        $prtnodes = $DB->get_records('qtype_stack_prt_nodes', ['questionid' => $question->id], 'prtname,nodename');
        foreach ($prtnodes as $node) {
            $changes = false;
            foreach ($prtnodefields as $field) {
                $changes = $fixer->fix_question_field($node, $field) || $changes;
            }
            $questiondefinitionchanges = $questiondefinitionchanges || $changes;
            $anychanges = $anychanges || $changes;
        }

        // Fields in the question_hints table.
        $hints = $DB->get_records('question_hints', ['questionid' => $question->id], 'id');
        foreach ($hints as $hint) {
            $changes = $fixer->fix_question_field($hint, 'hint');
            $questiondefinitionchanges = $questiondefinitionchanges || $changes;
            $anychanges = $anychanges || $changes;
        }

        if ($questiondefinitionchanges && $confirm) {
            $qtype->save_question_as_new_version(
                $questionid,
                function (stdClass $questiondata) use ($questionfields, $qtypestackfields, $prtnodefields): void {
                    $fixer = new qtype_stack_dollar_fixer(false, false);
                    foreach ($questionfields as $field) {
                        $fixer->fix_question_field($questiondata, $field);
                    }
                    foreach ($qtypestackfields as $field) {
                        $fixer->fix_question_field($questiondata->options, $field);
                    }
                    foreach ($questiondata->prts as $prt) {
                        foreach ($prt->nodes ?? [] as $node) {
                            foreach ($prtnodefields as $field) {
                                $fixer->fix_question_field($node, $field);
                            }
                        }
                    }
                    foreach ($questiondata->hints ?? [] as $hint) {
                        $fixer->fix_question_field($hint, 'hint');
                    }
                }
            );
        }

        // Fields in the question_attempts table.
        $attemptdata = $DB->get_records_sql("
                    SELECT qa.*
                      FROM {question_attempts} qa
                     WHERE qa.questionid = :questionid
                ", ['questionid' => $question->id]);
        foreach ($attemptdata as $qa) {
            $changes = false;
            foreach ($qafields as $field) {
                $changes = $fixer->fix_question_field($qa, $field) || $changes;
            }
            if ($changes && $confirm) {
                $DB->update_record('question_attempts', $qa);
            }
            $anychanges = $anychanges || $changes;
        }
    }
}

if (!$anychanges) {
    echo html_writer::tag('p', stack_string('replacedollarsnoproblems'));
} else if ($confirm) {
    echo html_writer::tag('p', get_string('changessaved'));
} else {
    echo $OUTPUT->single_button(new moodle_url(
        '/question/type/stack/adminui/replacedollars.php',
        ['contextid' => $context->id, 'confirm' => 1, 'preview' => $preview]
    ), get_string('savechanges'));
}
echo html_writer::tag('p', html_writer::link(
    new moodle_url('/question/type/stack/adminui/replacedollarsindex.php'),
    get_string('back')
));

echo $OUTPUT->footer();


/**
 * This helper class fixes old-style maths delimiters in HTML.
 */
class qtype_stack_dollar_fixer {
    /** @var bool whether to output the changes made to the content. */
    protected $preview;
    /** @var bool whether to display the changed fields. */
    protected $output;
    // phpcs:ignore moodle.Commenting.VariableComment.Missing
    private array $replace;
    /** @var array what we want to replace $search with */
    private array $search;

    /**
     * Constructor.
     */
    public function __construct($preview, $output = true) {
        $this->preview = $preview;
        $this->output = $output;
        $this->search = [
            s('<ins>\[</ins>'), s('<ins>\]</ins>'),
            s('<ins>\(</ins>'), s('<ins>\)</ins>'),
            s('<ins>{@</ins>'), s('<ins>@}</ins>'),
        ];
        $this->replace = [
            '<del>$$</del><ins>\[</ins>', '<del>$$</del><ins>\]</ins>',
            '<del>$</del><ins>\(</ins>', '<del>$</del><ins>\)</ins>',
            '<del>@</del><ins>{@</ins>', '<del>@</del><ins>@}</ins>',
        ];
    }

    /**
     * Update maths delimiters in one field of an object, outputting the before
     * and after HTML for review.
     * @param stdClass $question an object.
     * @param field $field the name of one of its fields.
     * @return boolean whether any change was made to the field.
     */
    public function fix_question_field($question, $field) {
        $newtext = stack_maths::replace_dollars($question->{$field});
        if ($newtext == $question->{$field}) {
            return false;
        }

        if ($this->output) {
            echo html_writer::tag('p', stack_string('replacedollarsin', $field));
        }
        if ($this->preview && $this->output) {
            $markedup = stack_maths::replace_dollars($question->{$field}, true);
            echo html_writer::tag('pre', str_replace(
                $this->search,
                $this->replace,
                s($markedup)
            ), ['class' => 'questiontext']);
            echo html_writer::tag('div', stack_ouput_castext($newtext), ['class' => 'questiontext']);
        }

        $question->{$field} = $newtext;
        return true;
    }
}
