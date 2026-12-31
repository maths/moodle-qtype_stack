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

require_once(__DIR__ . '/../maximaparser/parser.options.class.php');
require_once(__DIR__ . '/../maximaparser/error.interpreter.class.php');
require_once(__DIR__ . '/../maximaparser/utils.php');
require_once(__DIR__ . '/castext2/utils.php');


/**
 * Set of tools for dealing with contrib libraries and their manifests.
 *
 * @package    qtype_stack
 * @copyright  2026 Aalto University.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */
class stack_cas_contrib_library_tools {

    /**
     * Fetches sources referred by a `genmanifest:` address, parses them and
     * produces a matching manifest, i.e., a dictionary with certain keys.
     * 
     * This does not build any documentation. See the CLI-tool for that.
     * 
     * Note! That `genmanifest:` addresses are meant for development time access
     * to newly constructed libraries, once ready one really should store that
     * manifest as a `.stacklib` file and refer to it using the normal require logic.
     *
     * Does automated requirement generation among the received code, i.e.,
     * a function `f` using function `g` in its body, and both being present
     * in the received code, will be interpreted to contain an inline
     * comment with the annotation `@require local/g`. `local` is the context
     * of the generated manifest, whatever the name of the actual library might
     * be does not matter. However, any library name must not be `local`.
     * 
     * Note that in the current model of libraries a function and an identifer
     * cannot share a name.
     * 
     * @param string a `genmanifest:` "address".
     * @param array optionally an array matching the `src` key in the result.
     * @param array optionally an array with the contents of those files, for 
     *      those cases where we run with different limitations...
     * @return a manifest or `false` if `src` hashes match
     */
    public static function generate_manifest(string $address, $oldhashes = null, $overridecontent = null) {
        static $cache = [];

        // With the content given, the address alone does not identify the result:
        // the same files, edited, must give a new manifest.
        $cachekey = $address;
        if ($overridecontent !== null) {
            $cachekey .= ' ' . sha1(serialize($overridecontent));
        }
        if (isset($cache[$cachekey])) {
            return $cache[$cachekey];
        }

        $results = [
            // We add metadata about the original files, for now just a hash.
            'src' => [],
            // For any named global variable or function, its initialisation or 
            // definition and a list of local or remote requirements.
            'contents' => [],
            // For all test cases found in the code the testcase and what local
            // functions it seems to rely on.
            'tests' => []
        ];

        // Strip the `genmanifest:` away and then explode things. No spaces in
        // component addresses, just between them.
        $parts = explode(' ', mb_substr($address, 12));
        $parts = array_map('trim', $parts);

        // Fetch the code and build the meta. Then check if we can abort...
        // Basically, maybe someone has a cached copy already.
        $code = [];
        foreach ($parts as $part) {
            if ($part !== '') {
                $src = false;
                if ($overridecontent !== null && isset($overridecontent[$part])) {
                    $src = $overridecontent[$part];
                } else {
                    $src = stack_fetch_included_content($part);
                }
                if ($src === false) {
                    throw new stack_exception('stack_cas_contrib_library_tools: could not fetch ' . $part);
                }
                $sha1 = sha1($src);
                $results['src'][$part] = ['sha1' => $sha1];
                $code[$part] = $src;
            }
        }
        if ($results['src'] == $oldhashes) {
            // Same content as someone expected.
            return false;
        }

        // Then identify the identifiers... we ignore redeclarations
        $identifiers = [];

        $po = stack_parser_options::get_cas_config();
        $po->dropcomments = false;
        $parser = $po->get_parser();


        foreach ($code as $part => $src) {
            $ast = null;
            try {
                $ast = $parser->parse($po->get_lexer($src));
            } catch (stack_maxima_parser_exception $e) {
                $ei = new stack_parser_error_interpreter($po);
                $errors = [];
                $notes = [];
                throw new stack_exception('stack_cas_contrib_library_tools: parsing error ' . $ei->interprete($e, $errors, $notes));
            }

            // A `_test.mac` file contributes only tests to the manifest, never items or preamble.
            $istestfile = substr($part, -9) === '_test.mac';
            $hascalltests = false;
            $hasdeftests = false;
            foreach ($ast->items as $item) {
                if (self::is_call_test($item)) {
                    $hascalltests = true;
                } else if (self::is_definition_test($item)) {
                    $hasdeftests = true;
                }
            }
            if ($hascalltests && !$istestfile) {
                throw new stack_exception('stack_cas_contrib_library_tools: ' . $part . ' calls s_test_case, ' .
                    's_test_case_simp or s_test_case_error. Tests in that form must be in a _test.mac file.');
            }
            if ($hascalltests && $hasdeftests) {
                throw new stack_exception('stack_cas_contrib_library_tools: ' . $part . ' mixes the two test forms, ' .
                    's_test_case(expr, expected) calls and s_test_case(simp) := ... definitions. Use one form per file.');
            }
            if ($istestfile && $hascalltests) {
                // Call-form tests, the form of STACK's older contrib libraries and of
                // `stack/maxima/s_test_case.mac`. The whole file is one test script, kept in
                // order: setup statements and random seeds matter to the tests after them.
                $results['tests'][] = self::call_test_script($part, $ast);
                continue;
            }
            if ($istestfile) {
                foreach ($ast->items as $item) {
                    if ($item instanceof MP_Statement && !self::is_definition_test($item)) {
                        throw new stack_exception('stack_cas_contrib_library_tools: ' . $part . ': line ' .
                            $item->position['start-line'] . ' is not a test. A _test.mac file with ' .
                            's_test_case(simp) := ... tests may contain only those tests.');
                    }
                }
            }

            // Keep track of any non variable/function definitions.
            $preamble = [];
            // There is an actual space in this identifier and it is an intentional one as natural identifiers will never have such a thing.
            $pname = 'preamble ' . $part;
            // All the bits present in this part will be made to require those if any are found.
            $partdefs = [];

            $prevcomment = null;
            foreach ($ast->items as $item) {
                if ($item instanceof MP_Statement) {
                    if ($item->statement instanceof MP_Operation && $item->statement->op === ':=') {
                        // Function definition or a test definition.
                        if ($item->statement->lhs->name->value === 's_test_case') {
                            // A comment before a test belongs to the test, not to the next definition.
                            $prevcomment = null;
                            $results['tests'][] = ['ast' => $item, 'src' => $part . ': line ' . $item->position['start-line']];
                        } else {
                            if ($prevcomment !== null) {
                                // Keep the previous top level comment around for processing.
                                $partdefs[$item->statement->lhs->name->value] = ['ast' => [$prevcomment, $item], 'requires' => []];
                                $prevcomment = null;
                            } else {
                                $partdefs[$item->statement->lhs->name->value] = ['ast' => [$item], 'requires' => []];
                            }
                        }
                    } elseif ($item->statement instanceof MP_Operation && $item->statement->op === ':') {
                        // Definition of a variable.
                        if ($prevcomment !== null) {
                            // Keep the previous top level comment around for processing.
                            $partdefs[$item->statement->lhs->value] = ['ast' => [$prevcomment, $item], 'requires' => []];
                            $prevcomment = null;
                        } else {
                            $partdefs[$item->statement->lhs->value] = ['ast' => [$item], 'requires' => []];
                        }
                    } else {
                        // Something for the preamble.
                        if ($prevcomment !== null) {
                            $preamble[] = $prevcomment;
                            $prevcomment = null;
                        }
                        $preamble[] = $item;
                    }
                } else if ($item instanceof MP_Comment) {
                    $prevcomment = $item;
                }
            }

            // If we had preamble, include it to all items of this part.
            if (count($preamble) > 0) {
                foreach ($partdefs as $key => $duh) {
                    $partdefs[$key]['requires'][] = 'local/' . $pname;
                }
                $results['contents'][$pname] = ['ast' => $preamble, 'requires' => []];
            }
            // Move the found id of this part to the manifest level.
            foreach ($partdefs as $id => $value) {
                $value['src'] = $part;
                $results['contents'][$id] = $value;
            }
        }

        // A filter for picking up annotations from comments.
        $ids = [];
        $commentfilter = function ($node) use (&$ids) {
            if ($node instanceof MP_Comment && $node->value !== '' && $node->value !== null) {
                // Should we have any require annotations.
                // "@require foo/bar" or even "@require foo/bar foo/baz foo/...".
                // Identifiers can have `%` but for now lets keep the library names clean.
                $matches = [];
                preg_match_all('#@require((\s+[a-zA-Z0-9_]+/[a-zA-Z0-9_%]+)+)#', $node->value, $matches);
                if (!empty($matches)) {
                    for ($i = 0; $i < count($matches[1]); $i++) {
                        $reqs = array_map('trim', explode(' ', $matches[1][$i]));
                        foreach ($reqs as $req) {
                            if ($req !== '') {
                                $ids[$req] = $req;
                            }
                        }
                    }
                }
            }
            return true;
        };

        // A filter for detecting usage inside CASText and to stop nested inclusions.
        // `$currentid` is the identifier being processed, so that it does not require
        // itself, or null when processing tests.
        $currentid = null;
        $deepreffilter = function ($node) use (&$ids, &$currentid, $results) {
            if ($node instanceof MP_FunctionCall) {
                if ($node->name->toString() === 'castext') {
                    // Compile and do usage check.
                    // Only the usage matters here, but blocks such as LaTeX injection
                    // need a context name for their error messages.
                    $compiled = castext2_parser_utils::compile(
                        $node->arguments[0]->value,
                        castext2_parser_utils::RAWFORMAT,
                        ['context' => 'library']
                    );
                    $used = maxima_parser_utils::variable_usage_finder($compiled);
                    foreach ($used['read'] as $key => $duh) {
                        if ($currentid !== $key && isset($results['contents'][$key])) {
                            $ids['local/' . $key] = 'local/' . $key;
                        }
                    }
                    foreach ($used['calls'] as $key => $duh) {
                        if ($currentid !== $key && isset($results['contents'][$key])) {
                            $ids['local/' . $key] = 'local/' . $key;
                        }
                    }
                } else if ($node->name->toString() === 'stack_include' || $node->name->toString() === 'stack_require') {
                    throw new stack_exception('stack_cas_contrib_library_tools: inclusion within inclusion, not allowed');
                }
            }
            return true;
        };

        // Names the library's author declares in any comment of any file, on the same line
        // as the annotation (or with `@inertfunction`, below): `@external` for
        // a function defined elsewhere (a Maxima function STACK does not list), `@inert`
        // for one deliberately left undefined, used as data. Either counts as resolved
        // throughout the library.
        $externals = [];
        foreach ($code as $src) {
            $matches = [];
            preg_match_all('#@(?:external|inert)(([ \t]+[a-zA-Z0-9_%]+)+)#', $src, $matches);
            foreach ($matches[1] as $list) {
                foreach (preg_split('/\s+/', trim($list)) as $name) {
                    $externals[$name] = true;
                }
            }
            // STACK's documentation annotation for an inert function, `@inertfunction[] name(args)`,
            // declares it too.
            preg_match_all('#@inertfunction\[[^\]]*\]\s*([a-zA-Z0-9_%]+)\s*\(#', $src, $matches);
            foreach ($matches[1] as $name) {
                $externals[$name] = true;
            }
        }
        // Every item of this library resolves a call to it.
        $resolvedbase = array_merge(array_fill_keys(array_keys($results['contents']), true), $externals);

        // Now that the local identifiers are known do local requirement identification.
        foreach ($results['contents'] as $id => $value) {
            $ids = [];
            $currentid = $id;
            $fakeast = new MP_Root($value['ast']);
            $fakeast->callbackRecurse($commentfilter);
            $fakeast->callbackRecurse($deepreffilter);

            // Pick the identifiers used with the normal tools.
            $used = maxima_parser_utils::variable_usage_finder($fakeast);
            foreach ($used['read'] as $key => $duh) {
                if ($id != $key && isset($results['contents'][$key])) {
                    $ids['local/' . $key] = 'local/' . $key;
                }
            }
            foreach ($used['calls'] as $key => $duh) {
                if ($id != $key && isset($results['contents'][$key])) {
                    $ids['local/' . $key] = 'local/' . $key;
                }
            }

            // Push identified ones to the output.
            $results['contents'][$id]['requires'] = array_merge($value['requires'], array_keys($ids));

            // Calls that nothing accounts for: a missed dependency fails silently at run time.
            $unresolved = self::unresolved_calls($fakeast,
                self::resolved_names($resolvedbase, $results['contents'][$id]['requires']));
            if (count($unresolved) > 0) {
                $results['contents'][$id]['unresolved'] = $unresolved;
            }

            // Then turn the AST back to code. TODO: can we store position data in advance, for errors?
            unset($results['contents'][$id]['ast']);
            $results['contents'][$id]['code'] = maxima_parser_utils::strip_comments($fakeast)->toString(['dealias' => false, 'nosemicolon' => false, 'nocomments' => true]);
        }

        // Also process the tests.
        $currentid = null;
        for ($i = 0; $i < count($results['tests']); $i++) {
            if (isset($results['tests'][$i]['form']) && $results['tests'][$i]['form'] === 'calls') {
                // A call-form test script: its requirements are those of the whole file.
                $ids = [];
                $fakeast = new MP_Root($results['tests'][$i]['ast']);
                $fakeast->callbackRecurse($commentfilter);
                $fakeast->callbackRecurse($deepreffilter);
                $used = maxima_parser_utils::variable_usage_finder($fakeast);
                foreach (['read', 'calls'] as $kind) {
                    foreach ($used[$kind] as $key => $duh) {
                        if (isset($results['contents'][$key])) {
                            $ids['local/' . $key] = 'local/' . $key;
                        }
                    }
                }
                $calls = [];
                foreach ($results['tests'][$i]['calls'] as $call) {
                    $code = maxima_parser_utils::strip_comments(new MP_Root([$call['ast']]))->toString(
                        ['dealias' => false, 'nosemicolon' => false, 'nocomments' => true]);
                    // Evaluate as `stack/maxima/s_test_case.mac` does.
                    $code = preg_replace('/^(\s*)s_test_case(_simp|_error)?\(/', '$1s_test_case_eval$2(', $code);
                    $calls[] = ['code' => trim($code), 'src' => $call['src']];
                }
                $unresolved = self::unresolved_calls($fakeast, self::resolved_names(
                    array_merge($resolvedbase, ['s_test_case' => true, 's_test_case_simp' => true,
                        's_test_case_error' => true]),
                    array_keys($ids)
                ));
                $seed = $results['tests'][$i]['seed'] ?? null;
                $results['tests'][$i] = [
                    'form' => 'calls',
                    'code' => maxima_parser_utils::strip_comments($fakeast)->toString(
                        ['dealias' => false, 'nosemicolon' => false, 'nocomments' => true]),
                    'calls' => $calls,
                    'requires' => array_keys($ids),
                    'src' => $results['tests'][$i]['src'],
                ];
                if ($seed !== null) {
                    $results['tests'][$i]['seed'] = $seed;
                }
                if (count($unresolved) > 0) {
                    $results['tests'][$i]['unresolved'] = $unresolved;
                }
                continue;
            }
            $ids = [];
            $fakeast = new MP_Root([$results['tests'][$i]['ast']]);
            $fakeast->callbackRecurse($commentfilter);
            $fakeast->callbackRecurse($deepreffilter);

            // Pick the identifiers used with the normal tools.
            $used = maxima_parser_utils::variable_usage_finder($fakeast);
            foreach ($used['read'] as $key => $duh) {
                if (isset($results['contents'][$key])) {
                    $ids['local/' . $key] = 'local/' . $key;
                }
            }
            foreach ($used['calls'] as $key => $duh) {
                if (isset($results['contents'][$key])) {
                    $ids['local/' . $key] = 'local/' . $key;
                }
            }

            $unresolved = self::unresolved_calls($fakeast, self::resolved_names($resolvedbase, array_keys($ids)));

            // TODO: this lacks the preamble requirement?
            $results['tests'][$i] = [
                'code' => maxima_parser_utils::strip_comments($fakeast)->toString(['dealias' => false, 'nosemicolon' => false]),
                'requires' => array_keys($ids),
                'src' => $results['tests'][$i]['src']
            ];
            if (count($unresolved) > 0) {
                $results['tests'][$i]['unresolved'] = $unresolved;
            }
        }

        // Duplicate definitions are a thing, we may wish to eliminate or remap them.
        // The key example for such things is the `stack_linear_algebra_declare(true);` call
        // in multiple component files of the original linear algebra library. While
        // items in all component files refer to their local call that is still the same
        // call so eliminating duplication makes the output cleaner.
        $dupes = [];
        foreach ($results['contents'] as $id => $value) {
            if (isset($dupes[$value['code']])) {
                $value2 = $results['contents'][$dupes[$value['code']]];
                if ($value2['requires'] == $value['requires']) {
                    // If the requirements are the same and the code is the same then it
                    // is the same and we can simply replace its code with blank and its
                    // requirements with the other one.
                    $results['contents'][$id]['code'] = '';
                    $results['contents'][$id]['requires'] = ['local/' . $dupes[$value['code']]];
                    // Its calls are reported once, on the item it duplicates.
                    unset($results['contents'][$id]['unresolved']);
                }
            } else {
                $dupes[$value['code']] = $id;
            }
        }


        $cache[$cachekey] = $results;
        // A later call with the address alone gets the latest result, as unit tests
        // rely on: they generate with given content, then `stack_require` the address.
        $cache[$address] = $results;

        return $results;
    }


