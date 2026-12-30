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

define('CLI_SCRIPT', true);

/**
 * Builds a `stack_require` library from its folder, `stack/contribsrc/<name>/`.
 *
 * Writes, regenerating each in full:
 * - `stack/contribsrc/<name>/<name>.stacklib`, the manifest;
 * - `stack/maxima/contrib/<name>.mac`, the whole library for `stack_include`, unless
 *   the library requires another, which `stack_include` could not bring in;
 * - `doc/en/CAS/ContribLibraries/<name>.md` and `index.md`, the documentation;
 * - the "ContribLibraries" section of `doc/meta_en.json`, the documentation's metadata.
 *
 * With `--src=<folder>` it builds a library kept elsewhere in the STACK tree, such
 * as the test fixtures, and writes only `<name>.stacklib` and `<name>.md` into that
 * folder.
 *
 * Run it from any directory: `php cli/contriblibbuilder.php <name>`.
 *
 * @package    qtype_stack
 * @copyright  2026 Aalto University.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/../stack/cas/contriblibrarytools.class.php');

$usage = <<<'EOT'
Builds a stack_require library.

Usage:
    php cli/contriblibbuilder.php <name>
    php cli/contriblibbuilder.php <name> --src=<folder>

<name> is the library name, and the name of its folder, stack/contribsrc/<name>/.

The folder holds:
    <name>.mac and any other .mac files: the library code;
    <name>_test.mac and any other _test.mac files, optional: tests kept apart
        from the code;
    <name>_intro.md, optional: the introduction to its documentation.

Files are read in this order: <name>.mac first, then the other code files in
alphabetical order; <name>_test.mac first, then the other test files in
alphabetical order. The order matters only for the preambles of several files,
which load in this order, and for stack/maxima/contrib/<name>.mac, which is the
code files concatenated in this order. To change the order, name the files.

Tests have one of two forms:
    s_test_case(simp) := ...;
        the definition form: put each test in the code, beside the function it
        tests, or in a _test.mac file. Each test has only what it requires.
        Tests are left out of stack/maxima/contrib/<name>.mac;
    s_test_case(expr, expected); s_test_case_simp(...); s_test_case_error(...);
        the call form, only in a _test.mac file: the whole file is kept as one
        script, run in order as stack/maxima/s_test_case.mac runs it.

A library that requires another is for stack_require only, and has no
stack/maxima/contrib/<name>.mac.

Options:
    --src=<folder>  build a library kept elsewhere in the STACK tree (for
                    example the test fixtures), writing only <name>.stacklib
                    and <name>.md into that folder
    -h, --help      print this help
EOT;

[$options, $unrecognised] = cli_get_params(
    ['help' => false, 'src' => ''],
    ['h' => 'help']
);
$args = array_values(array_filter($unrecognised, function ($a) {
    return strpos($a, '-') !== 0;
}));
$badoptions = array_values(array_filter($unrecognised, function ($a) {
    return strpos($a, '-') === 0;
}));
if ($options['help'] || count($args) !== 1 || count($badoptions) > 0) {
    echo $usage . "\n";
    exit($options['help'] ? 0 : 1);
}

$name = $args[0];
if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
    cli_error("The library name must match the pattern '^[a-zA-Z0-9_]+$'.");
}

$root = stack_cas_contrib_library_tools::stack_root();

try {
    if ($options['src'] !== '') {
        // A relative path is from the STACK folder: Moodle's set-up changes the working directory.
        $src = $options['src'];
        $dir = realpath(strpos($src, '/') === 0 ? $src : $root . '/' . $src);
        if ($dir === false) {
            cli_error('No such folder: ' . $options['src']);
        }
        $files = stack_cas_contrib_library_tools::library_files($name, $dir);
        $manifest = stack_cas_contrib_library_tools::build_manifest($files);
        $outputs = [
            $dir . '/' . $name . '.stacklib' => stack_cas_contrib_library_tools::manifest_json($manifest),
            $dir . '/' . $name . '.md' => stack_cas_contrib_library_tools::build_documentation($name, $files),
        ];
    } else {
        $outputs = [];
        foreach (stack_cas_contrib_library_tools::build_library($name) as $path => $content) {
            $outputs[$root . '/' . $path] = $content;
        }
        $manifest = json_decode($outputs[$root . '/stack/contribsrc/' . $name . '/' . $name . '.stacklib'], true);
    }
} catch (stack_exception $e) {
    cli_error($e->getMessage());
}

foreach ($outputs as $path => $content) {
    if ($content === null) {
        // The library requires another, so it has no file for `stack_include`.
        $rel = substr($path, strlen($root) + 1);
        $others = implode(', ', stack_cas_contrib_library_tools::required_libraries($manifest));
        echo "Not written: $rel, because the library requires $others. Use stack_require.\n";
        if (is_file($path)) {
            if (strpos(file_get_contents($path), '/* Generated by cli/contriblibbuilder.php') === 0) {
                unlink($path);
                echo "Removed $rel, generated earlier.\n";
            } else {
                echo "Warning: $rel exists and was not generated. Questions may include it: " .
                    "remove it only if none do. The unit tests fail while it is there.\n";
            }
        }
        continue;
    }
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0777, true)) {
        cli_error('Cannot create the folder ' . dirname($path));
    }
    if (file_put_contents($path, $content) === false) {
        cli_error('Cannot write ' . $path);
    }
    echo 'Wrote ' . substr($path, strlen($root) + 1) . "\n";
}

// Calls that nothing accounts for: a missed dependency fails silently when a question runs.
$unresolved = stack_cas_contrib_library_tools::unresolved_report($manifest);
if (count($unresolved) > 0) {
    echo "\nWarning: these calls are not to an item of this library, a library named in an @require,\n" .
        "or a function STACK knows. Add an @require, an @external (a Maxima function STACK does not\n" .
        "list) or an @inert (a function deliberately left undefined), or fix the name.\n" .
        "The unit tests fail until every one is accounted for.\n";
    foreach ($unresolved as $line) {
        echo '    ' . $line . "\n";
    }
}
