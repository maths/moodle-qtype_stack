<?php
// This file is part of STACK, distributed under the GNU GPL v3 or later.
namespace qtype_stack;
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/fixtures/test_base.php');
global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once(__DIR__ . '/../stack/input/factory.class.php');
require_once(__DIR__ . '/../stack/cas/secure_loader.class.php');
require_once(__DIR__ . '/../stack/cas/castext2/castext2_evaluatable.class.php');

/**
 * Author label compilation and per-render binding.
 * @package qtype_stack
 * @copyright 2026 Oleksandr Kulkov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \stack_input
 * @covers \stack_cas_castext2_inputlabel
 */
final class input_label_test extends \qtype_stack_testcase {
    /** Test context and target validation. */
    public function test_context_and_target_validation(): void {
        $source = '[[inputlabel input="ans1" hidden="true"]]Matrix A[[/inputlabel]]';
        foreach ([[], ['input-label-types' => ['ans2' => 'algebraic']],
                ['input-label-types' => ['ans1' => 'radio']]] as $options) {
            $ct = \castext2_evaluatable::make_from_source($source, '/feedback');
            $this->assertFalse($ct->get_valid(null, $options));
        }
        $ct = \castext2_evaluatable::make_from_source($source, '/qt');
        $this->assertTrue($ct->get_valid(null, ['input-label-types' => ['ans1' => 'matrix']]),
            implode(';', $ct->get_errors(false)));
        $this->assertStringContainsString('inputlabelid:ans1', $ct->get_evaluationform());
    }

    /** Test casttext conditionals and duplicate instances. */
    public function test_casttext_conditionals_and_duplicate_instances(): void {
        $source = '[[inputlabel input="ans1"]]Value[[/inputlabel]]';
        foreach (['[[if test="false"]]' . $source . '[[/if]]' => 0,
                '[[foreach x="[1,2]"]]' . $source . '[[/foreach]]' => 2] as $code => $count) {
            $ct = \castext2_evaluatable::make_from_source($code, '/qt');
            $this->assertTrue($ct->get_valid(null, ['input-label-types' => ['ans1' => 'algebraic']]),
                implode(';', $ct->get_errors(false)));
            $session = new \stack_cas_session2([$ct], new \stack_options());
            $session->instantiate();
            $this->assertSame('', $session->get_errors());
            $this->assertSame($count, substr_count($ct->get_rendered(), '[[inputlabelid:ans1]]'));
        }
    }

    /** Test binding and stale context. */
    public function test_binding_and_stale_context(): void {
        $input = \stack_input_factory::make('algebraic', 'ans1', 'x');
        $state = new \stack_input_state(\stack_input::VALID, [], '', '', '', '', '');
        $source = '<span id="[[inputlabelid:ans1]]">Value</span>[[input:ans1]]';
        foreach (['q1_ans1', 'q2_ans1'] as $field) {
            $text = $source;
            $input->bind_input_label($text, 'ans1', $field);
            $this->assertStringContainsString('id="' . $field . '_label"', $text);
            $this->assertStringContainsString('aria-labelledby="' . $field . '_label"',
                $input->render($state, $field, false, null));
        }
        $text = '[[input:ans1]]';
        $input->bind_input_label($text, 'ans1', 'q1_ans1');
        $this->assertStringNotContainsString('aria-labelledby', $input->render($state, 'q1_ans1', false, null));
        $text = $source;
        $input->bind_input_label($text, 'ans1', null);
        $this->assertSame('<span>Value</span>[[input:ans1]]', $text);
    }

    /** Test matrix coordinates and readonly. */
    public function test_matrix_coordinates_and_readonly(): void {
        $input = \stack_input_factory::make('matrix', 'ans1', 'M', new \stack_options());
        $input->adapt_to_model_answer('matrix([1,2],[3,4])');
        $text = '<span id="[[inputlabelid:ans1]]">Matrix A</span>[[input:ans1]]';
        $input->bind_input_label($text, 'ans1', 'q1_ans1');
        $state = new \stack_input_state(\stack_input::BLANK, [], '', '', '', '', '');
        $html = $input->render($state, 'q1_ans1', true, null);
        $this->assertStringContainsString('aria-labelledby="q1_ans1_label q1_ans1_sub_1_1"', $html);
        $this->assertStringContainsString('aria-label="row 2, column 2"', $html);
        $this->assertStringContainsString('readonly="readonly"', $html);
    }

    /** Test library preview label. */
    public function test_library_preview_label(): void {
        require_once(__DIR__ . '/../stack/questionlibrary.class.php');
        \question_bank::load_question_definition_classes('stack');
        $question = \test_question_maker::make_question('stack', 'test0');
        $question->questiontext = '[[inputlabel input="ans1"]]Value[[/inputlabel]][[input:ans1]][[validation:ans1]]';
        $render = \stack_question_library::render_question($question);
        $this->assertStringNotContainsString('[[inputlabelid:', $render);
        $this->assertStringContainsString('id="stack_temp_ans1_label"', $render);
        $this->assertStringContainsString('aria-labelledby="stack_temp_ans1_label"', $render);
    }