    /** @var array manifests loaded or built in this request, by library name. */
    private static $librarycache = [];

    /** @var array the status of each library's manifest in this request, by library name. */
    private static $statuscache = [];

    /** @var string|null a folder to use in place of `stack/contribsrc/`, for unit tests. */
    private static $contribsrcoverride = null;

    /**
     * For unit tests: use another folder in place of `stack/contribsrc/`, or null to
     * go back to it. Clears what this request has cached about libraries.
     * @param string|null $dir the folder.
     */
    public static function set_contribsrc_dir(?string $dir): void {
        self::$contribsrcoverride = $dir === null ? null : rtrim($dir, '/');
        self::$librarycache = [];
        self::$statuscache = [];
    }

    /**
     * Whether a library's manifest is up to date with its sources: the same source
     * files, with the same SHA-1 as recorded in the manifest.
     * @param string $name the library name.
     * @return string `current`, `stale` (sources changed since the build), `missing`
     *      (sources but no manifest) or `nofolder` (no such library).
     */
    public static function manifest_status(string $name): string {
        if (isset(self::$statuscache[$name])) {
            return self::$statuscache[$name];
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
            throw new stack_exception('stack_cas_contrib_library_tools: bad libraryname ' . $name);
        }
        $dir = self::contribsrc_dir() . '/' . $name;
        if (!is_dir($dir)) {
            return self::$statuscache[$name] = 'nofolder';
        }
        $filename = $dir . '/' . $name . '.stacklib';
        if (!is_readable($filename)) {
            return self::$statuscache[$name] = 'missing';
        }
        $manifest = json_decode(file_get_contents($filename), true);
        $files = self::library_files($name);
        $current = [];
        foreach (array_merge($files['code'], $files['tests']) as $path => $content) {
            $current[$path] = ['sha1' => sha1($content)];
        }
        $recorded = $manifest['src'] ?? null;
        if (!is_array($recorded)) {
            return self::$statuscache[$name] = 'stale';
        }
        ksort($current);
        ksort($recorded);
        return self::$statuscache[$name] = ($current == $recorded) ? 'current' : 'stale';
    }

