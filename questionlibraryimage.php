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
 * Serves the screenshot of an ATLAS question to the question library page.
 * The browser cannot ask ATLAS itself, because the API key must stay on the server.
 *
 * @package   qtype_stack
 * @copyright  2026 STACK.nrw
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/stack/questionlibrary.class.php');

$id = required_param('id', PARAM_ALPHANUMEXT);
if ($cmid = optional_param('cmid', 0, PARAM_INT)) {
    $cm = get_coursemodule_from_id(false, $cmid, 0, false, MUST_EXIST);
    require_login($cm->course, false, $cm);
    $thiscontext = context_module::instance($cmid);
} else {
    $courseid = required_param('courseid', PARAM_INT);
    require_login($courseid);
    $thiscontext = context_course::instance($courseid);
}
require_capability('moodle/question:add', $thiscontext);
require_capability('qtype/stack:useexternallibraries', $thiscontext);
// A result page asks for many images at once; they must not wait for each other's session lock.
\core\session\manager::write_close();

$image = stack_question_library::get_nrw_screenshot($id, get_config('qtype_stack', 'nrwapikey'));
if ($image === null) {
    http_response_code(404);
    die();
}
header('Content-Type: image/webp');
header('Content-Length: ' . strlen($image));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
echo $image;
