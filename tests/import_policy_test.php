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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace qtype_stack;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/question/format/xml/format.php');
require_once(__DIR__ . '/fixtures/test_base.php');

/**
 * Initial XML import must reject authoring errors unless explicitly imported for repair.
 *
 * @package qtype_stack
 * @copyright 2026 Oleksandr Kulkov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \qtype_stack::import_from_xml
 * @covers \qtype_stack::save_question_options
 */
final class import_policy_test extends \qtype_stack_testcase {
    /**
     * Exercise the actual initial-upload pipeline, including the write stage.
     *
     * @dataProvider initial_import_cases
     * @param bool $stoponerror Whether authoring errors must abort the upload.
     * @param bool $valid Whether the XML contains its required validation placeholder.
     * @param bool $structural Whether the XML has duplicate input definitions.
     * @param bool $mixed Prepend a valid question to verify the whole upload is rejected.
     * @param string $prescribedmetadata Metadata supplied by the import.
     */
    public function test_initial_upload_policy(
        bool $stoponerror,
        bool $valid,
        bool $structural = false,
        bool $mixed = false,
        string $prescribedmetadata = ''
    ): void {
        global $DB, $PAGE;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $PAGE->set_context($context);
        $PAGE->set_pagetype('question-bank-importquestions-import');
        $format = new \qformat_xml();
        $format->displayprogress = true;
        $format->setCategory($category);
        $format->setCourse($course);
        $format->setContexts([$context]);
        $format->setFilename($this->write_import_file($valid, $structural, $mixed, $prescribedmetadata));
        $format->setStoponerror($stoponerror);
        $before = $DB->count_records('question');
        $versions = $DB->count_records('question_versions');
        ob_start();
        try {
            try {
                $result = $format->importprocess();
                $exception = null;
            } catch (\stack_exception $error) {
                $result = false;
                $exception = $error;
            }
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if ($structural) {
            $this->assertNotNull($exception);
            $this->assertSame($before, $DB->count_records('question'));
            $this->assertSame($versions, $DB->count_records('question_versions'));
            return;
        }
        $this->assertNull($exception);
        if (!$valid && $stoponerror) {
            $this->assertFalse($result);
            $this->assertSame($before, $DB->count_records('question'));
            $this->assertSame($versions, $DB->count_records('question_versions'));
            $this->assertEmpty($format->questionids);
        } else {
            $this->assertTrue($result);
            $this->assertCount(1, $format->questionids);
            $id = reset($format->questionids);
            $this->assertEquals(
                'ready',
                $DB->get_field('question_versions', 'status', ['questionid' => $id])
            );
            $this->assertEquals(
                $valid ? 0 : 1,
                $DB->get_field('qtype_stack_options', 'isbroken', ['questionid' => $id])
            );

            $questionbankentryid = $DB->get_field(
                'question_versions',
                'questionbankentryid',
                ['questionid' => $id]
            );
            $questionversions = $DB->get_records(
                'question_versions',
                ['questionbankentryid' => $questionbankentryid],
                'version'
            );
            $metadata = json_decode($prescribedmetadata) ?: new \stdClass();
            $this->assertCount(1, $questionversions);
            $this->assertEquals(1, reset($questionversions)->version);
            $atlasmetadata = json_decode($DB->get_field(
                'qtype_stack_options',
                'prescribedmetadata',
                ['questionid' => $id]
            ));
            if (!empty($metadata->atlasId)) {
                $this->assertSame(
                    $prescribedmetadata,
                    $DB->get_field('qtype_stack_options', 'prescribedmetadata', ['questionid' => $id])
                );
            } else {
                $this->assertMatchesRegularExpression('/^ATLAS-/', $atlasmetadata->atlasId);
                $this->assertSame($metadata->source ?? null, $atlasmetadata->source ?? null);
                $this->assertSame([], $atlasmetadata->atlasIdHistory);
            }
        }
        if (!$valid) {
            $this->assertGreaterThan(0, $format->importerrors);
            $this->assertStringContainsString('[[validation:ans1]]', $output);
        }
    }

    /**
     * GitSync adds a subsequent version only when local Atlas metadata is missing.
     *
     * @dataProvider gitsync_import_cases
     * @param string $metadata Metadata supplied by the import.
     */
    public function test_gitsync_import_adds_missing_atlas_metadata_as_a_new_version(string $metadata): void {
        global $DB, $PAGE;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $PAGE->set_context($context);
        $PAGE->set_pagetype('webservice-rest-server');
        $oldrequest = $_REQUEST;
        $_REQUEST['wsfunction'] = 'qbank_gitsync_import_question';

        try {
            $format = new \qformat_xml();
            $format->setCategory($category);
            $format->setCourse($course);
            $format->setContexts([$context]);
            $format->setFilename($this->write_import_file(true, false, false, $metadata));
            $format->setStoponerror(true);
            ob_start();
            try {
                $this->assertTrue($format->importprocess());
            } finally {
                ob_end_clean();
            }
        } finally {
            $_REQUEST = $oldrequest;
        }

        $importedid = reset($format->questionids);
        $questionbankentryid = $DB->get_field(
            'question_versions',
            'questionbankentryid',
            ['questionid' => $importedid]
        );
        $questionversions = $DB->get_records(
            'question_versions',
            ['questionbankentryid' => $questionbankentryid],
            'version'
        );
        $importedmetadata = json_decode($metadata);
        if (!empty($importedmetadata->atlasId)) {
            $this->assertCount(1, $questionversions);
            $this->assertEquals(1, reset($questionversions)->version);
            $this->assertSame(
                $metadata,
                $DB->get_field('qtype_stack_options', 'prescribedmetadata', ['questionid' => $importedid])
            );
            return;
        }

        $this->assertCount(2, $questionversions);
        $importedversion = reset($questionversions);
        $atlasversion = end($questionversions);
        $this->assertEquals(1, $importedversion->version);
        $this->assertEquals(2, $atlasversion->version);
        $this->assertSame(
            $metadata,
            $DB->get_field('qtype_stack_options', 'prescribedmetadata', ['questionid' => $importedversion->questionid])
        );
        $atlasmetadata = json_decode($DB->get_field(
            'qtype_stack_options',
            'prescribedmetadata',
            ['questionid' => $atlasversion->questionid]
        ));
        $this->assertMatchesRegularExpression('/^ATLAS-/', $atlasmetadata->atlasId);
        $this->assertSame('NRW', $atlasmetadata->source);
        $this->assertSame([], $atlasmetadata->atlasIdHistory);
    }

    public function test_xml_editor_keeps_atlas_id_for_unmodified_question(): void {
        global $PAGE;

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $PAGE->set_context($context);
        $PAGE->set_pagetype('question-bank-importquestions-import');

        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setCourse($course);
        $format->setContexts([$context]);
        $format->setFilename(
            __DIR__ . '/../samplequestions/stacklibrary/Calculus-Refresher/CR_Diff_07/CR-Diff-07-implicit-1-a.xml'
        );
        $format->setStoponerror(true);
        ob_start();
        try {
            $this->assertTrue($format->importprocess());
        } finally {
            ob_end_clean();
        }

        $questionid = reset($format->questionids);
        $initialmetadata = json_decode(\question_bank::load_question_data($questionid)->options->prescribedmetadata);
        $this->assertNotEmpty($initialmetadata->atlasId);

        $exportformat = new \qformat_xml();
        // Match the XML editor's formatter setup. Moodle 4's XML exporter
        // needs the course when it prepares an export outside the export UI.
        $exportformat->setCourse($course);
        $exportformat->setCattofile(false);
        $exportformat->setContexttofile(false);
        $exportformat->setContextfromfile(false);
        $exportformat->setQuestions([\question_bank::load_question_data($questionid)]);
        $this->assertTrue($exportformat->exportpreprocess());
        // This export is only an intermediate XML fixture. The test's quiz-module
        // context is not the question-bank export UI context, so bypass its
        // capability check as the internal version exporter does.
        $xml = $exportformat->exportprocess(false);
        $importfile = make_request_directory() . '/unmodified-question.xml';
        file_put_contents($importfile, $xml);

        $PAGE->set_pagetype('question-type-stack-questionxmledit');
        $versionformat = new \qformat_xml();
        $versionformat->setCourse($course);
        $versionformat->setCattofile(false);
        $versionformat->setContexttofile(false);
        $versionformat->setContextfromfile(false);
        ob_start();
        try {
            $result = \qbank_importasversion\importer::import_file(
                $versionformat,
                \question_bank::load_question($questionid),
                $importfile
            );
        } finally {
            ob_end_clean();
        }
        $this->assertEmpty($result->error ?? '');

        [, $latestquestionid] = get_latest_question_version($questionid);
        $latestmetadata = json_decode(\question_bank::load_question_data($latestquestionid)->options->prescribedmetadata);
        $this->assertSame($initialmetadata->atlasId, $latestmetadata->atlasId);
        $this->assertSame($initialmetadata->atlasIdHistory, $latestmetadata->atlasIdHistory);
    }

    /**
     * A GitSync import with an Atlas ID retains its single imported version;
     * otherwise it creates a metadata version.
     *
     * @return array
     */
    public static function gitsync_import_cases(): array {
        return [
            'with supplied Atlas ID' => ['{"atlasId":"ATLAS-NRW-123","source":"NRW"}'],
            'without supplied Atlas ID' => ['{"source":"NRW"}'],
        ];
    }

    /**
     * Moodle question-bank imports preserve supplied IDs, whereas the XML editor
     * is an edit operation and rotates them.
     *
     * @dataProvider import_as_version_cases
     * @param string $pagetype Moodle page which initiated the import.
     * @param string $metadata Metadata supplied by the XML.
     * @param bool $preserveatlasid Whether the supplied Atlas ID must be retained.
     */
    public function test_import_as_version_atlas_metadata_policy(
        string $pagetype,
        string $metadata,
        bool $preserveatlasid
    ): void {
        global $DB, $PAGE;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $PAGE->set_context($context);
        $PAGE->set_pagetype('question-bank-importquestions-import');

        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setCourse($course);
        $format->setContexts([$context]);
        $format->setFilename($this->write_import_file(true, false, false));
        $format->setStoponerror(true);
        ob_start();
        try {
            $this->assertTrue($format->importprocess());
        } finally {
            ob_end_clean();
        }

        $questionid = reset($format->questionids);
        $PAGE->set_pagetype($pagetype);
        $versionformat = new \qformat_xml();
        $versionformat->setCourse($course);
        $versionformat->setCattofile(false);
        $versionformat->setContexttofile(false);
        $versionformat->setContextfromfile(false);
        $importfile = $this->write_import_file(true, false, false, $metadata);
        ob_start();
        try {
            $result = \qbank_importasversion\importer::import_file(
                $versionformat,
                \question_bank::load_question($questionid),
                $importfile
            );
        } finally {
            ob_end_clean();
        }
        // The importer returns STACK's save result. Import-as-version uses an
        // object for a successful save (and may include a non-fatal notice),
        // whereas other question types commonly return true.
        $this->assertEmpty($result->error ?? '');

        [, $latestquestionid] = get_latest_question_version($questionid);
        $questionbankentryid = $DB->get_field(
            'question_versions',
            'questionbankentryid',
            ['questionid' => $latestquestionid]
        );
        $this->assertCount(
            2,
            $DB->get_records('question_versions', ['questionbankentryid' => $questionbankentryid])
        );
        $storedmetadata = $DB->get_field(
            'qtype_stack_options',
            'prescribedmetadata',
            ['questionid' => $latestquestionid]
        );
        if ($preserveatlasid) {
            $this->assertSame($metadata, $storedmetadata);
        } else {
            $importedmetadata = json_decode($metadata) ?: new \stdClass();
            $atlasmetadata = json_decode($storedmetadata);
            $this->assertMatchesRegularExpression('/^ATLAS-/', $atlasmetadata->atlasId);
            $this->assertSame($importedmetadata->source ?? null, $atlasmetadata->source ?? null);
            $this->assertSame(
                empty($importedmetadata->atlasId) ? [] : [$importedmetadata->atlasId],
                $atlasmetadata->atlasIdHistory
            );
        }
    }

    /**
     * Data provider for import as version tests
     * @return array
     */
    public static function import_as_version_cases(): array {
        return [
            'question bank preserves supplied Atlas ID' => [
                'question-bank-importasversion-import',
                '{"atlasId":"ATLAS-NRW-123","source":"NRW"}',
                true,
            ],
            'question bank generates missing Atlas ID' => [
                'question-bank-importasversion-import',
                '{"source":"NRW"}',
                false,
            ],
            'XML editor rotates supplied Atlas ID' => [
                'question-type-stack-questionxmledit',
                '{"atlasId":"ATLAS-NRW-123","source":"NRW"}',
                false,
            ],
        ];
    }

    /**
     * Write a valid or deliberately invalid import fixture.
     *
     * @param bool $valid Include the required validation placeholder.
     * @param bool $structural Duplicate an input to create a structural failure.
     * @param bool $mixed Include a valid question before the invalid one.
     * @param string $prescribedmetadata Metadata to include in the question.
     * @return string Path to the XML fixture.
     */
    private function write_import_file(
        bool $valid,
        bool $structural,
        bool $mixed,
        string $prescribedmetadata = ''
    ): string {
        $xml = '<quiz><question type="stack"><name><text>Initial upload</text></name>
            <questiontext format="html"><text>[[input:ans1]]' .
            ($valid ? ' [[validation:ans1]]' : '') . '</text></questiontext>
            <questionvariables><text>ta1:[[1,true],[2,false]];</text></questionvariables>
            <specificfeedback format="html"><text></text></specificfeedback>
            <questionnote><text>Dropdown choice</text></questionnote>
            <input><name>ans1</name><type>dropdown</type><tans>ta1</tans>
            <mustverify>0</mustverify><showvalidation>0</showvalidation></input>
            ' . ($prescribedmetadata === '' ? '' : '<prescribedmetadata>' . $prescribedmetadata . '</prescribedmetadata>') . '
            </question></quiz>';
        if ($mixed) {
            $validquestion = str_replace(
                '[[input:ans1]]',
                '[[input:ans1]] [[validation:ans1]]',
                substr($xml, strlen('<quiz>'), -strlen('</quiz>'))
            );
            $xml = str_replace('<quiz>', '<quiz>' . $validquestion, $xml);
        }
        if ($structural) {
            preg_match('~<input>.*?</input>~s', $xml, $match);
            $xml = str_replace('</question>', $match[0] . '</question>', $xml);
        }
        $file = make_request_directory() . '/initial.xml';
        file_put_contents($file, $xml);
        return $file;
    }

    /**
     * Upload policy and validity combinations.
     *
     * @return array
     */
    public static function initial_import_cases(): array {
        return [
            'invalid default' => [true, false],
            'invalid explicit repair import' => [false, false],
            'valid default' => [true, true],
            'valid with override' => [false, true],
            'valid with source metadata but no Atlas ID' => [true, true, false, false, '{"source":"NRW"}'],
            'valid with supplied Atlas ID' => [true, true, false, false, '{"atlasId":"ATLAS-NRW-123","source":"NRW"}'],
            'structural errors cannot be forced' => [false, true, true],
            'mixed upload rejected before first write' => [true, false, false, true],
        ];
    }
}
