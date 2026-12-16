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

namespace qtype_stack;

use advanced_testcase;
use stack_changelog;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../stack/changelog.class.php');

/**
 * Tests of the change log for agents, agents/changelog.json.
 *
 * @package    qtype_stack
 * @copyright  2026 University of Edinburgh.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 * @group qtype_stack
 * @covers \stack_changelog
 */
final class changelog_test extends advanced_testcase {
    /**
     * A valid entry, with some fields replaced.
     * @param array $fields
     * @return array
     */
    private function entry(array $fields = []): array {
        return array_merge(['id' => 'an-entry', 'type' => 'fix', 'description' => 'Something.',
            'workaround' => '', 'issue' => null, 'version' => '2026101500'], $fields);
    }

    public function test_shipped_file_is_valid(): void {
        $plugin = new \stdClass();
        require(__DIR__ . '/../version.php');
        $log = stack_changelog::from_file(__DIR__ . '/../agents/changelog.json');
        $this->assertEquals([], $log->validate((int) $plugin->version));
        // The file is kept in the form the release step writes, so that step changes only versions.
        $this->assertEquals(file_get_contents(__DIR__ . '/../agents/changelog.json'), $log->to_json());
    }

    /**
     * Invalid entries, and the message each gives.
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'missing field' => [['workaround' => null], 'has no "workaround"', true],
            'extra field' => [['commit' => 'abc'], 'unknown field "commit"'],
            'id' => [['id' => 'Not_kebab'], 'the id must be'],
            'type' => [['type' => 'bug'], 'the type must be'],
            'description' => [['description' => ' '], 'the description must be'],
            'issue' => [['issue' => '1965'], 'the issue must be'],
            'version' => [['version' => '4.15.0'], 'the version must be'],
            'open feature' => [['type' => 'feature', 'version' => ''], 'only a fix can have an empty version'],
            'too new' => [['version' => '2099010100'], 'newer than the plugin'],
        ];
    }

    /**
     * Each invalid entry is reported.
     * @dataProvider invalid_provider
     * @param array $fields
     * @param string $message
     * @param bool $unset whether to remove the fields given rather than set them.
     */
    public function test_invalid(array $fields, string $message, bool $unset = false): void {
        $entry = $this->entry($unset ? [] : $fields);
        if ($unset) {
            $entry = array_diff_key($entry, $fields);
        }
        $errors = (new stack_changelog(['changes' => [$entry]]))->validate(2026111800);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString($message, $errors[0]);
    }

    public function test_duplicate_id(): void {
        $errors = (new stack_changelog(['changes' => [$this->entry(), $this->entry()]]))->validate();
        $this->assertEquals(['Entry 2 (an-entry): the id is used twice.'], $errors);
    }

    public function test_release_and_render(): void {
        $log = new stack_changelog(['changes' => [
            $this->entry(['id' => 'old', 'description' => 'Released before.']),
            $this->entry(['id' => 'new-feature', 'type' => 'feature', 'description' => 'A `new` thing.',
                'version' => 'master']),
            $this->entry(['id' => 'new-change', 'type' => 'change', 'description' => 'Behaves differently.',
                'workaround' => 'Accept both.', 'issue' => 12, 'version' => 'dev']),
            $this->entry(['id' => 'open', 'description' => 'Still broken.', 'workaround' => 'Avoid it.',
                'issue' => 34, 'version' => '']),
        ]]);
        $this->assertEquals(['2026101500', 'master', 'dev'], $log->get_versions());

        $expected = "## Version 9.9.9 (2026120100)\n\n" .
            "__Changes which may need questions to be edited.__\n\n" .
            "1. Behaves differently. ([Issue #12](https://github.com/maths/moodle-qtype_stack/issues/12).)" .
            "  Workaround: Accept both.\n\n" .
            "__New features.__\n\n" .
            "1. A `new` thing.\n\n" .
            "__Known issues.__\n\n" .
            "1. Still broken. ([Issue #34](https://github.com/maths/moodle-qtype_stack/issues/34).)" .
            "  Workaround: Avoid it.\n";
        $this->assertEquals($expected, $log->render_version('next', 'Version 9.9.9 (2026120100)'));

        $this->assertEquals("__New features.__\n\n1. A `new` thing.\n",
            $log->render_version('master', '', false));

        $this->assertEquals(2, $log->stamp_release('2026120100'));
        $this->assertEquals(['2026101500', '2026120100'], $log->get_versions());
        $this->assertEquals('', $log->get_changes()[3]['version']);
        $this->assertEquals([], $log->validate(2026120100));
    }

    public function test_release_must_be_newer(): void {
        $log = new stack_changelog(['changes' => [$this->entry()]]);
        $this->expectException(\InvalidArgumentException::class);
        $log->stamp_release('2026101500');
    }
}
