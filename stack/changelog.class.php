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

defined('MOODLE_INTERNAL') || die();

/**
 * The change log for agents, agents/changelog.json: validation, release
 * stamping and rendering as human-readable release notes.
 *
 * It uses nothing from Moodle, so that cli/changelog.php can run without a
 * Moodle installation. Problems are thrown as standard PHP exceptions.
 *
 * @package    qtype_stack
 * @copyright  2026 University of Edinburgh.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */
class stack_changelog {
    /** @var string[] The fields of an entry, in the order they are written. */
    const FIELDS = ['id', 'type', 'description', 'workaround', 'issue', 'version'];

    /** @var string[] The types of entry, in the order release notes list them. */
    const TYPES = ['change', 'feature', 'fix'];

    /** @var string The version of a change on the master branch, not yet in a release. Changes to
     * contributed Maxima code and CASText templates are fetched from master by contrib:// and
     * template://, so they are available before the release. */
    const MASTER = 'master';

    /** @var string The version of a change on the dev branch only, so in the next release. */
    const DEV = 'dev';

    /** @var string[] The versions of changes not yet released. */
    const UNRELEASED = [self::MASTER, self::DEV];

    /** @var string The argument of render_version() for the next release: every unreleased change. */
    const NEXT = 'next';

    /** @var string The URL of an issue, with %d for its number. */
    const ISSUEURL = 'https://github.com/maths/moodle-qtype_stack/issues/%d';

    /** @var array The decoded file. */
    protected $data;

