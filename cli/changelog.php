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
 * Check the change log for agents, agents/changelog.json, write it as
 * human-readable release notes, and stamp a release's version into it.
 *
 * Unlike the other scripts here, this one does not need Moodle: it only reads
 * and writes files in this checkout, so contributors, CI and release managers
 * can run it anywhere with `php cli/changelog.php`. It defines MOODLE_INTERNAL
 * itself, as the STACK API does, so that it can load the library class.
 *
 * @package    qtype_stack
 * @subpackage cli
 * @copyright  2026 University of Edinburgh.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
define('MOODLE_INTERNAL', true);
require_once(__DIR__ . '/../stack/changelog.class.php');

$usage = "Usage: php cli/changelog.php [options]

Check agents/changelog.json and write it as release notes, in the Markdown of
doc/en/Developer/Development_history.md. Moodle is not needed.

Options:
  --check             only check the file; exit status 1 if it has problems.
  --version=V         the notes for version V: a ten-digit version number,
                      'master' (on master, not yet released), 'dev' (on dev
                      only), or 'next' (the default): both, the next release.
  --heading=TEXT      start with '## TEXT', e.g. --heading='Version 4.16.0 (2026120100)'.
  --noknown           leave out the known issues (fixes not yet made).
  --all               the notes for every version, newest first.
  --release=V         part of the release process, on dev: give every
                      'master' and 'dev' entry the version V, the new
                      \$plugin->version, and rewrite the file.
  --file=PATH         another change log (default agents/changelog.json).
  -h, --help          this help.

Release process: before tagging, run --heading=... and put the result in
Development_history.md, then run --release=<\$plugin->version>.
";

// Options which take a value, and options which do not.
$withvalue = ['version', 'heading', 'release', 'file'];
$flags = ['help', 'check', 'noknown', 'all'];
$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '-h') {
        $arg = '--help';
    }
    if (!preg_match('~^--([a-z]+)(?:=(.*))?$~s', $arg, $m) ||
            !(in_array($m[1], $flags, true) && !isset($m[2]) || in_array($m[1], $withvalue, true) && isset($m[2]))) {
        fwrite(STDERR, "Unknown or malformed option: $arg\n\n" . $usage);
        exit(2);
    }
    $options[$m[1]] = $m[2] ?? true;
}
if (isset($options['help'])) {
    echo $usage;
    exit(0);
}
$file = $options['file'] ?? __DIR__ . '/../agents/changelog.json';

// The plugin's version number. version.php uses Moodle's constants, so read
// the number rather than loading the file.
$matches = [];
if (!preg_match('~\$plugin->version\s*=\s*(\d{10})\s*;~', file_get_contents(__DIR__ . '/../version.php'), $matches)) {
    fwrite(STDERR, "The plugin version was not found in version.php.\n");
    exit(1);
}
$pluginversion = (int) $matches[1];

try {
    $log = stack_changelog::from_file($file);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
// On the dev branch version.php is already ahead of the release, so a
// released entry may not exceed it.
$errors = $log->validate($pluginversion);
if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
if (isset($options['check'])) {
    echo count($log->get_changes()) . " entries, no problems.\n";
    exit(0);
}

if (isset($options['release'])) {
    try {
        $n = $log->stamp_release($options['release']);
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
    file_put_contents($file, $log->to_json());
    echo "$n entries now have version {$options['release']}.\n";
    exit(0);
}

if (isset($options['all'])) {
    $headings = [stack_changelog::MASTER => 'On master, not yet released',
        stack_changelog::DEV => 'On dev, not yet released'];
    foreach (array_reverse($log->get_versions()) as $version) {
        echo $log->render_version($version, $headings[$version] ?? "Version $version", false) . "\n";
    }
    echo $log->render_version('-', '', true);
    exit(0);
}

echo $log->render_version($options['version'] ?? stack_changelog::NEXT, $options['heading'] ?? '',
    !isset($options['noknown']));
