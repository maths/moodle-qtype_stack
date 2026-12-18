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
 * Unit tests for the STACK question type class.
 *
 * @package   qtype_stack
 * @copyright 2012 The Open University.
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

namespace qtype_stack;

use qformat_xml;
use qtype_stack;
use qtype_stack_walkthrough_test_base;
use stack_potentialresponse_tree_state;
use stack_question_test;
use test_question_maker;
use question_possible_response;
use question_check_specified_fields_expectation;
use question_bank;
use context_system;
use stdClass;

use function stack_utils\get_config;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/test_base.php');
require_once(__DIR__ . '/helper.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once(__DIR__ . '/../questiontype.php');

/**
 * Unit tests for the STACK question type class.
 *
 * @group qtype_stack
 * @covers \qtype_stack
 */
final class questiontype_test extends qtype_stack_walkthrough_test_base {
    /** @var qtype_stack */
    private $qtype;

    public function setUp(): void {
        parent::setUp();
        $this->qtype = new qtype_stack();
    }

    public function tearDown(): void {
        $this->qtype = null;
        parent::tearDown();
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.MissingTestcaseMethodDescription
    public function assert_same_xml($expectedxml, $xml) {
        $this->assertEquals(
            str_replace("\r\n", "\n", $expectedxml),
            str_replace("\r\n", "\n", $xml)
        );
    }

    public function test_name(): void {

        $this->assertEquals($this->qtype->name(), 'stack');
    }

    public function test_atlas_id_hash_ignores_self_closing_prescribedmetadata(): void {
        $emptyxml = '<quiz>
  <!-- question: 123  -->
  <question type="stack">
    <name><text>Test</text></name>
    <prescribedmetadata/>
  </question>
</quiz>';
        $metadataxml = '<quiz>
  <!-- question: 456  -->
  <question type="stack">
    <name><text>Test</text></name>
    <prescribedmetadata>{"atlasId":"ATLAS-ORIGINAL"}</prescribedmetadata>
  </question>
</quiz>';

        $emptyid = qtype_stack::make_question_atlas_id($emptyxml);
        $metadataid = qtype_stack::make_question_atlas_id($metadataxml);

        $this->assertSame(explode('-', $emptyid)[2], explode('-', $metadataid)[2]);
    }

    public function test_atlas_id_hash_ignores_line_endings(): void {
        $lfxml = '<quiz>
  <question type="stack">
    <questiontext format="html"><text>First line
Second line</text></questiontext>
  </question>
</quiz>';
        $crlfxml = str_replace("\n", "\r\n", $lfxml);

        $lfid = qtype_stack::make_question_atlas_id($lfxml);
        $crlfid = qtype_stack::make_question_atlas_id($crlfxml);

        $this->assertSame(explode('-', $lfid)[2], explode('-', $crlfid)[2]);
    }

    public function test_prescribedmetadata_is_created_for_new_question(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();

        $question = $this->save_question_with_prescribedmetadata($category->id, '');

        $prescribedmetadata = json_decode(
            $DB->get_field('qtype_stack_options', 'prescribedmetadata', ['questionid' => $question->id])
        );
        $this->assertMatchesRegularExpression('/^ATLAS-/', $prescribedmetadata->atlasId);
        $this->assertSame([], $prescribedmetadata->atlasIdHistory);
    }

    public function test_prescribedmetadata_is_updated_for_existing_question(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $this->save_question_with_prescribedmetadata($category->id, '');
        $originalatlasid = 'ATLAS-ORIGINAL';
        $originalmetadata = json_encode([
            'atlasId' => $originalatlasid,
            'atlasIdHistory' => ['ATLAS-PREVIOUS'],
        ]);
        $DB->set_field(
            'qtype_stack_options',
            'prescribedmetadata',
            $originalmetadata,
            ['questionid' => $question->id]
        );

        $updatedquestion = $this->save_question_with_prescribedmetadata(
            $category->id,
            '',
            question_bank::load_question_data($question->id)
        );

        $prescribedmetadata = json_decode(
            $DB->get_field('qtype_stack_options', 'prescribedmetadata', ['questionid' => $updatedquestion->id])
        );
        $this->assertNotSame($originalatlasid, $prescribedmetadata->atlasId);
        $this->assertMatchesRegularExpression('/^ATLAS-/', $prescribedmetadata->atlasId);
        $this->assertSame(['ATLAS-PREVIOUS', $originalatlasid], $prescribedmetadata->atlasIdHistory);
    }

    public function test_prescribedmetadata_is_not_updated_for_unchanged_question(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $this->save_question_with_prescribedmetadata($category->id, '');
        $originalmetadata = json_decode(
            $DB->get_field('qtype_stack_options', 'prescribedmetadata', ['questionid' => $question->id])
        );
        $originalmetadata->atlasIdHistory = ['ATLAS-PREVIOUS'];
        $DB->set_field(
            'qtype_stack_options',
            'prescribedmetadata',
            json_encode($originalmetadata),
            ['questionid' => $question->id]
        );

        $updatedquestion = $this->save_question_with_prescribedmetadata(
            $category->id,
            '',
            question_bank::load_question_data($question->id)
        );

        $updatedmetadata = json_decode(
            $DB->get_field('qtype_stack_options', 'prescribedmetadata', ['questionid' => $updatedquestion->id])
        );
        $this->assertSame($originalmetadata->atlasId, $updatedmetadata->atlasId);
        $this->assertSame($originalmetadata->atlasIdHistory, $updatedmetadata->atlasIdHistory);
    }

    /**
     * Save a complete STACK form fixture through the question type save path.
     *
     * @param int $categoryid Category in which to save the question.
     * @param string $prescribedmetadata Metadata supplied by the form.
     */
    private function save_question_with_prescribedmetadata(
        int $categoryid,
        string $prescribedmetadata,
        ?object $question = null
    ): object {
        global $PAGE;

        $form = (new \qtype_stack_test_helper())->get_stack_question_form_data_test1();
        $form->category = (string) $categoryid;
        $form->prescribedmetadata = $prescribedmetadata;
        if ($question === null) {
            $question = (object) [
                'qtype' => 'stack',
                'parent' => 0,
            ];
        }
        $PAGE->set_context(context_system::instance());
        $PAGE->set_pagetype('question-type-stack');
        return $this->qtype->save_question($question, $form);
    }

    public function test_deployed_variants_are_saved_as_new_question_versions(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $this->save_question_with_prescribedmetadata($category->id, '');
        $questionbankentryid = $DB->get_field(
            'question_versions',
            'questionbankentryid',
            ['questionid' => $question->id]
        );
        $initialversion = (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $question->id]
        );
        $initialversioncount = $DB->count_records(
            'question_versions',
            ['questionbankentryid' => $questionbankentryid]
        );
        $initialatlasid = json_decode($DB->get_field(
            'qtype_stack_options',
            'prescribedmetadata',
            ['questionid' => $question->id]
        ))->atlasId;

        $deployedquestionid = $this->qtype->deploy_variant($question->id, 1234);
        $this->assertSame($initialversion + 1, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $deployedquestionid]
        ));
        $this->assertSame(['1234'], question_bank::load_question($deployedquestionid)->deployedseeds);
        $deployedmetadata = json_decode($DB->get_field(
            'qtype_stack_options',
            'prescribedmetadata',
            ['questionid' => $deployedquestionid]
        ));
        $this->assertNotSame($initialatlasid, $deployedmetadata->atlasId);
        $this->assertSame([$initialatlasid], $deployedmetadata->atlasIdHistory);

        $updatedquestionid = $this->qtype->set_deployed_variants(
            $deployedquestionid,
            [1234, 5678, 9012]
        );
        $this->assertSame($initialversion + 2, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $updatedquestionid]
        ));
        $this->assertSame(['1234', '5678', '9012'], question_bank::load_question($updatedquestionid)->deployedseeds);
        $updatedmetadata = json_decode($DB->get_field(
            'qtype_stack_options',
            'prescribedmetadata',
            ['questionid' => $updatedquestionid]
        ));
        $this->assertNotSame($deployedmetadata->atlasId, $updatedmetadata->atlasId);
        $this->assertSame(
            [$initialatlasid, $deployedmetadata->atlasId],
            $updatedmetadata->atlasIdHistory
        );

        $remainingquestionid = $this->qtype->set_deployed_variants($updatedquestionid, [1234]);
        $this->assertSame($initialversion + 3, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $remainingquestionid]
        ));
        $this->assertSame(['1234'], question_bank::load_question($remainingquestionid)->deployedseeds);
        $remainingmetadata = json_decode($DB->get_field(
            'qtype_stack_options',
            'prescribedmetadata',
            ['questionid' => $remainingquestionid]
        ));
        $this->assertNotSame($updatedmetadata->atlasId, $remainingmetadata->atlasId);
        $this->assertSame(
            [$initialatlasid, $deployedmetadata->atlasId, $updatedmetadata->atlasId],
            $remainingmetadata->atlasIdHistory
        );

        $undeployedquestionid = $this->qtype->undeploy_variant($remainingquestionid, 1234);
        $this->assertSame($initialversion + 4, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $undeployedquestionid]
        ));
        $this->assertSame([], question_bank::load_question($undeployedquestionid)->deployedseeds);
        $undeployedmetadata = json_decode($DB->get_field(
            'qtype_stack_options',
            'prescribedmetadata',
            ['questionid' => $undeployedquestionid]
        ));
        $this->assertNotSame($remainingmetadata->atlasId, $undeployedmetadata->atlasId);
        $this->assertSame(
            [
                $initialatlasid,
                $deployedmetadata->atlasId,
                $updatedmetadata->atlasId,
                $remainingmetadata->atlasId,
            ],
            $undeployedmetadata->atlasIdHistory
        );
        $this->assertCount(
            $initialversioncount + 4,
            $DB->get_records('question_versions', ['questionbankentryid' => $questionbankentryid])
        );
    }

    public function test_question_tests_are_saved_as_new_question_versions(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $this->save_question_with_prescribedmetadata($category->id, '');
        $questionbankentryid = $DB->get_field(
            'question_versions',
            'questionbankentryid',
            ['questionid' => $question->id]
        );
        $initialversion = (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $question->id]
        );

        $addedquestionid = $this->qtype->save_question_test_as_new_version(
            $question->id,
            new stack_question_test('Original test', ['ans1' => 'x'])
        );
        $this->assertSame($initialversion + 1, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $addedquestionid]
        ));
        $testcases = $this->qtype->load_question_tests($addedquestionid);
        $this->assertSame('Original test', $testcases[1]->description);
        $this->assertSame(['ans1' => 'x'], $testcases[1]->inputs);

        $updatedquestionid = $this->qtype->save_question_test_as_new_version(
            $addedquestionid,
            new stack_question_test('Updated test', ['ans1' => 'x^2']),
            1
        );
        $this->assertSame($initialversion + 2, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $updatedquestionid]
        ));
        $testcases = $this->qtype->load_question_tests($updatedquestionid);
        $this->assertSame('Updated test', $testcases[1]->description);
        $this->assertSame(['ans1' => 'x^2'], $testcases[1]->inputs);

        $deletedquestionid = $this->qtype->delete_question_test_as_new_version($updatedquestionid, 1);
        $this->assertSame($initialversion + 3, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $deletedquestionid]
        ));
        $this->assertSame([], $this->qtype->load_question_tests($deletedquestionid));
        $this->assertCount(
            4,
            $DB->get_records('question_versions', ['questionbankentryid' => $questionbankentryid])
        );
    }

    public function test_cas_chat_changes_are_saved_as_a_new_question_version(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $this->save_question_with_prescribedmetadata($category->id, '');
        $initialversion = (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $question->id]
        );

        $updatedquestionid = $this->qtype->save_cas_chat_as_new_version(
            $question->id,
            'Updated general feedback.',
            'x: 2;'
        );

        $this->assertSame($initialversion + 1, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $updatedquestionid]
        ));
        $updatedquestiondata = question_bank::load_question_data($updatedquestionid);
        $this->assertSame('Updated general feedback.', $updatedquestiondata->generalfeedback);
        $this->assertSame('x: 2;', $updatedquestiondata->options->questionvariables);
    }

    public function test_tidy_question_changes_are_saved_as_a_new_question_version(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $this->save_question_with_prescribedmetadata($category->id, '');
        $initialversion = (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $question->id]
        );

        $updatedquestionid = $this->qtype->tidy_question_as_new_version(
            $question->id,
            ['ans1' => 'response'],
            ['PotResTree_1' => ['0' => '1']],
            ['PotResTree_1' => 'answerprt']
        );

        $this->assertSame($initialversion + 1, (int) $DB->get_field(
            'question_versions',
            'version',
            ['questionid' => $updatedquestionid]
        ));
        $updatedquestiondata = question_bank::load_question_data($updatedquestionid);
        $this->assertStringContainsString('[[input:response]]', $updatedquestiondata->questiontext);
        $inputs = $updatedquestiondata->inputs;
        $prts = $updatedquestiondata->prts;
        $input = reset($inputs);
        $prt = reset($prts);
        $nodes = $prt->nodes;
        $node = reset($nodes);
        $this->assertSame('response', $input->name);
        $this->assertSame('answerprt', $prt->name);
        $this->assertEquals('1', $node->nodename);
    }

    public function test_tidy_question_circular_renames_preserve_references(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('stack', 'test3', ['category' => $category->id]);
        $questionid = $this->qtype->save_question_as_new_version(
            $question->id,
            function (stdClass $questiondata): void {
                $questiondata->options->specificfeedback = '[[feedback:odd]] / [[feedback:even]]';

                $node = $questiondata->prts['odd']->nodes['0'];
                $node->sans = 'ans1';
                $node->tans = 'ans2';
                $node->testoptions = 'ans1';
                $node->truefeedback = 'ans1';
                $node->falsefeedback = 'ans2';

                $nodes = $questiondata->prts['oddeven']->nodes;
                $nodes['0']->trueanswernote = 'oddeven-1-T';
                $nodes['0']->falseanswernote = 'oddeven-1-F';
                $nodes['1']->trueanswernote = 'oddeven-2-T';
                $nodes['1']->falseanswernote = 'oddeven-2-F';
            }
        );

        $testcase = new stack_question_test('', ['ans1' => 'x^3', 'ans2' => 'x^4']);
        $testcase->add_expected_result('odd', new stack_potentialresponse_tree_state(
            1,
            true,
            1,
            0,
            '',
            ['odd-1-T']
        ));
        $testcase->add_expected_result('oddeven', new stack_potentialresponse_tree_state(
            1,
            true,
            1,
            0,
            '',
            ['oddeven-1-T']
        ));
        $this->qtype->save_question_test($questionid, $testcase);

        $initialquestiondata = question_bank::load_question_data($questionid);
        $this->assertSame('x^3', $initialquestiondata->inputs['ans1']->tans);
        $this->assertSame('x^4', $initialquestiondata->inputs['ans2']->tans);
        $this->assertMatchesRegularExpression(
            '~f_1\\(x\\)=\\$ \\[\\[input:ans1\\]\\]\\.\\s*\\[\\[validation:ans1\\]\\].*?\\[\\[feedback:odd\\]\\]~s',
            $initialquestiondata->questiontext
        );
        $this->assertMatchesRegularExpression(
            '~f_2\\(x\\)=\\$ \\[\\[input:ans2\\]\\]\\.\\s*\\[\\[validation:ans2\\]\\].*?\\[\\[feedback:even\\]\\]~s',
            $initialquestiondata->questiontext
        );
        $this->assertSame('[[feedback:odd]] / [[feedback:even]]', $initialquestiondata->options->specificfeedback);
        $this->assertStringContainsString(
            'sa:subst(x=-x,ans1)+ans1',
            $initialquestiondata->prts['odd']->feedbackvariables
        );
        $this->assertStringContainsString(
            'sa:subst(x=-x,ans2)-ans2',
            $initialquestiondata->prts['even']->feedbackvariables
        );
        $initialnode = $initialquestiondata->prts['odd']->nodes['0'];
        $this->assertSame('ans1', $initialnode->sans);
        $this->assertSame('ans2', $initialnode->tans);
        $this->assertSame('ans1', $initialnode->testoptions);
        $this->assertSame('ans1', $initialnode->truefeedback);
        $this->assertSame('ans2', $initialnode->falsefeedback);

        $initialoddeven = $initialquestiondata->prts['oddeven'];
        $this->assertSame('0', (string) $initialoddeven->firstnodename);
        $this->assertSame('=', $initialoddeven->nodes['0']->falsescoremode);
        $this->assertSame('+', $initialoddeven->nodes['1']->falsescoremode);
        $this->assertSame('1', (string) $initialoddeven->nodes['0']->truenextnode);
        $this->assertSame('1', (string) $initialoddeven->nodes['0']->falsenextnode);
        $this->assertSame('oddeven-1-T', $initialoddeven->nodes['0']->trueanswernote);
        $this->assertSame('oddeven-1-F', $initialoddeven->nodes['0']->falseanswernote);
        $this->assertSame('oddeven-2-T', $initialoddeven->nodes['1']->trueanswernote);
        $this->assertSame('oddeven-2-F', $initialoddeven->nodes['1']->falseanswernote);

        $initialtestcases = $this->qtype->load_question_tests($questionid);
        $this->assertSame(['ans1' => 'x^3', 'ans2' => 'x^4'], $initialtestcases[1]->inputs);
        $this->assertArrayHasKey('odd', $initialtestcases[1]->expectedresults);
        $this->assertSame(['odd-1-T'], $initialtestcases[1]->expectedresults['odd']->answernotes);
        $this->assertArrayHasKey('oddeven', $initialtestcases[1]->expectedresults);
        $this->assertSame(['oddeven-1-T'], $initialtestcases[1]->expectedresults['oddeven']->answernotes);

        $updatedquestionid = $this->qtype->tidy_question_as_new_version(
            $questionid,
            ['ans1' => 'ans2', 'ans2' => 'ans1'],
            ['oddeven' => ['0' => '1', '1' => '0']],
            ['odd' => 'even', 'even' => 'odd']
        );

        $updatedquestiondata = question_bank::load_question_data($updatedquestionid);
        $this->assertSame('x^4', $updatedquestiondata->inputs['ans1']->tans);
        $this->assertSame('x^3', $updatedquestiondata->inputs['ans2']->tans);
        $this->assertMatchesRegularExpression(
            '~f_1\\(x\\)=\\$ \\[\\[input:ans2\\]\\]\\.\\s*\\[\\[validation:ans2\\]\\].*?\\[\\[feedback:even\\]\\]~s',
            $updatedquestiondata->questiontext
        );
        $this->assertMatchesRegularExpression(
            '~f_2\\(x\\)=\\$ \\[\\[input:ans1\\]\\]\\.\\s*\\[\\[validation:ans1\\]\\].*?\\[\\[feedback:odd\\]\\]~s',
            $updatedquestiondata->questiontext
        );
        $this->assertSame('[[feedback:even]] / [[feedback:odd]]', $updatedquestiondata->options->specificfeedback);

        $this->assertStringContainsString(
            'sa:subst(x=-x,ans1)-ans1',
            $updatedquestiondata->prts['odd']->feedbackvariables
        );
        $this->assertStringContainsString(
            'sa:subst(x=-x,ans2)+ans2',
            $updatedquestiondata->prts['even']->feedbackvariables
        );
        $updatednode = $updatedquestiondata->prts['even']->nodes['0'];
        $this->assertSame('ans2', $updatednode->sans);
        $this->assertSame('ans1', $updatednode->tans);
        $this->assertSame('ans2', $updatednode->testoptions);
        $this->assertSame('ans2', $updatednode->truefeedback);
        $this->assertSame('ans1', $updatednode->falsefeedback);

        $oddeven = $updatedquestiondata->prts['oddeven'];
        $this->assertSame('1', (string) $oddeven->firstnodename);
        $this->assertSame('+', $oddeven->nodes['0']->falsescoremode);
        $this->assertSame('=', $oddeven->nodes['1']->falsescoremode);
        $this->assertSame('0', (string) $oddeven->nodes['1']->truenextnode);
        $this->assertSame('0', (string) $oddeven->nodes['1']->falsenextnode);
        $this->assertSame('oddeven-1-T', $oddeven->nodes['0']->trueanswernote);
        $this->assertSame('oddeven-1-F', $oddeven->nodes['0']->falseanswernote);
        $this->assertSame('oddeven-2-T', $oddeven->nodes['1']->trueanswernote);
        $this->assertSame('oddeven-2-F', $oddeven->nodes['1']->falseanswernote);

        $testcases = $this->qtype->load_question_tests($updatedquestionid);
        $this->assertSame(['ans1' => 'x^4', 'ans2' => 'x^3'], $testcases[1]->inputs);
        $this->assertArrayHasKey('even', $testcases[1]->expectedresults);
        $this->assertSame(['even-1-T'], $testcases[1]->expectedresults['even']->answernotes);
        $this->assertArrayHasKey('oddeven', $testcases[1]->expectedresults);
        $this->assertSame(['oddeven-2-T'], $testcases[1]->expectedresults['oddeven']->answernotes);
    }

    public function test_get_possible_responses_test0(): void {

        $qdata = test_question_maker::get_question_data('stack', 'test0');

        $expected = [
            'firsttree-0' => [
                'firsttree-1-F' => new question_possible_response('firsttree-1-F', 0),
                'firsttree-1-T' => new question_possible_response('firsttree-1-T', 1),
                null          => question_possible_response::no_response(),
            ],
        ];

        $this->assertEquals($expected, $this->qtype->get_possible_responses($qdata));
    }

    public function test_get_possible_responses_test3(): void {

        $qdata = test_question_maker::get_question_data('stack', 'test3');

        $expected = [
            'odd-0' => [
                'odd-0-0' => new question_possible_response('odd-0-0', 0),
                'odd-0-1' => new question_possible_response('odd-0-1', 0.25),
                null     => question_possible_response::no_response(),
            ],
            'even-0' => [
                'even-0-0' => new question_possible_response('even-0-0', 0),
                'even-0-1' => new question_possible_response('even-0-1', 0.25),
                null      => question_possible_response::no_response(),
            ],
            'oddeven-0' => [
                'oddeven-0-0' => new question_possible_response('oddeven-0-0', 0),
                'oddeven-0-1' => new question_possible_response('oddeven-0-1', 0.125),
                null         => question_possible_response::no_response(),
            ],
            'oddeven-1' => [
                'oddeven-1-0' => new question_possible_response('oddeven-1-0', 0),
                'oddeven-1-1' => new question_possible_response('oddeven-1-1', 0.125),
                null         => question_possible_response::no_response(),
            ],
            'unique-0' => [
                'unique-0-0' => new question_possible_response('unique-0-0', 0),
                'unique-0-1' => new question_possible_response('unique-0-1', 0.25),
                null        => question_possible_response::no_response(),
            ],
        ];

        $this->assertEquals($expected, $this->qtype->get_possible_responses($qdata));
    }

    public function test_get_possible_responses_test4(): void {

        $qdata = test_question_maker::get_question_data('stack', 'variable_grade');

        $expected = [
            'firsttree-0' => [
                'firsttree-1-F' => new question_possible_response('firsttree-1-F', 0),
                'firsttree-1-T' => new question_possible_response('firsttree-1-T', 0.0),
                null          => question_possible_response::no_response(),
            ],
        ];

        $this->assertEquals($expected, $this->qtype->get_possible_responses($qdata));
    }

    public function test_initialise_question_instance(): void {
        $qdata = test_question_maker::get_question_data('stack', 'test3');
        $q = $this->qtype->make_question($qdata);
        $expectedq = test_question_maker::make_question('stack', 'test3');
        // The fixture uses Moodle's shared qtype, whose validation cache may be populated.
        // Verify our factory separately instead of comparing its transient state with that cache.
        $this->assertSame($this->qtype, $q->qtype);
        $expectedq->qtype = $this->qtype;
        $expectedq->stamp = $q->stamp;
        $expectedq->version = $q->version;
        $expectedq->timemodified = $q->timemodified;
        $expectedq->prts = null;
        $q->prts = null;
        $this->assertEquals($expectedq, $q);
    }

    public function test_question_tests_test3(): void {

        // This unit test runs a question test, really just to verify that
        // there are no errors.
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a test question.
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $generator->create_question_category();
        $question = $generator->create_question('stack', 'test3', ['category' => $cat->id]);
        $questionid = $question->id;
        $seed = 1;

        $testcases = [];
        $qtest = new stack_question_test('', ['ans1' => 'x^3']);
        $qtest->add_expected_result('odd', new stack_potentialresponse_tree_state(
            1,
            true,
            1,
            0,
            '',
            ['odd-1-T']
        ));
        $testcases[] = $qtest;

        $qtest = new stack_question_test('', ['ans1' => 'x^2']);
        $qtest->add_expected_result('odd', new stack_potentialresponse_tree_state(
            1,
            true,
            0,
            0.4,
            '',
            ['odd-1-F']
        ));
        $testcases[] = $qtest;

        // This unit test runs a question test, with an input name as the expected answer.
        $qtest = new stack_question_test('', ['ans2' => 'ans2']);
        $qtest->add_expected_result('even', new stack_potentialresponse_tree_state(
            1,
            false,
            1,
            0,
            '',
            ['even-1-T']
        ));
        $testcases[] = $qtest;

        // This unit test runs a question test, accepting any score and penalty.
        $qtest = new stack_question_test('', ['ans2' => 'x^2']);
        $qtest->add_expected_result(
            'even',
            new stack_potentialresponse_tree_state(
                1,
                true,
                -1,
                -1,
                '',
                ['even-1-T']
            )
        );
        $testcases[] = $qtest;

        foreach ($testcases as $testcase) {
            $result = $testcase->test_question($questionid, $seed, context_system::instance());
            $this->assertTrue($result->passed());
        }
    }

    public function test_xml_export(): void {

        $qdata = test_question_maker::get_question_data('stack', 'test0');

        $exporter = new qformat_xml();
        $xml = $exporter->writequestion($qdata);

        $expectedxml = '<!-- question: 0  -->
  <question type="stack">
    <name>
      <text>test-0</text>
    </name>
    <questiontext format="html">
      <text>What is $1+1$? [[input:ans1]]
                                [[validation:ans1]]</text>
    </questiontext>
    <generalfeedback format="html">
      <text></text>
    </generalfeedback>
    <defaultgrade>1</defaultgrade>
    <penalty>0.3333333</penalty>
    <hidden>0</hidden>
    <idnumber></idnumber>
    <stackversion>
      <text>' . \get_config('qtype_stack', 'version') . '</text>
    </stackversion>
    <questionvariables>
      <text></text>
    </questionvariables>
    <specificfeedback format="html">
      <text>[[feedback:firsttree]]</text>
    </specificfeedback>
    <questionnote format="html">
      <text></text>
    </questionnote>
    <questiondescription format="html">
      <text>This is a rather wonderful question!</text>
    </questiondescription>
    <questionsimplify>1</questionsimplify>
    <assumepositive>0</assumepositive>
    <assumereal>0</assumereal>
    <prtcorrect format="html">
      <text><![CDATA[<p>[[commonstring key="defaultprtcorrectfeedback"/]]</p>]]></text>
    </prtcorrect>
    <prtpartiallycorrect format="html">
      <text><![CDATA[<p>[[commonstring key="defaultprtpartiallycorrectfeedback"/]]</p>]]></text>
    </prtpartiallycorrect>
    <prtincorrect format="html">
      <text><![CDATA[<p>[[commonstring key="defaultprtincorrectfeedback"/]]</p>]]></text>
    </prtincorrect>
    <decimals>.</decimals>
    <scientificnotation>*10</scientificnotation>
    <multiplicationsign>dot</multiplicationsign>
    <sqrtsign>1</sqrtsign>
    <complexno>i</complexno>
    <inversetrig>cos-1</inversetrig>
    <logicsymbol>lang</logicsymbol>
    <matrixparens>[</matrixparens>
    <isbroken>0</isbroken>
    <prescribedmetadata></prescribedmetadata>
    <metadata>{}</metadata>
    <variantsselectionseed></variantsselectionseed>
    <input>
      <name>ans1</name>
      <type>algebraic</type>
      <tans>2</tans>
      <boxsize>5</boxsize>
      <strictsyntax>1</strictsyntax>
      <insertstars>0</insertstars>
      <syntaxhint></syntaxhint>
      <syntaxattribute>0</syntaxattribute>
      <forbidwords></forbidwords>
      <allowwords></allowwords>
      <forbidfloat>1</forbidfloat>
      <requirelowestterms>0</requirelowestterms>
      <checkanswertype>0</checkanswertype>
      <mustverify>1</mustverify>
      <showvalidation>1</showvalidation>
      <options></options>
    </input>
    <prt>
      <name>firsttree</name>
      <value>1</value>
      <autosimplify>1</autosimplify>
      <feedbackstyle>1</feedbackstyle>
      <feedbackvariables>
        <text></text>
      </feedbackvariables>
      <node>
        <name>0</name>
        <description></description>
        <answertest>EqualComAss</answertest>
        <sans>ans1</sans>
        <tans>2</tans>
        <testoptions></testoptions>
        <quiet>0</quiet>
        <truescoremode>=</truescoremode>
        <truescore>1</truescore>
        <truepenalty>0</truepenalty>
        <truenextnode>-1</truenextnode>
        <trueanswernote>firsttree-1-T</trueanswernote>
        <truefeedback format="html">
          <text></text>
        </truefeedback>
        <falsescoremode>=</falsescoremode>
        <falsescore>0</falsescore>
        <falsepenalty>0</falsepenalty>
        <falsenextnode>-1</falsenextnode>
        <falseanswernote>firsttree-1-F</falseanswernote>
        <falsefeedback format="html">
          <text></text>
        </falsefeedback>
      </node>
    </prt>
    <deployedseed>12345</deployedseed>
    <qtest>
      <testcase>1</testcase>
      <description>Basic test of question</description>
      <testinput>
        <name>ans1</name>
        <value>2</value>
      </testinput>
      <expected>
        <name>firsttree</name>
        <expectedscore>1</expectedscore>
        <expectedpenalty>0</expectedpenalty>
        <expectedanswernote>firsttree-1-T</expectedanswernote>
      </expected>
    </qtest>
  </question>
';

        // Hack so the test passes in both 3.5 and 3.6.
        if (strpos($xml, 'idnumber') === false) {
            $expectedxml = str_replace("    <idnumber></idnumber>\n", '', $expectedxml);
        }

        $this->assert_same_xml($expectedxml, $xml);
    }

    public function test_xml_import(): void {

        $xml = '<!-- question: 0  -->
  <question type="stack">
    <name>
      <text>test-0</text>
    </name>
    <questiontext format="html">
      <text>What is $1+1$? [[input:ans1]] [[validation:ans1]]</text>
    </questiontext>
    <generalfeedback format="html">
      <text></text>
    </generalfeedback>
    <defaultgrade>1</defaultgrade>
    <penalty>0.3333333</penalty>
    <hidden>0</hidden>
    <questionvariables>
      <text></text>
    </questionvariables>
    <specificfeedback format="html">
      <text>[[feedback:firsttree]][[feedback:secondtree]]</text>
    </specificfeedback>
    <questionnote format="html">
      <text></text>
    </questionnote>
    <questionsimplify>1</questionsimplify>
    <assumepositive>0</assumepositive>
    <assumereal>0</assumereal>
    <prtcorrect format="html">
      <text><![CDATA[<p>[[commonstring key="defaultprtcorrectfeedback"/]]</p>]]></text>
    </prtcorrect>
    <prtpartiallycorrect format="html">
      <text><![CDATA[<p>[[commonstring key="defaultprtpartiallycorrectfeedback"/]]</p>]]></text>
    </prtpartiallycorrect>
    <prtincorrect format="html">
      <text><![CDATA[<p>[[commonstring key="defaultprtincorrectfeedback"/]]</p>]]></text>
    </prtincorrect>
    <decimals>.</decimals>
    <scientificnotation>*10</scientificnotation>
    <multiplicationsign>dot</multiplicationsign>
    <sqrtsign>1</sqrtsign>
    <complexno>i</complexno>
    <inversetrig>cos-1</inversetrig>
    <logicsymbol>lang</logicsymbol>
    <matrixparens>[</matrixparens>
    <variantsselectionseed></variantsselectionseed>
    <prescribedmetadata>{"atlasId":"ATLAS-NRW-123"}</prescribedmetadata>
    <input>
      <name>ans1</name>
      <type>algebraic</type>
      <tans>2</tans>
      <boxsize>5</boxsize>
      <strictsyntax>1</strictsyntax>
      <insertstars>0</insertstars>
      <syntaxhint></syntaxhint>
      <syntaxattribute>0</syntaxattribute>
      <forbidwords></forbidwords>
      <allowwords></allowwords>
      <forbidfloat>1</forbidfloat>
      <requirelowestterms>0</requirelowestterms>
      <checkanswertype>0</checkanswertype>
      <mustverify>1</mustverify>
      <showvalidation>1</showvalidation>
      <options></options>
    </input>
    <input>
      <name>ans2</name>
      <type>algebraic</type>
      <tans>2</tans>
      <boxsize>5</boxsize>
      <strictsyntax>1</strictsyntax>
      <insertstars>0</insertstars>
      <syntaxhint></syntaxhint>
      <syntaxattribute>0</syntaxattribute>
      <forbidwords></forbidwords>
      <allowwords></allowwords>
      <forbidfloat>1</forbidfloat>
      <requirelowestterms>0</requirelowestterms>
      <checkanswertype>0</checkanswertype>
      <mustverify>1</mustverify>
      <showvalidation>1</showvalidation>
      <options></options>
    </input>
    <prt>
      <name>firsttree</name>
      <value>1</value>
      <autosimplify>1</autosimplify>
      <feedbackvariables>
        <text></text>
      </feedbackvariables>
      <node>
        <name>0</name>
        <answertest>EqualComAss</answertest>
        <sans>ans1</sans>
        <tans>2</tans>
        <testoptions></testoptions>
        <quiet>0</quiet>
        <truescoremode>=</truescoremode>
        <truescore>1</truescore>
        <truepenalty>0</truepenalty>
        <truenextnode>-1</truenextnode>
        <trueanswernote>firsttree-1-T</trueanswernote>
        <truefeedback format="html">
          <text></text>
        </truefeedback>
        <falsescoremode>=</falsescoremode>
        <falsescore>0</falsescore>
        <falsepenalty>0</falsepenalty>
        <falsenextnode>-1</falsenextnode>
        <falseanswernote>firsttree-1-F</falseanswernote>
        <falsefeedback format="html">
          <text></text>
        </falsefeedback>
      </node>
    </prt>
    <prt>
      <name>secondtree</name>
      <value>1</value>
      <autosimplify>1</autosimplify>
      <feedbackvariables>
        <text></text>
      </feedbackvariables>
      <node>
        <name>0</name>
        <answertest>EqualComAss</answertest>
        <sans>ans2</sans>
        <tans>2</tans>
        <testoptions></testoptions>
        <quiet>0</quiet>
        <truescoremode>=</truescoremode>
        <truescore>1</truescore>
        <truepenalty>0</truepenalty>
        <truenextnode>-1</truenextnode>
        <trueanswernote>secondtree-1-T</trueanswernote>
        <truefeedback format="html">
          <text></text>
        </truefeedback>
        <falsescoremode>=</falsescoremode>
        <falsescore>0</falsescore>
        <falsepenalty>0</falsepenalty>
        <falsenextnode>1</falsenextnode>
        <falseanswernote>secondtree-1-F</falseanswernote>
        <falsefeedback format="html">
          <text></text>
        </falsefeedback>
      </node>
      <node>
        <name>1</name>
        <answertest>EqualComAss</answertest>
        <sans>ans2</sans>
        <tans>2</tans>
        <testoptions></testoptions>
        <quiet>0</quiet>
        <truescoremode>=</truescoremode>
        <truescore>1</truescore>
        <truepenalty>0</truepenalty>
        <truenextnode>-1</truenextnode>
        <trueanswernote>secondtree-2-T</trueanswernote>
        <truefeedback format="html">
          <text></text>
        </truefeedback>
        <falsescoremode>=</falsescoremode>
        <falsescore>0</falsescore>
        <falsepenalty>0</falsepenalty>
        <falsenextnode>-1</falsenextnode>
        <falseanswernote>secondtree-2-F</falseanswernote>
        <falsefeedback format="html">
          <text></text>
        </falsefeedback>
      </node>
    </prt>
    <deployedseed>12345</deployedseed>
    <qtest>
      <testcase>1</testcase>
      <testinput>
        <name>ans1</name>
        <value>2</value>
      </testinput>
      <expected>
        <name>firsttree</name>
        <expectedscore>1</expectedscore>
        <expectedpenalty>0</expectedpenalty>
        <expectedanswernote>firsttree-1-T</expectedanswernote>
      </expected>
    </qtest>
  </question>
';
        if (class_exists('\core\xml_parser') && method_exists('\core\xml_parser', 'parse')) {
            $parser = new \core\xml_parser();
            $xmldata = $parser->parse($xml);
        } else {
            $xmldata = xmlize($xml);
        }

        $importer = new qformat_xml();
        // This test inspects returned diagnostics, not progress output from an upload.
        $importer->displayprogress = false;
        $q = $importer->try_importing_using_qtypes(
            $xmldata['question'],
            null,
            null,
            'stack'
        );

        $expectedq = new stdClass();
        $expectedq->qtype                 = 'stack';
        $expectedq->name                  = 'test-0';
        $expectedq->questiontext
            = 'What is $1+1$? [[input:ans1]] [[validation:ans1]]';
        $expectedq->questiontextformat    = FORMAT_HTML;
        $expectedq->generalfeedback       = '';
        $expectedq->generalfeedbackformat = FORMAT_HTML;
        $expectedq->defaultmark           = 1;
        $expectedq->length                = 1;
        $expectedq->penalty               = 0.3333333;

        $expectedq->questionvariables     = '';
        $expectedq->specificfeedback      = ['text' => '[[feedback:firsttree]][[feedback:secondtree]]',
            'format' => FORMAT_HTML,
            'files' => [],
        ];
        $expectedq->questionnote          = ['text' => '', 'format' => FORMAT_HTML, 'files' => []];
        $expectedq->questionsimplify      = 1;
        $expectedq->assumepositive        = 0;
        $expectedq->assumereal            = 0;
        $expectedq->prtcorrect            = [
            'text' => '<p>[[commonstring key="defaultprtcorrectfeedback"/]]</p>',
            'format' => FORMAT_HTML, 'files' => [],
        ];
        $expectedq->prtpartiallycorrect   = [
            'text' => '<p>[[commonstring key="defaultprtpartiallycorrectfeedback"/]]</p>',
            'format' => FORMAT_HTML, 'files' => [],
        ];
        $expectedq->prtincorrect          = [
            'text' => '<p>[[commonstring key="defaultprtincorrectfeedback"/]]</p>',
            'format' => FORMAT_HTML, 'files' => [],
        ];
        $expectedq->decimals              = '.';
        $expectedq->scientificnotation    = '*10';
        $expectedq->multiplicationsign    = 'dot';
        $expectedq->sqrtsign              = 1;
        $expectedq->complexno             = 'i';
        $expectedq->inversetrig           = 'cos-1';
        $expectedq->logicsymbol           = 'lang';
        $expectedq->matrixparens          = '[';
        $expectedq->variantsselectionseed = '';
        $expectedq->prescribedmetadata    = '{"atlasId":"ATLAS-NRW-123"}';

        $expectedq->ans1type               = 'algebraic';
        $expectedq->ans1modelans           = 2;
        $expectedq->ans1boxsize            = 5;
        $expectedq->ans1strictsyntax       = 1;
        $expectedq->ans1insertstars        = 0;
        $expectedq->ans1syntaxhint         = '';
        $expectedq->ans1syntaxattribute    = 0;
        $expectedq->ans1forbidwords        = '';
        $expectedq->ans1allowwords         = '';
        $expectedq->ans1forbidfloat        = 1;
        $expectedq->ans1requirelowestterms = 0;
        $expectedq->ans1checkanswertype    = 0;
        $expectedq->ans1mustverify         = 1;
        $expectedq->ans1showvalidation     = 1;
        $expectedq->ans1options            = '';

        $expectedq->ans2type               = 'algebraic';
        $expectedq->ans2modelans           = 2;
        $expectedq->ans2boxsize            = 5;
        $expectedq->ans2strictsyntax       = 1;
        $expectedq->ans2insertstars        = 0;
        $expectedq->ans2syntaxhint         = '';
        $expectedq->ans2syntaxattribute    = 0;
        $expectedq->ans2forbidwords        = '';
        $expectedq->ans2allowwords         = '';
        $expectedq->ans2forbidfloat        = 1;
        $expectedq->ans2requirelowestterms = 0;
        $expectedq->ans2checkanswertype    = 0;
        $expectedq->ans2mustverify         = 1;
        $expectedq->ans2showvalidation     = 1;
        $expectedq->ans2options            = '';

        $expectedq->firsttreevalue              = 1;
        $expectedq->firsttreeautosimplify       = 1;
        $expectedq->firsttreefeedbackstyle      = 1;
        $expectedq->firsttreefeedbackvariables  = '';
        $expectedq->firsttreeanswertest[0]      = 'EqualComAss';
        $expectedq->firsttreesans[0]            = 'ans1';
        $expectedq->firsttreetans[0]            = '2';
        $expectedq->firsttreetestoptions[0]     = '';
        $expectedq->firsttreequiet[0]           = 0;
        $expectedq->firsttreetruescoremode[0]   = '=';
        $expectedq->firsttreetruescore[0]       = 1;
        $expectedq->firsttreetruepenalty[0]     = 0;
        $expectedq->firsttreetruenextnode[0]    = -1;
        $expectedq->firsttreetrueanswernote[0]  = 'firsttree-1-T';
        $expectedq->firsttreetruefeedback[0]    = ['text' => '', 'format' => FORMAT_HTML, 'files' => []];
        $expectedq->firsttreefalsescoremode[0]  = '=';
        $expectedq->firsttreefalsescore[0]      = 0;
        $expectedq->firsttreefalsepenalty[0]    = 0;
        $expectedq->firsttreefalsenextnode[0]   = -1;
        $expectedq->firsttreefalseanswernote[0] = 'firsttree-1-F';
        $expectedq->firsttreefalsefeedback[0]   = ['text' => '', 'format' => FORMAT_HTML, 'files' => []];

        $expectedq->secondtreevalue              = 1;
        $expectedq->secondtreeautosimplify       = 1;
        $expectedq->secondtreefeedbackstyle      = 1;
        $expectedq->secondtreefeedbackvariables  = '';
        $expectedq->secondtreeanswertest[0]      = 'EqualComAss';
        $expectedq->secondtreesans[0]            = 'ans2';
        $expectedq->secondtreetans[0]            = '2';
        $expectedq->secondtreetestoptions[0]     = '';
        $expectedq->secondtreequiet[0]           = 0;
        $expectedq->secondtreetruescoremode[0]   = '=';
        $expectedq->secondtreetruescore[0]       = 1;
        $expectedq->secondtreetruepenalty[0]     = 0;
        $expectedq->secondtreetruenextnode[0]    = -1;
        $expectedq->secondtreetrueanswernote[0]  = 'secondtree-1-T';
        $expectedq->secondtreetruefeedback[0]    = ['text' => '', 'format' => FORMAT_HTML, 'files' => []];
        $expectedq->secondtreefalsescoremode[0]  = '=';
        $expectedq->secondtreefalsescore[0]      = 0;
        $expectedq->secondtreefalsepenalty[0]    = 0;
        $expectedq->secondtreefalsenextnode[0]   = 1;
        $expectedq->secondtreefalseanswernote[0] = 'secondtree-1-F';
        $expectedq->secondtreefalsefeedback[0]   = ['text' => '', 'format' => FORMAT_HTML, 'files' => []];

        $expectedq->secondtreeanswertest[1]      = 'EqualComAss';
        $expectedq->secondtreesans[1]            = 'ans2';
        $expectedq->secondtreetans[1]            = '2';
        $expectedq->secondtreetestoptions[1]     = '';
        $expectedq->secondtreequiet[1]           = 0;
        $expectedq->secondtreetruescoremode[1]   = '=';
        $expectedq->secondtreetruescore[1]       = 1;
        $expectedq->secondtreetruepenalty[1]     = 0;
        $expectedq->secondtreetruenextnode[1]    = -1;
        $expectedq->secondtreetrueanswernote[1]  = 'secondtree-2-T';
        $expectedq->secondtreetruefeedback[1]    = ['text' => '', 'format' => FORMAT_HTML, 'files' => []];
        $expectedq->secondtreefalsescoremode[1]  = '=';
        $expectedq->secondtreefalsescore[1]      = 0;
        $expectedq->secondtreefalsepenalty[1]    = 0;
        $expectedq->secondtreefalsenextnode[1]   = -1;
        $expectedq->secondtreefalseanswernote[1] = 'secondtree-2-F';
        $expectedq->secondtreefalsefeedback[1]   = ['text' => '', 'format' => FORMAT_HTML, 'files' => []];

        $expectedq->deployedseeds = ['12345'];

        $qtest = new stack_question_test('', ['ans1' => '2'], 1);
        $qtest->add_expected_result('firsttree', new stack_potentialresponse_tree_state(
            1,
            true,
            1,
            0,
            '',
            ['firsttree-1-T']
        ));
        $expectedq->testcases[1] = $qtest;

        $this->assertEquals($expectedq->deployedseeds, $q->deployedseeds); // Redundant, but gives better fail messages.
        $this->assertEquals($expectedq->testcases, $q->testcases); // Redundant, but gives better fail messages.
        $this->assert(new question_check_specified_fields_expectation($expectedq), $q);

        $this->assertEquals(null, $q->structuralerror ?? null);
        $this->assertEquals(null, $q->validationerrors ?? null);

        $xmldata['question']['#']['input'][1]['#']['name'][0]['#'] = 'ans1';
        $q = $importer->try_importing_using_qtypes(
            $xmldata['question'],
            null,
            null,
            'stack'
        );

        $this->assertEquals(true, $q->structuralerror);
        $this->assertEquals(
            'ans1input: Multiple inputs have the same name: ans1.' .
            ' <br />This question cannot be saved or imported in its current state.',
            $q->validationerrors
        );

        $xmldata['question']['#']['input'][1]['#']['name'][0]['#'] = 'ans2';
        $xmldata['question']['#']['prt'][1]['#']['name'][0]['#'] = 'firsttree';
        $q = $importer->try_importing_using_qtypes(
            $xmldata['question'],
            null,
            null,
            'stack'
        );

        $this->assertEquals(true, $q->structuralerror);
        $this->assertEquals(
            'firsttreeprt: Multiple prts have the same name: firsttree. <br />' .
            'secondtreevalue: This PRT must be set up before the question can be saved. ' .
            '<br />This question cannot be saved or imported in its current state.',
            $q->validationerrors
        );

        $xmldata['question']['#']['prt'][1]['#']['name'][0]['#'] = 'secondtree';
        $xmldata['question']['#']['prt'][1]['#']['node'][1]['#']['name'][0]['#'] = '0';
        $q = $importer->try_importing_using_qtypes(
            $xmldata['question'],
            null,
            null,
            'stack'
        );

        $this->assertEquals(true, $q->structuralerror);
        $this->assertEquals(
            '0node: Multiple nodes have the name: 0 in PRT: secondtree. <br />' .
            'This question cannot be saved or imported in its current state.',
            $q->validationerrors
        );
    }

    /**
     * Parse an XML string as Moodle's question import does, on old and new Moodle.
     * @param string $xml the XML.
     * @return array the parsed data.
     */
    private function parse_xml(string $xml): array {
        if (class_exists('\core\xml_parser') && method_exists('\core\xml_parser', 'parse')) {
            $parser = new \core\xml_parser();
            return $parser->parse($xml);
        }
        return xmlize($xml);
    }

    public function test_xml_import_qtest_default_expectedanswernote(): void {
        // An omitted expected answer note is empty, which the test reports as a construction error.
        $importer = new qformat_xml();
        $method = new \ReflectionMethod($this->qtype, 'import_xml_qtest');
        $method->setAccessible(true);

        $xml = $this->parse_xml('<qtest><testcase>1</testcase>
                <testinput><name>ans1</name><value>2</value></testinput>
                <expected><name>prt1</name></expected>
            </qtest>');
        [$number, $testcase] = $method->invoke($this->qtype, $xml['qtest'], $importer);
        $this->assertEquals(1, $number);
        $this->assertEquals([''], $testcase->expectedresults['prt1']->answernotes);

        $xml = $this->parse_xml('<qtest><testcase>2</testcase>
                <testinput><name>ans1</name><value>2</value></testinput>
                <expected><name>prt1</name><expectedanswernote>prt1-1-T</expectedanswernote></expected>
            </qtest>');
        [$number, $testcase] = $method->invoke($this->qtype, $xml['qtest'], $importer);
        $this->assertEquals(['prt1-1-T'], $testcase->expectedresults['prt1']->answernotes);
    }

    public function test_xml_import_repeated_testcase_number(): void {
        // A repeated test-case number keeps both tests: the later one is renumbered, with a warning.
        $xml = '<question type="stack"><name><text>Repeated tests</text></name>
            <questiontext><text><![CDATA[<p>[[input:ans1]] [[validation:ans1]]</p>]]></text></questiontext>
            <specificfeedback><text>[[feedback:prt1]]</text></specificfeedback>
            <stackversion><text>2026080600</text></stackversion>
            <questionvariables><text>ta1: 2;</text></questionvariables>
            <input><name>ans1</name><type>algebraic</type><tans>ta1</tans></input>
            <prt><name>prt1</name><node><name>0</name><answertest>AlgEquiv</answertest>
                <sans>ans1</sans><tans>ta1</tans>
                <trueanswernote>prt1-1-T</trueanswernote><falseanswernote>prt1-1-F</falseanswernote>
            </node></prt>
            <qtest><testcase>1</testcase><description>right</description>
                <testinput><name>ans1</name><value>2</value></testinput>
                <expected><name>prt1</name><expectedanswernote>prt1-1-T</expectedanswernote></expected>
            </qtest>
            <qtest><testcase>1</testcase><description>wrong</description>
                <testinput><name>ans1</name><value>3</value></testinput>
                <expected><name>prt1</name><expectedanswernote>prt1-1-F</expectedanswernote></expected>
            </qtest>
        </question>';
        $xmldata = $this->parse_xml($xml);

        $importer = new qformat_xml();
        $importer->displayprogress = true;
        $this->expectOutputRegex('~Multiple question tests have the number 1\. The later one has been renumbered 2\.~');
        $q = $importer->try_importing_using_qtypes($xmldata['question'], null, null, 'stack');

        $this->assertEquals([1, 2], array_keys($q->testcases));
        $this->assertEquals('right', $q->testcases[1]->description);
        $this->assertEquals('wrong', $q->testcases[2]->description);
        $this->assertEquals(2, $q->testcases[2]->testcase);
        $this->assertEquals(null, $q->validationerrors ?? null);
    }

    public function test_xml_import_placeholders_in_wrong_fields(): void {
        // Each kind of placeholder is reported, once, in a field which must not hold it.
        $importer = new qformat_xml();
        $importer->displayprogress = false;
        $import = function (array $fields) use ($importer) {
            $fields += [
                'specificfeedback' => '',
                'generalfeedback' => '',
                'questionnote' => '',
                'questiondescription' => '',
            ];
            $xml = '<question type="stack"><name><text>Placeholders</text></name>
                <questiontext><text><![CDATA[<p>[[input:ans1]] [[validation:ans1]] [[feedback:prt1]]</p>]]></text></questiontext>
                <stackversion><text>2026080600</text></stackversion>
                <questionvariables><text>ta1: 2;</text></questionvariables>';
            foreach ($fields as $field => $text) {
                $xml .= "<{$field}><text><![CDATA[{$text}]]></text></{$field}>";
            }
            $xml .= '<input><name>ans1</name><type>algebraic</type><tans>ta1</tans></input>
                <prt><name>prt1</name><node><name>0</name><answertest>AlgEquiv</answertest>
                    <sans>ans1</sans><tans>ta1</tans>
                    <trueanswernote>prt1-1-T</trueanswernote><falseanswernote>prt1-1-F</falseanswernote>
                </node></prt></question>';
            $xmldata = $this->parse_xml($xml);
            return $importer->try_importing_using_qtypes($xmldata['question'], null, null, 'stack');
        };
        $message = function (string $field, string $type): string {
            return stack_string('fieldshouldnotcontainplaceholder', ['field' => $field, 'type' => $type]);
        };

        // The baseline question is valid.
        $q = $import([]);
        $this->assertEquals(null, $q->validationerrors ?? null);

        $generalfeedback = get_string('generalfeedback', 'question');
        $cases = [
            [['generalfeedback' => '[[feedback:prt1]]'], $message($generalfeedback, 'feedback')],
            [['generalfeedback' => '[[validation:ans1]]'], $message($generalfeedback, 'validation')],
            [['questionnote' => '[[input:ans1]]'], $message(stack_string('questionnote'), 'input')],
            [['specificfeedback' => '[[validation:ans1]]'], $message(stack_string('specificfeedback'), 'validation')],
        ];
        foreach ($cases as [$fields, $expected]) {
            $q = $import($fields);
            $this->assertEquals(1, substr_count($q->validationerrors ?? '', $expected), $expected);
        }

        // A feedback tag is allowed in the specific feedback.
        $q = $import(['specificfeedback' => '[[feedback:prt1]]']);
        $this->assertStringNotContainsString(
            $message(stack_string('specificfeedback'), 'feedback'),
            $q->validationerrors ?? ''
        );
    }

    public function test_get_input_names_from_question_text_input_only(): void {

        $qtype = new qtype_stack();

        $this->assertEquals(
            ['ans123' => [1, 0]],
            $qtype->get_input_names_from_question_text('[[input:ans123]]')
        );
    }

    public function test_get_input_names_from_question_text_validation_only(): void {

        $qtype = new qtype_stack();

        $this->assertEquals(
            ['ans123' => [0, 1]],
            $qtype->get_input_names_from_question_text('[Blah] [[validation:ans123]] [Blah]')
        );
    }

    public function test_get_input_names_from_question_text_invalid(): void {

        $qtype = new qtype_stack();

        $this->assertEquals([], $qtype->get_input_names_from_question_text('[[input:123]]'));
    }

    public function test_get_input_names_from_question_text_sloppy(): void {

        $qtype = new qtype_stack();
        $text = 'What is \(1+1\)?  [[input: ans1]]';

        $this->assertEquals(['[[input: ans1]]'], $qtype->validation_get_sloppy_tags($text));
    }

    public function test_get_prt_names_from_question_text(): void {

        $qtype = new qtype_stack();

        $this->assertEquals(
            ['prt123' => 1],
            $qtype->get_prt_names_from_question('[[feedback:prt123]]', '')
        );
    }

    public function test_get_prt_names_from_question_feedback(): void {

        $qtype = new qtype_stack();

        $this->assertEquals(['prt123' => 1], $qtype->get_prt_names_from_question(
            'What is $1 + 1$? [[input:ans1]]',
            '[[feedback:prt123]]'
        ));
    }

    public function test_get_prt_names_from_question_both(): void {

        $qtype = new qtype_stack();

        $this->assertEquals(['prt1' => 1, 'prt2' => 1], $qtype->get_prt_names_from_question(
            '[Blah] [[feedback:prt1]] [Blah]',
            '[Blah] [[feedback:prt2]] [Blah]'
        ));
    }

    public function test_get_prt_names_from_question_invalid(): void {

        $qtype = new qtype_stack();

        $this->assertEquals([], $qtype->get_prt_names_from_question('[[feedback:123]]', ''));
    }

    public function test_get_prt_names_from_question_duplicate(): void {

        $qtype = new qtype_stack();

        $this->assertEquals(
            ['prt1' => 2],
            $qtype->get_prt_names_from_question('[[feedback:prt1]] [[feedback:prt1]]', '')
        );
    }

    public function test_get_prt_names_from_question_duplicate_split(): void {

        $qtype = new qtype_stack();

        $this->assertEquals(['prt1' => 2], $qtype->get_prt_names_from_question(
            '[[feedback:prt1]]',
            '[[feedback:prt1]]'
        ));
    }

    public function test_import_xml_empty_fragment(): void {
        $xml = '<question type="stack">
                  <name>
                    <text>Default</text>
                  </name>
                </question>';
        if (class_exists('\core\xml_parser') && method_exists('\core\xml_parser', 'parse')) {
            $parser = new \core\xml_parser();
            $xmldata = $parser->parse($xml);
        } else {
            $xmldata = xmlize($xml);
        }

        $importer = new qformat_xml();
        $question = $importer->try_importing_using_qtypes($xmldata['question'], null, null, 'stack');
        $this->assertEquals('Default', $question->name);
        $this->assertEquals(
            '<p>Default question</p><p>[[input:ans1]] [[validation:ans1]]</p>',
            $question->questiontext
        );
        $this->assertEquals(FORMAT_HTML, $question->questiontextformat);
        $this->assertEquals(
            '',
            $question->generalfeedback
        );
        $this->assertEquals(FORMAT_HTML, $question->generalfeedbackformat);
        $this->assertEquals(
            '[[commonstring key="symbolicprtcorrectfeedback"/]] [[commonstring key="defaultprtcorrectfeedback"/]]',
            $question->prtcorrect['text']
        );
        $this->assertEquals(FORMAT_HTML, $question->prtpartiallycorrect['format']);
        $this->assertEquals(
            '[[commonstring key="symbolicprtpartiallycorrectfeedback"/]] ' .
            '[[commonstring key="defaultprtpartiallycorrectfeedback"/]]',
            $question->prtpartiallycorrect['text']
        );
        $this->assertEquals(FORMAT_HTML, $question->prtincorrect['format']);
        $this->assertEquals(
            '[[commonstring key="symbolicprtincorrectfeedback"/]] [[commonstring key="defaultprtincorrectfeedback"/]]',
            $question->prtincorrect['text']
        );
        $this->assertEquals(FORMAT_HTML, $question->prtcorrect['format']);
        $this->assertEquals(1, $question->defaultmark);
        $this->assertEquals(0.1, $question->penalty);
        $this->assertEquals(0, $question->hidden);
        $this->assertEquals(
            \get_config('qtype_stack', 'stackversion'),
            $question->stackversion
        );
        $this->assertEquals(
            'ta1:1;',
            $question->questionvariables
        );
        $this->assertEquals(
            '[[feedback:prt1]]',
            $question->specificfeedback['text']
        );
        $this->assertEquals(FORMAT_HTML, $question->specificfeedback['format']);
        $this->assertEquals(
            '{@ta1@}',
            $question->questionnote['text']
        );
        $this->assertEquals(FORMAT_HTML, $question->questionnote['format']);
        $this->assertEquals(
            '',
            $question->questiondescription['text']
        );
        $this->assertEquals(FORMAT_HTML, $question->questiondescription['format']);

        $this->assertEquals(\get_config('qtype_stack', 'decimals'), $question->decimals);
        $this->assertEquals(\get_config('qtype_stack', 'scientificnotation'), $question->scientificnotation);
        $this->assertEquals(\get_config('qtype_stack', 'assumepositive'), $question->assumepositive);
        $this->assertEquals(\get_config('qtype_stack', 'assumereal'), $question->assumereal);
        $this->assertEquals(\get_config('qtype_stack', 'multiplicationsign'), $question->multiplicationsign);
        $this->assertEquals(\get_config('qtype_stack', 'sqrtsign'), $question->sqrtsign);
        $this->assertEquals(\get_config('qtype_stack', 'complexno'), $question->complexno);
        $this->assertEquals(\get_config('qtype_stack', 'logicsymbol'), $question->logicsymbol);
        $this->assertEquals(\get_config('qtype_stack', 'inversetrig'), $question->inversetrig);
        $this->assertEquals(\get_config('qtype_stack', 'matrixparens'), $question->matrixparens);
        $this->assertEquals(\get_config('qtype_stack', 'questionsimplify'), $question->questionsimplify);
        $this->assertEquals(0, $question->isbroken);

        $this->assertEquals(1, $question->prt1value);
        $this->assertEquals(1, $question->prt1autosimplify);
        $this->assertEquals(1, $question->prt1feedbackstyle);
        $this->assertEquals('', $question->prt1feedbackvariables);

        $this->assertEquals('', $question->prt1description[0]);
        $this->assertEquals('AlgEquiv', $question->prt1answertest[0]);
        $this->assertEquals('ans1', $question->prt1sans[0]);
        $this->assertEquals('ta1', $question->prt1tans[0]);
        $this->assertEquals(0, $question->prt1quiet[0]);
        $this->assertEquals('', $question->prt1testoptions[0]);
        $this->assertEquals('-1', $question->prt1truenextnode[0]);
        $this->assertEquals('prt1-1-T', $question->prt1trueanswernote[0]);
        $this->assertEquals(1, $question->prt1truescore[0]);
        $this->assertEquals('', $question->prt1truepenalty[0]);
        $this->assertEquals('=', $question->prt1truescoremode[0]);
        $this->assertEquals('', $question->prt1truefeedback[0]['text']);
        $this->assertEquals(FORMAT_HTML, $question->prt1truefeedback[0]['format']);
        $this->assertEquals('=', $question->prt1truescoremode[0]);
        $this->assertEquals('-1', $question->prt1falsenextnode[0]);
        $this->assertEquals('prt1-1-F', $question->prt1falseanswernote[0]);
        $this->assertEquals(0, $question->prt1falsescore[0]);
        $this->assertEquals('=', $question->prt1falsescoremode[0]);
        $this->assertEquals('', $question->prt1falsepenalty[0]);
        $this->assertEquals('', $question->prt1falsefeedback[0]['text']);
        $this->assertEquals(FORMAT_HTML, $question->prt1falsefeedback[0]['format']);
        $this->assertEquals(\get_config('qtype_stack', 'inputmustverify'), $question->ans1mustverify);
        $this->assertEquals(\get_config('qtype_stack', 'inputshowvalidation'), $question->ans1showvalidation);
        $this->assertEquals(\get_config('qtype_stack', 'inputinsertstars'), $question->ans1insertstars);
        $this->assertEquals(\get_config('qtype_stack', 'inputforbidfloat'), $question->ans1forbidfloat);
        $this->assertEquals(\get_config('qtype_stack', 'inputrequirelowestterms'), $question->ans1requirelowestterms);
        $this->assertEquals(\get_config('qtype_stack', 'inputcheckanswertype'), $question->ans1checkanswertype);
        $this->assertEquals(\get_config('qtype_stack', 'inputforbidwords'), $question->ans1forbidwords);
        $this->assertEquals(\get_config('qtype_stack', 'inputboxsize'), $question->ans1boxsize);
    }

    public function test_import_xml_default_emptygrade(): void {
        $xml = '<question type="stack">
                    <name>
                        <text>Default</text>
                    </name>
                    <defaultgrade>2</defaultgrade>
                </question>';
        if (class_exists('\core\xml_parser') && method_exists('\core\xml_parser', 'parse')) {
            $parser = new \core\xml_parser();
            $xmldata = $parser->parse($xml);
        } else {
            $xmldata = xmlize($xml);
        }

        $importer = new qformat_xml();
        $question = $importer->try_importing_using_qtypes($xmldata['question'], null, null, 'stack');
        $this->assertEquals(
            '<p>Default question</p><p>[[input:ans1]] [[validation:ans1]]</p>',
            $question->questiontext
        );
        $this->assertEquals(2, $question->defaultmark);
        $this->assertEquals(
            '[[feedback:prt1]]',
            $question->specificfeedback['text']
        );

        $this->assertEquals('AlgEquiv', $question->prt1answertest[0]);
        $this->assertEquals('algebraic', $question->ans1type);
    }

    public function test_import_xml_default_noinputblankspecific(): void {
        $xml = '<question type="stack">
                    <name>
                        <text>Default</text>
                    </name>
                    <questiontext>
                        <text>Question wording</text>
                    </questiontext>
                    <specificfeedback format="html">
                        <text></text>
                    </specificfeedback>
                    <defaultgrade>2</defaultgrade>
                </question>';
        if (class_exists('\core\xml_parser') && method_exists('\core\xml_parser', 'parse')) {
            $parser = new \core\xml_parser();
            $xmldata = $parser->parse($xml);
        } else {
            $xmldata = xmlize($xml);
        }

        $importer = new qformat_xml();
        $question = $importer->try_importing_using_qtypes($xmldata['question'], null, null, 'stack');
        $this->assertEquals(
            'Question wording',
            $question->questiontext
        );
        $this->assertEquals(0, $question->defaultmark);
        $this->assertEquals(
            '',
            $question->specificfeedback['text']
        );

        $this->assertEquals(null, $question->prt1answertest[0] ?? null);
        $this->assertEquals(null, $question->ans1type ?? null);
    }

    public function test_import_xml_default_inputblankspecific(): void {
        $xml = '<question type="stack">
                    <name>
                        <text>Default</text>
                    </name>
                    <questiontext>
                        <text>Question wording [[input:ans1]] [[validation:ans1]]</text>
                    </questiontext>
                    <specificfeedback format="html">
                        <text></text>
                    </specificfeedback>
                    <defaultgrade>2</defaultgrade>
                </question>';
        if (class_exists('\core\xml_parser') && method_exists('\core\xml_parser', 'parse')) {
            $parser = new \core\xml_parser();
            $xmldata = $parser->parse($xml);
        } else {
            $xmldata = xmlize($xml);
        }

        $importer = new qformat_xml();
        $question = $importer->try_importing_using_qtypes($xmldata['question'], null, null, 'stack');
        $this->assertEquals(
            'Question wording [[input:ans1]] [[validation:ans1]]',
            $question->questiontext
        );
        $this->assertEquals(2, $question->defaultmark);
        $this->assertEquals(
            '',
            $question->specificfeedback['text']
        );

        $this->assertEquals(null, $question->prt1answertest[0] ?? null);
        $this->assertEquals('algebraic', $question->ans1type);
    }

    public function test_import_xml_default_noinputnospecific(): void {
        $xml = '<question type="stack">
                    <name>
                        <text>Default</text>
                    </name>
                    <questiontext>
                        <text>Question wording</text>
                    </questiontext>
                    <defaultgrade>2</defaultgrade>
                </question>';
        if (class_exists('\core\xml_parser') && method_exists('\core\xml_parser', 'parse')) {
            $parser = new \core\xml_parser();
            $xmldata = $parser->parse($xml);
        } else {
            $xmldata = xmlize($xml);
        }

        $importer = new qformat_xml();
        $question = $importer->try_importing_using_qtypes($xmldata['question'], null, null, 'stack');
        $this->assertEquals(
            'Question wording',
            $question->questiontext
        );
        $this->assertEquals(0, $question->defaultmark);
        $this->assertEquals(
            '',
            $question->specificfeedback['text']
        );

        $this->assertEquals(null, $question->prt1answertest[0] ?? null);
        $this->assertEquals(null, $question->ans1type ?? null);
    }

    public function test_validate_fromform_validator_names_input(): void {
        // A validator or feedback option may not name an input (issue #2013).
        $this->resetAfterTest();
        $named = 'The validator option may not name an input: ans1.';

        $fromform = (array) test_question_maker::get_question_form_data('stack', 'test1');
        $fromform['ans1options'] = 'validator:validate_vars(ans1)';
        $errors = $this->qtype->validate_fromform($fromform, []);
        $this->assertStringContainsString($named, implode(' ', (array) ($errors['ans1options'] ?? [])));

        $fromform['ans1options'] = 'feedback:f([x, ans1])';
        $errors = $this->qtype->validate_fromform($fromform, []);
        $this->assertStringContainsString(
            'The feedback option may not name an input: ans1.',
            implode(' ', (array) ($errors['ans1options'] ?? []))
        );

        $fromform['ans1options'] = 'validator:validate_vars([x, v])';
        $errors = $this->qtype->validate_fromform($fromform, []);
        $this->assertStringNotContainsString('may not name an input', implode(' ', (array) ($errors['ans1options'] ?? [])));
    }

    public function test_validate_fromform_parsons_input_needs_block(): void {
        // A parsons input needs a [[parsons]] block naming it (issue #2015).
        $this->resetAfterTest();
        $missing = stack_string('parsonsinputnoblock', 'ans1');

        $fromform = (array) test_question_maker::get_question_form_data('stack', 'test1');
        $fromform['ans1type'] = 'parsons';
        $errors = $this->qtype->validate_fromform($fromform, []);
        $this->assertStringContainsString($missing, implode(' ', (array) ($errors['questiontext'] ?? [])));

        $fromform['questiontext']['text'] .= ' [[parsons input="ans1"]]{# stackjson_stringify(steps) #}[[/parsons]]';
        $errors = $this->qtype->validate_fromform($fromform, []);
        $this->assertStringNotContainsString($missing, implode(' ', (array) ($errors['questiontext'] ?? [])));
    }
}