    /**
     * Read a change log from a file.
     * @param string $path
     * @return stack_changelog
     */
    public static function from_file(string $path): stack_changelog {
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new RuntimeException('stack_changelog: cannot read ' . $path);
        }
        return self::from_json($json);
    }

    /**
     * Read a change log from a string.
     * @param string $json
     * @return stack_changelog
     */
    public static function from_json(string $json): stack_changelog {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new RuntimeException('stack_changelog: not valid JSON: ' . json_last_error_msg());
        }
        return new stack_changelog($data);
    }

    /**
     * Constructor.
     * @param array $data the decoded file.
     */
    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * The entries, as arrays.
     * @return array[]
     */
    public function get_changes(): array {
        return $this->data['changes'] ?? [];
    }

    /**
     * Check the file against its format.
     * @param int|null $pluginversion the plugin's $plugin->version, if known: no
     *     released entry may be newer.
     * @return string[] one message for each problem, empty if there are none.
     */
    public function validate(?int $pluginversion = null): array {
        $errors = [];
        if (!isset($this->data['changes']) || !is_array($this->data['changes'])) {
            return ['The file has no "changes" array.'];
        }
        $ids = [];
        foreach ($this->data['changes'] as $n => $entry) {
            $where = 'Entry ' . ($n + 1);
            if (!is_array($entry) || array_is_list($entry)) {
                $errors[] = "$where is not an object.";
                continue;
            }
            if (isset($entry['id']) && is_string($entry['id'])) {
                $where .= ' (' . $entry['id'] . ')';
            }
            $keys = array_keys($entry);
            foreach (array_diff(self::FIELDS, $keys) as $missing) {
                $errors[] = "$where has no \"$missing\".";
            }
            foreach (array_diff($keys, self::FIELDS) as $extra) {
                $errors[] = "$where has an unknown field \"$extra\".";
            }
            $id = $entry['id'] ?? null;
            if (!is_string($id) || !preg_match('~^[a-z0-9]+(-[a-z0-9]+)*$~', $id)) {
                $errors[] = "$where: the id must be lower case letters and digits, joined by hyphens.";
            } else if (isset($ids[$id])) {
                $errors[] = "$where: the id is used twice.";
            } else {
                $ids[$id] = true;
            }
            $type = $entry['type'] ?? null;
            if (!in_array($type, self::TYPES, true)) {
                $errors[] = "$where: the type must be one of " . implode(', ', self::TYPES) . '.';
            }
            if (!is_string($entry['description'] ?? null) || trim($entry['description']) === '') {
                $errors[] = "$where: the description must be a non-empty string.";
            }
            if (array_key_exists('workaround', $entry) && !is_string($entry['workaround'])) {
                $errors[] = "$where: the workaround must be a string, empty if there is none.";
            }
            if (array_key_exists('issue', $entry) && $entry['issue'] !== null &&
                    !(is_int($entry['issue']) && $entry['issue'] > 0)) {
                $errors[] = "$where: the issue must be a positive integer or null.";
            }
            $version = $entry['version'] ?? null;
            if (!is_string($version) || !($version === '' || in_array($version, self::UNRELEASED, true) ||
                    preg_match('~^\d{10}$~', $version))) {
                $errors[] = "$where: the version must be a ten-digit version number, \"master\", \"dev\" or empty.";
            } else if ($version === '' && $type !== 'fix') {
                $errors[] = "$where: only a fix can have an empty version (a known defect).";
            } else if ($pluginversion !== null && ctype_digit($version) && (int) $version > $pluginversion) {
                $errors[] = "$where: the version $version is newer than the plugin's $pluginversion.";
            }
        }
        return $errors;
    }

    /**
     * Give every unreleased entry, on master or dev, the version of a new release.
     * @param string $version the release's $plugin->version.
     * @return int the number of entries stamped.
     */
    public function stamp_release(string $version): int {
        if (!preg_match('~^\d{10}$~', $version)) {
            throw new InvalidArgumentException('stack_changelog: a release version has ten digits, not ' . $version);
        }
        foreach ($this->get_changes() as $entry) {
            if (ctype_digit($entry['version']) && $entry['version'] >= $version) {
                throw new InvalidArgumentException('stack_changelog: the entry ' . $entry['id'] .
                    ' already has version ' . $entry['version'] . ', not older than ' . $version);
            }
        }
        $count = 0;
        foreach ($this->data['changes'] as $n => $entry) {
            if (in_array($entry['version'], self::UNRELEASED, true)) {
                $this->data['changes'][$n]['version'] = $version;
                $count++;
            }
        }
        return $count;
    }

    /**
     * The file's text, in the form it is kept in the repository.
     * @return string
     */
    public function to_json(): string {
        return json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /**
     * The versions with entries, oldest first, then "master" and "dev" if any entry has them.
     * @return string[]
     */
    public function get_versions(): array {
        $versions = [];
        $unreleased = [];
        foreach ($this->get_changes() as $entry) {
            if (in_array($entry['version'], self::UNRELEASED, true)) {
                $unreleased[$entry['version']] = true;
            } else if ($entry['version'] !== '') {
                $versions[$entry['version']] = true;
            }
        }
        $versions = array_map('strval', array_keys($versions));
        sort($versions);
        foreach (self::UNRELEASED as $version) {
            if (isset($unreleased[$version])) {
                $versions[] = $version;
            }
        }
        return $versions;
    }

    /**
     * Release notes for one version, in the Markdown of
     * doc/en/Developer/Development_history.md.
     * @param string $version a version number, "master", "dev", or "next" for the next
     *     release: the changes on master and on dev.
     * @param string $heading the heading, such as "Version 4.16.0 (2026120100)", or none.
     * @param bool $known whether to list the known defects, the fixes not yet made.
     * @return string
     */
    public function render_version(string $version, string $heading = '', bool $known = true): string {
        $titles = [
            'change' => 'Changes which may need questions to be edited',
            'feature' => 'New features',
            'fix' => 'Fixes',
        ];
        $out = [];
        if ($heading !== '') {
            $out[] = '## ' . $heading;
            $out[] = '';
        }
        $versions = $version === self::NEXT ? self::UNRELEASED : [$version];
        foreach (self::TYPES as $type) {
            $entries = array_filter($this->get_changes(),
                fn($e) => $e['type'] === $type && in_array($e['version'], $versions, true));
            if ($entries) {
                $out[] = '__' . $titles[$type] . '.__';
                $out[] = '';
                $out = array_merge($out, $this->render_list($entries, $type === 'change'));
                $out[] = '';
            }
        }
        if ($known) {
            $entries = array_filter($this->get_changes(), fn($e) => $e['version'] === '');
            if ($entries) {
                $out[] = '__Known issues.__';
                $out[] = '';
                $out = array_merge($out, $this->render_list($entries, true));
                $out[] = '';
            }
        }
        if (!$out) {
            return '';
        }
        return implode("\n", $out);
    }

    /**
     * A numbered Markdown list of entries.
     * @param array[] $entries
     * @param bool $workarounds whether to give the workaround of each.
     * @return string[] the lines.
     */
    protected function render_list(array $entries, bool $workarounds): array {
        $lines = [];
        $n = 1;
        foreach ($entries as $entry) {
            $line = $n . '. ' . $entry['description'];
            if ($entry['issue'] !== null) {
                $line .= ' ([Issue #' . $entry['issue'] . '](' . sprintf(self::ISSUEURL, $entry['issue']) . ').)';
            }
            if ($workarounds && $entry['workaround'] !== '') {
                $line .= '  Workaround: ' . $entry['workaround'];
            }
            $lines[] = $line;
            $n++;
        }
        return $lines;
    }
}
