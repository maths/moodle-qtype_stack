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
 * Unit tests for `stack_require`, using the example libraries in
 * `tests/fixtures/stack_require/`, and the tests of every library in
 * `stack/contribsrc/`.
 *
 * As the example libraries are not present in the normal library store, this
 * will contain some duplication and overrides of the general library
 * unit testing setup.
 *
 * @package    qtype_stack
 * @copyright 2026 Aalto University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

namespace qtype_stack;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../stack/cas/contriblibrarytools.class.php');
require_once(__DIR__ . '/../stack/cas/keyval.class.php');
require_once(__DIR__ . '/../stack/cas/cassession2.class.php');
require_once(__DIR__ . '/../stack/cas/ast.container.class.php');

use qtype_stack_testcase;
use stack_cas_contrib_library_tools;
use stack_cas_keyval;
use stack_ast_container;
/**
 * Add description here.
 * @group qtype_stack
 * @group qtype_stack_require
 * @covers \qtype_stack
 */
final class stack_require_test extends qtype_stack_testcase {

    /**
     * A generated manifest must include transitive local dependencies.
     */
    public function test_generated_manifest_dependencies(): void {
        $address = 'genmanifest: generated-dependencies.mac';
        stack_cas_contrib_library_tools::generate_manifest($address, null, [
            'generated-dependencies.mac' => 'require_value:2; require_a(x):=x+require_value; ' .
                'require_b(x):=2*require_a(x);',
        ]);
        $kv = new stack_cas_keyval('stack_require("' . $address . '", ["require_b"]);');
        $this->assertTrue($kv->get_valid(), implode(', ', $kv->get_errors()));
        $session = $kv->get_session();
        $result = stack_ast_container::make_from_teacher_source('require_b(1)');
        $session->add_statement($result);
        $session->instantiate();
        $this->assertEquals('6', $result->get_value());
    }

    /**
     * Later require statements must not reset an already loaded dependency.
     */
    public function test_repeated_require_preserves_dependency(): void {
        $address = 'genmanifest: repeated-dependencies.mac';
        stack_cas_contrib_library_tools::generate_manifest($address, null, [
            'repeated-dependencies.mac' => 'require_value:2; require_a(x):=x+require_value; ' .
                'require_b(x):=2*require_a(x);',
        ]);
        $kv = new stack_cas_keyval(
            'stack_require("' . $address . '", ["require_a"]); require_value:5; ' .
            'stack_require("' . $address . '", ["require_b"]);'
        );
        $this->assertTrue($kv->get_valid(), implode(', ', $kv->get_errors()));
        $session = $kv->get_session();
        $result = stack_ast_container::make_from_teacher_source('require_b(1)');
        $session->add_statement($result);
        $session->instantiate();
        $this->assertEquals('12', $result->get_value());
    }

    /**
     * Loads the special lib1 and lib2 manifests from the special places.
     */
    public function get_manifests(): array {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [
            'lib1' => json_decode(file_get_contents(__DIR__ . '/fixtures/stack_require/lib1/lib1.stacklib'), true),
            'lib2' => json_decode(file_get_contents(__DIR__ . '/fixtures/stack_require/lib2/lib2.stacklib'), true),
        ];
        return $cache;
    }

    /**
     * Rebuilding each example library from its folder gives its committed manifest
     * and documentation, so the builder and the fixtures agree.
     */
    public function test_fixtures_up_to_date(): void {
        foreach (['lib1', 'lib2'] as $lib) {
            $dir = __DIR__ . '/fixtures/stack_require/' . $lib;
            $files = stack_cas_contrib_library_tools::library_files($lib, $dir);
            $manifest = stack_cas_contrib_library_tools::build_manifest($files);
            $this->assertEquals(
                file_get_contents($dir . '/' . $lib . '.stacklib'),
                stack_cas_contrib_library_tools::manifest_json($manifest),
                "Rebuild with: php cli/contriblibbuilder.php $lib --src=tests/fixtures/stack_require/$lib"
            );
            $this->assertEquals(
                file_get_contents($dir . '/' . $lib . '.md'),
                stack_cas_contrib_library_tools::build_documentation($lib, $files),
                "Rebuild with: php cli/contriblibbuilder.php $lib --src=tests/fixtures/stack_require/$lib"
            );
        }
    }

    /**
     * Library files are read in the documented order: `<name>.mac` first, then the
     * rest alphabetically, and the same for the tests.
     */
    public function test_library_file_order(): void {
        $files = stack_cas_contrib_library_tools::library_files('lib1', __DIR__ . '/fixtures/stack_require/lib1');
        $this->assertEquals(
            ['tests/fixtures/stack_require/lib1/lib1a.mac', 'tests/fixtures/stack_require/lib1/lib1b.mac'],
            array_keys($files['code'])
        );
        $this->assertEquals([], array_keys($files['tests']));
        $this->assertEquals(['tests/fixtures/stack_require/lib1/lib1_intro.md'], array_keys($files['intro']));
    }

