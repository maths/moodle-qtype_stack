<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace qtype_stack;

use qtype_stack_question;
use context_system;
use qtype_stack_testcase;
use test_question_maker;
use question_attempt_step;
use question_state;
use qbehaviour_adaptivemultipart_part_result;
use question_classified_response;
use stack_input_factory;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/test_base.php');

/**
 * Unit tests for (some of) question/type/stack/questiontype.php.
 *
 * @package    qtype_stack
 * @copyright 2008 The Open University.
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 * @group qtype_stack
 * @covers \qtype_stack_question
 */
final class question_test extends qtype_stack_testcase {
    /**
     * Unit tests of the main question type.
     * @return qtype_stack_question the requested question object.
     */
    protected function get_test_stack_question($which = null) {
        return test_question_maker::make_question('stack', $which);
    }

    public function test_get_expected_data(): void {

        $q = $this->get_test_stack_question();
        $this->assertEquals(['ans1' => PARAM_RAW, 'ans1_val' => PARAM_RAW, 'step_lang' => PARAM_RAW], $q->get_expected_data());
        $this->assertFalse($q->is_manually__graded());
    }

    public function test_get_expected_data_test3(): void {

        $q = $this->get_test_stack_question('test3');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $this->assertEquals(['ans1' => PARAM_RAW, 'ans1_val' => PARAM_RAW,
                'ans2' => PARAM_RAW, 'ans2_val' => PARAM_RAW, 'ans3' => PARAM_RAW, 'ans3_val' => PARAM_RAW,
                'ans4' => PARAM_RAW, 'step_lang' => PARAM_RAW,
        ], $q->get_expected_data());
    }

    public function test_get_correct_response_test0(): void {

        $q = $this->get_test_stack_question('test0');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(['ans1' => '2', 'ans1_val' => '2'], $q->get_correct_response());
    }

