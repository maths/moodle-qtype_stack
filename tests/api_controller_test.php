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

/**
 * Unit tests for the Stack question type API.
 *
 * @package    qtype_stack
 * @copyright 2023 University of Edinburgh.
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

namespace qtype_stack;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '../../stack/cas/castext2/blocks/iframe.block.php');
require_once(__DIR__ . '/fixtures/apifixtures.class.php');
require_once(__DIR__ . '/fixtures/test_base.php');
require_once(__DIR__ . '../../api/controller/DiffController.php');
require_once(__DIR__ . '../../api/controller/DownloadController.php');
require_once(__DIR__ . '../../api/controller/GradingController.php');
require_once(__DIR__ . '../../api/controller/RenderController.php');
require_once(__DIR__ . '../../api/controller/ValidationController.php');
require_once(__DIR__ . '../../api/controller/TestController.php');

use api\controller\DiffController;
use api\controller\DownloadController;
use api\controller\GradingController;
use api\controller\RenderController;
use api\controller\ValidationController;
use api\controller\TestController;
use api\util\StackIframeHolder;
use api\util\StackQuestionLoader;
use api\util\StackSeedHelper;
use stack_api_test_data;
use Psr\Http\Message\ResponseInterface as ResponseInt;
use Psr\Http\Message\StreamInterface as StreamInt;
use Psr\Http\Message\ServerRequestInterface as RequestInt;
use qtype_stack_testcase;

/**
 * Add description here.
 * @group qtype_stack
 * @covers \qtype_stack
 */
final class api_controller_test extends qtype_stack_testcase {
    /** @var object used to store output */
    public object $output;
    /** @var object used to store output */
    public object $result;
    /** @var array the api call data */
    public array $requestdata;
    /** @var object request object mock */
    public object $request;
    /** @var object response object mock */
    public object $response;