    /**
     * The whole-library file for `stack_include` leaves out the tests written beside
     * the functions, each with its comment, and changes nothing else.
     */
    public function test_include_file_strips_tests(): void {
        $code = "/* Licence. */\ns_test_case(simp) := is(striplib_f(1)=2);\n\n" .
            "/** Adds one: é, ∞. */\nstriplib_f(x) := x+1; /* Kept. */\n\n" .
            "/* About the test; not the function. */\n" .
            "s_test_case(simp) := block([],\n    /* Inside; */\n    is(striplib_f(1)=2)\n);\n" .
            "s_test_case(simp) := is(\"a;b\"=\"a;b\")$\n\n" .
            "/** Doubles. */\nstriplib_g(x) := 2*x;\n";
        $expected = "/* Licence. */\n\n" .
            "/** Adds one: é, ∞. */\nstriplib_f(x) := x+1; /* Kept. */\n\n" .
            "/** Doubles. */\nstriplib_g(x) := 2*x;\n";
        $this->assertEquals($expected, stack_cas_contrib_library_tools::strip_tests($code));

        // With no tests, not a character changes.
        $this->assertEquals($expected, stack_cas_contrib_library_tools::strip_tests($expected));

        // A test at the end of the file.
        $this->assertEquals("striplib_f(x):=x;\n", stack_cas_contrib_library_tools::strip_tests(
            "striplib_f(x):=x;\n\n/* Last. */\ns_test_case(simp):=true;\n"));

        $files = ['code' => ['striplib.mac' => $code], 'tests' => [], 'intro' => []];
        $manifest = stack_cas_contrib_library_tools::build_manifest($files);
        $this->assertCount(3, $manifest['tests']);
        $include = stack_cas_contrib_library_tools::build_include_file('striplib', $files, $manifest);
        $this->assertStringEndsWith("*/\n" . $expected, $include);
    }

    /**
     * A comment before a test belongs to the test: its annotations do not reach the
     * next definition.
     */
    public function test_comment_before_test_is_not_the_next_items(): void {
        $manifest = stack_cas_contrib_library_tools::generate_manifest('genmanifest: tcomment.mac', null, [
            'tcomment.mac' => "tcomment_f(x):=x;\n/* @require otherlib/otherlib_f */\n" .
                "s_test_case(simp):=is(tcomment_f(1)=1);\ntcomment_g(x):=x;\n",
        ]);
        $this->assertEquals([], $manifest['contents']['tcomment_g']['requires']);
    }

    /**
     * A library that requires another has no whole-library file, since `stack_include`
     * could not bring in the other. A requirement of a test alone does not count.
     */
    public function test_no_include_file_with_requirements(): void {
        $files = stack_cas_contrib_library_tools::library_files('lib1', __DIR__ . '/fixtures/stack_require/lib1');
        $manifest = stack_cas_contrib_library_tools::build_manifest($files);
        $this->assertEquals(['lib2'], stack_cas_contrib_library_tools::required_libraries($manifest));
        $this->assertNull(stack_cas_contrib_library_tools::build_include_file('lib1', $files, $manifest));

        $files = ['code' => ['reqtest.mac' => "reqtest_f(x):=x;\n" .
            "s_test_case(simp):=block([], /* @require lib2/lib2_fun2 */ is(reqtest_f(1)=1));\n"],
            'tests' => [], 'intro' => []];
        $manifest = stack_cas_contrib_library_tools::build_manifest($files);
        $this->assertEquals([], stack_cas_contrib_library_tools::required_libraries($manifest));
        $this->assertNotNull(stack_cas_contrib_library_tools::build_include_file('reqtest', $files, $manifest));
    }

    public function test_non_local_dependency(): void {
        /*
         * In this case lib1/lib1a_fun1 has a dependency present in lib2 which again depends on lib1.
         * Will all relevant bits get loaded, when we only require in this style:
         *  `stack_require("lib1",["lib1a_fun1"])`
         *
         * Basically, if the item in the manifest states that it requires things from
         * another library then those will be fetched as long as the other library is
         * in the default place. In the test-case we use the override logic to provide
         * that library so that we do not need to look for it from that place.
         */ 
        list($code, $preamble, $loads) = stack_cas_contrib_library_tools::fetch_requirements(
            'lib1', self::get_manifests(), ['lib1a_fun1']
        );

        $this->assertTrue(isset($loads['lib2/lib2_fun2']), 'Must include the lib2 sourced item in the loads.');
        $this->assertTrue(isset($loads['lib1/lib1a_fun2']), 'Must include the lib1 item that the lib2 item needs in the loads.');
        $this->assertTrue(strpos($code, 'lib2_fun2(mode):=') !== false, 'Must include the definition for that lib2 item in the code.');

        // Then the equivalent session.
        $kv = new stack_cas_keyval($code . $preamble);
        $ses = $kv->get_session();

        // Add some test to it.
        $test1 = stack_ast_container::make_from_teacher_source("lib1a_fun1(true);");
        $ses->add_statement($test1);

        $ses->instantiate();

        $this->assertEquals('"1/fun1, 2/fun2, 1/fun2"', $test1->get_value(), 'Must have evaluated to the expected value.');
    }

