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
 * Answer test controller class.
 *
 * @package    qtype_stack
 * @copyright  2012 University of Birmingham
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

require_once(__DIR__ . '/anstest.class.php');
require_once(__DIR__ . '/at_general_cas.class.php');
require_once(__DIR__ . '/../cas/connector.class.php');
require_once(__DIR__ . '/../cas/ast.container.class.php');
require_once(__DIR__ . '/../input/inputbase.class.php');

// phpcs:ignore moodle.Commenting.MissingDocblock.Class
class stack_ans_test_controller {
    // phpcs:ignore moodle.Commenting.VariableComment.Missing
    protected static $types = [
        'AlgEquiv'             => 'stackOptions_AnsTest_values_AlgEquiv',
        'AlgEquivNouns'        => 'stackOptions_AnsTest_values_AlgEquivNouns',
        'EqualComAss'          => 'stackOptions_AnsTest_values_EqualComAss',
        'EqualComAssRules'     => 'stackOptions_AnsTest_values_EqualComAssRules',
        'CasEqual'             => 'stackOptions_AnsTest_values_CasEqual',
        'SameType'             => 'stackOptions_AnsTest_values_SameType',
        'SubstEquiv'           => 'stackOptions_AnsTest_values_SubstEquiv',
        'SysEquiv'             => 'stackOptions_AnsTest_values_SysEquiv',
        'Sets'                 => 'stackOptions_AnsTest_values_Sets',
        'Expanded'             => 'stackOptions_AnsTest_values_Expanded',
        'FacForm'              => 'stackOptions_AnsTest_values_FacForm',
        'SingleFrac'           => 'stackOptions_AnsTest_values_SingleFrac',
        'PartFrac'             => 'stackOptions_AnsTest_values_PartFrac',
        'CompSquare'           => 'stackOptions_AnsTest_values_CompSquare',
        'PropLogic'            => 'stackOptions_AnsTest_values_PropLogic',
        'Equiv'                => 'stackOptions_AnsTest_values_Equiv',
        'EquivFirst'           => 'stackOptions_AnsTest_values_EquivFirst',
        'GT'                   => 'stackOptions_AnsTest_values_GT',
        'GTE'                  => 'stackOptions_AnsTest_values_GTE',
        'SigFigsStrict'        => 'stackOptions_AnsTest_values_SigFigsStrict',
        'NumAbsolute'          => 'stackOptions_AnsTest_values_NumAbsolute',
        'NumRelative'          => 'stackOptions_AnsTest_values_NumRelative',
        'NumSigFigs'           => 'stackOptions_AnsTest_values_NumSigFigs',
        'NumDecPlaces'         => 'stackOptions_AnsTest_values_NumDecPlaces',
        'NumDecPlacesWrong'    => 'stackOptions_AnsTest_values_NumDecPlacesWrong',
        'Units'                => 'stackOptions_AnsTest_values_UnitsSigFigs',
        'UnitsStrict'          => 'stackOptions_AnsTest_values_UnitsStrictSigFigs',
        'UnitsAbsolute'        => 'stackOptions_AnsTest_values_UnitsAbsolute',
        'UnitsStrictAbsolute'  => 'stackOptions_AnsTest_values_UnitsStrictAbsolute',
        'UnitsRelative'        => 'stackOptions_AnsTest_values_UnitsRelative',
        'UnitsStrictRelative'  => 'stackOptions_AnsTest_values_UnitsStrictRelative',
        'LowestTerms'          => 'stackOptions_AnsTest_values_LowestTerms',
        'Diff'                 => 'stackOptions_AnsTest_values_Diff',
        'Int'                  => 'stackOptions_AnsTest_values_Int',
        'Antidiff'             => 'stackOptions_AnsTest_values_Antidiff',
        'AddConst'             => 'stackOptions_AnsTest_values_AddConst',
        'String'               => 'stackOptions_AnsTest_values_String',
        'StringSloppy'         => 'stackOptions_AnsTest_values_StringSloppy',
        'Levenshtein'          => 'stackOptions_AnsTest_values_Levenshtein',
        'SRegExp'              => 'stackOptions_AnsTest_values_SRegExp',
        'Validator'            => 'stackOptions_AnsTest_values_Validator',
    ];