    /**
     * Setup tests by mocking response and request.
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        set_config('stackapi', true, 'qtype_stack');
        StackIframeHolder::$iframes = [];
        $this->requestdata = [];
        $this->requestdata['seed'] = '';
        $this->requestdata['readOnly'] = false;
        $this->requestdata['renderInputs'] = 'stackapi_input_';

        // Need to mock request and response for the controllers but Moodle only
        // has the interfaces, not the classes themselves. We have to get an array
        // of method names to mock them all or the interface will complain that
        // it hasn't been implemented.
        $reflection = new \ReflectionClass(RequestInt::class);
        $methods = [];
        foreach ($reflection->getMethods() as $method) {
            $methods[] = $method->name;
        }
        $this->request = $this->getMockBuilder(RequestInt::class)
            ->onlyMethods($methods)
            ->getMock();
        // Need to use callback so data can be altered in each test.
        $this->request->method("getParsedBody")->willReturnCallback(
            function () {

                return $this->requestdata;
            }
        );

        $reflection = new \ReflectionClass(ResponseInt::class);
        $methods = [];
        foreach ($reflection->getMethods() as $method) {
            $methods[] = $method->name;
        }

        $this->response = $this->getMockBuilder(ResponseInt::class)
            ->onlyMethods($methods)
            ->getMock();

        $reflection = new \ReflectionClass(StreamInt::class);
        $methods = [];
        foreach ($reflection->getMethods() as $method) {
            $methods[] = $method->name;
        }

        $this->result = $this->getMockBuilder(StreamInt::class)
            ->onlyMethods($methods)
            ->getMock();

        $this->result->expects($this->any())->method('write')->willReturnCallback(
            function () {

                $this->output = json_decode(func_get_args()[0]);
                return 1;
            }
        );

        // The controllers call getBody() on the response object but then call write() on the result
        // so we have to mock both. We override the write method to write to a propery of the testsuite
        // so we have something easily accessible to perform some asserts on.
        $this->response->expects($this->any())->method('getBody')->willReturnCallback(
            function () {

                return $this->result;
            }
        );

        $this->response->expects($this->any())->method('withHeader')->willReturn($this->response);
    }

    public function tearDown(): void {
        StackQuestionLoader::$defaults = null;
        parent::tearDown();
        \stack_cas_castext2_iframe::register_counter('///IFRAME_COUNT///');
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function tearDownAfterClass(): void {
        parent::tearDownAfterClass();
        // Should not really be necessary.
        set_config('stackapi', false, 'qtype_stack');
    }

    public function test_render(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('matrices');
        $rc = new RenderController();
        $rc->__invoke($this->request, $this->response, []);
        $this->assertMatchesRegularExpression('/^<p>Calculate/', $this->output->questionrender);
        $this->assertEquals(86, $this->output->questionseed);
        $this->assertEquals('matrix([35,30],[28,24])', $this->output->questioninputs->ans1->samplesolution->_val);
        $this->assertMatchesRegularExpression(
            '/^<div class="matrixsquarebrackets"><span class="matrixbracketaccessibility"[^>]*><\/span>' .
                '<table class="matrixtable"/',
            $this->output->questioninputs->ans1->render
        );
        $this->assertMatchesRegularExpression('/^<p>To multiply matrices/', $this->output->questionsamplesolutiontext);
        $this->assertEquals(0, count((array)$this->output->questionassets));
        $this->assertContains(86, $this->output->questionvariants);
        $this->assertContains(219862533, $this->output->questionvariants);
        $this->assertContains(1167893775, $this->output->questionvariants);
        $this->assertEquals(3, count($this->output->questionvariants));
        $this->assertEquals(0, count($this->output->iframes));
        $this->assertEquals(false, $this->output->isinteractive);
        $this->assertEquals(
            "\\({\\left[\\begin{array}{cc} 5 & 5 \\\\ 4 & 4 \\end{array}\\right]}.{\\left[\\begin{array}{cc} " .
            "2 & 4 \\\\ 5 & 2 \\end{array}\\right]}={\\left[\\begin{array}{cc} 35 & 30 \\\\ 28 & 24 \\end{array}\\right]}\\)",
            $this->output->questionnote
        );
        $this->assertEquals(get_config('qtype_stack', 'stackmaximaversion'), $this->output->aboutapi->stackmaxima);
        $this->assertEquals(get_config('qtype_stack', 'apiversion'), $this->output->aboutapi->stackapi);
    }

    public function test_full_render(): void {

        $this->requestdata['fullRender'] = ['stackapi_val_', 'stackapi_fb_'];
        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('iframes');
        $rc = new RenderController();
        $rc->__invoke($this->request, $this->response, []);
        $this->assertEquals(1, count($this->output->iframes));
        $this->assertEquals(true, $this->output->isinteractive);
        $this->assertStringContainsString("<input type=\"text\" name=\"stackapi_input_da_ans1\" ", $this->output->questionrender);
        $this->assertStringContainsString(
            "<span name='stackapi_val_da_ans1' class='stackinputfeedback empty'></span>",
            $this->output->questionrender
        );
        $this->assertStringContainsString(
            "<iframe id=\"stack-iframe-1\" style=\"width: 100%; height: 100%; border: 0;\" " .
            "scrolling=\"yes\" title=\"\" referrerpolicy=\"no-referrer\" allow-scripts allow-downloads srcdoc=",
            $this->output->questionrender
        );
        $this->assertEquals(get_config('qtype_stack', 'stackmaximaversion'), $this->output->aboutapi->stackmaxima);
        $this->assertEquals(get_config('qtype_stack', 'apiversion'), $this->output->aboutapi->stackapi);
    }

    public function test_render_specified_seed(): void {

        $this->requestdata['seed'] = 219862533;
        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('matrices');
        $rc = new RenderController();
        $rc->__invoke($this->request, $this->response, []);
        $this->assertMatchesRegularExpression('/^<p>Calculate/', $this->output->questionrender);
        $this->assertEquals(219862533, $this->output->questionseed);
    }

    public function test_render_plots(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('plots');
        $rc = new RenderController();
        $rc->__invoke($this->request, $this->response, []);
        $this->assertEquals(9, count((array)$this->output->questionassets));
        $this->assertEquals(true, isset($this->output->questionassets->{'input-ans1-1-0.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'input-ans1-2-0.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'input-ans1-3-0.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'input-ans1-4-0.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'note-ans1-0.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'note-ans1-1.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'note-ans1-2.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'note-ans1-3.svg'}));
        $this->assertEquals(true, isset($this->output->questionassets->{'note-ans1-4.svg'}));
        $this->assertEquals(false, $this->output->isinteractive);
    }

    public function test_render_iframes(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('iframes');
        $rc = new RenderController();
        $rc->__invoke($this->request, $this->response, []);
        $this->assertEquals(1, count($this->output->iframes));
        $this->assertEquals(true, $this->output->isinteractive);
    }

    public function test_render_download(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('download');
        $rc = new RenderController();
        $rc->__invoke($this->request, $this->response, []);
        $this->assertMatchesRegularExpression('/javascript\:download\(\'data.csv\'\, 1\)/s', $this->output->questionrender);
        $this->assertEquals(true, $this->output->isinteractive);
    }

    public function test_validation(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('matrices');
        $this->requestdata['answers'] = (array) json_decode(stack_api_test_data::get_answer_string('matrices_correct'));
        $this->requestdata['inputName'] = 'ans1';
        $vc = new ValidationController();
        $vc->__invoke($this->request, $this->response, []);
        $this->assertMatchesRegularExpression(
            '/\\\[ \\\left\[\\begin\{array\}\{cc\} 1 & 2 \\\\ 3 & 4 \\end{array}\\right\] \\\]/s',
            $this->output->validation
        );
        $this->assertEquals(0, count($this->output->iframes));
    }

    public function test_grade(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('matrices');
        $this->requestdata['answers'] = (array) json_decode(stack_api_test_data::get_answer_string('matrices_correct'));
        $this->requestdata['inputName'] = 'ans1';
        $gc = new GradingController();
        $gc->__invoke($this->request, $this->response, []);
        $this->assertEquals(true, $this->output->isgradable);
        $this->assertEquals(1, $this->output->score);
        $this->assertEquals(1, $this->output->scores->prt1);
        $this->assertEquals(1, $this->output->scores->total);
        $this->assertEquals(1, $this->output->scoreweights->prt1);
        $this->assertEquals(5, $this->output->scoreweights->total);
        $this->assertEquals('<p>[[feedback:prt1]]</p>', $this->output->specificfeedback);
        $this->assertStringContainsString('correct', $this->output->prts->prt1);
        $this->assertEquals(1, $this->output->prtresults->prt1->score);
        $this->assertEquals(0, $this->output->prtresults->prt1->penalty);
        $this->assertEquals(['1-0-T'], $this->output->prtresults->prt1->answernotes);
        $this->assertEquals(['1-0-T'], $this->output->prtresults->prt1->prtanswernotes);
        $this->assertEquals(0, count((array)$this->output->gradingassets));
        $this->assertEquals(
            'Seed: 86; ans1: matrix([35,30],[28,24]) [score]; prt1: # = 1 | 1-0-T',
            $this->output->responsesummary
        );
        $this->assertEquals(0, count($this->output->iframes));
    }

    public function test_grade_multipleprts(): void {
        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('multipleprts');
        $this->requestdata['answers'] = (array) json_decode(stack_api_test_data::get_answer_string('multipleprts_correct'));
        $gc = new GradingController();
        $gc->__invoke($this->request, $this->response, []);
        $this->assertEquals(true, $this->output->isgradable);
        $this->assertEquals(1, $this->output->score);
        $this->assertEquals(1, $this->output->scores->even);
        $this->assertEquals(1, $this->output->scores->odd);
        $this->assertEquals(1, $this->output->scores->oddeven);
        $this->assertEquals(1, $this->output->scores->poly);
        $this->assertEquals(1, $this->output->scores->unique);
        $this->assertEquals(1, $this->output->scores->total);
        $this->assertEqualsWithDelta(0.2, $this->output->scoreweights->even, 0.0001);
        $this->assertEqualsWithDelta(0.2, $this->output->scoreweights->odd, 0.0001);
        $this->assertEqualsWithDelta(0.4, $this->output->scoreweights->oddeven, 0.0001);
        $this->assertEquals(null, $this->output->scoreweights->poly ?? null);
        $this->assertEqualsWithDelta(0.2, $this->output->scoreweights->unique, 0.0001);
        $this->assertEquals(5, $this->output->scoreweights->total);
        $this->assertEquals('', $this->output->specificfeedback);
        $this->assertEquals(
            '<p>Perhaps you could think of some non-polynomial examples as well?</p>',
            $this->output->prts->poly
        );
        $this->assertEquals(['ODD', 'EVEN'], $this->output->prtresults->oddeven->answernotes);
        $this->assertEquals(['ODD', 'EVEN'], $this->output->prtresults->oddeven->prtanswernotes);
        $this->assertEquals(['ATLogic_True.', 'unique-0-T'], $this->output->prtresults->unique->answernotes);
        $this->assertEquals(['unique-0-T'], $this->output->prtresults->unique->prtanswernotes);
        $this->assertEquals(0, count((array)$this->output->gradingassets));
        $this->assertEquals(
            'Seed: 1; ans1: x^3 [score]; ans2: x^2 [score]; ans3: 0 [score]; ans4: true [score]; ' .
            'even: # = 1 | even-0-T; odd: # = 1 | odd-0-T; oddeven: # = 1 | ODD | EVEN; ' .
            'poly: # = 1 [formative] | ATLogic_True. | poly-1-T; unique: # = 1 | ATLogic_True. | unique-0-T',
            $this->output->responsesummary
        );
        $this->assertEquals(0, count($this->output->iframes));
    }

    public function test_grade_some_answers_multipleprt(): void {
        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('multipleprts');
        // Including unsupplied and invalid answers.
        $this->requestdata['answers'] = (array) json_decode(stack_api_test_data::get_answer_string('multipleprts_some'));
        $gc = new GradingController();
        $gc->__invoke($this->request, $this->response, []);
        $this->assertEquals(true, $this->output->isgradable);
        $this->assertEqualsWithDelta(0.4, $this->output->score, 0.0001);
        $this->assertEquals(null, $this->output->scores->even);
        $this->assertEquals(1, $this->output->scores->odd);
        $this->assertEquals(null, $this->output->scores->oddeven);
        $this->assertEquals(null, $this->output->scores->poly);
        $this->assertEquals(1, $this->output->scores->unique);
        $this->assertEqualsWithDelta(0.4, $this->output->scores->total, 0.0001);
        $this->assertEquals('', $this->output->specificfeedback);
        $this->assertStringContainsString('Correct answer', $this->output->prts->odd);
        $this->assertStringContainsString('Correct answer', $this->output->prts->unique);
        $this->assertEquals(null, $this->output->prts->even ?? null);
        $this->assertEquals(null, $this->output->prts->poly ?? null);
        $this->assertEquals(null, $this->output->prts->oddeven ?? null);
        $this->assertEquals(0, count((array)$this->output->gradingassets));
        $this->assertEquals(
            'Seed: 1; ans1: x^3 [score]; ans2: * [invalid]; ans4: true [score]; even: !; ' .
            'odd: # = 1 | odd-0-T; oddeven: !; poly: !; unique: # = 1 | ATLogic_True. | unique-0-T',
            $this->output->responsesummary
        );
        $this->assertEquals(0, count($this->output->iframes));
    }

    public function test_default(): void {
        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('empty');
        $this->requestdata['answers'] = (array) json_decode(stack_api_test_data::get_answer_string('empty'));
        $this->requestdata['inputName'] = 'ans1';
        $rc = new RenderController();
        $rc->__invoke($this->request, $this->response, []);
        $this->assertEquals('<p>Default question</p><p>[[input:ans1]] [[validation:ans1]]</p>', $this->output->questionrender);
        $this->assertEquals(false, $this->output->isinteractive);
        $vc = new ValidationController();
        $vc->__invoke($this->request, $this->response, []);
        $this->assertStringContainsString('Your last answer was interpreted as follows:', $this->output->validation);
        $this->assertStringContainsString('\[ 1 \]', $this->output->validation);
        $gc = new GradingController();
        $gc->__invoke($this->request, $this->response, []);
        $this->assertEquals(true, $this->output->isgradable);
        $this->assertEquals(1, $this->output->score);
        $this->assertEquals(1, $this->output->scores->prt1);
        $this->assertEquals(1, $this->output->scores->total);
        $this->assertEquals(1, $this->output->scoreweights->prt1);
        $this->assertEquals(1, $this->output->scoreweights->total);
        $this->assertEquals('<p>[[feedback:prt1]]</p>', $this->output->specificfeedback);
        $this->assertStringContainsString('correct', $this->output->prts->prt1);
        $this->assertEquals(
            'Seed: 1; ans1: 1 [score]; prt1: # = 1 | prt1-1-T',
            $this->output->responsesummary
        );
    }

    public function test_grade_scores(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('multipleanswers');
        $this->requestdata['answers'] = (array) json_decode(stack_api_test_data::get_answer_string('multiple_mixed'));
        $this->requestdata['inputName'] = 'ans1';
        $gc = new GradingController();
        $gc->__invoke($this->request, $this->response, []);
        $this->assertEquals(true, $this->output->isgradable);
        $this->assertEqualsWithDelta(0.9, $this->output->score, 0.0001);
        $this->assertEquals(1, $this->output->scores->prt1);
        $this->assertEquals(1, $this->output->scores->prt2);
        $this->assertEquals(0, $this->output->scores->prt3);
        $this->assertEquals(1, $this->output->scores->prt4);
        $this->assertEqualsWithDelta(0.9, $this->output->scores->total, 0.0001);
        $this->assertEqualsWithDelta(0.7, $this->output->scoreweights->prt1, 0.0001);
        $this->assertEqualsWithDelta(0.1, $this->output->scoreweights->prt2, 0.0001);
        $this->assertEqualsWithDelta(0.1, $this->output->scoreweights->prt3, 0.0001);
        $this->assertEqualsWithDelta(0.1, $this->output->scoreweights->prt4, 0.0001);
        $this->assertEquals(10, $this->output->scoreweights->total);
        $this->assertEquals(
            'Seed: 1; ans1: c [score]; ans2: 1 [score]; ans3: 0 [score]; ans4: 0 [score]; prt1: # = 1 | prt1-1-T; ' .
                'prt2: # = 1 | prt2-1-T; prt3: # = 0 | prt3-1-F; prt4: # = 1 | prt4-1-T',
            $this->output->responsesummary
        );
    }

    public function test_download(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('download');
        $this->requestdata['filename'] = 'data.csv';
        $this->requestdata['fileid'] = 1;

        $dc = $this->getMockBuilder(DownloadController::class)
            ->setMockClassName('DownloadController')
            ->onlyMethods(['set_headers'])
            ->getMock();

        $dc->expects($this->any())->method('set_headers')->willReturn(true);
        $dc->__invoke($this->request, $this->response, []);
        $this->expectOutputRegex('/^A,B,C\n0.37,5.04,2.72/s');
    }

    public function test_test_controller(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('matrices');
        $this->requestdata['filepath'] = 'testpath/test.xml';
        $tc = new TestController();
        $tc->__invoke($this->request, $this->response, []);
        $results = $this->output;
        $this->assertEquals('test_3_matrix', $results->name);
        $this->assertEquals(false, $results->isupgradeerror);
        $this->assertEquals(true, $results->isgeneralfeedback);
        $this->assertEquals(true, $results->isdeployedseeds);
        $this->assertEquals(true, $results->israndomvariants);
        $this->assertEquals(true, $results->istests);
        // Three seeds.
        $this->assertEquals(3, count(get_object_vars($results->results)));
        $this->assertEquals(4, $results->results->{'86'}->passes);
        $this->assertEquals(0, $results->results->{'86'}->fails);
        $this->assertEquals('', $results->results->{'86'}->messages);
        $this->assertEquals(4, count(get_object_vars($results->results->{'86'}->outcomes)));
        $this->assertEquals(
            ['1-0-T'],
            $results->results->{'86'}->outcomes->{'1'}->outcomes->prt1->answernotes
        );
        $this->assertEquals(
            ['1-0-T'],
            $results->results->{'86'}->outcomes->{'1'}->outcomes->prt1->prtanswernotes
        );
    }

    public function test_test_controller_moodle_compatibility_is_opt_in(): void {
        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('empty');
        $tc = new TestController();

        // API defaults make this a testable API question.
        $tc->__invoke($this->request, $this->response, []);
        $this->assertSame('Default', $this->output->name);

        // Moodle also accepts the implicit input and PRT after applying defaults.
        $this->requestdata['strictMoodleCompatibility'] = true;
        $tc->__invoke($this->request, $this->response, []);
        $this->assertSame('Default', $this->output->name);
        // The missing version stamp remains an upgrade error in both paths.
        $this->assertTrue($this->output->isupgradeerror);
    }

    public function test_test_controller_fail(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('test');
        $this->requestdata['filepath'] = 'testpath/test.xml';
        $tc = new TestController();
        $tc->__invoke($this->request, $this->response, []);
        $results = $this->output;
        $this->assertEquals('Algebraic input', $results->name);
        $this->assertEquals(false, $results->isupgradeerror);
        $this->assertEquals(false, $results->isgeneralfeedback);
        $this->assertEquals(false, $results->isdeployedseeds);
        $this->assertEquals(false, $results->israndomvariants);
        $this->assertEquals(true, $results->istests);
        // No seeds.
        $this->assertEquals(1, count(get_object_vars($results->results)));
        $this->assertEquals(0, $results->results->noseed->passes);
        $this->assertEquals(2, $results->results->noseed->fails);
        $this->assertEquals('', $results->results->noseed->messages);
        $this->assertEquals('', $results->messages);
        $this->assertEquals(2, count(get_object_vars($results->results->noseed->outcomes)));
    }

    public function test_test_controller_upgrade(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('test2');
        $this->requestdata['filepath'] = 'testpath/test.xml';
        $tc = new TestController();
        $tc->__invoke($this->request, $this->response, []);
        $results = $this->output;
        $this->assertEquals('Algebraic input', $results->name);
        $this->assertEquals(true, $results->isupgradeerror);
        $this->assertEquals(false, $results->isgeneralfeedback);
        $this->assertEquals(false, $results->isdeployedseeds);
        $this->assertEquals(false, $results->israndomvariants);
        $this->assertEquals(false, $results->istests);
        $this->assertStringContainsString('missing or empty', $results->messages);
        $this->assertEquals([], $results->results);
    }

    public function test_test_controller_default_test_fail(): void {

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('test3');
        $this->requestdata['filepath'] = 'testpath/test.xml';
        $tc = new TestController();
        $tc->__invoke($this->request, $this->response, []);
        $results = $this->output;
        $this->assertEquals('Algebraic input', $results->name);
        $this->assertEquals(false, $results->isupgradeerror);
        $this->assertEquals(false, $results->isgeneralfeedback);
        $this->assertEquals(false, $results->isdeployedseeds);
        $this->assertEquals(false, $results->israndomvariants);
        $this->assertEquals(false, $results->istests);
        $this->assertEquals(stack_string('defaulttestfail'), $results->results->noseed->messages);
        $this->assertEquals(1, $results->results->noseed->fails);
        $this->assertEquals(0, $results->results->noseed->passes);
    }

    public function test_test_controller_instantiates_each_seed(): void {
        // Each seed must be tested against its own variant, whichever order the seeds are deployed in.
        // The first question variables fail an s_assert only for seed 2. In the second, the
        // test answer a*b is correct only for seed 1, so a grade cached from one seed would be wrong.
        $qtest = '<qtest><testcase>1</testcase><testinput><name>ans1</name><value>a*b</value></testinput>' .
            '<expected><name>prt1</name><expectedscore>1</expectedscore><expectedpenalty>0</expectedpenalty>' .
            '<expectedanswernote>prt1-1-T</expectedanswernote></expected></qtest>';
        $cases = [
            ['n:rand(2); s_assert(stack_seed, 1); ta:a*b', ''],
            ['n:rand(2); ta:stack_seed*a*b', $qtest],
        ];
        foreach ($cases as [$questionvariables, $tests]) {
            foreach (['1', '2'] as $first) {
                $second = ($first === '1') ? '2' : '1';
                $this->requestdata['questionDefinition'] = str_replace(
                    ['<text>ta:a*b</text>', '<tans>wrong</tans>', '</prt>'],
                    ['<text>' . $questionvariables . '</text>', '<tans>ta</tans>',
                        '</prt><deployedseed>' . $first . '</deployedseed><deployedseed>' . $second . '</deployedseed>' .
                        $tests],
                    stack_api_test_data::get_question_string('test3')
                );
                $this->requestdata['filepath'] = 'testpath/test.xml';
                $tc = new TestController();
                $tc->__invoke($this->request, $this->response, []);
                $results = $this->output;
                $this->assertEquals(true, $results->israndomvariants);
                $this->assertEquals(1, $results->results->{'1'}->passes);
                $this->assertEquals(0, $results->results->{'1'}->fails);
                $this->assertEquals(0, $results->results->{'2'}->passes);
                $this->assertEquals(1, $results->results->{'2'}->fails);
            }
        }
    }

    public function test_seed_helper_matches_moodle(): void {
        // A question without random variants gets seed 1 whatever is deployed, as start_attempt() gives it in Moodle.
        $xml = str_replace(
            '</prt>',
            '</prt><deployedseed>5</deployedseed>',
            stack_api_test_data::get_question_string('test3')
        );
        $question = StackQuestionLoader::loadxml($xml)['question'];
        StackSeedHelper::initialize_seed($question, 5);
        $this->assertEquals(1, $question->seed);

        // A randomised question gets the deployed seed asked for.
        $xml = str_replace(
            ['<text>ta:a*b</text>', '</prt>'],
            ['<text>n:rand(2); ta:a*b</text>', '</prt><deployedseed>5</deployedseed><deployedseed>7</deployedseed>'],
            stack_api_test_data::get_question_string('test3')
        );
        $question = StackQuestionLoader::loadxml($xml)['question'];
        StackSeedHelper::initialize_seed($question, 7);
        $this->assertEquals(7, $question->seed);
    }

    public function test_test_controller_default_test_pass(): void {

        $this->requestdata['questionDefinition'] =
            str_replace('<tans>wrong</tans>', '<tans>ta</tans>', stack_api_test_data::get_question_string('test3'));
        $this->requestdata['filepath'] = 'testpath/test.xml';
        $tc = new TestController();
        $tc->__invoke($this->request, $this->response, []);
        $results = $this->output;
        $this->assertEquals('Algebraic input', $results->name);
        $this->assertEquals(false, $results->isupgradeerror);
        $this->assertEquals(false, $results->isgeneralfeedback);
        $this->assertEquals(false, $results->isdeployedseeds);
        $this->assertEquals(false, $results->israndomvariants);
        $this->assertEquals(false, $results->istests);
        $this->assertEquals('', $results->results->noseed->messages);
        $this->assertEquals(0, $results->results->noseed->fails);
        $this->assertEquals(1, $results->results->noseed->passes);
    }

    public function test_test_controller_default_test_runs_for_input_only_question(): void {
        $xml = preg_replace(
            '#\s*<prt>.*?</prt>#s',
            '',
            stack_api_test_data::get_question_string('test3')
        );
        $xml = str_replace('[[feedback:prt1]]', '', $xml);
        $this->requestdata['questionDefinition'] = $xml;

        $tc = new TestController();
        $tc->__invoke($this->request, $this->response, []);

        $results = $this->output;
        $this->assertFalse($results->isupgradeerror);
        $this->assertFalse($results->istests);
        $this->assertSame(1, $results->results->noseed->passes);
        $this->assertSame(0, $results->results->noseed->fails);
        $this->assertCount(1, get_object_vars($results->results->noseed->outcomes));
    }

    public function test_test_controller_repairs_missing_prt_next_node_and_runs_tests(): void {
        $this->requestdata['questionDefinition'] = str_replace(
            '<truenextnode>-1</truenextnode>',
            '<truenextnode>99</truenextnode>',
            str_replace('<tans>wrong</tans>', '<tans>ta</tans>', stack_api_test_data::get_question_string('test3'))
        );
        $tc = new TestController();
        $tc->__invoke($this->request, $this->response, []);

        $results = $this->output;
        $this->assertFalse($results->isupgradeerror);
        $this->assertStringContainsString('True next node for PRT prt1 node 0 is invalid', $results->warnings);
        $this->assertSame(1, $results->results->noseed->passes);
        $this->assertSame(0, $results->results->noseed->fails);
    }

    public function test_diff(): void {
        if (!defined('Symfony\Component\Yaml\Yaml::DUMP_COMPACT_NESTED_MAPPING')) {
            $this->markTestSkipped('Symfony YAML extension is not available.');
            return;
        }
        StackQuestionLoader::$defaults = null;

        $this->requestdata['questionDefinition'] = stack_api_test_data::get_question_string('test2');
        $dc = new DiffController();
        $dc->__invoke($this->request, $this->response, []);
        $this->assertMatchesRegularExpression(
            '/name: \'Algebraic input\'\nquestiontext: \|-\n/s',
            $this->output->diff
        );

        $this->requestdata['questionDefinition'] = '<quiz><question type="stack"></question></quiz>';
        $dc->__invoke($this->request, $this->response, []);
        $useddefaults = $this->output->useddefaults;
        $this->assertEqualsCanonicalizing(['question', 'input', 'prt'], array_keys((array) $useddefaults));
        $this->assertIsObject($useddefaults->question);
        $this->assertIsObject($useddefaults->input);
        $this->assertIsObject($useddefaults->prt);
        $this->assertFalse(property_exists($useddefaults, 'qtest'));
        $this->assertTrue(property_exists($useddefaults->question, 'hidden'));
        $this->assertEquals('Default', $useddefaults->question->name);
        $this->assertEquals(
            '<p>Default question</p><p>[[input:ans1]] [[validation:ans1]]</p>',
            trim((string) $useddefaults->question->questiontext)
        );
        $this->assertEquals('html', $useddefaults->question->questiontextformat);
        $this->assertEquals('1', $useddefaults->question->defaultgrade);
        $this->assertEquals('ans1', $useddefaults->input->ans1->name);
        $this->assertEquals('15', $useddefaults->input->ans1->boxsize);
        $this->assertEquals('prt1', $useddefaults->prt->prt1->name);
        $this->assertEquals('AlgEquiv', $useddefaults->prt->prt1->node->{'0'}->answertest);

        $this->requestdata['questionDefinition'] = <<<'XML'
<quiz>
  <question type="stack">
    <name><text>Supplied name</text></name>
    <questiontext format="html"><text>[[input:ans1]]</text></questiontext>
    <specificfeedback format="html"><text>[[feedback:prt1]]</text></specificfeedback>
    <input><name>ans1</name><tans>teacher_answer</tans></input>
    <prt><name>prt1</name><node><name>0</name><sans>ans1</sans></node></prt>
    <qtest><testcase>2</testcase><testinput><name>ans1</name></testinput><expected><name>prt1</name></expected></qtest>
  </question>
</quiz>
XML;
        $dc->__invoke($this->request, $this->response, []);
        $useddefaults = $this->output->useddefaults;
        $this->assertFalse(property_exists($useddefaults->question, 'name'));
        $this->assertFalse(property_exists($useddefaults->question, 'questiontext'));
        $this->assertFalse(property_exists($useddefaults->question, 'specificfeedback'));
        $this->assertEquals('', $useddefaults->question->generalfeedback);
        $this->assertFalse(property_exists($useddefaults->input->ans1, 'name'));
        $this->assertFalse(property_exists($useddefaults->input->ans1, 'tans'));
        $this->assertEquals('algebraic', $useddefaults->input->ans1->type);
        $this->assertFalse(property_exists($useddefaults->prt->prt1, 'name'));
        $this->assertFalse(property_exists($useddefaults->prt->prt1->node->{'0'}, 'name'));
        $this->assertFalse(property_exists($useddefaults->prt->prt1->node->{'0'}, 'sans'));
        $this->assertEquals('ta1', $useddefaults->prt->prt1->node->{'0'}->tans);
        $this->assertFalse(property_exists($useddefaults->qtest->{'2'}, 'testcase'));
        $this->assertEquals('', $useddefaults->qtest->{'2'}->testinput->ans1->value);
        $this->assertEquals('', $useddefaults->qtest->{'2'}->expected->prt1->expectedanswernote);

        // Missing identifiers use their defaults and report those defaults in the
        // object identified by their effective name or test case.
        $this->requestdata['questionDefinition'] = <<<'XML'
<quiz>
  <question type="stack">
    <input><type>algebraic</type></input>
    <prt><node><answertest>AlgEquiv</answertest></node></prt>
    <qtest>
      <testinput><value>ta1</value></testinput>
      <expected><expectedscore>1</expectedscore></expected>
    </qtest>
  </question>
</quiz>
XML;
        $dc->__invoke($this->request, $this->response, []);
        $useddefaults = $this->output->useddefaults;
        $this->assertEquals('ans1', $useddefaults->input->ans1->name);
        $this->assertEquals('prt1', $useddefaults->prt->prt1->name);
        $this->assertEquals('0', $useddefaults->prt->prt1->node->{'0'}->name);
        $this->assertEquals('1', $useddefaults->qtest->{'1'}->testcase);
        $this->assertEquals('ans1', $useddefaults->qtest->{'1'}->testinput->ans1->name);
        $this->assertEquals('prt1', $useddefaults->qtest->{'1'}->expected->prt1->name);

        // The default file's answer-test summary supplies sans and tans even
        // though its individual values are empty. Report the resolved values,
        // as those are what the question loader will use.
        StackQuestionLoader::$defaults = \Symfony\Component\Yaml\Yaml::parseFile(
            __DIR__ . '/fixtures/questiondefaultssugar.yml'
        );
        unset(StackQuestionLoader::$defaults['question']['questionsimplify']);
        unset(StackQuestionLoader::$defaults['question']['questionvariables']);
        unset(StackQuestionLoader::$defaults['input']['boxsize']);
        unset(StackQuestionLoader::$defaults['prt']['autosimplify']);
        $this->requestdata['questionDefinition'] = <<<'XML'
<quiz>
  <question type="stack">
    <input><name>ans1</name><tans>ta1</tans></input>
    <prt><name>prt1</name><node><name>0</name><answertest>AlgEquiv</answertest></node></prt>
  </question>
</quiz>
XML;
        $dc->__invoke($this->request, $this->response, []);
        $useddefaults = $this->output->useddefaults;
        $this->assertEquals(get_config('qtype_stack', 'questionsimplify'), $useddefaults->question->questionsimplify);
        $this->assertEquals('ta1:1;', $useddefaults->question->questionvariables);
        $this->assertEquals(get_config('qtype_stack', 'inputboxsize'), $useddefaults->input->ans1->boxsize);
        $this->assertTrue($useddefaults->prt->prt1->autosimplify);
        $this->assertEquals('ans1', $useddefaults->prt->prt1->node->{'0'}->sans);
        $this->assertEquals('ta1', $useddefaults->prt->prt1->node->{'0'}->tans);

        // A normal answer test uses the hard-coded node fallbacks when their
        // entries are absent from the default file.
        StackQuestionLoader::$defaults['node']['answertest'] = 'AlgEquiv';
        StackQuestionLoader::$defaults['node']['sans'] = 'ans1';
        unset(StackQuestionLoader::$defaults['node']['tans']);
        unset(StackQuestionLoader::$defaults['node']['quiet']);
        $dc->__invoke($this->request, $this->response, []);
        $useddefaults = $this->output->useddefaults;
        $this->assertEquals('ta1', $useddefaults->prt->prt1->node->{'0'}->tans);
        $this->assertFalse($useddefaults->prt->prt1->node->{'0'}->quiet);
        StackQuestionLoader::$defaults = null;
    }
}
