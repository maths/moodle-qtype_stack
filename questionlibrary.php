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
// along with STACK.  If not, see <http://www.gnu.org/licenses/>.

/**
 * This script lets the user import questions from the library folder.
 *
 * @package   qtype_stack
 * @copyright  2024 University of Edinburgh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_OUTPUT_BUFFERING', true);

require_once(__DIR__ . '/../../../config.php');

require_once($CFG->libdir . '/questionlib.php');
require_once(__DIR__ . '/vle_specific.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/stack/utils.class.php');
require_once(__DIR__ . '/stack/questionlibrary.class.php');
require_once(__DIR__ . '/classes/form/category_form.php');

$backurl = optional_param('returnurl', '', PARAM_LOCALURL);

if ($cmid = optional_param('cmid', 0, PARAM_INT)) {
    $cm = get_coursemodule_from_id(false, $cmid);
    require_login($cm->course, false, $cm);
    $thiscontext = context_module::instance($cmid);
    $coursename = $DB->get_field('course', 'fullname', ['id' => $cm->course]);
    $courseid = $cm->course;
    $urlparams['cmid'] = $cmid;
    if (strpos($backurl, 'quiz') !== false) {
        $returntext = get_string('stack_library_quiz_return', 'qtype_stack');
    } else {
        $returntext = get_string('stack_library_qb_return', 'qtype_stack');
    }
} else if ($courseid = optional_param('courseid', 0, PARAM_INT)) {
    require_login($courseid);
    $thiscontext = context_course::instance($courseid);
    $coursename = $DB->get_field('course', 'fullname', ['id' => $courseid]);
    $urlparams['courseid'] = $courseid;
    $returntext = get_string('stack_library_qb_return', 'qtype_stack');
}
if ($backurl) {
    $urlparams['returnurl'] = $backurl;
}
$isrefresh = optional_param('refresh', 0, PARAM_INT) === 1 ? true : false;

// Check user has add capability for the required context.
require_capability('moodle/question:add', $thiscontext);

$contexts = new core_question\local\bank\question_edit_contexts($thiscontext);
$contexts = $contexts->having_cap('moodle/question:add');

// Initialise $PAGE.
$PAGE->set_context($thiscontext);
$PAGE->set_url('/question/type/stack/questionlibrary.php', $urlparams);
$title = stack_string('stack_library');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->set_pagelayout('popup');
echo $OUTPUT->header();

if ($backurl) {
    $returnlink = new moodle_url($backurl);
} else {
    $returnlink = new moodle_url('/question/edit.php', $urlparams);
    $returntext = get_string('stack_library_qb_return', 'qtype_stack');
}

$dashboardlink = new moodle_url('/question/type/stack/questiontestrun.php', $urlparams);
$quizlink = new moodle_url('/mod/quiz/view.php');

$PAGE->requires->js_amd_inline(
    'require(["qtype_stack/library"], '
    . 'function(library,){library.setup();});'
);

// Get list of files.
$cache = cache::make('qtype_stack', 'librarycache');

// Make sure we're only listing contents of STACK library or site library.
$location = optional_param('location', '', PARAM_RAW);
// Location parameter will be in form:
// samplequestions/stacklibrary
// sitelibrary/foldername
// githublibrary/id
// nrwsearch.
// Corresponding cache ids are:
// library
// sitelibrary_foldername
// githublibrary_id
// null.
$cacheid = stack_question_library::STACKLIB;
$libraryname = stack_string('stack_library');
$external = null;
$allowedlibraries = get_config('qtype_stack', 'libraries');
$allowedlibraries = json_decode($allowedlibraries);
$allowedlibraries =
    ($allowedlibraries && has_capability('qtype/stack:useexternallibraries', $thiscontext)) ? $allowedlibraries : new StdClass();
$search = trim(optional_param('search', '', PARAM_RAW));
// ATLAS is only asked once the search form was sent; an empty search lists everything.
$searched = optional_param('search', null, PARAM_RAW) !== null;
$apikey = optional_param('apikey', '', PARAM_RAW);

if (str_starts_with($location, stack_question_library::SITELIB)) {
    $libraryname = explode('/', $location)[1];
    $cacheid = stack_question_library::SITELIB . "_{$libraryname}";
    $location = "{$CFG->dataroot}/stack/{$location}";
    if (!str_starts_with(realpath($location), "{$CFG->dataroot}/stack/sitelibrary")) {
        $location = __DIR__ . '/samplequestions/stacklibrary';
        $libraryname = stack_string('stack_library');
        $cacheid = stack_question_library::STACKLIB;
    }
} else if (str_starts_with($location, stack_question_library::GITHUB)) {
    require_capability('qtype/stack:useexternallibraries', $thiscontext);
    $libparts = explode('/', $location);
    $librarytype = $libparts[0];
    $libraryid = $libparts[1];
    $cacheid = $librarytype . "_{$libraryid}";
    $libraryname = $allowedlibraries->{$libraryid}->name ?? null;
    if (!$libraryname) {
        $location = __DIR__ . '/samplequestions/stacklibrary';
        $libraryname = stack_string('stack_library');
        $cacheid = stack_question_library::STACKLIB;
    } else {
        $external = $librarytype;
        $externaldetail = ['url' => $allowedlibraries->{$libraryid}->url, 'id' => $libraryid];
    }
} else if (str_starts_with($location, stack_question_library::NRWSEARCH)) {
    require_capability('qtype/stack:useexternallibraries', $thiscontext);
    $cacheid = stack_question_library::NRWSEARCH;
    $libraryname = null;
    $external = stack_question_library::NRWSEARCH;
    $externaldetail = ['search' => $search, 'apikey' => get_config('qtype_stack', 'nrwapikey')];
} else {
    $location = __DIR__ . '/samplequestions/stacklibrary';
}

if ($isrefresh) {
    $refreshfiles = $cache->get($cacheid . '_flat_file_list');
    if ($refreshfiles) {
        $refreshfiles = array_keys($refreshfiles);
        $refreshfiles = array_map(function ($file) use ($cacheid) {
            return "{$cacheid}/{$file}";
        }, $refreshfiles);
    }
    $refreshfiles[] = $cacheid . '_flat_file_list';
    $refreshfiles[] = $cacheid . '_file_list';
    $cache->delete_many($refreshfiles);
}

$files = new StdClass();

if ($cacheid && $cacheid != stack_question_library::NRWSEARCH) {
    $files = $cache->get($cacheid . '_file_list');
    if (!$files) {
        if ($external) {
            [$files, $flatfiles] = stack_question_library::get_file_list_from_repo($externaldetail, $external);
            $cache->set($cacheid . '_flat_file_list', $flatfiles);
        } else {
            $files = stack_question_library::get_file_list($location);
        }
        $cache->set($cacheid . '_file_list', $files);
    }
}
if ($cacheid && $cacheid === stack_question_library::NRWSEARCH && $searched) {
    [$files, $flatfiles] = stack_question_library::get_file_list_from_repo($externaldetail, $external);
}

$mform = new qtype_stack\form\category_form(null, ['qcontext' => $contexts]);
// Prepare data for template.
$outputdata = new StdClass();
$outputdata->returnlink = $returnlink->out();
$outputdata->dashboardlink = $dashboardlink->out();
$outputdata->quizlink = $quizlink->out();
$outputdata->returntext = $returntext;
$outputdata->files = (isset($files->children)) ? $files->children : [];
if (isset($files->error)) {
    $outputdata->fileserror = $files->error;
}
$outputdata->category = $mform->render();
$outputdata->coursename = $coursename;
$outputdata->courseid = $courseid;
$outputdata->isnrwapikey =
    (get_config('qtype_stack', 'nrwapikey') && has_capability('qtype/stack:useexternallibraries', $thiscontext)) ? true : false;
$outputdata->search = $search;
$isatlas = $external === stack_question_library::NRWSEARCH;
$outputdata->isatlas = $isatlas;
$outputdata->libraries = new StdClass();
$outputdata->libraries->items = [];
$outputdata->libraries->current = $cacheid;
if ($external === stack_question_library::GITHUB) {
    $outputdata->libraries->isgithub = true;
    $refreshurl = new moodle_url($PAGE->url, ['location' => $location, 'refresh' => 1]);
    $outputdata->libraries->refreshurl = $refreshurl->out(false);
}

// Sources the user can choose from: the STACK library, site libraries, GitHub libraries and ATLAS.
$addsource = function (string $name, string $location, bool $active, string $description, array $icon) use (&$outputdata, $urlparams) {
    $url = new moodle_url('/question/type/stack/questionlibrary.php', ['location' => $location] + $urlparams);
    $outputdata->libraries->items[] = (object) ([
        'name' => $name,
        'url' => $url->out(false),
        'active' => $active,
        'description' => $description,
    ] + $icon);
    if ($active) {
        $outputdata->libraries->activedescription = $description;
    }
};
$stacklogo = ['logo' => $OUTPUT->image_url('icon', 'qtype_stack')->out(false)];
$addsource(
    stack_string('stack_library'),
    'samplequestions/stacklibrary',
    $cacheid === stack_question_library::STACKLIB,
    stack_string('stack_library_source_stack_desc'),
    $stacklogo
);
foreach (glob("{$CFG->dataroot}/stack/sitelibrary/*") ?: [] as $library) {
    $name = basename($library);
    $addsource(
        $name,
        stack_question_library::SITELIB . "/{$name}",
        $cacheid === stack_question_library::SITELIB . "_{$name}",
        stack_string('stack_library_source_site_desc'),
        ['faicon' => 'fa-folder-open']
    );
}
foreach ($allowedlibraries as $id => $lib) {
    $isgithub = str_starts_with($lib->url, 'https://github.com/');
    $addsource(
        $lib->name,
        $isgithub ? stack_question_library::GITHUB . "/{$id}" : 'invalid',
        $cacheid === stack_question_library::GITHUB . "_{$id}",
        stack_string('stack_library_source_github_desc', $lib->url),
        ['faicon' => 'fa-code-branch']
    );
}
if ($outputdata->isnrwapikey) {
    $addsource(
        'ATLAS',
        stack_question_library::NRWSEARCH,
        $isatlas,
        stack_string('stack_library_source_atlas_desc'),
        // The logo carries the name, so it stands in place of the text.
        ['wordmark' => 'stack-library-logo-atlas']
    );
}
$outputdata->libraries->hasitems = count($outputdata->libraries->items) > 1;

if ($isatlas) {
    // The search form is sent with GET, so a search can be bookmarked and the back button works.
    $outputdata->searchaction = (new moodle_url('/question/type/stack/questionlibrary.php'))->out(false);
    $outputdata->searchparams = [];
    foreach (['location' => stack_question_library::NRWSEARCH] + $urlparams as $name => $value) {
        $outputdata->searchparams[] = ['name' => $name, 'value' => $value];
    }
    $outputdata->searched = $searched;
    $outputdata->results = $outputdata->files;
    foreach ($outputdata->results as $result) {
        $imageurl = new moodle_url('/question/type/stack/questionlibraryimage.php', ['id' => $result->path] + $urlparams);
        $result->imageurl = $imageurl->out(false);
    }
    $outputdata->files = [];
    $outputdata->hasresults = count($outputdata->results) > 0;
    $outputdata->shown = count($outputdata->results);
    $outputdata->total = $files->total ?? 0;
    $outputdata->truncated = $outputdata->total > $outputdata->shown;
    $outputdata->autoopen = !empty($files->autoopen);
    $outputdata->collection = $files->collection ?? null;
    // Filter groups offer only values that occur in the loaded hits, the most frequent first.
    // Counts and the narrowing itself are done in the browser, over the hits loaded.
    $outputdata->filters = [];
    $filterlabels = [
        'type' => stack_string('stack_library_meta_type'),
        'languages' => stack_string('stack_library_meta_language'),
        'subject' => stack_string('stack_library_subject'),
        'collection' => stack_string('stack_library_meta_collection'),
        'license' => stack_string('stack_library_license'),
        'features' => stack_string('stack_library_meta_features'),
    ];
    foreach ($outputdata->results as $result) {
        $result->facetdata = [];
        foreach ($result->facets as $key => $values) {
            $result->facetdata[] = ['key' => $key, 'values' => implode('|', str_replace('|', '/', $values))];
        }
    }
    foreach ($filterlabels as $key => $label) {
        $values = [];
        foreach ($outputdata->results as $result) {
            foreach ($result->facets[$key] as $value) {
                $value = str_replace('|', '/', $value);
                $values[$value] = ($values[$value] ?? 0) + 1;
            }
        }
        if ($values) {
            arsort($values);
            $options = [];
            foreach ($values as $value => $count) {
                $options[] = ['value' => $value, 'count' => $count];
            }
            $outputdata->filters[] = ['key' => $key, 'label' => $label, 'options' => $options];
        }
    }
    $outputdata->hasfilters = count($outputdata->filters) > 0;
}

echo $OUTPUT->render_from_template('qtype_stack/questionlibrary', $outputdata);

// Finish output.
echo $OUTPUT->footer();