    /**
     * Loads a named library's manifest from `stack/contribsrc/<name>/`.
     *
     * If the manifest is missing, or older than its sources, the library is built
     * from its sources instead, so that a library being developed can be used at
     * once. That is slower, and `validate_warnings()` in `question.php` tells the
     * author. A build that fails throws, and `stack_require` reports it as an error.
     *
     * @param string the name of the library.
     * @return the manifest for that library or `false` should that library not be available.
     */
    public static function fetch_library(string $name) {
        if (isset(self::$librarycache[$name])) {
            return self::$librarycache[$name];
        }

        // Confirm that this is a library name and not an attempt to explore the filesystem.
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
            throw new stack_exception('stack_cas_contrib_library_tools: bad libraryname ' . $name);
        }

        switch (self::manifest_status($name)) {
            case 'nofolder':
                // TODO: try fetching from github?
                self::$librarycache[$name] = false;
                break;
            case 'current':
                $filename = self::contribsrc_dir() . '/' . $name . '/' . $name . '.stacklib';
                self::$librarycache[$name] = json_decode(file_get_contents($filename), true);
                break;
            default:
                // Missing or stale: build from the sources.
                self::$librarycache[$name] = self::build_manifest(self::library_files($name));
        }
        return self::$librarycache[$name];
    }

    /**
     * Fetches requirements and concatenates the output based on a manifest and a list of
     * required identifiers. Optionally, does not fetch items listed already loaded.
     * Will also return a list of loaded things.
     * @param string the name of the library.
     * @param array already fetched cache of manifests
     * @param array list of the identifiers of that manifest to fetch
     * @param array list of the identifiers that have already been collected
     * 
     * @return array with three elements if successful, first the concatenated code and second 
     *      being the concatenated preamble the third is a list of identifiers those 
     *      concatenations contain. If unsuccessful will contain an error message as the only
     *      element.
     */
    public static function fetch_requirements(string $libraryname, array $preloadedmanifests, array $required, $alreadyloaded = null): array {
        $manifest = false;
        if (!isset($preloadedmanifests[$libraryname])) {
            $manifest = self::fetch_library($libraryname);
        } else {
            $manifest = $preloadedmanifests[$libraryname];
        }
        if ($manifest === false) {
            return ['Failed to load library ' . $libraryname];
        }

        if (!isset($manifest['contents'])) {
            return ['The manifest for ' . $libraryname . ' lacks expected structure.'];
        }

        if (count($required) === 0) {
            return ['', '', []];
        }

        $extloaded = [];
        if ($alreadyloaded !== null) {
            $extloaded = $alreadyloaded;
        }
        $loaded = [];
        $edge = [];

        $result = '';

        // Note that "preamble", i.e., parts of the library that get executed on load needs
        // to be last.
        $preambles = '';

        // Start loading.
        foreach ($required as $req) {
            // These have no `local/` prefix these are raw requirements.
            if (!isset($manifest['contents'][$req])) {
                return ['Failed to find requirement from library ' . $libraryname . '/' . $req];
            }
            if (!isset($alreadyloaded[$libraryname . '/' . $req])) {
                // Note that preambles are not being directly loaded.
                $result = $manifest['contents'][$req]['code'] . "\n" . $result;
                $loaded[$libraryname . '/' . $req] = $libraryname . '/' . $req;
                foreach ($manifest['contents'][$req]['requires'] as $req2) {
                    $globalname = strpos($req2, 'local/') === 0 ? $libraryname . substr($req2, 5) : false;
                    if ($globalname !== false && !isset($extloaded[$globalname]) && !isset($loaded[$globalname])) {
                        // Local loaded with library name.
                        $edge[$globalname] = $globalname;
                    } else if ($globalname === false && !isset($extloaded[$req2]) && !isset($loaded[$req2])) {
                        // Non local loaded with other tools.
                        $edge[$req2] = $req2;
                    }
                }
            }
        }

        // Needed from elsewhere, keep a track of non manifest local references.
        $extreqs = [];

        // Then go and get all the requirements.
        while (!empty($edge)) {
            $newedge = [];
            foreach ($edge as $req) {
                if (isset($loaded[$req]) || isset($extloaded[$req])) {
                    continue;
                }
                list($lib, $id) = explode('/', $req, 2);
                if ($lib === $libraryname) {
                    // Local.
                    if (strpos($id, 'preamble ') === 0) {
                        $preambles = $preambles . "\n" . $manifest['contents'][$id]['code'];
                    } else {
                        $result = $manifest['contents'][$id]['code'] . "\n" . $result;
                    }
                    $loaded[$req] = $req;
                    foreach ($manifest['contents'][$id]['requires'] as $req2) {
                        $globalname = strpos($req2, 'local/') === 0 ? $libraryname . substr($req2, 5) : false;
                        if ($globalname !== false && !isset($extloaded[$globalname]) && !isset($loaded[$globalname])) {
                            // Local loaded with library name.
                            $newedge[$globalname] = $globalname;
                        } else if ($globalname === false && !isset($extloaded[$req2]) && !isset($loaded[$req2])) {
                            // Non local loaded with other tools.
                            $newedge[$req2] = $req2;
                        }
                    }
                } else {
                    // Remote.
                    if (!isset($extreqs[$lib])) {
                        $extreqs[$lib] = [];
                    }
                    $extreqs[$lib][$id] = $id;
                }
            }
            $edge = $newedge;
        }


        // Recurse the non locals.
        foreach ($extreqs as $lib => $reqs) {
            $res = self::fetch_requirements($lib, $preloadedmanifests, $reqs, array_merge($loaded, $extloaded));
            if (count($res) === 1) {
                // Error case.
                return $res;
            }
            $result = $res[0] . "\n" . $result;
            $preambles = $preambles . "\n" . $res[1];
            $loaded = array_merge($loaded, $res[2]);
        }

        return [$result, $preambles, $loaded];
    }

    /**
     * Fetch by scoped requirements. Produces the same as fetch_requirements but by parsing
     * requirements in the form `local/A lib1/B lib1/C`.
     * 
     * This version for the needs of unit-test execution, where the requirements are presentted
     * in this form.
     * @param string the name of the local library.
     * @param array already fetched cache of manifests
     * @param string the identifiers to load
     * @param array list of the identifiers that have already been collected
     * 
     * @return array with three elements if successful, first the concatenated code and second 
     *      being the concatenated preamble the third is a list of identifiers those 
     *      concatenations contain. If unsuccessful will contain an error message as the only
     *      element.
     */
    public static function fetch_scoped_requirements(string $locallibraryname, array $preloadedmanifests, string $required, $alreadyloaded = null): array {

        $extloaded = [];
        if ($alreadyloaded !== null) {
            $extloaded = $alreadyloaded;
        }

        $required = array_map('trim', explode(' ', $required));

        $extreqs = [];
        $locals = [];

        foreach ($required as $req) {
            if ($req === '') {
                continue;
            }
            list($lib, $req) = explode('/', $req, 2);
            if ($lib === $locallibraryname || $lib === 'local') {
                $locals[$req] = $req;
            } else {
                if (!isset($extreqs[$lib])) {
                    $extreqs[$lib] = [];
                } 
                $extreqs[$lib][$req] = $req;
            }
        }

        // First get the locals.
        $res = self::fetch_requirements($locallibraryname, $preloadedmanifests, $locals, $extloaded);
        if (count($res) === 1) {
            // Error case.
            return $res;
        }
        $result = $res[0];
        $preambles = $res[1];
        $loaded = $res[2];


        // Then expand for others.
        foreach ($extreqs as $lib => $reqs) {
            $res = self::fetch_requirements($lib, $preloadedmanifests, $reqs, array_merge($loaded, $extloaded));
            if (count($res) === 1) {
                // Error case.
                return $res;
            }
            $result = $res[0] . "\n" . $result;
            $preambles = $preambles . "\n" . $res[1];
            $loaded = array_merge($loaded, $res[2]);
        }

        return [$result, $preambles, $loaded];
    }

    /**
     * The names of functions STACK knows to exist, so that a library calling them
     * needs no `@require` or `@external`:
     * - every name with a `function` entry in STACK's security map;
     * - every function defined in STACK's own Maxima code, `stack/maxima/*.mac`
     *   (including `maximasrccompiled.mac`), and in its Lisp, `stack/maxima/*.lisp`.
     *   The security map alone is not enough: it lacks some of these.
     *
     * Maxima functions missing from both need an `@external` annotation, and functions
     * deliberately left undefined (inert functions, used as data) an `@inert` one.
     *
     * @return array the names, as keys.
     */
    public static function known_functions(): array {
        static $known = null;
        if ($known !== null) {
            return $known;
        }
        $known = [];
        $map = json_decode(file_get_contents(__DIR__ . '/security-map.json'), true);
        foreach ($map as $name => $features) {
            if (isset($features['function'])) {
                $known[$name] = true;
            }
        }
        foreach (glob(dirname(__DIR__) . '/maxima/*.mac') as $file) {
            $src = preg_replace('#/\*.*?\*/#s', '', file_get_contents($file));
            $matches = [];
            preg_match_all('/([A-Za-z_%][A-Za-z0-9_%]*)\s*\([^()]*\)\s*:?:=/', $src, $matches);
            foreach ($matches[1] as $name) {
                $known[$name] = true;
            }
            preg_match_all('/\bdefine\s*\(\s*([A-Za-z_%][A-Za-z0-9_%]*)\s*\(/', $src, $matches);
            foreach ($matches[1] as $name) {
                $known[$name] = true;
            }
        }
        foreach (glob(dirname(__DIR__) . '/maxima/*.lisp') as $file) {
            $matches = [];
            preg_match_all('/\((?:defun|defmfun|defmspec)\s+\$([A-Za-z0-9_%]+)/i',
                file_get_contents($file), $matches);
            foreach ($matches[1] as $name) {
                $known[strtolower($name)] = true;
            }
        }
        return $known;
    }

    /**
     * The names that resolve calls in one item: the library's own items and
     * `@external` names, plus the items it requires from other libraries.
     * @param array $base names as keys.
     * @param array $requires the item's requirements, `lib/name` or `local/name`.
     * @return array names as keys.
     */
    private static function resolved_names(array $base, array $requires): array {
        foreach ($requires as $req) {
            $parts = explode('/', $req, 2);
            if (count($parts) === 2) {
                $base[$parts[1]] = true;
            }
        }
        return $base;
    }

    /**
     * Lists the functions an item calls that nothing accounts for.
     *
     * A call is accounted for if the name is in `$resolved`, is known to STACK
     * (`known_functions()`), or is bound inside the item: a parameter of a function
     * it defines, a local of a `block`, an argument of a `lambda`, or a function it
     * defines itself. Bindings are collected over the whole item, not per scope:
     * a name bound anywhere in the item counts as bound throughout it.
     *
     * @param MP_Node $ast the item.
     * @param array $resolved names as keys.
     * @return array the unresolved names, sorted.
     */
    public static function unresolved_calls(MP_Node $ast, array $resolved): array {
        $bound = [];
        $calls = [];
        $bindlist = function ($node) use (&$bound) {
            if ($node instanceof MP_List) {
                foreach ($node->items as $item) {
                    if ($item instanceof MP_Identifier) {
                        $bound[$item->value] = true;
                    } else if ($item instanceof MP_Operation && $item->op === ':' &&
                            $item->lhs instanceof MP_Identifier) {
                        $bound[$item->lhs->value] = true;
                    } else if ($item instanceof MP_List) {
                        // A variable number of arguments, `[k]`.
                        foreach ($item->items as $sub) {
                            if ($sub instanceof MP_Identifier) {
                                $bound[$sub->value] = true;
                            }
                        }
                    }
                }
            }
        };
        $bindsignature = function ($call) use (&$bound, $bindlist) {
            // A definition's left-hand side `f(x, [k])`: f is defined, x and k are bound.
            if ($call instanceof MP_FunctionCall && $call->name instanceof MP_Identifier) {
                $bound[$call->name->value] = true;
                $bindlist(new MP_List($call->arguments));
            }
        };
        $ast->callbackRecurse(function ($node) use (&$calls, $bindlist, $bindsignature) {
            if ($node instanceof MP_Operation && ($node->op === ':=' || $node->op === '::=')) {
                $bindsignature($node->lhs);
            } else if ($node instanceof MP_FunctionCall && $node->name instanceof MP_Identifier) {
                $name = $node->name->value;
                if (in_array($name, ['block', 'lambda', 'local'], true) && count($node->arguments) > 0) {
                    $bindlist($node->arguments[0]);
                } else if ($name === 'define' && count($node->arguments) > 0) {
                    $bindsignature($node->arguments[0]);
                }
                $isdefinition = $node->parentnode instanceof MP_Operation &&
                    ($node->parentnode->op === ':=' || $node->parentnode->op === '::=') &&
                    $node->parentnode->lhs === $node;
                $isdefined = $node->parentnode instanceof MP_FunctionCall &&
                    $node->parentnode->name instanceof MP_Identifier &&
                    $node->parentnode->name->value === 'define' &&
                    count($node->parentnode->arguments) > 0 && $node->parentnode->arguments[0] === $node;
                if (!$isdefinition && !$isdefined) {
                    $calls[$name] = true;
                }
            }
            return true;
        });
        $known = self::known_functions();
        $unresolved = [];
        foreach (array_keys($calls) as $name) {
            if (!isset($bound[$name]) && !isset($resolved[$name]) && !isset($known[$name])) {
                $unresolved[] = (string) $name;
            }
        }
        sort($unresolved, SORT_STRING);
        return $unresolved;
    }

    /**
     * Lists every unresolved call in a manifest, one line each, for the builder to
     * print and the tests to report.
     * @param array $manifest the manifest.
     * @return array lines like `item (file): name1, name2`.
     */
    public static function unresolved_report(array $manifest): array {
        $lines = [];
        foreach ($manifest['contents'] as $id => $item) {
            if (isset($item['unresolved'])) {
                $lines[] = $id . ' (' . ($item['src'] ?? '') . '): ' . implode(', ', $item['unresolved']);
            }
        }
        foreach ($manifest['tests'] as $test) {
            if (isset($test['unresolved'])) {
                $lines[] = 'test (' . $test['src'] . '): ' . implode(', ', $test['unresolved']);
            }
        }
        return $lines;
    }

    /**
     * Whether a top-level item is a call-form test: `s_test_case(expr, expected)`,
     * `s_test_case_simp(expr, expected)` or `s_test_case_error(expr, expected)`.
     * @param MP_Node $item a top-level item of a parsed file.
     * @return bool
     */
    public static function is_call_test($item): bool {
        return $item instanceof MP_Statement && $item->statement instanceof MP_FunctionCall &&
            in_array($item->statement->name->toString(), ['s_test_case', 's_test_case_simp', 's_test_case_error'], true);
    }

    /**
     * Whether a top-level item is a definition-form test: `s_test_case(simp) := ...`.
     * @param MP_Node $item a top-level item of a parsed file.
     * @return bool
     */
    public static function is_definition_test($item): bool {
        return $item instanceof MP_Statement && $item->statement instanceof MP_Operation &&
            $item->statement->op === ':=' && $item->statement->lhs instanceof MP_FunctionCall &&
            $item->statement->lhs->name->toString() === 's_test_case';
    }

    /**
     * Turns a `_test.mac` file of call-form tests into one test script for the manifest.
     *
     * `stack/maxima/s_test_case.mac` runs such a file in two passes, and the script
     * keeps both: first every statement in order (the test calls too, whose arguments
     * are evaluated, which matters for random numbers), then each test call again, in
     * order, evaluated as a test. `load(...)` statements are dropped: the library comes
     * from the script's requirements. A `stack_randseed(n)` before any other statement
     * becomes the script's `seed`: teachers' code may not call it, so the test runner
     * seeds the session instead.
     *
     * @param string $part the file's path.
     * @param MP_Root $ast the parsed file.
     * @return array a test entry, finished in `generate_manifest()`.
     */
    private static function call_test_script(string $part, MP_Root $ast): array {
        $items = [];
        $calls = [];
        $seed = null;
        foreach ($ast->items as $item) {
            if ($item instanceof MP_Statement && $item->statement instanceof MP_FunctionCall &&
                    $item->statement->name->toString() === 'load') {
                continue;
            }
            if ($item instanceof MP_Statement && $item->statement instanceof MP_FunctionCall &&
                    $item->statement->name->toString() === 'stack_randseed') {
                $args = $item->statement->arguments;
                $first = true;
                foreach ($items as $earlier) {
                    if ($earlier instanceof MP_Statement) {
                        $first = false;
                    }
                }
                if ($seed !== null || !$first || count($args) !== 1 || !($args[0] instanceof MP_Integer)) {
                    throw new stack_exception('stack_cas_contrib_library_tools: in ' . $part .
                        ', stack_randseed may only be called once, with an integer, before any other statement.');
                }
                $seed = (int) $args[0]->value;
                continue;
            }
            $items[] = $item;
            if (self::is_call_test($item)) {
                $calls[] = ['ast' => $item, 'src' => $part . ': line ' . $item->position['start-line']];
            }
        }
        return ['form' => 'calls', 'ast' => $items, 'calls' => $calls, 'seed' => $seed, 'src' => $part];
    }

    /**
     * The folder holding one subfolder per library: its sources and its manifest.
     * @return string the absolute path, without a trailing slash.
     */
    public static function contribsrc_dir(): string {
        return self::$contribsrcoverride ?? dirname(__DIR__) . '/contribsrc';
    }

    /**
     * The root of the STACK plugin. Paths recorded in manifests and documentation
     * are relative to it, so the same sources give the same output on any machine.
     * @return string the absolute path, without a trailing slash.
     */
    public static function stack_root(): string {
        return dirname(__DIR__, 2);
    }

    /**
     * Reads the source files of a library from its folder, in the documented order.
     *
     * - Code: every `.mac` file not ending `_test.mac`, with `<name>.mac` first and
     *   the rest in alphabetical order.
     * - Tests: every `_test.mac` file, with `<name>_test.mac` first and the rest in
     *   alphabetical order.
     * - Introduction: `<name>_intro.md`, if present, for the documentation.
     *
     * Order matters for two things only: the preambles of several files load in
     * this order, and the generated `stack/maxima/contrib/<name>.mac` is the code
     * files concatenated in this order.
     *
     * @param string $name the library name, which is also the folder name.
     * @param string|null $dir the folder, if not `stack/contribsrc/<name>`.
     * @return array with keys `code`, `tests` and `intro`. `code` and `tests` map
     *      a path relative to the STACK root to the file's content; `intro` maps
     *      the same for the introduction, or is empty.
     */
    public static function library_files(string $name, ?string $dir = null): array {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
            throw new stack_exception('stack_cas_contrib_library_tools: bad libraryname ' . $name);
        }
        if ($dir === null) {
            $dir = self::contribsrc_dir() . '/' . $name;
        }
        $dir = rtrim($dir, '/');
        if (!is_dir($dir)) {
            throw new stack_exception('stack_cas_contrib_library_tools: no library folder ' . $dir);
        }
        $root = realpath(self::stack_root());
        $real = realpath($dir);
        if ($real === false) {
            throw new stack_exception('stack_cas_contrib_library_tools: no library folder ' . $dir);
        }
        $override = self::$contribsrcoverride === null ? false : realpath(self::$contribsrcoverride);
        if (strpos($real . '/', $root . '/') === 0) {
            $rel = substr($real, strlen($root) + 1);
        } else if ($override !== false && strpos($real . '/', $override . '/') === 0) {
            // A unit test's folder, set with set_contribsrc_dir(): paths from the folder's name.
            $rel = basename($real);
        } else {
            throw new stack_exception('stack_cas_contrib_library_tools: library folder outside STACK ' . $dir);
        }

        $code = [];
        $tests = [];
        foreach (glob($real . '/*.mac') as $file) {
            $base = basename($file);
            if (substr($base, -9) === '_test.mac') {
                $tests[] = $base;
            } else {
                $code[] = $base;
            }
        }
        $order = function (array $files, string $first): array {
            sort($files, SORT_STRING);
            if (in_array($first, $files, true)) {
                $files = array_merge([$first], array_values(array_diff($files, [$first])));
            }
            return $files;
        };
        $result = ['code' => [], 'tests' => [], 'intro' => []];
        foreach ($order($code, $name . '.mac') as $base) {
            $result['code'][$rel . '/' . $base] = file_get_contents($real . '/' . $base);
        }
        foreach ($order($tests, $name . '_test.mac') as $base) {
            $result['tests'][$rel . '/' . $base] = file_get_contents($real . '/' . $base);
        }
        if (is_readable($real . '/' . $name . '_intro.md')) {
            $result['intro'][$rel . '/' . $name . '_intro.md'] = file_get_contents($real . '/' . $name . '_intro.md');
        }
        if (count($result['code']) === 0) {
            throw new stack_exception('stack_cas_contrib_library_tools: no code files in ' . $dir);
        }
        return $result;
    }

    /**
     * Builds the manifest of a library from its source files.
     * @param array $files as returned by `library_files()`.
     * @return array the manifest.
     */
    public static function build_manifest(array $files): array {
        $sources = array_merge($files['code'], $files['tests']);
        return self::generate_manifest('genmanifest: ' . implode(' ', array_keys($sources)), null, $sources);
    }

    /**
     * Encodes a manifest as the content of a `.stacklib` file.
     * @param array $manifest the manifest.
     * @return string JSON.
     */
    public static function manifest_json(array $manifest): string {
        return json_encode($manifest, JSON_PRETTY_PRINT) . "\n";
    }

    /**
     * The other libraries that a library's items need. Tests do not count.
     * @param array $manifest the library's manifest.
     * @return array library names, sorted.
     */
    public static function required_libraries(array $manifest): array {
        $libs = [];
        foreach ($manifest['contents'] as $item) {
            foreach ($item['requires'] as $require) {
                $lib = explode('/', $require, 2)[0];
                if ($lib !== 'local') {
                    $libs[$lib] = $lib;
                }
            }
        }
        sort($libs, SORT_STRING);
        return $libs;
    }

    /**
     * Removes the `s_test_case(simp) := ...` tests from a code file, each with the
     * comment immediately before it, and leaves everything else exactly as it is.
     * A comment that starts the file stays: it is the file's header or licence.
     * @param string $content the content of the file.
     * @return string the content without tests.
     */
    public static function strip_tests(string $content): string {
        $po = stack_parser_options::get_cas_config();
        $po->dropcomments = false;
        $ast = $po->get_parser()->parse($po->get_lexer($content));

        $cuts = [];
        $previous = null;
        foreach ($ast->items as $i => $item) {
            if ($item instanceof MP_Statement && self::is_definition_test($item)) {
                $start = $item->position['start'];
                if ($previous instanceof MP_Comment && $i > 1) {
                    $start = $previous->position['start'];
                }
                $cuts[] = [$start, $item->position['end']];
            }
            $previous = $item;
        }
        // From the end, so that the earlier positions stay valid. Positions count characters.
        foreach (array_reverse($cuts) as [$start, $end]) {
            $before = mb_substr($content, 0, $start);
            $after = mb_substr($content, $end);
            // The statement may end before its terminator.
            $after = preg_replace('/^\s*[;$]/', '', $after);
            // Leave one blank line where the test was, if it was on lines of its own.
            if (preg_match('/(^|\n)[ \t]*$/', $before) && preg_match('/^[ \t]*(\n|$)/', $after)) {
                $before = rtrim($before);
                $after = preg_replace('/^\s*\n/', '', $after);
                $before .= ($before === '') ? '' : (trim($after) === '' ? "\n" : "\n\n");
            }
            $content = $before . $after;
        }
        return $content;
    }

    /**
     * Builds the whole-library file kept at `stack/maxima/contrib/<name>.mac`, so that
     * `stack_include` keeps working: a header, then the code files without any tests.
     *
     * A library that requires another has no such file: `stack_include` cannot bring in
     * the other library, so the file would not work.
     *
     * @param string $name the library name.
     * @param array $files as returned by `library_files()`.
     * @param array $manifest the library's manifest.
     * @return string|null the file's content, or null if the library requires another.
     */
    public static function build_include_file(string $name, array $files, array $manifest): ?string {
        if (count(self::required_libraries($manifest)) > 0) {
            return null;
        }
        $header = '/* Generated by cli/contriblibbuilder.php from stack/contribsrc/' . $name . '/.' .
            ' Edit the sources there, not this file. */';
        $parts = [];
        foreach ($files['code'] as $content) {
            $parts[] = rtrim(self::strip_tests($content), "\n") . "\n";
        }
        return $header . "\n" . implode("\n", $parts);
    }

    /**
     * Builds the documentation of a library from the `/**` comments before its
     * definitions, and its introduction if it has one.
     * @param string $name the library name.
     * @param array $files as returned by `library_files()`.
     * @return string Markdown.
     */
    public static function build_documentation(string $name, array $files): string {
        $all = array_merge($files['code'], $files['tests'], $files['intro']);
        $doc = '<!-- NOTE! This file is autogenerated, from ' . implode(' ', array_keys($all)) .
            ', do not edit here. -->';
        $doc .= "\n# Documentation for $name contrib library\n\n";
        foreach ($files['intro'] as $content) {
            $doc .= rtrim($content) . "\n";
        }

        $po = stack_parser_options::get_cas_config();
        $po->dropcomments = false;
        $parser = $po->get_parser();
        $items = [];
        foreach (array_merge($files['code'], $files['tests']) as $content) {
            $ast = $parser->parse($po->get_lexer($content));
            $prevcomment = null;
            $defs = [];
            foreach ($ast->items as $item) {
                if ($item instanceof MP_Statement) {
                    if ($item->statement instanceof MP_Operation && $item->statement->op === ':=') {
                        // Function definition or a test definition.
                        if ($item->statement->lhs->name->value === 's_test_case') {
                            $prevcomment = null;
                        } else if ($prevcomment !== null) {
                            $defs[$item->statement->lhs->name->value] = [$prevcomment, $item];
                            $prevcomment = null;
                        }
                    } else if ($item->statement instanceof MP_Operation && $item->statement->op === ':') {
                        // Definition of a variable.
                        if ($prevcomment !== null) {
                            $defs[$item->statement->lhs->value] = [$prevcomment, $item];
                            $prevcomment = null;
                        }
                    } else {
                        $prevcomment = null;
                    }
                } else if ($item instanceof MP_Comment) {
                    // Only `/**` comments document the next definition.
                    $prevcomment = (strpos($item->value, '*') === 0) ? $item : null;
                }
            }
            foreach ($defs as $dname => [$comment, $code]) {
                $itemdoc = "## $dname";
                if ($code->statement->op === ':=') {
                    $itemdoc .= (new MP_Group($code->statement->lhs->arguments))->toString();
                }
                $itemdoc .= "<a id='$dname'></a>\n\n";
                $com = self::comment_body($comment->value);
                // Drop any @require, @external and @inert annotations: they are for the
                // builder, not the reader.
                $matches = [];
                preg_match_all('#@require((\s+[a-zA-Z0-9_]+/[a-zA-Z0-9_%]+)+)#', $com, $matches);
                foreach ($matches[0] as $match) {
                    $com = str_replace($match, ' ', $com);
                }
                $com = preg_replace('#@(?:external|inert)([ \t]+[a-zA-Z0-9_%]+)+#', ' ', $com);
                $r = self::comment_annotations($com);
                $itemdoc .= trim($r['remainder'] . "\n\n" . $r['param-block'] . "\n\n" . $r['return-block']);
                // A blank line first: "---" straight after a line of text or a table row
                // would make that line a heading.
                $itemdoc .= "\n\n---\n\n\n";
                $items[$dname] = $itemdoc;
            }
        }

        // A blank line first, as after each item.
        $doc .= "\n\n---\n\n";
        $keys = array_keys($items);
        sort($keys);
        foreach ($keys as $key) {
            $doc .= $items[$key];
        }
        // Link every `name` that is documented here.
        foreach ($keys as $key) {
            $doc = str_replace("`$key`", "[`$key`](#$key)", $doc);
        }
        return $doc;
    }

    /**
     * Builds `doc/en/CAS/ContribLibraries/index.md`, listing every library in
     * `stack/contribsrc/`.
     * @return string Markdown.
     */
    public static function build_documentation_index(): string {
        $doc = "<!-- NOTE! This file is autogenerated by cli/contriblibbuilder.php, do not edit here. -->\n";
        $doc .= "# Contributed libraries for `stack_require`\n\n";
        $doc .= "These libraries can be loaded item by item with `stack_require`, or whole with `stack_include`, " .
            "unless the list says `stack_require` only.\n\n";
        $names = [];
        foreach (glob(self::contribsrc_dir() . '/*', GLOB_ONLYDIR) as $dir) {
            $names[] = basename($dir);
        }
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            $doc .= "* [`$name`]($name.md)";
            try {
                $manifest = self::fetch_library($name);
                $requires = is_array($manifest) ? self::required_libraries($manifest) : [];
            } catch (stack_exception $e) {
                // Another library that does not build must not stop this one.
                $requires = [];
            }
            if (count($requires) > 0) {
                $doc .= ' (`stack_require` only: it uses `' . implode('`, `', $requires) . '`)';
            }
            $doc .= "\n";
        }
        return $doc;
    }

    /**
     * Builds `doc/meta_en.json` with its "ContribLibraries" section, inside "CAS",
     * listing the title and description of every generated page. The rest of the file
     * is maintained by hand, so only the text of that section is replaced, as
     * `cli/stack_maxima_compiler.php` does for the "Library" section.
     * @return string the whole file.
     */
    public static function build_documentation_metadata(): string {
        $metafile = self::stack_root() . '/doc/meta_en.json';
        $meta = file_get_contents($metafile);

        $entries = [[
            'file' => 'index.md',
            'title' => 'Contributed libraries for stack_require - STACK Documentation',
            'description' => 'Contributed libraries that stack_require can load function by function, ' .
                'with the reference documentation of each.',
        ]];
        $names = [];
        foreach (glob(self::contribsrc_dir() . '/*', GLOB_ONLYDIR) as $dir) {
            $names[] = basename($dir);
        }
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            $description = "Reference documentation for the contributed library $name: its functions and their arguments.";
            $intro = self::contribsrc_dir() . '/' . $name . '/' . $name . '_intro.md';
            if (is_readable($intro)) {
                // The first sentence of the introduction, as plain text for an HTML attribute.
                $text = preg_split('/\n\s*\n/', trim(file_get_contents($intro)))[0];
                $text = preg_replace('/^#.*$/m', '', $text);
                $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
                $text = str_replace(["\x60", '"', '<', '>'], ['', "'", '', ''], $text);
                $text = trim(preg_replace('/\s+/', ' ', $text));
                $text = preg_split('/(?<=[.!?]) (?=[A-Z])/', $text)[0];
                if (strlen($text) > 160) {
                    $text = explode("\n", wordwrap($text, 157, "\n"))[0] . '...';
                }
                if ($text !== '') {
                    $description = $text;
                }
            }
            $entries[] = [
                'file' => $name . '.md',
                'title' => "Contributed library: $name - STACK Documentation",
                'description' => $description,
            ];
        }

        // Match the section up to its closing bracket, ignoring any brackets inside strings.
        $pattern = '/"CAS"\s*:\s*\[.*?\n([ \t]*)"ContribLibraries"\s*:\s*(\[(?:[^\[\]"]++|"(?:[^"\\\\]|\\\\.)*+"|(?2))*+\])/s';
        $matches = [];
        if (preg_match($pattern, $meta, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            throw new stack_exception('stack_cas_contrib_library_tools: no "ContribLibraries" section in "CAS" ' .
                'in doc/meta_en.json.');
        }
        $json = json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        // Keep to the indentation already used in the file.
        $json = str_replace("\n", "\n" . $matches[1][0], $json);
        return substr_replace($meta, $json, $matches[2][1], strlen($matches[2][0]));
    }

    /**
     * Builds every output of a library in `stack/contribsrc/`, without writing anything.
     * Used by the builder, and by the test that checks the committed files are up to date.
     * @param string $name the library name.
     * @return array mapping each output's path, relative to the STACK root, to its content,
     *      or to null for a file the library must not have.
     */
    public static function build_library(string $name): array {
        $files = self::library_files($name);
        $manifest = self::build_manifest($files);
        return [
            'stack/contribsrc/' . $name . '/' . $name . '.stacklib' => self::manifest_json($manifest),
            'stack/maxima/contrib/' . $name . '.mac' => self::build_include_file($name, $files, $manifest),
            'doc/en/CAS/ContribLibraries/' . $name . '.md' => self::build_documentation($name, $files),
            'doc/en/CAS/ContribLibraries/index.md' => self::build_documentation_index(),
            'doc/meta_en.json' => self::build_documentation_metadata(),
        ];
    }

    /**
     * The libraries in `stack/contribsrc/` that question variables include whole, with
     * `stack_include_contrib("<lib>.mac")`, `stack_include("contrib://<lib>.mac")` or
     * `stack_include("contribl://<lib>.mac")`. Read from the raw text: the includes
     * are not expanded.
     * @param string $keyvals the question variables.
     * @return array library names, in order of first appearance.
     */
    public static function included_contrib_libraries(string $keyvals): array {
        if (trim($keyvals) === '') {
            return [];
        }
        try {
            $ast = maxima_parser_utils::parse_and_insert_missing_semicolons($keyvals);
        } catch (Throwable $e) {
            return [];
        }
        if (!($ast instanceof MP_Root)) {
            return [];
        }
        $libs = [];
        $ast->callbackRecurse(function ($node) use (&$libs) {
            if ($node instanceof MP_FunctionCall && $node->name instanceof MP_Identifier &&
                    count($node->arguments) === 1 && $node->arguments[0] instanceof MP_String) {
                $name = $node->name->value;
                $arg = $node->arguments[0]->value;
                $match = [];
                if ($name === 'stack_include_contrib' &&
                        preg_match('/^([a-zA-Z0-9_]+)(\.mac)?$/', $arg, $match)) {
                    $libs[$match[1]] = $match[1];
                } else if ($name === 'stack_include' &&
                        preg_match('#^contribl?://([a-zA-Z0-9_]+)\.mac$#', $arg, $match)) {
                    $libs[$match[1]] = $match[1];
                }
            }
            return true;
        });
        $found = [];
        foreach ($libs as $lib) {
            if (self::manifest_status($lib) !== 'nofolder') {
                $found[] = $lib;
            }
        }
        return $found;
    }

    /**
     * For each library a question includes whole, the items it actually uses.
     * @param array $libs library names, from `included_contrib_libraries()`.
     * @param array $used names the question reads or calls, as keys.
     * @param array $defined names the question defines itself, as keys.
     * @return array lib => ['items' => sorted item names, 'total' => the library's item count].
     */
    public static function require_suggestions(array $libs, array $used, array $defined): array {
        $result = [];
        foreach ($libs as $lib) {
            $manifest = self::fetch_library($lib);
            if (!is_array($manifest) || !isset($manifest['contents'])) {
                continue;
            }
            $items = [];
            $total = 0;
            foreach (array_keys($manifest['contents']) as $id) {
                if (strpos($id, 'preamble ') === 0) {
                    continue;
                }
                $total++;
                if (isset($used[$id]) && !isset($defined[$id])) {
                    $items[] = (string) $id;
                }
            }
            sort($items, SORT_STRING);
            $result[$lib] = ['items' => $items, 'total' => $total];
        }
        return $result;
    }

    /**
     * The `stack_require` line that loads the given items: one statement for every library.
     * @param array $suggestions lib => ['items' => [...]], libraries with no items left out.
     * @return string e.g. `stack_require("rand_matrix", ["rand_diag", "rand_orth"]);`
     */
    public static function require_line(array $suggestions): string {
        $args = [];
        foreach ($suggestions as $lib => $s) {
            if (count($s['items']) === 0) {
                continue;
            }
            $args[] = '"' . $lib . '", ["' . implode('", "', $s['items']) . '"]';
        }
        return 'stack_require(' . implode(', ', $args) . ');';
    }

    /**
     * Which of a library's generated files differ from what the builder would write
     * now: its manifest, `stack/maxima/contrib/<name>.mac`, and its documentation.
     * Used by the unit test that stops a release shipping a stale or hand-edited file.
     * @param string $name the library name.
     * @param string|null $root the folder holding the files, by default the STACK root.
     * @return array the paths, relative to the root, that are missing, differ, or should not exist.
     */
    public static function stale_outputs(string $name, ?string $root = null): array {
        $root = $root ?? self::stack_root();
        $stale = [];
        foreach (self::build_library($name) as $path => $content) {
            $file = $root . '/' . $path;
            if ($content === null) {
                if (file_exists($file)) {
                    $stale[] = $path;
                }
                continue;
            }
            if (!is_readable($file) || file_get_contents($file) !== $content) {
                $stale[] = $path;
            }
        }
        return $stale;
    }

    /**
     * General tool to extract the comment body from `/**` style comment blocks.
     * Also used in the STACK-Maxima compiler.
     * @param string the comment content with the extra asterisks starting every line.
     * @return string without those asterisks but still with the line changes.
     */
    public static function comment_body(string $comment): string {
        $lines = array_map('trim', explode("\n", $comment));
        $com = '';
        foreach ($lines as $line) {
            if (mb_strpos($line, '* ') === 0) {
                $line = mb_substr($line, 2);
            } else if (mb_strpos($line, '*') === 0) {
                $line = mb_substr($line, 1);
            }
            $com .= "$line\n";
        }
        return $com;
    }

    /**
     * General tool for generating documentation blocks from annotations like @param.
     * Also used in the STACK-Maxima compiler. Note that not all annotations supported
     * there are currently supported in contrib-libaries.
     * @param string the raw comment
     * @return array with various parts of the comment separated, the remainder and 
     *         certain preformatted blocks.
     */
    public static function comment_annotations(string $comment): array {
        $r = [
            'remainder' => $comment,
            'params' => [],
            'return-block' => '',
            'param-block' => '',
            'virtual-name' => null,
            'virtual-title' => null,
        ];

        // Parse the `@param` and `@return` bits.
        $matches = [];
        preg_match_all('/@([a-z]+)\[([^\]]*)\]([^@]*)/', $comment, $matches);
        for ($i = 0; $i < count($matches[0]); $i++) {
            switch ($matches[1][$i]) {
                case 'param':
                    // First drop the matched bits from the matching comment.
                    $r['remainder'] = str_replace($matches[0][$i], '', $r['remainder']);
                    if ($r['param-block'] === '') {
                        $r['param-block'] = "| Argument name | type | description |\n";
                        $r['param-block'] .= "| ------------- | ---- | ----------- |\n";
                    }
                    // The documented form is `@param[type] name, description`. Some libraries
                    // write `@param[type] name description` or `@param[type] Optional: name
                    // description`: take the first word as the name.
                    $ptext = trim($matches[3][$i]);
                    $optional = false;
                    if (preg_match('/^Optional:\s*/i', $ptext, $om)) {
                        $optional = true;
                        $ptext = substr($ptext, strlen($om[0]));
                    }
                    if (preg_match('/^([^\s,]+)\s*,\s*(.*)$/s', $ptext, $pm) ||
                            preg_match('/^(\S+)\s*(.*)$/s', $ptext, $pm)) {
                        $aname = $pm[1];
                        $adesc = $pm[2];
                    } else {
                        $aname = $ptext;
                        $adesc = '';
                    }
                    if ($optional) {
                        $adesc = 'Optional. ' . ucfirst($adesc);
                    }
                    $r['params'][] = $aname;
                    $r['param-block'] .= "| $aname | " . $matches[2][$i] . ' | ';
                    $r['param-block'] .= str_replace("\n", ' ', str_replace("\n\n", '<br>', trim($adesc))) . " |\n";
                    break;
                case 'return':
                    $r['remainder'] = str_replace($matches[0][$i], '', $r['remainder']);
                    $r['return-block'] = "\n\n| Return type | description |";
                    $r['return-block'] .= "\n| ----------- | ------------|\n| ";
                    $r['return-block'] .= $matches[2][$i] . ' | ';
                    $r['return-block'] .= str_replace("\n", ' ', str_replace("\n\n", '<br>', trim($matches[3][$i]))) . " |\n";
                    break;
                case 'inertfunction':
                    $r['remainder'] = str_replace($matches[0][$i], '', $r['remainder']);
                    $r['virtual-name'] = trim(explode('(', $matches[3][$i])[0]);
                    $r['virtual-title'] = trim($matches[3][$i]);
                    break;
                case 'unboundidentifier':
                    $r['remainder'] = str_replace($matches[0][$i], '', $r['remainder']);
                    $r['virtual-name'] = trim($matches[3][$i]);
                    $r['virtual-title'] = trim($matches[3][$i]);
                    break;
                default:
                    // Maybe be vocal?
            }
        }
        return $r;
    }

}