    public function test_selective_preamble(): void {
        /*
         * In this case lib1/lib1a_value1 has a preamble texput rule from the lib1a.mac file.
         * The interesting thing is that lib1/lib1a_value1 = lib1/lib1b_value1 and as long as
         * we do not include anything from lib1a then the value from lib1b does not get that 
         * texput rule.
         *
         * Basically, a library preamble logic does not need to trigger for the whole library,
         * some parts may trigger different things, e.g., different cache population logic etc...
         */ 
        // `stack_require("lib1",["lib1a_value1"])`
        list($codea, $preamblea, $loadsa) = stack_cas_contrib_library_tools::fetch_requirements(
            'lib1', self::get_manifests(), ['lib1a_value1']
        );
        $this->assertTrue(isset($loadsa['lib1/lib1b_value1']), 'Must include the lib1b sourced item in the loads.');
        $this->assertTrue(strpos($preamblea, 'texput(') !== false, 'Must include texput in the preamble.');

        // Then the equivalent session.
        $kva = new stack_cas_keyval($codea . $preamblea);
        $sesa = $kva->get_session();

        // Add some test to it.
        $test1 = stack_ast_container::make_from_teacher_source("tex1(lib1a_value1);");
        $sesa->add_statement($test1);

        $sesa->instantiate();

        $this->assertEquals('"\\\\sqrt{2}"', $test1->get_value(), 'Must have evaluated to the expected value.');

        // `stack_require("lib1",["lib1b_value1"])`
        list($codeb, $preambleb, $loadsb) = stack_cas_contrib_library_tools::fetch_requirements(
            'lib1', self::get_manifests(), ['lib1b_value1']
        );
        $this->assertFalse(isset($loadsb['lib1/lib1a_value1']), 'Must not include the lib1a sourced item in the loads.');
        $this->assertTrue(strpos($preambleb, 'texput(') === false, 'Must not include texput in the preamble.');

        // Then the equivalent session.
        $kvb = new stack_cas_keyval($codeb . $preambleb);
        $sesb = $kvb->get_session();

        // Add some test to it.
        $test2 = stack_ast_container::make_from_teacher_source("tex1(lib1a_value1);");
        $sesb->add_statement($test2);

        $sesb->instantiate();

        $this->assertEquals('"{\\\\it lib1a\\\\_value}_{1}"', $test2->get_value(), 'Must have evaluated to the expected value.');
    }


    public function test_execute_example_tests(): void {
        /* 
         * The manifests of both "libs" include the extracted tests.
         * Those tests will be executed in a session with the minimal amount of 
         * other items, i.e., only the ones the test requires.
         */
        $manifests = self::get_manifests();
        $testsbyreqs = [];
        // Group by reqs.
        foreach ($manifests as $lib => $manifest) {
            foreach ($manifest['tests'] as $test) {
                if (isset($test['form']) && $test['form'] === 'calls') {
                    // A call-form test script runs on its own, in order.
                    $this->run_call_form_test($lib, $manifests, $test);
                    continue;
                }
                $reqs = [];
                foreach ($test['requires'] as $req) {
                    if (strpos($req, 'local/') === 0) {
                        $reqs[] = $lib . '/' . (explode('/', $req, 2)[1]);
                    } else {
                        $reqs[] = $req;
                    }
                }
                // Make sure the reqs are in the same order.
                asort($reqs);
                // Anotate the test for latter work.
                $test['lib'] = $lib;
                $reqs = implode(',', $reqs);
                if (isset($testsbyreqs[$reqs])) {
                    $testsbyreqs[$reqs][] = $test;
                } else {
                    $testsbyreqs[$reqs] = [$test];
                }
            }
        }

        // Note that this is not a generic way of running these tests.
        // The exampel libraries are small, so we do not need to break things into batches.
        // Should there be 50+ tests with the same requirements, things might be different.

        // For each group, run the tests in a session.
        foreach ($testsbyreqs as $tests) {
            $reqs = implode(' ', $tests[0]['requires']);
            $code = '';
            $preamble = '';
            if ($reqs !== '') {
                list($code, $preamble, $loads) = stack_cas_contrib_library_tools::fetch_scoped_requirements($tests[0]['lib'], $manifests, $reqs);
            }
            $kv = new stack_cas_keyval($code . $preamble);
            $this->assertTrue($kv->get_valid(), $tests[0]['src'] . ': ' . implode(', ', $kv->get_errors()));
            $ses = $kv->get_session();

            $testnames = [];
            $testresults = [];

            foreach ($tests as $test) {
                // First push the definition in.
                $ses->add_statement(stack_ast_container::make_from_teacher_source($test['code']));
                // Then the executions and keep track on which is which.
                $testnames[] = $test['src'] . ' simp:true';
                $ses->add_statement(stack_ast_container::make_from_teacher_source('simp:true'));
                $ast = stack_ast_container::make_from_teacher_source('s_test_case(true)');
                $testresults[] = $ast;
                $ses->add_statement($ast);

                $testnames[] = $test['src'] . ' simp:false';
                $ses->add_statement(stack_ast_container::make_from_teacher_source('simp:false'));
                $ast = stack_ast_container::make_from_teacher_source('s_test_case(false)');
                $testresults[] = $ast;
                $ses->add_statement($ast);
            }

            // Execute and check.
            $ses->instantiate();
            for ($i = 0; $i < count($testnames); $i++) {
                $this->assertEquals('true', $testresults[$i]->get_value(), $testnames[$i]);
            }
        }
    }