    /**
     * Does this test require options [0] and are these evaluated by the CAS [1] ?
     * In [2] we have the value of simp in the CAS session.
     * Does the test require the raw value of the student's answer as a string [3] ?
     * Does the test return an answer note which is free of calculations and hence testable [4]?
     *
     * Note, the options are currently always simplified in the node class.
     */
    // phpcs:ignore moodle.Commenting.VariableComment.Missing
    protected static $pops = [
        'AlgEquiv'             => [false, false, true, false, false],
        'AlgEquivNouns'        => [false, false, false, false, true],
        'EqualComAss'          => [false, false, false, false, false],
        'EqualComAssRules'     => [true, true, false, false, false],
        'CasEqual'             => [false, false, false, false, true],
        'SameType'             => [false, false, true, false, true],
        'SubstEquiv'           => ['optional', true, true, false, false],
        'SysEquiv'             => [false, false, true, false, true],
        'Sets'                 => [false, false, false, false, true],
        'Expanded'             => [false, false, true, false, true],
        'FacForm'              => [true, true, false, false, true],
        'SingleFrac'           => [false, false, false, false, true],
        'PartFrac'             => [true, true, true, false, true],
        'CompSquare'           => [true, true, true, false, true],
        'PropLogic'            => [false, false, true, false, true],
        'Equiv'                => ['optional', true, false, false, false],
        'EquivFirst'           => ['optional', true, false, false, false],
        'GT'                   => [false, false, true, false, true],
        'GTE'                  => [false, false, true, false, true],
        'SigFigsStrict'        => [true, true, true, true, false],
        'NumAbsolute'          => [true, true, true, false, false],
        'NumRelative'          => [true, true, true, false, false],
        'NumSigFigs'           => [true, true, false, true, false],
        'NumDecPlaces'         => [true, true, false, true, false],
        'NumDecPlacesWrong'    => [true, true, false, false, false],
        'Units'                => [true, true, false, true, false],
        'UnitsStrict'          => [true, true, false, true, false],
        'UnitsAbsolute'        => [true, true, false, false, false],
        'UnitsStrictAbsolute'  => [true, true, false, false, false],
        'UnitsRelative'        => [true, true, false, false, false],
        'UnitsStrictRelative'  => [true, true, false, false, false],
        'LowestTerms'          => [false, false, false, false, true],
        'Diff'                 => [true, true, false, false, true],
        'Int'                  => [true, true, false, false, true],
        'Antidiff'             => [true, true, false, false, true],
        'AddConst'             => [true, true, false, false, true],
        'String'               => [false, false, false, false, true],
        'StringSloppy'         => [false, false, false, false, true],
        'Levenshtein'          => [true, true, true, false, false],
        'SRegExp'              => [false, false, true, false, true],
        'Validator'            => [true, true, false, false, false],
    ];

    /**
     * The answertest object that the functions call.
     * @var stack_anstest
     */
    private $at;

    /**
     *
     *
     * @param  string $AnsTest
     * @param  string $sans A CAS string assumed to represent the student's answer.
     * @param  string $tans A CAS string assumed to represent the tecaher's answer.
     * @param  object $options
     * @param  CasString $casoption
     */
    public function __construct(
        string $anstest,
        stack_ast_container $sans,
        stack_ast_container $tans,
        $casoption = null,
        $options = null,
        $contextsession = []
    ) {

        switch ($anstest) {
            case 'AlgEquiv':
            case 'AlgEquivNouns':
            case 'EqualComAss':
            case 'EqualComAssRules':
            case 'CasEqual':
            case 'SameType':
            case 'Sets':
            case 'Expanded':
            case 'FacForm':
            case 'SingleFrac':
            case 'PartFrac':
            case 'CompSquare':
            case 'PropLogic':
            case 'Diff':
            case 'Int':
            case 'Antidiff':
            case 'AddConst':
            case 'GT':
            case 'GTE':
            case 'UnitsAbsolute':
            case 'UnitsStrictAbsolute':
            case 'UnitsRelative':
            case 'UnitsStrictRelative':
            case 'LowestTerms':
            case 'SysEquiv':
            case 'SRegExp':
            case 'NumSigFigs':
            case 'SigFigsStrict':
            case 'Units':
            case 'UnitsStrict':
            case 'NumDecPlaces':
            case 'NumDecPlacesWrong':
            case 'Levenshtein':
            case 'Validator':
                $this->at = new stack_answertest_general_cas($sans, $tans, $anstest, $casoption, $options, $contextsession);
                break;

            case 'SubstEquiv':
                if ($casoption === null || '' == $casoption->ast_to_string() || 'null' == $casoption->ast_to_string()) {
                    $opts = stack_ast_container::make_from_teacher_source('[]', '', new stack_cas_security());
                    $this->at = new stack_answertest_general_cas($sans, $tans, $anstest, $opts, $options, $contextsession);
                } else {
                    $this->at = new stack_answertest_general_cas($sans, $tans, $anstest, $casoption, $options, $contextsession);
                }
                break;

            case 'Equiv':
            case 'EquivFirst':
                if ($casoption === null || '' == $casoption->ast_to_string()) {
                    $opts = stack_ast_container::make_from_teacher_source('null', '', new stack_cas_security());
                    $this->at = new stack_answertest_general_cas($sans, $tans, $anstest, $opts, $options, $contextsession);
                } else {
                    $this->at = new stack_answertest_general_cas($sans, $tans, $anstest, $casoption, $options, $contextsession);
                }
                break;

            case 'NumAbsolute':
            case 'NumRelative':
                if ($casoption === null || !$casoption->get_valid() || '' == $casoption->ast_to_string()) {
                    $casoption = stack_ast_container::make_from_teacher_source('0.05', '', new stack_cas_security());
                }
                $this->at = new stack_answertest_general_cas($sans, $tans, $anstest, $casoption, $options, $contextsession);
                break;

            case 'String':
            case 'StringSloppy':
            case 'RegExp':
                require_once(__DIR__ . '/at_general_cas_preprepare.class.php');
                $this->at = new stack_answertest_general_cas_preprepare($sans, $tans, $anstest, $options, $casoption);
                break;

            default:
                throw new stack_exception('stack_ans_test_controller: called with invalid answer test name: ' . $anstest);
        }
    }

