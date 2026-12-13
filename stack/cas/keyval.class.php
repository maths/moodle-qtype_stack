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

require_once(__DIR__ . '/../maximaparser/utils.php');
require_once(__DIR__ . '/../maximaparser/MP_classes.php');
require_once(__DIR__ . '/../maximaparser/parser.options.class.php');
require_once(__DIR__ . '/cassession2.class.php');
require_once(__DIR__ . '/castext2/utils.php');
require_once(__DIR__ . '/../utils.class.php');

/**
 * Class to parse user-entered data into CAS sessions.
 *
 * @package    qtype_stack
 * @copyright  2012 University of Birmingham
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stack_cas_keyval {
    /** @var Holds the raw text as entered by a question author. */
    private $raw;

    /** @var array of stack_ast_container_silent */
    private $statements;

    /** @var bool */
    private $valid;

    /** @var array of error messages that can be displayed to the user. */
    private $errors;

    /** @var stack_cas_security shared security to use for validation */
    private $security;

    // For those using keyvals as a generator for sessions.
    // phpcs:ignore moodle.Commenting.VariableComment.Missing
    private $options;
    // phpcs:ignore moodle.Commenting.VariableComment.Missing
    private $seed;

    /** @var bool to hold when we add slashes to Maxima strings. */
    private $pslash;

    // For error mapping keyvals do need a context.
    // phpcs:ignore moodle.Commenting.VariableComment.Missing
    private $context;

    /**
     * @var string the name of the error-wrapper-class, tunable for use in
     * other contexts, e.g. Stateful.
     */
    public $errclass = 'stack_cas_error';

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public function __construct($raw, $options = null, $seed = null, $ctx = '', $pslash = false) {
        $this->raw          = $raw;
        $this->statements   = [];
        $this->errors       = [];
        $this->options      = $options;
        $this->seed         = $seed;
        $this->context      = $ctx;
        $this->security     = new stack_cas_security();
        $this->pslash       = $pslash;

        if (!is_string($raw)) {
            throw new stack_exception('stack_cas_keyval: raw must be a string.');
        }

        if (!is_null($options) && !is_a($options, 'stack_options')) {
            throw new stack_exception('stack_cas_keyval: options must be null or stack_options.');
        }

        if (!is_null($seed) && !is_int($seed)) {
            throw new stack_exception('stack_cas_keyval: seed must be a null or an integer.');
        }
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    private function validate($inputs) {

        if (empty($this->raw) || '' == trim($this->raw) || null == $this->raw) {
            $this->valid = true;
            return true;
        }

        $str = $this->raw;
        // phpcs:disable Squiz.PHP.CommentedOutCode.Found
        /* TO-DO: if we accept $ and @ in the new parser ignore these.
        // Protect things inside strings before we do QMCHAR tricks, and check for @, $.
        $str = maxima_parser_utils::remove_comments($this->raw);

        // Check again whether the string is now empty.
        if (trim($str) == '') {
            $this->valid = true;
            return true;
        }

        $strings = stack_utils::all_substring_strings($str);
        foreach ($strings as $key => $string) {
            $str = str_replace('"'.$string.'"', '[STR:'.$key.']', $str);
        }

        $str = str_replace('?', 'QMCHAR', $str);

        // CAS keyval may not contain @ outside strings.
        if (strpos($str, '@') !== false) {
            $this->errors[] = new $this->errclass(stack_string('illegalcaschars'), $this->context);
            $this->valid = false;
            return false;
        }

        foreach ($strings as $key => $string) {
            $str = str_replace('[STR:'.$key.']', '"' .$string . '"', $str);
        }
        */
        // phpcs:enable Squiz.PHP.CommentedOutCode.Found

        // 6/10/18 No longer split by line change, split by statement.
        // Allow writing of loops and other long statements onto multiple lines.
        $ast = maxima_parser_utils::parse_and_insert_missing_semicolons_with_includes($str);
        if (!$ast instanceof MP_Root) {
            // If not then it is a SyntaxError. Or an include error.
            if ($ast instanceof stack_exception) {
                $this->errors[] = new $this->errclass($ast->getMessage(), $this->context);
                $this->valid = false;
                return false;
            } else {
                // Set up stack_maxima_parser_exception.
                $syntaxerror = $ast;
                $ei = stack_parser_options::get_cas_config()->get_author_error_interpreter();
                $errs = [];
                $notes = [];
                $error = $ei->interprete($syntaxerror, $errs, $notes);
                $this->errors[] = new $this->errclass($error, $this->context);
                $this->valid = false;
                return false;
            }
        } else if (count($ast->items) === 0) {
            // There is no active content in the source, i.e., empty input which is valid.
            $this->valid = true;
            return true;
        }

        $vallist = [];
        // Mark inputs as specific type.
        if (is_array($inputs)) {
            foreach ($inputs as $name) {
                if (!isset($vallist[$name])) {
                    $vallist[$name] = [];
                }
                $vallist[$name][-2] = -2;
            }
        }
        $this->security->set_context($vallist);

        $this->valid   = true;
        $this->statements   = [];
        foreach ($ast->items as $item) {
            // Include might have brought in some comments. Even after we removed them from the source.
            if ($item instanceof MP_Statement) {
                $cs = stack_ast_container::make_from_teacher_ast($item, '', $this->security);
                $op = '';
                if ($item->statement instanceof MP_Operation) {
                    $op = $item->statement->op;
                }
                if ($item->statement instanceof MP_FunctionCall) {
                    $op = $item->statement->name->value;
                }
                // Context variables should always be silent.  We might need a separate feature "silent" in future.
                if (stack_cas_security::get_feature($op, 'contextvariable') !== null) {
                    $cs = stack_ast_container_silent::make_from_teacher_ast(
                        $item,
                        '',
                        $this->security
                    );
                }
                $this->valid = $this->valid && $cs->get_valid();
                $this->errors = array_merge($this->errors, $cs->get_errors('objects'));
                $this->statements[] = $cs;
            }
        }

        // Allow reference to inputs in the values of the question variables (otherwise we can't use them)!
        // Prevent reference to inputs in the keys.
        if (is_array($inputs)) {
            $usage = $this->get_variable_usage();
            foreach ($usage['write'] as $key => $used) {
                if (in_array($key, $inputs)) {
                    $this->valid = false;
                    $this->errors[] = new $this->errclass(stack_string('stackCas_inputsdefined', $key), $this->context);
                }
            }
        }

        return $this->valid;
    }

    /**
     * Specify non default security, do this before validation.
     */
    public function set_security(stack_cas_security $security) {
        $this->security = clone $security;
    }

    /**
     * Extract a security object with type related context information, do this after validation.
     */
    public function get_security(): stack_cas_security {
        return $this->security;
    }


    /**
     * Add description
     * @param array $inputs Holds an array of the input names which are forbidden as keys.
     * @param bool $inputstrict Decides if we should forbid any reference to the inputs in the values of variables.
     */
    public function get_valid($inputs = null) {
        if (null === $this->valid || is_array($inputs)) {
            $this->validate($inputs);
        }
        return $this->valid;
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public function get_errors($casdebug = false, $raw = 'strings') {
        if (null === $this->valid) {
            $this->validate(null);
        }
        $errors = [];
        if ($raw === 'objects') {
            $errors = array_merge([], $this->errors);
            if ($casdebug) {
                $errors[] = new $this->errclass($this->session->get_debuginfo(), $this->context);
            }
            return $this->errors;
        } else {
            foreach ($this->errors as $err) {
                if ($err instanceof stack_cas_error) {
                    $errors[] = $err->get_legacy_error();
                } else {
                    $errors[] = $err;
                }
            }
            $errors = array_unique($errors);
        }

        if ($casdebug) {
            $errors[] = $this->session->get_debuginfo();
        }
        return $errors;
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public function instantiate() {
        if (null === $this->valid) {
            $this->validate(null);
        }
        $cs = new stack_cas_session2($this->statements, $this->options, $this->seed);
        if ($cs->get_valid()) {
            $cs->instantiate();
        }
        // Return any runtime errors.
        return $cs->get_errors(true);
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public function get_session() {
        if (null === $this->valid) {
            $this->validate(null);
        }
        return new stack_cas_session2($this->statements, $this->options, $this->seed);
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public function get_raw() {
        return $this->raw;
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public function get_variable_usage(array $updatearray = []): array {
        if (!array_key_exists('read', $updatearray)) {
            $updatearray['read'] = [];
        }
        if (!array_key_exists('write', $updatearray)) {
            $updatearray['write'] = [];
        }
        foreach ($this->statements as $statement) {
            $updatearray = $statement->get_variable_usage($updatearray);
        }
        return $updatearray;
    }

    /**
     * Compiles the keyval to a single statement with substatement
     * error tracking wrappings. The wrappings can contain a context-name
     * so that one can read the error messages with references like:
     *     "question-variables line 4".
     *
     * Returns the statement as well as a listing of referenced
     * variables and functions for other tasks to use. Also splits
     * out so called "blockexternals".
     *
     * Note that one must have done validation in advance.
     */
    public function compile(string $contextname, ?castext2_static_replacer $map = null): array {
        $bestatements = [];
        $statements = [];
        $contextvariables = [];

        $referenced = ['read' => [], 'write' => [], 'calls' => []];

        if (null === $this->valid) {
            throw new stack_exception('stack_cas_keyval: must validate before compiling.');
        }
        if (false === $this->valid) {
            throw new stack_exception('stack_cas_keyval: must validate true before compiling.');
        }

        if (count($this->statements) == 0) {
            // If nothing return nothing, the logic outside will deal with null.
            return [
                'blockexternal' => null,
                'statement' => null,
                'references' => $referenced,
                'contextvariables' => null,
            ];
        }

        // Now we start from the RAW form as rebuilding the line
        // references for AST-containers is not a simple thing and as
        // we plan for the future where we might include logic dealing
        // with comments as well.
        $str = $this->raw;
        // Similar QMCHAR protection as previously.
        $strings = stack_utils::all_substring_strings($str);

        foreach ($strings as $key => $string) {
            $str = str_replace('"' . $string . '"', '[STR:' . $key . ']', $str);
        }

        $str = str_replace('?', 'QMCHAR', $str);

        foreach ($strings as $key => $string) {
            if ($this->pslash) {
                $string = stack_utils::protect_backslash_latex($string);
            }
            $str = str_replace('[STR:' . $key . ']', '"' . $string . '"', $str);
        }

        if ($this->pslash) {
            $this->raw = str_replace('QMCHAR', '?', $str);
        }

        // And then the parsing.
        $ast = maxima_parser_utils::parse_and_insert_missing_semicolons_with_includes($str);
        // Whether the statements call a random function, including one defined in included code.
        $random = ($ast instanceof MP_Root) && self::ast_uses_random($ast);

        // Then we will build the filter chain for the syntax-candy. Repeat security checks just in case.
        // Note that we add special 600-series filters.
        $errors = [];
        $answernotes = [];
        $filteroptions = [
            '998_security' => ['security' => 't'],
            '601_castext' => ['context' => $contextname, 'errclass' => $this->errclass, 'map' => $map],
            '610_castext_static_string_extractor' => ['static string extractor' => $map],
            '995_ev_modification' => ['flags' => true],
        ];
        $pipeline = stack_parsing_rule_factory::get_filter_pipeline(
            [
            '601_castext',
            '602_castext_simplifier', '680_gcl_sconcat', '995_ev_modification',
            '996_call_modification', '998_security', '999_strict',
            ],
            $filteroptions,
            true
        );
        $tostringparams = ['nosemicolon' => true, 'pmchar' => 1];
        $securitymodel = $this->security;

        // Apply the filters.
        $ast = $pipeline->filter($ast, $errors, $answernotes, $securitymodel);

        $includes = [];
        // The `stack_require` libraries the statements load from.
        $requireslibs = [];

        // Process the AST.
        foreach ($ast->items as $item) {
            if ($item instanceof MP_Statement) {
                // Strip off the %_C protection at the top level to establish if this is a context variable.
                if ($item->statement instanceof MP_Group) {
                    $r0 = $item->statement->items[0];
                    if ($r0 instanceof MP_FunctionCall && $r0->name->value = '%_C') {
                        $item->statement = $item->statement->items[1];
                    }
                }

                // Render to statement.
                $cn = $contextname . '/';
                // If it comes from an inclusion add that into the error scoping.
                if (isset($item->position['included-from'])) {
                    $cn = $cn . 'external:' . $item->position['included-from'] . ' ';
                }
                if (isset($item->position['included-src'])) {
                    $includes[$item->position['included-src']] = true;
                }
                if (isset($item->position['required-libs'])) {
                    foreach ($item->position['required-libs'] as $lib) {
                        $requireslibs[$lib] = true;
                    }
                }
                $scope = stack_utils::php_string_to_maxima_string($cn .
                        $item->position['start'] . '-' . $item->position['end']);
                $payload = $item->toString($tostringparams);
                if ($item->flags !== null && count($item->flags) > 0) {
                    $payload = 'ev(' . $payload . ')';
                }
                $statement = '_EC(errcatch(' . $payload . '),' . $scope . ')';

                // Check if it is one of the block externals.
                $op = '';
                if ($item->statement instanceof MP_Operation) {
                    $op = $item->statement->op;
                }
                if ($item->statement instanceof MP_FunctionCall) {
                    $op = $item->statement->name->value;
                }
                // Notes on ordergreat and stack_reset_vars.
                // We must have ordergreat/orderless outside the main block, so we need blockexternals.
                // If we use stack_reset_vars after an ordergreat it "kills" the effects of the order change.
                // Hence, we can't have stack_reset_vars in both the context variables and the blockexternals.
                // This is the edge case where we re-order i,j,k to be i+j+k, not the Maxima default k+j+i.
                if (stack_cas_security::get_feature($op, 'contextvariable') !== null) {
                    $contextvariables[] = $statement;
                }
                // Test for end of context variables.
                if ($item->statement instanceof MP_Identifier) {
                    if ($item->statement->value == '%_stack_preamble_end') {
                        $contextvariables = array_merge($contextvariables, $statements);
                        $statements = [];
                    }
                } else if (stack_cas_security::get_feature($op, 'blockexternal') !== null) {
                    $bestatements[] = $statement;
                } else {
                    $statements[] = $statement;
                }
            }
        }

        // Update references.
        $referenced = maxima_parser_utils::variable_usage_finder($ast, $referenced);

        // Might be that broken things were found during the deepper processing.
        if (count($errors) > 0) {
            $this->valid = false;
            $this->errors = array_merge($this->errors, $errors);
        }

        // Construct the return value.
        if (count($bestatements) == 0) {
            $bestatements = null;
        } else {
            $bestatements = '(' . implode(',', $bestatements) . ',true)';
        }
        if (count($statements) == 0) {
            $statements = null;
        } else {
            // These statement groups always end with a 'true' to ensure minimal output.
            $statements = '(' . implode(',', $statements) . ',true)';
        }
        if (count($contextvariables) == 0) {
            $contextvariables = null;
        } else {
            // These statement groups always end with a 'true' to ensure minimal output.
            $contextvariables = '(' . implode(',', $contextvariables) . ',true)';
        }

        if (count($includes) > 0) {
            // Now output them for use elsewhere.
            return [
                'blockexternal' => $bestatements,
                'statement' => $statements,
                'contextvariables' => $contextvariables,
                'references' => $referenced,
                'includes' => array_keys($includes),
                'requires-libs' => array_keys($requireslibs),
                'random' => $random,
            ];
        }

        // Now output them for use elsewhere.
        return [
            'blockexternal' => $bestatements,
            'statement' => $statements,
            'contextvariables' => $contextvariables,
            'references' => $referenced,
            'random' => $random,
        ];
    }

    /**
     * Whether text in keyval form calls a random function, after expanding any inclusions.
     * Unlike a search of the text alone, this finds a random function defined in an included library.
     * Included content is fetched, so prefer a compiled result where there is one.
     * @param string $text the question variables.
     * @return bool true if the statements call a random function.
     */
    public static function text_uses_random(string $text): bool {
        $ast = maxima_parser_utils::parse_and_insert_missing_semicolons_with_includes($text);
        return ($ast instanceof MP_Root) && self::ast_uses_random($ast);
    }

    /**
     * Whether parsed keyval statements call a random function.
     *
     * The random functions are those with the random feature in the security map, and `stack_seed`.
     * A function defined in the statements, for example in an included library, is random if its
     * body refers to a random function, directly or through other such definitions. The statements
     * are random if any statement which is not a function definition refers to a random function.
     * @param MP_Root $ast the statements, with any inclusions expanded.
     * @return bool true if a statement refers to a random function.
     */
    public static function ast_uses_random(MP_Root $ast): bool {
        $random = array_flip(stack_cas_security::get_all_with_feature('random'));
        $random['stack_seed'] = true;

        $identifiers = function ($node): array {
            $found = [];
            if ($node instanceof MP_Identifier) {
                $found[$node->value] = true;
            }
            $node->callbackRecurse(function ($n) use (&$found) {
                if ($n instanceof MP_Identifier) {
                    $found[$n->value] = true;
                }
                return true;
            });
            return $found;
        };

        $definitions = [];
        $executed = [];
        foreach ($ast->items as $item) {
            if (!($item instanceof MP_Statement)) {
                continue;
            }
            $st = $item->statement;
            if (
                $st instanceof MP_Operation && $st->op === ':=' &&
                $st->lhs instanceof MP_FunctionCall && $st->lhs->name instanceof MP_Identifier
            ) {
                $name = $st->lhs->name->value;
                $definitions[$name] = ($definitions[$name] ?? []) + $identifiers($st->rhs);
            } else {
                $executed += $identifiers($item);
            }
        }

        // A definition is random if it refers to anything random; repeat until nothing changes.
        do {
            $changed = false;
            foreach ($definitions as $name => $used) {
                if (!isset($random[$name]) && array_intersect_key($used, $random)) {
                    $random[$name] = true;
                    $changed = true;
                }
            }
        } while ($changed);

        return (bool) array_intersect_key($executed, $random);
    }
}
