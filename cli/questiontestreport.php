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
 * Report on one question, for improving it in the light of the students' attempts:
 * how it fares in the bulk tester, and what students have answered.
 *
 * With --list-quizzes, the quizzes in which the question is used: the list under
 * "Select quiz to analyze results:" on the response analysis page (questiontestreport.php).
 *
 * Otherwise, one JSON document with
 *  - question: the id, name and version of the question;
 *  - bulktest: the bulk test report on the question, as cli/bulktestall.php --json gives it
 *    (null with --no-bulktest);
 *  - quizzes: each quiz using the question (or only the one --quizid names), with its report:
 *    the data of the "JSON data" tab of the response analysis page, as meta and responses.
 *
 * With --jsonlines and --quizid, the text of the "JSON data" tab itself.
 *
 * Both reports are made by the same code as the bulk tester and the response analysis page,
 * so they give the same data. As on the page, the report is on the latest version of the
 * question, and includes the attempts at every version of it.
 *
 * @package    qtype_stack
 * @subpackage cli
 * @copyright  2026 The University of Edinburgh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once(__DIR__ . '/../vle_specific.php');
require_once(__DIR__ . '/../locallib.php');
require_once(__DIR__ . '/../stack/utils.class.php');
require_once(__DIR__ . '/../stack/bulktester.class.php');
require_once(__DIR__ . '/../stack/questionreport.class.php');

// Get cli options.
[$options, $unrecognized] = cli_get_params(
    ['help' => false, 'questionid' => false, 'quizid' => false, 'list-quizzes' => false,
        'jsonlines' => false, 'no-bulktest' => false, 'output' => false],
    ['h' => 'help']
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

if ($options['help'] || !$options['questionid']) {
    echo "Report on one question as JSON, for improving it in the light of the students' attempts.\n
Use with --questionid=n to give the id of the question (any version of it; required). The report
is on its latest version, and includes the attempts at every version.\n
Use with --list-quizzes to list the quizzes in which the question is used, as on the response
analysis page, with their ids.\n
Without --list-quizzes, the report gives the bulk test report on the question (as from
cli/bulktestall.php --json) and, for each quiz using it, the students' responses (the \"JSON data\"
of the response analysis page).\n
Use with --quizid=n to report on only the quiz with that id (in the quiz table, not its course module).
Without it, the report covers every quiz using the question.\n
Use with --no-bulktest to leave out the bulk test, which runs the question tests on every deployed seed
and can be slow: the field bulktest is then null.\n
Use with --jsonlines and --quizid to print only the text of the \"JSON data\" tab for that quiz.\n
Use with --output=file to write to file (by default, standard output).\n";
    exit($options['help'] ? 0 : 1);
}

foreach (['questionid', 'quizid'] as $name) {
    if ($options[$name] !== false && !ctype_digit((string) $options[$name])) {
        cli_error("--{$name} must be a whole number.");
    }
}
if ($options['jsonlines'] && !$options['quizid']) {
    cli_error('--jsonlines needs --quizid.');
}
if ($options['jsonlines'] && $options['list-quizzes']) {
    cli_error('Use --jsonlines or --list-quizzes, not both.');
}
if ($options['no-bulktest'] && ($options['jsonlines'] || $options['list-quizzes'])) {
    cli_error('--no-bulktest applies only to the full report, without --jsonlines or --list-quizzes.');
}

/**
 * Encode data as JSON as cli/bulktestall.php --json does.
 *
 * @param array $data the data.
 * @return string
 */
function qtype_stack_question_test_report_json(array $data): string {
    return json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
    ) . "\n";
}

try {
    [$qversion, , $question] = stack_question_report::load_latest_question((int) $options['questionid']);
    $questioninfo = ['id' => (int) $question->id, 'name' => $question->name, 'version' => (int) $qversion];

    if ($options['list-quizzes']) {
        $output = qtype_stack_question_test_report_json([
            'question' => $questioninfo,
            'quizzes' => stack_question_report::get_quiz_list($question),
        ]);
    } else {
        $quizzes = stack_question_report::get_quiz_list($question);
        if ($options['quizid']) {
            $quizcontextid = stack_question_report::get_quiz_context_id((int) $options['quizid']);
            $quizzes = array_values(array_filter($quizzes, fn($quiz) => $quiz['quizcontextid'] === $quizcontextid));
            if (!$quizzes) {
                // Let the shared code give its error.
                stack_question_report::create_for_quiz($question, $quizcontextid);
            }
        }

        if ($options['jsonlines']) {
            $output = stack_question_report::create_for_quiz($question, $quizzes[0]['quizcontextid'])->get_json_data();
        } else {
            foreach ($quizzes as $key => $quiz) {
                $quizzes[$key]['report'] = stack_question_report::create_for_quiz($question, $quiz['quizcontextid'])
                    ->get_json_report();
            }

            $bulktest = null;
            if (!$options['no-bulktest']) {
                // Test the question as cli/bulktestall.php does, in the context of its question bank.
                $start = microtime(true);
                $bulktester = new stack_bulk_tester();
                $bulkreport = $bulktester->test_question_report(
                    $question->id,
                    $question->name,
                    context::instance_by_id($question->contextid)
                );
                $bulktest = stack_bulk_tester_formatter::to_json_data(
                    $bulkreport['passed'],
                    [$bulkreport],
                    round(microtime(true) - $start, 5)
                );
            }

            $output = qtype_stack_question_test_report_json([
                'question' => $questioninfo,
                'bulktest' => $bulktest,
                'quizzes' => $quizzes,
            ]);
        }
    }
} catch (moodle_exception $e) {
    cli_error($e->getMessage());
}

if ($options['output']) {
    if (file_put_contents($options['output'], $output) === false) {
        cli_error('Could not write to ' . $options['output']);
    }
} else {
    echo $output;
}
exit(0);