    public function test_execute_library_tests(): void {
        /* 
         * This will execute tests for all `.stacklib` libraries present in the expected place.
         */
        // First load the manifests.
        $manifests = [];
        foreach (glob(stack_cas_contrib_library_tools::contribsrc_dir() . '/*/*.stacklib') as $filename) {
            $libname = explode('/', $filename);
            $libname = $libname[count($libname) - 1];
            $libname = explode('.stacklib', $libname)[0];
            $manifests[$libname] = json_decode(file_get_contents($filename), true);
        }

        $testsbyreqs = [];
        // Group by reqs.
        foreach ($manifests as $lib => $manifest) {
            foreach ($manifest['tests'] as $test) {
                if (isset($test['form']) && $test['form'] === 'calls') {
                    // A call-form test script runs on its own, in order.
                    $this->run_call_form_test($lib, $manifests, $test);
                    continue;
                }
                $reqs = [];
                foreach ($test['requires'] as $req) {
                    if (strpos($req, 'local/') === 0) {
                        $reqs[] = $lib . '/' . (explode('/', $req, 2)[1]);
                    } else {
                        $reqs[] = $req;
                    }
                }
                // Make sure the reqs are in the same order.
                asort($reqs);
                // Anotate the test for latter work.
                $test['lib'] = $lib;
                $reqs = implode(',', $reqs);
                if (isset($testsbyreqs[$reqs])) {
                    $testsbyreqs[$reqs][] = $test;
                } else {
                    $testsbyreqs[$reqs] = [$test];
                }
            }
        }

        if (empty($testsbyreqs)) {
            // There is nothing to test, i.e., no contrib libraries...
            return;
        }

        // Check for excessively large groups.
        $splittedgroups = [];
        foreach ($testsbyreqs as $r => $tests) {
            if (count($tests) > 20) {
                // Note we do not use the key for the requirements... so we can simply modify it.
                $i = 0;
                foreach (array_chunk($tests, 20) as $chunk) {
                    $splittedgroups[$r . ' ' . $i] = $chunk;
                    $i = $i + 1;
                }
            } else {
                $splittedgroups[$r] = $tests;
            }
        }


        // For each group, run the tests in a session.
        foreach ($splittedgroups as $tests) {
            $reqs = implode(' ', $tests[0]['requires']);
            $code = '';
            $preamble = '';
            if ($reqs !== '') {
                list($code, $preamble, $loads) = stack_cas_contrib_library_tools::fetch_scoped_requirements($tests[0]['lib'], $manifests, $reqs);
            }
            $kv = new stack_cas_keyval($code . $preamble);
            $this->assertTrue($kv->get_valid(), $tests[0]['src'] . ': ' . implode(', ', $kv->get_errors()));
            $ses = $kv->get_session();

            $testnames = [];
            $testresults = [];

            foreach ($tests as $test) {
                // First push the definition in.
                $ses->add_statement(stack_ast_container::make_from_teacher_source($test['code']));
                // Then the executions and keep track on which is which.
                $testnames[] = $test['src'] . ' simp:true';
                $ses->add_statement(stack_ast_container::make_from_teacher_source('simp:true'));
                $ast = stack_ast_container::make_from_teacher_source('s_test_case(true)');
                $testresults[] = $ast;
                $ses->add_statement($ast);

                $testnames[] = $test['src'] . ' simp:false';
                $ses->add_statement(stack_ast_container::make_from_teacher_source('simp:false'));
                $ast = stack_ast_container::make_from_teacher_source('s_test_case(false)');
                $testresults[] = $ast;
                $ses->add_statement($ast);
            }

            // Execute and check.
            $ses->instantiate();
            for ($i = 0; $i < count($testnames); $i++) {
                $this->assertEquals('true', $testresults[$i]->get_value(), $testnames[$i]);
            }
        }
    }

    /**
     * Runs a call-form test script as `stack/maxima/s_test_case.mac` does: under
     * `simp:false`, every statement of the file in order, then each test call again,
     * in order, evaluated as a test.
     *
     * @param string $lib the library the test belongs to.
     * @param array $manifests the manifests to load requirements from.
     * @param array $test the test entry from the manifest.
     */
    private function run_call_form_test(string $lib, array $manifests, array $test): void {
        $code = '';
        $preamble = '';
        if (count($test['requires']) > 0) {
            [$code, $preamble, $loads] = stack_cas_contrib_library_tools::fetch_scoped_requirements(
                $lib, $manifests, implode(' ', $test['requires'])
            );
        }
        // The script's own `stack_randseed(n)`, which teachers' code may not call.
        $kv = new stack_cas_keyval("simp:false;\n" . $code . $preamble . "\n" . $test['code'], null,
            $test['seed'] ?? null);
        $this->assertTrue($kv->get_valid(), $test['src'] . ': ' . implode(', ', $kv->get_errors()));
        $ses = $kv->get_session();
        foreach ([
            's_test_case_eval(ex1, ex2):=ev(is(ex1=ex2))',
            's_test_case_eval_simp(ex1, ex2):=ev(is(ex1=ex2), simp)',
            's_test_case_eval_error(ex1, ex2):=ev(is(ex1=ex2))',
        ] as $definition) {
            $ses->add_statement(stack_ast_container::make_from_teacher_source($definition));
        }
        $results = [];
        foreach ($test['calls'] as $call) {
            $ast = stack_ast_container::make_from_teacher_source($call['code']);
            $results[] = [$ast, $call];
            $ses->add_statement($ast);
        }
        $ses->instantiate();
        foreach ($results as [$ast, $call]) {
            $this->assertEquals('true', $ast->get_value(), $call['src'] . ': ' . $call['code'] . ' ' . $ast->get_errors());
        }
    }

    /**
     * A `_test.mac` file of call-form tests becomes one test script in the manifest:
     * its statements in order, without `load(...)`, its calls renamed for evaluation,
     * and the library items it uses as requirements.
     */
    public function test_call_form_tests_in_manifest(): void {
        $address = 'genmanifest: callform.mac callform_test.mac';
        $manifest = stack_cas_contrib_library_tools::generate_manifest($address, null, [
            'callform.mac' => 'callform_f(x):=x+1; callform_g(x):=2*x;',
            'callform_test.mac' => "load(\"callform.mac\");\ncallform_v:2;\n" .
                "s_test_case(callform_v,2);\ns_test_case_simp(callform_f(callform_v),3);\n",
        ]);
        $this->assertCount(1, $manifest['tests']);
        $test = $manifest['tests'][0];
        $this->assertEquals('calls', $test['form']);
        $this->assertEquals(['local/callform_f'], $test['requires']);
        $this->assertStringNotContainsString('load(', $test['code']);
        $this->assertCount(2, $test['calls']);
        $this->assertStringStartsWith('s_test_case_eval(', $test['calls'][0]['code']);
        $this->assertStringStartsWith('s_test_case_eval_simp(', $test['calls'][1]['code']);
        $this->assertEquals('callform_test.mac: line 3', $test['calls'][0]['src']);
        // As in stack/maxima/s_test_case.mac, s_test_case compares without simplifying,
        // so arithmetic needs s_test_case_simp.
        // The test file contributes no items to the library.
        $this->assertArrayNotHasKey('callform_v', $manifest['contents']);
        // And the script runs and passes.
        $this->run_call_form_test('callform', ['callform' => $manifest], $test);
    }