    /** Test moodle attempt labels and readonly. */
    public function test_moodle_attempt_labels_and_readonly(): void {
        global $PAGE;
        $PAGE->set_context(\context_system::instance());
        $usage = \question_engine::make_questions_usage_by_activity('core_question', \context_system::instance());
        $usage->set_preferred_behaviour('deferredfeedback');
        foreach ([1, 2] as $unused) {
            $question = \test_question_maker::make_question('stack', 'test0');
            $question->questiontext = '[[inputlabel input="ans1" hidden="true"]]Value \\(x\\)[[/inputlabel]]'
                . '[[input:ans1]][[validation:ans1]]';
            $usage->add_question($question);
        }
        $usage->start_all_questions();
        $options = new \question_display_options();
        foreach ([false, true] as $readonly) {
            $options->readonly = $readonly;
            foreach ($usage->get_slots() as $slot) {
                $field = $usage->get_question_attempt($slot)->get_qt_field_name('ans1');
                $html = $usage->render_question($slot, $options);
                $this->assertStringContainsString('id="' . $field . '_label"', $html);
                $this->assertStringContainsString('aria-labelledby="' . $field . '_label"', $html);
                $this->assertStringNotContainsString('[[inputlabelid:', $html);
            }
        }
    }

    /** Test localised label after moodle filter. */
    public function test_localised_label_after_moodle_filter(): void {
        global $PAGE;
        $PAGE->set_context(\context_system::instance());
        \filter_set_global_state('multilang', TEXTFILTER_ON);
        $usage = \question_engine::make_questions_usage_by_activity('core_question', \context_system::instance());
        $usage->set_preferred_behaviour('deferredfeedback');
        $question = \test_question_maker::make_question('stack', 'test0');
        $question->questiontext = '<span lang="en" class="multilang">'
            . '[[inputlabel input="ans1"]]Value[[/inputlabel]]</span>'
            . '<span lang="fi" class="multilang">[[inputlabel input="ans1"]]Arvo[[/inputlabel]]</span>'
            . '[[input:ans1]][[validation:ans1]]';
        $usage->add_question($question);
        $usage->start_all_questions();
        $html = $usage->render_question(1, new \question_display_options());
        $this->assertSame(1, substr_count($html, 'aria-labelledby='));
        $this->assertStringContainsString('Value', $html);
        $this->assertStringNotContainsString('Arvo', $html);
    }

    /** Test form validation restricts context. */
    public function test_form_validation_restricts_context(): void {
        $data = (array) \test_question_maker::get_question_form_data('stack', 'test3');
        $data['questiontext']['text'] = '[[inputlabel input="ans1"]]Derivative[[/inputlabel]]'
            . $data['questiontext']['text'];
        $type = \question_bank::get_qtype('stack');
        $errors = $type->validate_fromform($data, []);
        $this->assertArrayNotHasKey('questiontext', $errors, json_encode($errors));
        $data['generalfeedback']['text'] = '[[inputlabel input="ans1"]]Derivative[[/inputlabel]]';
        $errors = $type->validate_fromform($data, []);
        $this->assertArrayHasKey('generalfeedback', $errors);
        $data['generalfeedback']['text'] = '';
        $data['oddtruefeedback'][0]['text'] = '[[inputlabel input="ans1"]]Derivative[[/inputlabel]]';
        $errors = $type->validate_fromform($data, []);
        $this->assertArrayHasKey('oddtruefeedback[0]', $errors);
    }

    /** Test rename label target. */
    public function test_rename_label_target(): void {
        global $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('stack', 'test3', ['category' => $category->id]);
        $source = '[[inputlabel input="ans1"]]ans1 stays in the label[[/inputlabel]][[input:ans1]]';
        $DB->set_field('question', 'questiontext', $source, ['id' => $question->id]);
        \question_bank::get_qtype('stack')->rename_input($question->id, 'ans1', 'value');
        $text = $DB->get_field('question', 'questiontext', ['id' => $question->id]);
        $this->assertStringContainsString('input="value"', $text);
        $this->assertStringContainsString('ans1 stays in the label', $text);
        $this->assertStringContainsString('[[input:value]]', $text);
    }

    /** Test invalid label attributes and body. */
    public function test_invalid_label_attributes_and_body(): void {
        foreach ([
            '[[inputlabel]]Value[[/inputlabel]]',
            '[[inputlabel input="ans1"]][[input:ans1]][[/inputlabel]]',
            '[[inputlabel input="ans1" hidden="yes"]]Value[[/inputlabel]]',
            '[[inputlabel input="ans1" extra="yes"]]Value[[/inputlabel]]',
            '[[inputlabel input="ans1"]]<div>Value</div>[[/inputlabel]]',
            '[[inputlabel input="ans1"]][[inputlabel input="ans1"]]Value[[/inputlabel]][[/inputlabel]]',
        ] as $source) {
            $ct = \castext2_evaluatable::make_from_source($source, '/qt');
            $this->assertFalse($ct->get_valid(null, ['input-label-types' => ['ans1' => 'algebraic']]));
        }
    }

    /** Duplicate labels report the input problem after Moodle filtering. */
    public function test_moodle_duplicate_label_error(): void {
        global $PAGE;
        $PAGE->set_context(\context_system::instance());
        $usage = \question_engine::make_questions_usage_by_activity('core_question', \context_system::instance());
        $usage->set_preferred_behaviour('deferredfeedback');
        $question = \test_question_maker::make_question('stack', 'test0');
        $question->questiontext = '[[foreach x="[1,2]"]][[inputlabel input="ans1"]]Value[[/inputlabel]][[/foreach]]'
            . '[[input:ans1]][[validation:ans1]]';
        $usage->add_question($question);
        $usage->start_all_questions();
        $this->expectException(\stack_exception::class);
        $this->expectExceptionMessage('Each rendered input label must name exactly one rendered input.');
        $usage->render_question(1, new \question_display_options());
    }

    /** Test duplicate labels are rejected. */
    public function test_duplicate_labels_are_rejected(): void {
        $input = \stack_input_factory::make('algebraic', 'ans1', 'x');
        $text = '[[inputlabelid:ans1]][[inputlabelid:ans1]][[input:ans1]]';
        $this->expectException(\stack_exception::class);
        $input->bind_input_label($text, 'ans1', 'q1_ans1');
    }
}