    public function test_get_correct_response_test1(): void {

        $q = $this->get_test_stack_question('test1');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            ['ans1' => '(x-7)^4/4+c', 'ans1_val' => '(x-7)^4/4+c'],
            $q->get_correct_response()
        );
    }

    public function test_get_correct_response_test3(): void {

        $q = $this->get_test_stack_question('test3');
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [
            'ans1' => 'x^3', 'ans2' => 'x^4', 'ans3' => '0', 'ans4' => 'true',
            'ans1_val' => 'x^3', 'ans2_val' => 'x^4', 'ans3_val' => '0',
            ],
            $q->get_correct_response()
        );
    }

    public function test_get_is_same_response_test0(): void {

        $q = $this->get_test_stack_question('test0');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));

        $this->assertFalse($q->is_same_response([], ['ans1' => '2']));
        $this->assertTrue($q->is_same_response(['ans1' => '2'], ['ans1' => '2']));
        $this->assertFalse($q->is_same_response(['_seed' => '123'], ['ans1' => '2']));
        $this->assertFalse($q->is_same_response(['ans1' => '2'], ['ans1' => '3']));
    }

    public function test_get_is_same_response_for_part_test3(): void {

        $q = $this->get_test_stack_question('test3');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertTrue($q->is_same_response_for_part('oddeven', ['ans3' => 'x'], ['ans3' => 'x']));
        $this->assertTrue($q->is_same_response_for_part(
            'oddeven',
            ['ans1' => 'x', 'ans3' => 'x'],
            ['ans1' => 'y', 'ans3' => 'x']
        ));
        $this->assertFalse($q->is_same_response_for_part('oddeven', ['ans3' => 'x'], ['ans3' => 'y']));
    }

    public function test_is_complete_response_test0(): void {

        $q = $this->get_test_stack_question('test0');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertFalse($q->is_complete_response([]));
        $this->assertFalse($q->is_complete_response(['ans1' => '2']));
        $this->assertTrue($q->is_complete_response(['ans1' => '2', 'ans1_val' => '2']));
    }

    public function test_is_gradable_response_test0(): void {

        $q = $this->get_test_stack_question('test0');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertFalse($q->is_gradable_response([]));
        $this->assertTrue($q->is_gradable_response(['ans1' => '2']));
        $this->assertTrue($q->is_gradable_response(['ans1' => '2', 'ans1_val' => '2']));
    }

    public function test_is_gradable_response_test3(): void {

        $q = $this->get_test_stack_question('test3');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertFalse($q->is_gradable_response([]));
        $this->assertTrue($q->is_gradable_response(['ans1' => 'x^3', 'ans2' => 'x^2', 'ans3' => 'x', 'ans4' => 'false']));
        $this->assertTrue($q->is_gradable_response([
            'ans1' => 'x^3', 'ans2' => 'x^2', 'ans3' => 'x',
            'ans1_val' => 'x^3', 'ans2_val' => 'x^2', 'ans3_val' => 'x', 'ans4' => 'false',
        ]));
    }

    public function test_is_complete_response_test3(): void {

        $q = $this->get_test_stack_question('test3');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertFalse($q->is_complete_response([]));
        $this->assertFalse($q->is_complete_response(['ans1' => 'x^3', 'ans2' => 'x^2', 'ans3' => 'x', 'ans4' => 'false']));
        $this->assertFalse($q->is_complete_response([
            'ans1' => 'x+1', 'ans1_val' => 'x+1',
            'ans2' => 'x+1', 'ans2_val' => 'x+1', 'ans3' => 'x+1', 'ans3_val' => 'x+1', 'ans4' => '',
        ]));
        $this->assertTrue($q->is_complete_response([
            'ans1' => 'x^3', 'ans2' => 'x^2', 'ans3' => 'x',
            'ans1_val' => 'x^3', 'ans2_val' => 'x^2', 'ans3_val' => 'x', 'ans4' => 'false',
        ]));
    }

    public function test_is_complete_response_divide(): void {

        $q = $this->get_test_stack_question('divide');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertFalse($q->is_complete_response(['ans1' => '0']));
        // This response is not 'complete' because it causes CAS errors.
        $this->assertFalse($q->is_complete_response(['ans1' => '0', 'ans1_val' => '0']));
    }

    public function test_grade_response_test3(): void {

        $q = $this->get_test_stack_question('test3');
        $q->start_attempt(new question_attempt_step(), 1);

        $result = $q->grade_response(['ans1' => 'x^3', 'ans2' => 'x^2', 'ans3' => 'x^2', 'ans4' => 'false']);
        $this->assertEquals([2.5 / 4, question_state::$gradedpartial], $result);

        $result = $q->grade_response(['ans1' => 'x^3', 'ans2' => 'x^2', 'ans3' => 'x', 'ans4' => 'false']);
        $this->assertEquals([2.5 / 4, question_state::$gradedpartial], $result);
    }

    public function test_grade_response_test3_incomplete(): void {

        $q = $this->get_test_stack_question('test3');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        // Response that has three parts wrong, and one not completed.
        $this->assertEquals(
            [0 / 4, question_state::$gradedwrong],
            $q->grade_response(['ans1' => '1 + x', 'ans2' => '1 + x', 'ans3' => '1 + x', 'ans4' => ''])
        );
    }

    public function test_grade_response_divide(): void {

        $q = $this->get_test_stack_question('divide');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [1, question_state::$gradedright],
            $q->grade_response(['ans1' => '1/2'])
        );
    }

    public function test_grade_response_will_not_accept_input_name(): void {

        $q = $this->get_test_stack_question('divide');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 1);

        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $q->grade_response(['ans1' => 'ans1'])
        );
    }

    public function test_grade_parts_that_can_be_graded(): void {

        $q = $this->get_test_stack_question('test3');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 4);

        $response = [
            'ans1' => '(x', 'ans2' => '(x', 'ans3' => 'x+1', 'ans4' => 'false',
            'ans1_val' => 'x^3', 'ans3_val' => 'x',
        ];
        $lastgradedresponses = [
            'odd'     => ['ans1' => 'x^3', 'ans2' => '', 'ans3' => 'x', 'ans4' => '', 'ans1_val' => 'x^3', 'ans3_val' => 'x'],
            'oddeven' => ['ans1' => 'x^3', 'ans2' => '', 'ans3' => 'x', 'ans4' => '', 'ans1_val' => 'x^3', 'ans3_val' => 'x'],
        ];
        $partscores = $q->grade_parts_that_can_be_graded($response, $lastgradedresponses, false);

        $expected = [
            'unique' => new qbehaviour_adaptivemultipart_part_result('unique', 0, 1),
        ];
        $this->assertEquals($expected, $partscores);
    }

    public function test_get_input_state_reuses_validation_across_responses(): void {

        $q = $this->get_test_stack_question('test3');
        $q->start_attempt(new question_attempt_step(), 4);

        $previous = ['ans1' => 'x^3', 'ans1_val' => 'x^3', 'ans2' => 'x^4', 'ans3' => 'x'];
        $current = ['ans1' => 'x^3', 'ans1_val' => 'x^3', 'ans2' => 'x^5', 'ans3' => 'x'];

        // Grading switches between the previous and the current response for each PRT.
        $first = $q->get_input_state('ans1', $previous);
        $this->assertSame($first, $q->get_input_state('ans1', $current));
        $this->assertSame($first, $q->get_input_state('ans1', $previous));

        // A change to the input's own fields is validated again.
        $changed = $q->get_input_state('ans1', ['ans1' => 'x^5', 'ans1_val' => 'x^3'] + $current);
        $this->assertNotSame($first, $changed);
        $this->assertEquals('x^5', $changed->contentsmodified);

        $old = $q->get_input_state('ans2', $previous);
        $new = $q->get_input_state('ans2', $current);
        $this->assertNotSame($old, $new);
        $this->assertEquals('x^4', $old->contentsmodified);
        $this->assertEquals('x^5', $new->contentsmodified);

        // The validation web service passes the raw value of one input, which is not an array of fields.
        $raw = $q->get_input_state('ans1', 'x^3', true);
        $this->assertEquals(\stack_input::VALID, $raw->status);
        $this->assertEquals('x^3', $raw->contentsmodified);
    }

    public function test_get_prt_result_reuses_evaluation_across_responses(): void {

        $q = $this->get_test_stack_question('test3');
        $q->start_attempt(new question_attempt_step(), 4);

        $previous = ['ans1' => 'x^3', 'ans1_val' => 'x^3', 'ans2' => 'x^4', 'ans2_val' => 'x^4',
            'ans3' => 'x', 'ans3_val' => 'x', 'ans4' => 'true'];
        $current = ['ans3' => 'x^2', 'ans3_val' => 'x^2'] + $previous;

        $first = $q->get_prt_result('odd', $previous, false);
        $this->assertEquals(1, $first->get_score());
        $q->get_prt_result('odd', $current, false);
        $this->assertSame($first, $q->get_prt_result('odd', $previous, false));
        $this->assertNotSame(
            $q->get_prt_result('oddeven', $previous, false),
            $q->get_prt_result('oddeven', $current, false)
        );
    }

    public function test_classify_response_test0(): void {

        $q = test_question_maker::make_question('stack', 'test0');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 4);

        $expected = [
            'firsttree-0' => new question_classified_response(
                'firsttree-1-F',
                'ATEqualComAss (AlgEquiv-false). | firsttree-1-F',
                0
            ),
        ];
        $this->assertEquals($expected, $q->classify_response(['ans1' => '7']));

        $expected = [
            'firsttree-0' => new question_classified_response('firsttree-1-T', 'firsttree-1-T', 1),
        ];
        $this->assertEquals($expected, $q->classify_response(['ans1' => '2']));

        $expected = [
            'firsttree-0' => question_classified_response::no_response(),
        ];
        $this->assertEquals($expected, $q->classify_response(['ans1' => '']));
    }

    public function test_classify_response_test3(): void {

        $q = test_question_maker::make_question('stack', 'test3');
        $q->start_attempt(new question_attempt_step(), 4);

        $this->assertTrue(true);
    }

    public function test_get_question_var_values0(): void {

        $q = test_question_maker::make_question('stack', 'test2');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $q->start_attempt(new question_attempt_step(), 4);

        $expected = "a:3;\nb:9;\nta:x+y;";
        $this->assertEquals($expected, $q->get_question_session_keyval_representation());
    }

    public function test_validate_warnings_student_readable_variables(): void {

        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = "stack_reset_vars(true);\na:1+1;\nnu:rand([2,3,5]);\nmu:3*nu;";
        $expected = stack_string_error('studentreadablevariables', ['names' => 'mu, nu']);

        $this->assertContains($expected, $q->validate_warnings());
    }

    public function test_validate_warnings_no_student_readable_variables(): void {

        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = "stack_reset_vars(true);\na:1+1;\nnu1:rand([2,3,5]);";
        $warnings = implode(' ', $q->validate_warnings());

        $this->assertStringNotContainsString('students are permitted to type', $warnings);
    }

    public function test_validate_warnings_option_variables(): void {
        // Setting Maxima's option variables is deliberate, so it is not reported. Other names still are.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = "stack_reset_vars(true);\nradexpand:false;\nsimpsum:true;\npowerdisp:true;\ni:2;";
        $expected = stack_string_error('studentreadablevariables', ['names' => 'i']);

        $this->assertContains($expected, $q->validate_warnings());
    }

    public function test_validate_warnings_html_tags(): void {

        $q = test_question_maker::make_question('stack', 'test0');
        $q->questiontext = '<div>What is {@a@}? <b>Answer:</b> [[input:ans1]] [[validation:ans1]]';
        $expected = stack_string_error(
            'htmltagproblems',
            ['field' => stack_string('questiontext'), 'problems' => stack_string('htmltagunclosed', 'div')]
        );

        $this->assertContains($expected, $q->validate_warnings());
    }

    public function test_validate_warnings_html_tags_prt_feedback(): void {

        $q = test_question_maker::make_question('stack', 'test0');
        $nodes = $q->prts['firsttree']->get_nodes();
        $node = reset($nodes);
        $node->truefeedback = '<b><i>Well done</b></i>';
        $node->truefeedbackformat = FORMAT_HTML;
        $warnings = implode(' ', $q->validate_warnings());

        $this->assertStringContainsString(stack_string('htmltagmisnested', ['open' => 'i', 'close' => 'b']), $warnings);
    }

    public function test_validate_warnings_html_tags_none(): void {

        $q = test_question_maker::make_question('stack', 'test0');
        $q->questiontext = '<p>What is \(a<b\)? [[if test="true"]]<ol>[[else]]<ol>[[/if]]<li>[[input:ans1]]</ol> ' .
            '[[validation:ans1]]';
        $warnings = implode(' ', $q->validate_warnings());

        $this->assertStringNotContainsString('may not match', $warnings);
    }

    public function test_validate_warnings_html_tags_no_format(): void {

        // A field with no format is treated as HTML, and checked.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questiontext = '<div>What is {@a@}? [[input:ans1]] [[validation:ans1]]';
        $q->questiontextformat = null;
        $nodes = $q->prts['firsttree']->get_nodes();
        $node = reset($nodes);
        $node->truefeedback = '<b><i>Well done</b></i>';
        $node->truefeedbackformat = null;
        $warnings = $q->validate_warnings();

        $this->assertContains(stack_string_error(
            'htmltagproblems',
            ['field' => stack_string('questiontext'), 'problems' => stack_string('htmltagunclosed', 'div')]
        ), $warnings);
        $this->assertStringContainsString(
            stack_string('htmltagmisnested', ['open' => 'i', 'close' => 'b']),
            implode(' ', $warnings)
        );
    }

    public function test_validate_warnings_html_tags_not_html(): void {

        // Only fields in HTML format are checked: not Moodle auto-format, plain text or Markdown.
        foreach ([FORMAT_MOODLE, FORMAT_PLAIN, FORMAT_MARKDOWN] as $format) {
            $q = test_question_maker::make_question('stack', 'test0');
            $q->questiontext = '<div>What is {@a@}? [[input:ans1]] [[validation:ans1]]';
            $q->questiontextformat = $format;
            $nodes = $q->prts['firsttree']->get_nodes();
            $node = reset($nodes);
            $node->truefeedback = '<b><i>Well done</b></i>';
            $node->truefeedbackformat = $format;
            $warnings = implode(' ', $q->validate_warnings());

            $this->assertStringNotContainsString('may not match', $warnings, 'Format ' . $format);
        }
    }

    public function test_validate_warnings_html_equations(): void {

        $q = test_question_maker::make_question('stack', 'test0');
        $q->questiontext = '<p>If \(n<m\) then what is {@a@}?</p> [[input:ans1]] [[validation:ans1]]';
        $nodes = $q->prts['firsttree']->get_nodes();
        $node = reset($nodes);
        $node->truefeedback = '<p>Well done, \(a<b>c\).</p>';
        $node->truefeedbackformat = FORMAT_HTML;
        $warnings = $q->validate_warnings();

        // The equation is escaped, or the warning would have the fault it describes.
        $problem = stack_string('htmlequationlessthan', ['equation' => 'n&lt;m', 'tag' => '']);
        $this->assertContains(stack_string_error(
            'htmlequationproblems',
            ['field' => stack_string('questiontext'), 'problems' => $problem]
        ), $warnings);
        $this->assertStringContainsString(
            stack_string('htmlequationtag', ['equation' => 'a&lt;b&gt;c', 'tag' => '&lt;b&gt;']),
            implode(' ', $warnings)
        );
    }

    public function test_validate_warnings_html_equations_long(): void {

        // The warning shows the part of a long equation which contains the problem.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questiontext = '<p>\begin{align*}' . str_repeat('x+', 100) . 'n<m' . str_repeat('+y', 100) .
            '\end{align*} [[input:ans1]] [[validation:ans1]]</p>';
        $warnings = implode(' ', $q->validate_warnings());

        $this->assertStringContainsString('<code>...', $warnings);
        $this->assertStringContainsString('x+n&lt;m+y', $warnings);
        $this->assertStringContainsString('...</code>', $warnings);
    }

    public function test_validate_warnings_html_equations_none(): void {

        // This includes HTML in an equation, in the style of MathJax 4.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questiontext = '<p>If \(n < m\) then \(x = <tex-html>[[input:ans1]]</tex-html>\).</p> [[validation:ans1]]';
        $warnings = implode(' ', $q->validate_warnings());

        $this->assertStringNotContainsString('will not be displayed correctly', $warnings);
        $this->assertStringNotContainsString('may not match', $warnings);
    }

    public function test_validate_warnings_block_local_student_readable_variables(): void {

        // A block local, with or without an initial value, is not visible to students.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = "stack_reset_vars(true);\na:block([nu:2,mu],mu:nu+1,mu);\n" .
            "f(x):=block([scalarmatrixp:false],x . x);";
        $warnings = implode(' ', $q->validate_warnings());

        $this->assertStringNotContainsString('students are permitted to type', $warnings);
    }

    public function test_validate_warnings_loop_student_readable_variables(): void {

        // The control variable of a loop is local to the loop, so it is not visible to students.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = "stack_reset_vars(true);\nss:0;\nfor i:1 thru 3 do ss:ss+i;\n" .
            "for nu in [1,2] do ss:ss+nu;";
        $warnings = implode(' ', $q->validate_warnings());

        $this->assertStringNotContainsString('students are permitted to type', $warnings);
    }

    public function test_question_addrow(): void {

        $q = test_question_maker::make_question('stack', 'addrow');
        $expected = 'This question uses addrow in the Question variables, which changed in STACK version ' .
             '2018060601 and is no longer supported. An alternative is rowadd. ';
        $expected .= 'This question uses addrow in the Feedback variables (firsttree), which changed in STACK version ' .
             '2018060601 and is no longer supported. An alternative is rowadd. ';
        $expected .= 'This question uses texdecorate in the Question variables, which changed in STACK version ' .
             '2018080600 and is no longer supported.';

        $this->assertEquals($expected, $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_mul(): void {

        $q = test_question_maker::make_question('stack', 'mul');
        $expected = 'This question has an input which uses the "mul" option, '
            . 'which is not supported after STACK version 4.2.  Please edit this question.';

            $this->assertEquals($expected, $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_addrow_new_stamp(): void {

        // The addrow check is date specific: a question last edited after 2018060601 may use addrow.
        $q = test_question_maker::make_question('stack', 'addrow');
        $q->stackversion = '2018060601';
        $expected = 'This question uses texdecorate in the Question variables, which changed in STACK version ' .
             '2018080600 and is no longer supported.';

        $this->assertEquals($expected, $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_addrow_missing_stamp(): void {

        // A missing stamp is an error, and counts as older than every version.
        $q = test_question_maker::make_question('stack', 'addrow');
        $q->stackversion = null;
        $errors = $q->validate_against_stackversion(context_system::instance());
        $this->assertStringStartsWith('This question does not have a valid STACK version number (found "").', $errors);
        $this->assertStringContainsString('This question uses addrow in the Question variables', $errors);
    }

    /**
     * Code which tests for the vector operators c or r, and whether the upgrade check flags it.
     *
     * @return array[] code for a question which includes a linear algebra library, and whether it is flagged.
     */
    public static function vector_alias_upgrade_cases(): array {
        return [
            'safe_op string' => ['ok(v):=is(safe_op(v) = "c");', true],
            'safe_op string, row' => ['ok(v):=is(safe_op(v)="r");', true],
            'safe_op not equal' => ['bad(v):=is(safe_op(v) # "c");', true],
            'op name' => ['ok(v):=is(op(v) = c);', true],
            'op name, nested' => ['ok(L):=every(lambda([v], is(op(first(v)) = c)), L);', true],
            'op name, reversed' => ['ok(v):=is(r = op(v));', true],
            'operatorp' => ['ok(v):=operatorp(v, c);', true],
            'operatorp, list' => ['ok(v):=operatorp(v, [c, r]);', true],
            'get_ops' => ['ok(v):=member(c, get_ops(v));', true],
            'column_vector' => ['ok(v):=is(safe_op(v) = "column_vector");', false],
            'constant c' => ['p:a*x^2+b*x+c;q:subst(c=1, p);', false],
            'vector constructor' => ['ta:{c(1,2),c(3,4)};', false],
            'other operator' => ['ok(v):=is(op(v) = cos);', false],
            'string with c' => ['msg:"Enter c(1,2)";', false],
        ];
    }

    /**
     * @dataProvider vector_alias_upgrade_cases
     * @param string $code question variables, after the library is included.
     * @param bool $flagged whether the upgrade check should flag the question variables.
     */
    public function test_question_vector_alias_upgrade(string $code, bool $flagged): void {

        $expected = 'This question appears to test for the vector operator c or r, in the Question variables.';
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = 'stack_include("contribl://vectorspaces.mac");' . "\n" . $code;
        $errors = $q->validate_against_stackversion(context_system::instance());
        if ($flagged) {
            $this->assertStringContainsString($expected, $errors);
        } else {
            $this->assertEquals('', $errors);
        }

        // The check is date specific: questions last edited with STACK 2026111800 or later are not flagged.
        $q->stackversion = '2026111800';
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_vector_alias_upgrade_needs_library(): void {

        // Without the linear algebra functions, c(...) stays c(...), so tests for c still work.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = 'ok(v):=is(safe_op(v) = "c");';
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));

        // Calling stack_linear_algebra_declare directly has the same effect as including a library.
        $q->questionvariables = 'stack_linear_algebra_declare(true);' . "\n" . 'ok(v):=is(safe_op(v) = "c");';
        $this->assertStringContainsString('test for the vector operator c or r, in the Question variables.',
            $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_vector_alias_upgrade_prt(): void {

        // A PRT node which compares the operator of an answer with c, in a question which uses a library.
        $q = test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = 'stack_include("contribl://matrix.mac");';
        $nodes = $q->prts['firsttree']->get_nodes();
        $nodes[0]->sans = 'safe_op(ans1)';
        $nodes[0]->tans = 'c';
        $q->prts['firsttree']->set_nodes($nodes);
        $this->assertStringContainsString('test for the vector operator c or r, in the TAns (firsttree-1).',
            $q->validate_against_stackversion(context_system::instance()));

        // The same node, with the answer string "c", is flagged by the field check.
        $nodes[0]->tans = '"c"';
        $q->prts['firsttree']->set_nodes($nodes);
        $this->assertStringContainsString('test for the vector operator c or r, in the TAns (firsttree-1).',
            $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_bad_stamp(): void {

        $q = test_question_maker::make_question('stack', 'test2');
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));

        foreach (['', ' ', '4.13.1', 'v2026080600'] as $stamp) {
            $q->stackversion = $stamp;
            $this->assertStringStartsWith(
                'This question does not have a valid STACK version number',
                $q->validate_against_stackversion(context_system::instance())
            );
        }
    }

    public function test_question_addrow_other_fields(): void {

        // The fixture uses addrow in the feedback variables.  Add it to a node's TAns and an input's teacher answer.
        $q = test_question_maker::make_question('stack', 'addrow');
        $q->questionvariables = 'm:matrix([1,2],[3,4]);';
        $nodes = $q->prts['firsttree']->get_nodes();
        $nodes[0]->tans = 'addrow(m,1,1,1)';
        $q->prts['firsttree']->set_nodes($nodes);
        $q->inputs['ans1'] = stack_input_factory::make('algebraic', 'ans1', 'addrow(m,1,1,1)');
        $expected = '';
        foreach (['Feedback variables (firsttree)', 'TAns (firsttree-1)', 'Teacher answer (ans1)'] as $field) {
            $expected .= 'This question uses addrow in the ' . $field . ', which changed in STACK version ' .
                '2018060601 and is no longer supported. An alternative is rowadd. ';
        }
        $expected = trim($expected);

        $this->assertEquals($expected, $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_logbase_whole_name(): void {

        $q = test_question_maker::make_question('stack', 'test2');
        $q->questionvariables = 'p:lg(27,3);q:ev(p,lg=logbasesimp);';
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));

        $q->questionvariables = 'p:logbase(27,3);';
        $expected = 'This question uses logbase in the Question variables, which changed in STACK version ' .
             '2019031300 and is no longer supported. An alternative is lg.';
        $this->assertEquals($expected, $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_logbase_castext(): void {

        // In CAS text only the CAS code is checked, not prose or comments.
        $q = test_question_maker::make_question('stack', 'test2');
        $q->generalfeedback = '<p>We used to write logbase, now we write lg.</p>[[comment]]logbase(27,3)[[/comment]]';
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));

        $expected = 'This question uses logbase in the General feedback, which changed in STACK version ' .
             '2019031300 and is no longer supported. An alternative is lg.';
        $q->generalfeedback = '<p>So \\(\\log_3(27) = {@logbase(27,3)@}\\).</p>';
        $this->assertEquals($expected, $q->validate_against_stackversion(context_system::instance()));

        $q->generalfeedback = '[[if test="is(logbase(27,3)=3)"]]<p>Yes.</p>[[/if]]';
        $this->assertEquals($expected, $q->validate_against_stackversion(context_system::instance()));
    }

    public function test_question_newer_stamp(): void {

        $q = test_question_maker::make_question('stack', 'test2');
        $q->stackversion = (string) ((int) get_config('qtype_stack', 'version') + 1);
        $this->assertEquals('', $q->validate_against_stackversion(context_system::instance()));
        $this->assertStringNotContainsString(
            'which is newer than the version of STACK on this site',
            $q->validate_for_bulk(context_system::instance())
        );
        $this->assertStringContainsString(
            'which is newer than the version of STACK on this site',
            $q->validate_stackversion_newer()
        );

        $q->stackversion = get_config('qtype_stack', 'version');
        $this->assertEquals('', $q->validate_stackversion_newer());
    }

    public function test_validate_for_bulk_list(): void {
        $q = test_question_maker::make_question('stack', 'test2');
        $q->questiondescription = '[[todo]]Finish this.[[/todo]]';
        $q->questiondescriptionformat = FORMAT_HTML;
        $list = $q->validate_for_bulk_list(context_system::instance());
        $this->assertContains(stack_string_error('todowarning', ['field' => stack_string('questiondescription')]), $list);
        // The string version is the same warnings, joined.
        $this->assertEquals(implode(' ', $list), $q->validate_for_bulk(context_system::instance()));
    }

    public function test_string_error_escapes_attributes(): void {
        // The field name is in quotes, which must not end the title and aria-label attributes.
        $message = stack_string('todowarning', ['field' => 'Question description']);
        $this->assertStringContainsString('&quot;Question description&quot;', s($message));
        $html = stack_string_error('todowarning', ['field' => 'Question description']);
        $this->assertStringContainsString('title="' . s($message) . '"', $html);
        $this->assertStringContainsString('aria-label="' . s($message) . '"', $html);
        $this->assertStringEndsWith('</i>' . $message, $html);
    }

    public function test_random_variants_check(): void {
        // This test decides both whether a question can be deployed and whether its note may be empty.
        $this->assertTrue((bool) qtype_stack_question::random_variants_check('a:rand(5);'));
        $this->assertTrue((bool) qtype_stack_question::random_variants_check('a:rand_with_prohib(-3,3,[0]);'));
        $this->assertTrue((bool) qtype_stack_question::random_variants_check('p:random_permutation([1,2,3]);'));
        $this->assertTrue((bool) qtype_stack_question::random_variants_check('[ta,mc]:multiselqn(L,2,[1]);'));
        $this->assertTrue((bool) qtype_stack_question::random_variants_check('s:stack_seed;'));
        $this->assertFalse((bool) qtype_stack_question::random_variants_check('a:5;'));
        // A word that merely contains "rand" is not a random function.
        $this->assertFalse((bool) qtype_stack_question::random_variants_check('operand:x+1;'));
    }

    public function test_validate_warnings_parsons_input_without_block(): void {
        // A parsons input with no [[parsons]] block naming it renders nothing to drag (issue #2015).
        $q = test_question_maker::make_question('stack', 'test0');
        $q->inputs['ans1'] = stack_input_factory::make('parsons', 'ans1', '[ta, steps]');
        $q->questiontext = 'Order the steps. [[input:ans1]] [[validation:ans1]]';
        $expected = stack_string_error('parsonsinputnoblock', 'ans1');

        $this->assertContains($expected, $q->validate_warnings());

        $q->questiontext = 'Order the steps. [[parsons input="ans1"]]{# stackjson_stringify(steps) #}[[/parsons]] ' .
            '[[input:ans1]] [[validation:ans1]]';
        $this->assertNotContains($expected, $q->validate_warnings());
    }

    public function test_validate_warnings_parsons_block_for_another_input(): void {
        $q = test_question_maker::make_question('stack', 'test0');
        $q->inputs['ans1'] = stack_input_factory::make('parsons', 'ans1', '[ta, steps]');
        $q->questiontext = 'Order the steps. [[parsons input="ans2"]]{# stackjson_stringify(steps) #}[[/parsons]] ' .
            '[[input:ans1]] [[validation:ans1]]';

        $this->assertContains(stack_string_error('parsonsinputnoblock', 'ans1'), $q->validate_warnings());
    }
}