    /**
     * Call-form tests belong in `_test.mac` files only.
     */
    public function test_call_form_tests_outside_test_file(): void {
        $this->expectException(\stack_exception::class);
        $this->expectExceptionMessage('must be in a _test.mac file');
        stack_cas_contrib_library_tools::generate_manifest('genmanifest: callcode.mac', null, [
            'callcode.mac' => 'callcode_f(x):=x+1; s_test_case(callcode_f(1),2);',
        ]);
    }

    /**
     * One test file uses one test form.
     */
    public function test_mixed_test_forms(): void {
        $this->expectException(\stack_exception::class);
        $this->expectExceptionMessage('mixes the two test forms');
        stack_cas_contrib_library_tools::generate_manifest('genmanifest: mixed.mac mixed_test.mac', null, [
            'mixed.mac' => 'mixed_f(x):=x+1;',
            'mixed_test.mac' => 's_test_case(mixed_f(1),2); s_test_case(simp):=is(mixed_f(1)=2);',
        ]);
    }

    /**
     * A test file with definition-form tests holds only tests.
     */
    public function test_definition_test_file_holds_only_tests(): void {
        $this->expectException(\stack_exception::class);
        $this->expectExceptionMessage('is not a test');
        stack_cas_contrib_library_tools::generate_manifest('genmanifest: deftests.mac deftests_test.mac', null, [
            'deftests.mac' => 'deftests_f(x):=x+1;',
            'deftests_test.mac' => 'deftests_helper:3; s_test_case(simp):=is(deftests_f(1)=2);',
        ]);
    }

    /**
     * Every library in `stack/contribsrc/` accounts for every function it calls: a
     * missed dependency would fail silently when a question runs.
     */
    public function test_contribsrc_libraries_resolve_all_calls(): void {
        foreach (glob(stack_cas_contrib_library_tools::contribsrc_dir() . '/*/*.stacklib') as $filename) {
            $manifest = json_decode(file_get_contents($filename), true);
            $this->assertEquals([], stack_cas_contrib_library_tools::unresolved_report($manifest),
                basename($filename) . ' calls functions nothing accounts for. Add an @require, an @external ' .
                'or an @inert, or fix the name, then rebuild with cli/contriblibbuilder.php.');
        }
    }

    /**
     * The check for unresolved calls: each way a call can be accounted for, and a
     * misspelt call reported.
     */
    public function test_unresolved_calls(): void {
        $address = 'genmanifest: unres.mac';
        $manifest = stack_cas_contrib_library_tools::generate_manifest($address, null, [
            'unres.mac' => "/* @external unres_external */\n" .
                "/**\n * A documented inert function.\n * @inertfunction[] unres_documented(x, y)\n */\n" .
                "unres_helper(x):=x+1;\n" .
                "unres_main(g, x, [k]) := block([loc, fn: lambda([y], y)],\n" .
                "  /* @require otherlib/otherlib_fn */\n" .
                "  /* @inert unres_inert */\n" .
                "  loc: lambda([h], h(1)),\n" .
                "  inner(z) := z,\n" .
                "  define(defined_fn(z), z),\n" .
                "  fn(2), g(x), loc(k), inner(3), defined_fn(4),\n" .
                "  unres_helper(x), otherlib_fn(x), unres_external(x), unres_inert(x), unres_documented(x, 1),\n" .
                "  expand(x), stack_validate_listofvars(x),\n" .
                "  expnad(x)\n" .
                ");\n",
        ]);
        // Only the misspelt call is reported.
        $this->assertEquals(['expnad'], $manifest['contents']['unres_main']['unresolved']);
        $this->assertArrayNotHasKey('unresolved', $manifest['contents']['unres_helper']);
        $this->assertEquals(['unres_main (unres.mac): expnad'],
            stack_cas_contrib_library_tools::unresolved_report($manifest));
    }

    /**
     * Unresolved calls in tests are reported too, and call-form scripts may call the
     * s_test_case functions and helpers they define themselves.
     */
    public function test_unresolved_calls_in_tests(): void {
        $address = 'genmanifest: unrest.mac unrest_test.mac';
        $manifest = stack_cas_contrib_library_tools::generate_manifest($address, null, [
            'unrest.mac' => 'unrest_f(x):=x+1;',
            'unrest_test.mac' => "unrest_helper(m):=m;\n" .
                "s_test_case(unrest_helper(unrest_f(1)),2);\n" .
                "s_test_case_simp(unrest_g(1),2);\n",
        ]);
        $this->assertEquals(['unrest_g'], $manifest['tests'][0]['unresolved']);
    }