    /**
     * Add description here
     *
     * @return bool
     */
    public function do_test() {
        $result = $this->at->do_test();
        return $result;
    }

    /**
     * Add description here
     *
     * @return string
     */
    public function get_at_errors() {
        return $this->at->get_at_errors();
    }

    /**
     * Add description here
     *
     * @return float
     */
    public function get_at_mark() {
        return $this->at->get_at_mark();
    }

    /**
     * Add description here
     *
     * @return bool
     */
    public function get_at_valid() {
        return $this->at->get_at_valid();
    }

    /**
     * Add description here
     *
     * @return string
     */
    public function get_at_answernote() {
        return trim($this->at->get_at_answernote());
    }

    /**
     * Add description here
     *
     * @return string
     */
    public function get_at_feedback() {
        return ($this->at->get_at_feedback());
    }

    /**
     * Add description here.
     * @return array the list of available answertest types. An array
     *      answertest internal name => language string key.
     */
    public static function get_available_ans_tests() {
        return self::$types;
    }

    /**
     * Returns whether the testops are required for this test.
     *
     * @return bool
     */
    public static function required_atoptions($atest) {
        $op = self::$pops[$atest];
        return $op[0];
    }

    /**
     * Returns a list of the answer tests who do not require test options
     *
     * @return array
     */
    public static function get_ans_tests_without_options() {
        $anstests = [];
        foreach (self::$pops as $key => $value) {
            if ($value[0] === false) {
                $anstests[] = $key;
            }
        }
        return $anstests;
    }

    /**
     * Returns whether the testops should be processed by the CAS for this AnswerTest
     *
     * @return bool
     */
    public static function process_atoptions($atest) {
        $op = self::$pops[$atest];
        return $op[1];
    }

    /**
     * Returns whether the session needs simplification.
     *
     * @return bool
     */
    public static function simp($atest) {
        $op = self::$pops[$atest];
        return $op[2];
    }

    /**
     * Returns whether the test requires the raw input of the student's answer.
     *
     * @return bool
     */
    public static function required_raw($atest) {
        $op = self::$pops[$atest];
        return $op[3];
    }

    /**
     * Returns whether the test answernotes are static (fixed) or depend on students' input.
     * Only static notes can be included in test cases reliably.
     *
     * @return bool
     */
    public static function static_answernotes($atest) {
        $op = self::$pops[$atest];
        return $op[4];
    }

    /**
     * Validates the options, when needed.
     *
     * @return bool
     */
    public function validate_atoptions($opt) {
        return $this->at->validate_atoptions($opt);
    }

    /**
     * Pass back CAS debug information for testing.
     *
     * @return string
     */
    public function get_debuginfo() {
        return $this->at->get_debuginfo();
    }

    /**
     * Returns an intelligible trace of an executed answer test.
     *
     * @return string
     */
    public function get_trace($includeresult = true) {
        return $this->at->get_trace($includeresult);
    }

    /**
     * The option of the Validator answer test, as the function ATValidator applies to the student's answer.
     *
     * The option takes the same values as an input's validator option: the name of a function, or a call
     * with further arguments, f(a, b), which means f applied to the student's answer, then a and b.
     * Maxima would evaluate the call itself before the test runs, so it is passed as a lambda.
     * Any other option is returned unchanged, for the answer test to report.
     *
     * @param string $option the answer test's option, as the author wrote it.
     * @return string the option to pass to ATValidator.
     */
    public static function validator_option(string $option): string {
        $parsed = stack_input::parse_bespoke_function($option);
        if ($parsed === null) {
            return $option;
        }
        [$function, $args] = $parsed;
        if ($args === []) {
            return $function;
        }
        // An internal name, so it cannot hide a question variable used in the arguments.
        $answer = '%_ATVALANS';
        return 'lambda([' . $answer . '],' . $function . '(' . implode(',', array_merge([$answer], $args)) . '))';
    }
}