    /**
     * Makes a library in a temporary folder used in place of `stack/contribsrc/`.
     * @param array $files file name => content, in the library's folder.
     * @param bool $manifest whether to build and write its manifest.
     * @return string the library's folder.
     */
    private function make_temporary_library(string $name, array $files, bool $manifest): string {
        $root = make_request_directory();
        mkdir($root . '/' . $name);
        foreach ($files as $file => $content) {
            file_put_contents($root . '/' . $name . '/' . $file, $content);
        }
        stack_cas_contrib_library_tools::set_contribsrc_dir($root);
        if ($manifest) {
            $built = stack_cas_contrib_library_tools::build_manifest(
                stack_cas_contrib_library_tools::library_files($name));
            file_put_contents($root . '/' . $name . '/' . $name . '.stacklib',
                stack_cas_contrib_library_tools::manifest_json($built));
            // Forget what was read while building.
            stack_cas_contrib_library_tools::set_contribsrc_dir($root);
        }
        return $root . '/' . $name;
    }

    /**
     * A question requiring a library: its warnings.
     * @param string $questionvariables
     * @return string the warnings, joined.
     */
    private function question_warnings(string $questionvariables): string {
        $q = \test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = $questionvariables;
        return implode(' ', $q->validate_warnings());
    }

    /**
     * Fresh, missing and stale manifests: the status, that the library loads either
     * way, and the warning when it is built from its sources.
     */
    public function test_manifest_status_and_fallback(): void {
        $this->resetAfterTest();
        $qv = 'stack_require("tmplib", ["tmplib_f"]); a:tmplib_f(2);';
        $warning = 'Library "tmplib" has no up-to-date manifest';
        $files = ['tmplib.mac' => "tmplib_f(x):=x+1;\n"];

        // Fresh: the manifest is used, no warning.
        $dir = $this->make_temporary_library('tmplib', $files, true);
        $this->assertEquals('current', stack_cas_contrib_library_tools::manifest_status('tmplib'));
        $kv = new stack_cas_keyval($qv);
        $this->assertTrue($kv->get_valid(), implode(', ', $kv->get_errors()));
        $this->assertStringNotContainsString($warning, $this->question_warnings($qv));

        // Stale: one source edited after the build.
        file_put_contents($dir . '/tmplib.mac', "tmplib_f(x):=x+2;\n");
        stack_cas_contrib_library_tools::set_contribsrc_dir(dirname($dir));
        $this->assertEquals('stale', stack_cas_contrib_library_tools::manifest_status('tmplib'));
        $manifest = stack_cas_contrib_library_tools::fetch_library('tmplib');
        $this->assertStringContainsString('x+2', $manifest['contents']['tmplib_f']['code']);
        $this->assertStringContainsString($warning, $this->question_warnings($qv));

        // Stale: a source file added after the build.
        file_put_contents($dir . '/tmplib.mac', "tmplib_f(x):=x+1;\n");
        file_put_contents($dir . '/tmplib_extra.mac', "tmplib_g(x):=x;\n");
        stack_cas_contrib_library_tools::set_contribsrc_dir(dirname($dir));
        $this->assertEquals('stale', stack_cas_contrib_library_tools::manifest_status('tmplib'));

        // Missing: built from the sources.
        unlink($dir . '/tmplib.stacklib');
        stack_cas_contrib_library_tools::set_contribsrc_dir(dirname($dir));
        $this->assertEquals('missing', stack_cas_contrib_library_tools::manifest_status('tmplib'));
        $kv = new stack_cas_keyval($qv);
        $this->assertTrue($kv->get_valid(), implode(', ', $kv->get_errors()));
        $this->assertStringContainsString($warning, $this->question_warnings($qv));

        // No folder at all.
        $this->assertEquals('nofolder', stack_cas_contrib_library_tools::manifest_status('nosuchlib'));
        $this->assertFalse(stack_cas_contrib_library_tools::fetch_library('nosuchlib'));

        stack_cas_contrib_library_tools::set_contribsrc_dir(null);
    }

    /**
     * A library that cannot be built from its sources is an error, not a warning, and
     * so is a library or an item that does not exist.
     */
    public function test_failed_build_is_an_error(): void {
        $this->make_temporary_library('tmpbad', ['tmpbad.mac' => "tmpbad_f(x):=x+;\n"], false);
        $kv = new stack_cas_keyval('stack_require("tmpbad", ["tmpbad_f"]);');
        $this->assertFalse($kv->get_valid());
        $this->assertStringContainsString('stack_require: error', implode(', ', $kv->get_errors()));

        $kv = new stack_cas_keyval('stack_require("nosuchlib", ["f"]);');
        $this->assertFalse($kv->get_valid());
        $this->assertStringContainsString('Failed to load library nosuchlib', implode(', ', $kv->get_errors()));

        $this->make_temporary_library('tmpgood', ['tmpgood.mac' => "tmpgood_f(x):=x;\n"], true);
        $kv = new stack_cas_keyval('stack_require("tmpgood", ["tmpgood_nosuch"]);');
        $this->assertFalse($kv->get_valid());
        $this->assertStringContainsString('Failed to find requirement from library tmpgood/tmpgood_nosuch',
            implode(', ', $kv->get_errors()));

        stack_cas_contrib_library_tools::set_contribsrc_dir(null);
    }

    /**
     * Every library in `stack/contribsrc/` has a manifest, a whole-library file and
     * documentation that match what the builder would write now.
     */
    public function test_contribsrc_outputs_up_to_date(): void {
        foreach (glob(stack_cas_contrib_library_tools::contribsrc_dir() . '/*', GLOB_ONLYDIR) as $dir) {
            $name = basename($dir);
            $this->assertEquals([], stack_cas_contrib_library_tools::stale_outputs($name),
                "Library $name: these files are stale or edited by hand. " .
                "Rebuild with: php cli/contriblibbuilder.php $name");
        }
    }

    /**
     * The staleness check fails when a source is edited without rebuilding, or a
     * generated file edited by hand, and passes after rebuilding.
     */
    public function test_stale_outputs_detected(): void {
        $root = make_request_directory();
        $src = $root . '/stack/contribsrc';
        mkdir($src . '/tmplib', 0777, true);
        file_put_contents($src . '/tmplib/tmplib.mac', "/** Adds one. */\ntmplib_f(x):=x+1;\n");
        $rebuild = function () use ($root, $src) {
            stack_cas_contrib_library_tools::set_contribsrc_dir($src);
            foreach (stack_cas_contrib_library_tools::build_library('tmplib') as $path => $content) {
                if ($content === null) {
                    continue;
                }
                if (!is_dir(dirname($root . '/' . $path))) {
                    mkdir(dirname($root . '/' . $path), 0777, true);
                }
                file_put_contents($root . '/' . $path, $content);
            }
        };

        $rebuild();
        $this->assertEquals([], stack_cas_contrib_library_tools::stale_outputs('tmplib', $root));

        // A source edited without rebuilding.
        file_put_contents($src . '/tmplib/tmplib.mac', "/** Adds two. */\ntmplib_f(x):=x+2;\n");
        stack_cas_contrib_library_tools::set_contribsrc_dir($src);
        $this->assertEquals([
            'stack/contribsrc/tmplib/tmplib.stacklib',
            'stack/maxima/contrib/tmplib.mac',
            'doc/en/CAS/ContribLibraries/tmplib.md',
        ], stack_cas_contrib_library_tools::stale_outputs('tmplib', $root));

        $rebuild();
        $this->assertEquals([], stack_cas_contrib_library_tools::stale_outputs('tmplib', $root));

        // A generated file edited by hand.
        file_put_contents($root . '/stack/maxima/contrib/tmplib.mac', "tmplib_f(x):=x+3;\n");
        $this->assertEquals(['stack/maxima/contrib/tmplib.mac'],
            stack_cas_contrib_library_tools::stale_outputs('tmplib', $root));

        // Once the library requires another, a whole-library file left over is reported.
        file_put_contents($src . '/tmplib/tmplib.mac',
            "/**\n * Adds two.\n * @require otherlib/otherlib_f\n */\ntmplib_f(x):=x+2;\n");
        $rebuild();
        $this->assertEquals(['stack/maxima/contrib/tmplib.mac'],
            stack_cas_contrib_library_tools::stale_outputs('tmplib', $root));
        unlink($root . '/stack/maxima/contrib/tmplib.mac');
        $this->assertEquals([], stack_cas_contrib_library_tools::stale_outputs('tmplib', $root));
        $this->assertStringContainsString('`stack_require` only: it uses `otherlib`',
            file_get_contents($root . '/doc/en/CAS/ContribLibraries/index.md'));

        stack_cas_contrib_library_tools::set_contribsrc_dir(null);
    }

    /**
     * An item that uses another only inside `castext(...)` requires it, and no item
     * requires itself.
     */
    public function test_castext_dependencies(): void {
        $manifest = stack_cas_contrib_library_tools::generate_manifest('genmanifest: ctdeps.mac', null, [
            'ctdeps.mac' => "ctdeps_a(x):=x+1;\n" .
                "ctdeps_b(x):=castext(\"{@ctdeps_a(x)@} and {@ctdeps_b@}\");\n",
        ]);
        $this->assertEquals(['local/ctdeps_a'], $manifest['contents']['ctdeps_b']['requires']);
        $this->assertEquals([], $manifest['contents']['ctdeps_a']['requires']);
    }

    /**
     * A call-form script's `stack_randseed(n)` becomes the manifest's `seed`, and only
     * before any other statement.
     */
    public function test_call_form_seed(): void {
        $manifest = stack_cas_contrib_library_tools::generate_manifest('genmanifest: seeded.mac seeded_test.mac', null, [
            'seeded.mac' => 'seeded_f(x):=x+1;',
            'seeded_test.mac' => "load(\"seeded.mac\");\nstack_randseed(42);\ns_test_case_simp(seeded_f(1),2);\n",
        ]);
        $this->assertEquals(42, $manifest['tests'][0]['seed']);
        $this->assertStringNotContainsString('stack_randseed', $manifest['tests'][0]['code']);

        $this->expectException(\stack_exception::class);
        $this->expectExceptionMessage('stack_randseed may only be called once');
        stack_cas_contrib_library_tools::generate_manifest('genmanifest: seeded2.mac seeded2_test.mac', null, [
            'seeded2.mac' => 'seeded2_f(x):=x+1;',
            'seeded2_test.mac' => "s_test_case_simp(seeded2_f(1),2);\nstack_randseed(42);\n",
        ]);
    }

    /**
     * A test question whose variables include the whole of `rand_matrix`.
     * @param string $qv question variables after the include.
     * @param string $include the include statement.
     * @return \qtype_stack_question
     */
    private function rand_matrix_question(string $qv,
            string $include = 'stack_include("contribl://rand_matrix.mac");'): \qtype_stack_question {
        $q = \test_question_maker::make_question('stack', 'test0');
        $q->questionvariables = $include . "\n" . $qv;
        return $q;
    }

    /**
     * The suggestion warning for a question, or '' if there is none.
     * @param \qtype_stack_question $q
     * @return string
     */
    private function suggestion(\qtype_stack_question $q): string {
        foreach ($q->validate_warnings() as $warning) {
            if (strpos($warning, 'it could load just those items') !== false) {
                return $warning;
            }
        }
        return '';
    }

    /**
     * One item used in the question variables gives a line with that item alone: the
     * library's own dependencies are left to `stack_require`.
     */
    public function test_require_suggestion_question_variables(): void {
        foreach ([
            'stack_include("contribl://rand_matrix.mac");',
            'stack_include("contrib://rand_matrix.mac");',
            'stack_include_contrib("rand_matrix.mac");',
        ] as $include) {
            $q = $this->rand_matrix_question('M:rand_diagonalizable(3,2);', $include);
            $warning = $this->suggestion($q);
            $this->assertStringContainsString('rand_matrix.mac (uses 1 of its 19 items)', $warning, $include);
            $this->assertStringContainsString(
                s('stack_require("rand_matrix", ["rand_diagonalizable"]);'), $warning, $include);
        }
    }

    /**
     * Items used only in CASText, only in feedback variables, only in a PRT node,
     * or only as an input's validator, are each found.
     */
    public function test_require_suggestion_other_fields(): void {
        $q = $this->rand_matrix_question('a:1;');
        $q->questiontext .= ' {@rand_diag(2,2)@}';
        $this->assertStringContainsString(s('["rand_diag"]'), $this->suggestion($q));

        $q = $this->rand_matrix_question('a:1;');
        $property = new \ReflectionProperty($q->prts['firsttree'], 'feedbackvariables');
        $property->setValue($q->prts['firsttree'], 'fv:rand_triu(2,2);');
        $this->assertStringContainsString(s('["rand_triu"]'), $this->suggestion($q));

        $q = $this->rand_matrix_question('a:1;');
        $nodes = $q->prts['firsttree']->get_nodes();
        $nodes[0]->tans = 'rand_tril(2,2)';
        $q->prts['firsttree']->set_nodes($nodes);
        $this->assertStringContainsString(s('["rand_tril"]'), $this->suggestion($q));

        $q = $this->rand_matrix_question('a:1;');
        $nodes = $q->prts['firsttree']->get_nodes();
        $nodes[0]->truefeedback = 'See {@rand_perm_matrix(3)@}.';
        $q->prts['firsttree']->set_nodes($nodes);
        $this->assertStringContainsString(s('["rand_perm_matrix"]'), $this->suggestion($q));

        $q = $this->rand_matrix_question('a:1;');
        $q->inputs['ans1'] = \stack_input_factory::make('algebraic', 'ans1', '2', null,
            ['boxWidth' => 5, 'options' => 'validator:rand_orth']);
        $this->assertStringContainsString(s('["rand_orth"]'), $this->suggestion($q));
    }

    /**
     * An item the question defines itself is not suggested, and items come in
     * alphabetical order.
     */
    public function test_require_suggestion_own_definitions(): void {
        $q = $this->rand_matrix_question("rand_diag(m,n):=zeromatrix(m,n);\na:rand_diag(2,2);\n" .
            "b:rand_orth(2);\nc:rand_defective(3);");
        $this->assertStringContainsString(s('stack_require("rand_matrix", ["rand_defective", "rand_orth"]);'),
            $this->suggestion($q));
    }

    /**
     * An include whose items are never used gives the other message, and a library
     * with no folder in `stack/contribsrc/` gives no suggestion.
     */
    public function test_require_suggestion_unused_and_other_libraries(): void {
        $q = $this->rand_matrix_question('a:1;');
        $warnings = implode(' ', $q->validate_warnings());
        $this->assertStringContainsString('includes rand_matrix.mac but uses none of its items', $warnings);
        $this->assertEquals('', $this->suggestion($q));

        $q = $this->rand_matrix_question('a:de_aug(aug(ident(2),matrix([3],[4])));',
            'stack_include("contribl://matrix.mac");');
        $warnings = implode(' ', $q->validate_warnings());
        $this->assertEquals('', $this->suggestion($q));
        $this->assertStringNotContainsString('but uses none of its items', $warnings);
    }

    /**
     * Several libraries give one combined statement.
     */
    public function test_require_line_several_libraries(): void {
        $this->assertEquals('stack_require("rand_matrix", ["rand_diag", "rand_orth"], "other", ["other_f"]);',
            stack_cas_contrib_library_tools::require_line([
                'rand_matrix' => ['items' => ['rand_diag', 'rand_orth'], 'total' => 19],
                'unused' => ['items' => [], 'total' => 3],
                'other' => ['items' => ['other_f'], 'total' => 2],
            ]));
    }

    /**
     * The suggested line, pasted in place of the include, gives the same question:
     * the same values for the same seed, and no warning.
     */
    public function test_require_suggestion_pasted(): void {
        $qv = "M:rand_diagonalizable(3,2);\nO:rand_orth(3);\nta:M;";
        $q = $this->rand_matrix_question($qv);
        $line = 'stack_require("rand_matrix", ["rand_diagonalizable", "rand_orth"]);';
        $this->assertStringContainsString(s($line), $this->suggestion($q));

        $pasted = $this->rand_matrix_question($qv, $line);
        $this->assertEquals('', $this->suggestion($pasted));
        $this->assertStringNotContainsString('rand_matrix', implode(' ', $pasted->validate_warnings()));

        foreach ([3, 17] as $seed) {
            $a = $this->rand_matrix_question($qv);
            $a->start_attempt(new \question_attempt_step(), $seed);
            $b = $this->rand_matrix_question($qv, $line);
            $b->start_attempt(new \question_attempt_step(), $seed);
            $this->assertEquals([], $a->runtimeerrors ?? []);
            $this->assertEquals([], $b->runtimeerrors ?? []);
            $this->assertStringContainsString('M:matrix(', $a->get_question_session_keyval_representation());
            $this->assertEquals($a->get_question_session_keyval_representation(),
                $b->get_question_session_keyval_representation());
        }
    }
}
