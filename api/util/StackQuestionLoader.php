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
 * This script handles the various deploy/undeploy actions from questiontestrun.php.
 *
 * @package    qtype_stack
 * @copyright  2023 RWTH Aachen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

namespace api\util;

use SimpleXMLElement;
use Symfony\Component\Yaml\Yaml;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/../../question.php');
require_once(__DIR__ . '/../../stack/graphlayout/graph.php');
require_once(__DIR__ . '/../../stack/questiontest.php');
require_once(__DIR__ . '/../../stack/potentialresponsetreestate.class.php');
require_once(__DIR__ . '/../../stack/graphlayout/graph.php');
require_once(__DIR__ . '/../../stack/mathsoutput/fact_sheets.class.php');
require_once(__DIR__ . '/../../lang/multilang.php');

/**
 * TO-DO: Rework, dont use legacy classes
 * Converts question xml into usable format
 */
class StackQuestionLoader {
    /** Maximum accepted bytes in a raw XML or YAML question definition. */
    private const MAX_SOURCE_BYTES = 5242880;

    /** Maximum accepted XML element count after parsing or YAML conversion. */
    private const MAX_XML_NODE_COUNT = 50000;

    /** XML text formats accepted by Moodle's XML importer. */
    private const XML_TEXT_FORMATS = [
        'moodle_auto_format', 'html', 'plain_text', 'wiki_like', 'markdown',
    ];

    /**
     * @var array|null Default values for the question.
     */
    public static $defaults = null;

    /**
     * @var array|null Defaults resolved while loading a question for /diff.
     */
    private static $resolveddefaults = null;
    /**
     * @var array Question properties that have <text> elements in the xml.
     */
    public const TEXTFIELDS = [
        'name', 'questiontext', 'generalfeedback', 'stackversion', 'questionvariables',
        'specificfeedback', 'questionnote',
        'questiondescription', 'prtcorrect', 'prtpartiallycorrect', 'prtincorrect',
        'feedbackvariables', 'truefeedback', 'falsefeedback',
    ];
    /**
     * @var array Question properties that can have multiple elements in the xml.
     */
    public const ARRAYFIELDS = [
        'input', 'prt', 'node', 'deployedseed', 'qtest', 'testinput', 'expected',
    ];

    /**
     * @var array Question properties are always shown in difference file even if they match the default.
     */
    public const ALWAYS_SHOWN = [
        'questionsimplify', 'type', 'tans', 'forbidfloat', 'requirelowestterms', 'checkanswertype',
        'mustverify', 'showvalidation', 'autosimplify', 'feedbackstyle', 'answertest', 'sans',
        'quiet', 'name',
    ];

    /**
     * @var string Error code.
     */
    public const NON_STACK_Q = 'Nonstack';

    /**
     * @var string Error code.
     */
    public const MULTIPLE_Q = 'Multiple';

    /**
     * @var string Error code.
     */
    public const MULTIPLE_Q_CATEGORY = 'MultipleWithCategory';

    /**
     * @var string Bad characters stripped from a filename.
     */
    private const BAD_FILENAME_CHARACTERS = '/[\/\\\\?%\'*:|"<>$!`&\t ]+/'; // phpcs:ignore moodle.Strings.ForbiddenStrings.Found

    /**
     * Load an API question definition.
     *
     * @param string $xml XML or YAML question definition.
     * @param bool $includetests Whether to load question tests and validate executable question content.
     * @param bool $strictmoodlecompatibility Whether to apply Moodle XML import checks when tests are included.
     * @return array Loaded question, optionally test cases, and test-route warnings.
     */
    public static function loadxml($xml, $includetests = false, $strictmoodlecompatibility = false) {
        try {
            // The test route needs test cases, but not every testable API question is
            // intended for Moodle XML import. Keep the import-specific checks opt-in.
            $strictmoodlecompatibility = $includetests && $strictmoodlecompatibility;
            $xmldata = self::parse_question_definition($xml, $strictmoodlecompatibility);
        } catch (\stack_exception $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new \stack_exception(\get_string('api_invalid_xml', 'qtype_stack'));
        }
        $question = new \qtype_stack_question();
        $warnings = [];

        // Throw error if more then one question element is contained in the xml.
        if (count($xmldata->question) != 1) {
            foreach ($xmldata->question as $question) {
                if (isset($question->category)) {
                    $multipleerror = new \stack_exception(\get_string('api_invalid_question_count_category', 'qtype_stack'));
                    $multipleerror->debuginfo = self::MULTIPLE_Q_CATEGORY;
                    throw $multipleerror;
                }
            }
            $multipleerror = new \stack_exception(\get_string('api_invalid_question_count', 'qtype_stack'));
            $multipleerror->debuginfo = self::MULTIPLE_Q;
            throw $multipleerror;
        }

        if (((string) $xmldata->question->attributes()->type) !== "stack") {
            $nonstackerror = new \stack_exception(\get_string('api_not_stack_question', 'qtype_stack'));
            $nonstackerror->debuginfo = self::NON_STACK_Q;
            throw $nonstackerror;
        }

        if ($strictmoodlecompatibility) {
            self::assert_text_formats_are_portable($xmldata->question);
        }

        $question->pluginfiles = self::collect_files($xmldata->question);

        // Based on moodles base question type.
        $question->name = (string) $xmldata->question->name->text ?
            (string) $xmldata->question->name->text : self::get_default('question', 'name', 'Default');
        if ($strictmoodlecompatibility) {
            $question->name = self::clean_moodle_question_name($question->name);
            if ($question->name === '') {
                $question->name = self::get_default('question', 'name', 'Default');
            }
        }
        $question->questiontext = isset($xmldata->question->questiontext->text) ?
            (string) $xmldata->question->questiontext->text :
            self::get_default(
                'question',
                'questiontext',
                '<p>Default question</p><p>[[input:ans1]] [[validation:ans1]]</p>'
            );
        $question->questiontextformat =
            isset($xmldata->question->questiontext['format']) ? (string) $xmldata->question->questiontext['format'] :
            self::get_default('question', 'questiontextformat', 'html');
        if ($includetests) {
            self::assert_valid_castext($question->questiontext, 'questiontext');
        }
        if ($includetests) {
            self::assert_validation_placeholders($question->questiontext);
        }
        $question->generalfeedback =
            isset($xmldata->question->generalfeedback->text) ? (string) $xmldata->question->generalfeedback->text :
            self::get_default('question', 'generalfeedback', '');
        $question->generalfeedbackformat =
            isset($xmldata->question->generalfeedback['format']) ? (string) $xmldata->question->generalfeedback['format'] :
            self::get_default('question', 'generalfeedbackformat', 'html');
        // Use (array) because isset($xmldata->question->defaultgrade) returns true if the element is empty and
        // empty() returns true if element is 0. Casting to array returns [] and [0] which return false and true respectively.
        $question->defaultmark = (array) $xmldata->question->defaultgrade ? (float) $xmldata->question->defaultgrade :
            self::get_default('question', 'defaultgrade', 1);
        $penalty = (array) $xmldata->question->penalty ? (string) $xmldata->question->penalty :
            self::get_default('question', 'penalty', 0.1);
        if ($strictmoodlecompatibility) {
            $penalty = \stack_utils::fix_approximate_thirds($penalty);
        }
        if ($includetests && (!is_numeric($penalty) || $penalty < 0 || $penalty > 1)) {
            throw new \stack_exception(\stack_string('penaltyerror'));
        }
        $question->penalty = (float) $penalty;

        // Based on initialise_question_instance from questiontype.php.
        $question->stackversion              =
            isset($xmldata->question->stackversion->text) ? (string) $xmldata->question->stackversion->text :
            self::get_default('question', 'stackversion', '');
        $question->questionvariables         =
            isset($xmldata->question->questionvariables->text) ? (string) $xmldata->question->questionvariables->text :
            self::get_default('question', 'questionvariables', 'ta1:1;');
        if (get_config('qtype_stack', 'stackapi')) {
            // Temporary addition for free-text to match saving from edit form.
            $question->questionvariables     = preg_replace("/(?<!\r)\n/", "\r\n", $question->questionvariables);
        }
        $question->questionnote              =
            isset($xmldata->question->questionnote->text) ? (string) $xmldata->question->questionnote->text :
            self::get_default('question', 'questionnote', '{@ta1@}');
        $question->questionnoteformat        =
            isset($xmldata->question->questionnote['format']) ? (string) $xmldata->question->questionnote['format'] :
            self::get_default('question', 'questionnoteformat', 'html');
        if (isset($xmldata->question->specificfeedback->text)) {
            $question->specificfeedback = (string) $xmldata->question->specificfeedback->text;
        } else {
            if (preg_match("/\[\[input:" . self::get_default('input', 'name', 'ans1') . "\]\]/", $question->questiontext)) {
                $question->specificfeedback = self::get_default('question', 'specificfeedback', '[[feedback:prt1]]');
            } else {
                $question->specificfeedback = '';
            }
        }
        $question->specificfeedbackformat    =
                isset($xmldata->question->specificfeedback['format']) ?
                (string) $xmldata->question->specificfeedback['format'] :
                self::get_default('question', 'specificfeedbackformat', 'html');
        if ($strictmoodlecompatibility) {
            self::assert_question_text_placeholders_are_portable(
                $question->questiontext,
                $question->specificfeedback
            );
        }
        $question->questiondescription       =
            isset($xmldata->question->questiondescription->text) ? (string) $xmldata->question->questiondescription->text :
            self::get_default('question', 'questiondescription', '');
        $question->questiondescriptionformat =
                isset($xmldata->question->questiondescription['format']) ?
                (string) $xmldata->question->questiondescription['format'] :
                self::get_default('question', 'questiondescriptionformat', 'html');
        if (isset($xmldata->question->prtcorrect->text)) {
            $question->prtcorrect                = (string) $xmldata->question->prtcorrect->text;
            $question->prtcorrectformat          =
                isset($xmldata->question->prtcorrect['format']) ?
                (string) $xmldata->question->prtcorrect['format'] :
                self::get_default('question', 'prtcorrectformat', 'html');
        } else {
            $question->prtcorrect =
                self::get_default(
                    'question',
                    'prtcorrect',
                    get_config('qtype_stack', 'prtcorrect')
                );
            $question->prtcorrectformat = self::get_default('question', 'prtcorrectformat', 'html');
        }
        if (isset($xmldata->question->prtpartiallycorrect->text)) {
            $question->prtpartiallycorrect = (string)$xmldata->question->prtpartiallycorrect->text;
            $question->prtpartiallycorrectformat =
                isset($xmldata->question->prtpartiallycorrect['format']) ?
                (string) $xmldata->question->prtpartiallycorrect['format'] :
                self::get_default('question', 'prtpartiallycorrectformat', 'html');
        } else {
            $question->prtpartiallycorrect =
                self::get_default(
                    'question',
                    'prtpartiallycorrect',
                    get_config('qtype_stack', 'prtpartiallycorrect')
                );
            $question->prtpartiallycorrectformat =
                self::get_default('question', 'prtpartiallycorrectformat', 'html');
        }
        if (isset($xmldata->question->prtincorrect->text)) {
            $question->prtincorrect = (string)$xmldata->question->prtincorrect->text;
            $question->prtincorrectformat =
                isset($xmldata->question->prtincorrect['format']) ?
                (string) $xmldata->question->prtincorrect['format'] :
                self::get_default('question', 'prtincorrectformat', 'html');
        } else {
            $question->prtincorrect =
                self::get_default(
                    'question',
                    'prtincorrect',
                    get_config('qtype_stack', 'prtincorrect')
                );
            $question->prtincorrectformat =
                self::get_default('question', 'prtincorrectformat', 'html');
        }
        $question->variantsselectionseed     =
            isset($xmldata->question->variantsselectionseed) ? (string) $xmldata->question->variantsselectionseed :
            self::get_default('question', 'variantsselectionseed', '');
        $question->compiledcache             = [];
        $question->isbroken = (array) $xmldata->question->isbroken ? self::parseboolean($xmldata->question->isbroken) :
            self::get_default('question', 'isbroken', 0);
        $question->metadata     =
            (string) $xmldata->question->metadata ? (string) $xmldata->question->metadata : '';
        if ($strictmoodlecompatibility) {
            if (mb_strlen($question->metadata) > 32000) {
                throw new \stack_exception(\stack_string('JSONtoolong'));
            }
            if ($question->metadata && !json_decode($question->metadata)) {
                throw new \stack_exception(\stack_string('JSONbroken'));
            }
        }
        $question->prescribedmetadata     =
            (string) $xmldata->question->prescribedmetadata ? (string) $xmldata->question->prescribedmetadata : '';
        $question->options = new \stack_options();
        $question->options->set_option(
            'multiplicationsign',
            (array) $xmldata->question->multiplicationsign ?
                (string) $xmldata->question->multiplicationsign :
                self::get_default('question', 'multiplicationsign', get_config('qtype_stack', 'multiplicationsign'))
        );
        $question->options->set_option(
            'complexno',
            (array) $xmldata->question->complexno ?
                (string) $xmldata->question->complexno :
                self::get_default('question', 'complexno', get_config('qtype_stack', 'complexno'))
        );
        $question->options->set_option(
            'inversetrig',
            (array) $xmldata->question->inversetrig ?
                (string) $xmldata->question->inversetrig :
                self::get_default('question', 'inversetrig', get_config('qtype_stack', 'inversetrig'))
        );
        $question->options->set_option(
            'logicsymbol',
            (array) $xmldata->question->logicsymbol ?
                (string) $xmldata->question->logicsymbol :
                self::get_default('question', 'logicsymbol', get_config('qtype_stack', 'logicsymbol'))
        );
        $question->options->set_option(
            'matrixparens',
            (array) $xmldata->question->matrixparens ?
                (string) $xmldata->question->matrixparens :
                self::get_default('question', 'matrixparens', get_config('qtype_stack', 'matrixparens'))
        );
        $question->options->set_option(
            'sqrtsign',
            (array) $xmldata->question->sqrtsign ?
                self::parseboolean($xmldata->question->sqrtsign) :
                (bool) self::get_default('question', 'sqrtsign', get_config('qtype_stack', 'sqrtsign'))
        );
        $question->options->set_option(
            'simplify',
            (array) $xmldata->question->questionsimplify ?
                self::parseboolean($xmldata->question->questionsimplify) :
                (bool) self::get_default(
                    'question',
                    'questionsimplify',
                    get_config('qtype_stack', 'questionsimplify')
                )
        );
        $question->options->set_option(
            'assumepos',
            (array) $xmldata->question->assumepositive ?
                self::parseboolean($xmldata->question->assumepositive) :
                (bool) self::get_default(
                    'question',
                    'assumepositive',
                    get_config('qtype_stack', 'assumepositive')
                )
        );
        $question->options->set_option(
            'assumereal',
            (array) $xmldata->question->assumereal ?
                self::parseboolean($xmldata->question->assumereal) :
                (bool) self::get_default(
                    'question',
                    'assumereal',
                    get_config('qtype_stack', 'assumereal')
                )
        );
        $question->options->set_option(
            'decimals',
            (array) $xmldata->question->decimals ?
                (string) $xmldata->question->decimals :
                self::get_default('question', 'decimals', get_config('qtype_stack', 'decimals'))
        );
        $question->options->set_option(
            'scientificnotation',
            (array) $xmldata->question->scientificnotation ?
                (string) $xmldata->question->scientificnotation :
                self::get_default(
                    'question',
                    'scientificnotation',
                    get_config('qtype_stack', 'scientificnotation')
                )
        );

        $inputmap = [];
        foreach ($xmldata->question->input as $input) {
            if ($strictmoodlecompatibility && !isset($input->name)) {
                throw new \stack_exception(\stack_string('missinginputname'));
            }
            $inputname = isset($input->name) ? (string) $input->name :
                self::get_default('input', 'name', 'ans1');
            if ($includetests && array_key_exists($inputname, $inputmap)) {
                throw new \stack_exception(\stack_string('multipleinputs', $inputname));
            }
            $inputmap[$inputname] = $input;
        }
        if (empty($inputmap)) {
            $inputname = self::get_default('input', 'name', 'ans1');
            if (preg_match("/\[\[input:{$inputname}\]\]/", $question->questiontext)) {
                $defaultinput = new \SimpleXMLElement('<input></input>');
                $defaultinput->addChild('name', $inputname);
                $defaultinput->addChild('tans', self::get_default('input', 'tans', 'ta1'));
                $inputmap[$inputname] = $defaultinput;
            } else {
                // We've not got any inputs. Set default mark to 0.
                $question->defaultmark = 0;
            }
        }

        $inputnames = array_keys($inputmap);

        if ($strictmoodlecompatibility) {
            self::assert_input_placeholders($question->questiontext, $inputnames);
            foreach (array_keys($inputmap) as $inputname) {
                if (strlen($inputname) > 18) {
                    throw new \stack_exception(\stack_string('inputnamelength', $inputname));
                }
                if (!preg_match('/^([a-zA-Z]+|[a-zA-Z]+[0-9a-zA-Z_]*[0-9a-zA-Z]+)$/', $inputname)) {
                    throw new \stack_exception(\stack_string('inputnameform', $inputname));
                }
            }
        }

        $requiredparams = \stack_input_factory::get_parameters_used();
        foreach ($inputmap as $name => $inputdata) {
            $allparameters = [
                'boxWidth'        => (array) $inputdata->boxsize ?
                    (int) $inputdata->boxsize :
                    (int) self::get_default('input', 'boxsize', get_config('qtype_stack', 'inputboxsize')),
                'insertStars'     => (array) $inputdata->insertstars ?
                    (int) $inputdata->insertstars :
                    self::get_default('input', 'insertstars', get_config('qtype_stack', 'inputinsertstars')),
                'syntaxHint'      => isset($inputdata->syntaxhint) ?
                    (string) $inputdata->syntaxhint :
                    self::get_default('input', 'syntaxhint', ''),
                'syntaxAttribute' => (array) $inputdata->syntaxattribute ?
                    (int) $inputdata->syntaxattribute : self::get_default('input', 'syntaxattribute', 0),
                'forbidWords'     => isset($inputdata->forbidwords) ?
                    (string) $inputdata->forbidwords :
                    self::get_default('input', 'forbidwords', get_config('qtype_stack', 'inputforbidwords')),
                'allowWords'      => isset($inputdata->allowwords) ?
                    (string) $inputdata->allowwords : self::get_default('input', 'allowwords', ''),
                'forbidFloats'    => (array) $inputdata->forbidfloat ?
                    self::parseboolean($inputdata->forbidfloat) :
                    (bool) self::get_default('input', 'forbidfloat', get_config('qtype_stack', 'inputforbidfloat')),
                'lowestTerms'     => (array) $inputdata->requirelowestterms ?
                    self::parseboolean($inputdata->requirelowestterms) :
                    (bool) self::get_default(
                        'input',
                        'requirelowestterms',
                        get_config('qtype_stack', 'inputrequirelowestterms')
                    ),
                'sameType'        => (array) $inputdata->checkanswertype ?
                    self::parseboolean($inputdata->checkanswertype) :
                    (bool) self::get_default(
                        'input',
                        'checkanswertype',
                        get_config('qtype_stack', 'inputcheckanswertype')
                    ),
                'mustVerify'      => (array) $inputdata->mustverify ?
                    self::parseboolean($inputdata->mustverify) :
                    (bool) self::get_default('input', 'mustverify', get_config('qtype_stack', 'inputmustverify')),
                'showValidation'  => (array) $inputdata->showvalidation ?
                    (int) $inputdata->showvalidation :
                    self::get_default('input', 'showvalidation', get_config('qtype_stack', 'inputshowvalidation')),
                'options'         => isset($inputdata->options) ? (string) $inputdata->options :
                    self::get_default('input', 'options', ''),
            ];
            if ($includetests && strlen($allparameters['syntaxHint']) > 255) {
                throw new \stack_exception(\stack_string('syntaxhint_toolong'));
            }
            if ($includetests) {
                self::assert_valid_castext($allparameters['syntaxHint'], $name . 'syntaxhint');
            }
            $parameters = [];
            $inputtype = (string) $inputdata->type ? (string) $inputdata->type :
                self::get_default('input', 'type', 'algebraic');
            foreach ($requiredparams[$inputtype] as $paramname) {
                if ($paramname == 'inputType') {
                    continue;
                }
                $parameters[$paramname] = $allparameters[$paramname];
            }
            $teacheranswer = isset($inputdata->tans) ? (string) $inputdata->tans :
                self::get_default('input', 'tans', 'ta1');
            if ($strictmoodlecompatibility && !isset($inputdata->tans)) {
                throw new \stack_exception(\stack_string('nonempty'));
            }
            if ($includetests) {
                self::assert_valid_cas_string($teacheranswer, 'nonempty');
            }
            $question->inputs[$name] = \stack_input_factory::make(
                $inputtype,
                (string) $name,
                $teacheranswer,
                $question->options,
                $parameters,
                false
            );
            if ($includetests) {
                foreach ($parameters as $parameter => $value) {
                    if ($parameter !== 'options' && !$question->inputs[$name]->validate_parameter($parameter, $value)) {
                        throw new \stack_exception(\stack_string('inputinvalidparamater'));
                    }
                }
                $question->inputs[$name]->validate_extra_options();
                $inputerrors = $question->inputs[$name]->get_errors();
                if ($inputerrors) {
                    throw new \stack_exception(implode(' ', $inputerrors));
                }
            }
            if ($includetests && $parameters['mustVerify'] && $parameters['showValidation'] == 0) {
                throw new \stack_exception(\stack_string('mustverifyshowvalidation'));
            }
        }

        if ($includetests) {
            self::assert_valid_question_text_fields($question, $xmldata->question, $strictmoodlecompatibility);
        }

        $totalvalue = 0;
        $allformative = true;
        $prtmap = [];
        foreach ($xmldata->question->prt as $prt) {
            if ($strictmoodlecompatibility && !isset($prt->name)) {
                throw new \stack_exception(\stack_string('missingprtname'));
            }
            $prtname = isset($prt->name) ? (string) $prt->name :
                self::get_default('prt', 'name', 'prt1');
            if ($includetests && array_key_exists($prtname, $prtmap)) {
                throw new \stack_exception(\stack_string('multipleprts', $prtname));
            }
            $prtmap[$prtname] = $prt;
        }
        if (empty($prtmap)) {
            $prtname = self::get_default('prt', 'name', 'prt1');
            if (preg_match("/\[\[feedback:{$prtname}\]\]/", $question->questiontext . $question->specificfeedback)) {
                $defaultprt = new \SimpleXMLElement('<prt></prt>');
                $defaultprt->addChild('name', $prtname);
                $defaultnode = $defaultprt->addChild('node');
                $defaultnode->addChild('name', self::get_default('node', 'name', '0'));
                $defaultnode->addChild('sans', self::get_default('node', 'sans', 'ans1'));
                $defaultnode->addChild('tans', self::get_default('node', 'tans', 'ta1'));
                $defaultnode->addChild('trueanswernote', self::get_default('node', 'trueanswernote', 'prt1-1-T'));
                $defaultnode->addChild('falseanswernote', self::get_default('node', 'falseanswernote', 'prt1-1-F'));
                $prtmap[$prtname] = $defaultprt;
            }
        }

        $prtnames = array_keys($prtmap);

        if ($strictmoodlecompatibility) {
            foreach (array_keys($prtmap) as $prtname) {
                if (strlen($prtname) > 18) {
                    throw new \stack_exception(\stack_string('prtnamelength', $prtname));
                }
            }
            self::assert_prt_feedback_placeholders(
                $question->questiontext,
                $question->specificfeedback,
                $prtnames
            );
            if (
                !\stack_utils::extract_placeholders($question->questiontext, 'input') &&
                \stack_utils::extract_placeholders($question->questiontext . $question->specificfeedback, 'feedback')
            ) {
                throw new \stack_exception(\stack_string('noprtsifnoinputs'));
            }
        }

        foreach ($prtmap as $prtdata) {
            $value = isset($prtdata->value) ? (string) $prtdata->value :
                self::get_default('prt', 'value', 1);
            if ($includetests && $value < 0) {
                throw new \stack_exception(\stack_string('questionvaluepostive'));
            }
            // At this point we do not have the PRT method is_formative() available to us.
            if (!isset($prtdata->feedbackstyle) || ((int) $prtdata->feedbackstyle) > 0) {
                $totalvalue += (float) $value;
                $allformative = false;
            }
        }
        if (count($prtmap) > 0 && !$allformative && $totalvalue < 0.0000001) {
            throw new \stack_exception(
                \get_string('api_non_positive_totalvalue', 'qtype_stack', ['questionname' => $question->name])
            );
        }

        foreach ($prtmap as $prtname => $prtdata) {
            $prtvalue = 0;
            if (!$allformative) {
                $value = $prtdata->value ? (float) $prtdata->value : self::get_default('prt', 'value', 1);
                $prtvalue = $value / $totalvalue;
            }

            $data = new \stdClass();
            $data->name = $prtname;
            $data->autosimplify = (array) $prtdata->autosimplify ? self::parseboolean($prtdata->autosimplify) :
                self::get_default('prt', 'autosimplify', true);
            $data->feedbackstyle = (array) $prtdata->feedbackstyle ? (int) $prtdata->feedbackstyle :
                self::get_default('prt', 'feedbackstyle', 1);
            $data->value = (array) $prtdata->value ? (float) $prtdata->value :
                self::get_default('prt', 'value', 1.0);
            $data->firstnodename = null;

            $data->feedbackvariables = isset($prtdata->feedbackvariables->text) ? (string) $prtdata->feedbackvariables->text :
                self::get_default('prt', 'feedbackvariables', '');
            if ($includetests && trim($data->feedbackvariables) !== '') {
                $inputnames = array_unique(array_merge(
                    \stack_utils::extract_placeholders($question->questiontext, 'input'),
                    \stack_utils::extract_placeholders($question->questiontext, 'validation')
                ));
                $keyval = new \stack_cas_keyval($data->feedbackvariables, $question->options, 1);
                if (!$keyval->get_valid($inputnames)) {
                    throw new \stack_exception(implode(' ', $keyval->get_errors()));
                }
            }

            $data->nodes = [];
            $answernotes = [];
            $truefeedbackformat = null;
            foreach ($prtdata->node as $node) {
                if (array_key_exists((int) $node->name, $data->nodes)) {
                    // Moodle's import refuses a PRT with repeated node names.
                    // Repeated node names should not be a strict compatibility issue.
                    throw new \stack_exception(\stack_string('multiplenodes',
                        ['prt' => $data->name, 'node' => (string) $node->name]));
                }
                if ($strictmoodlecompatibility && !isset($node->name)) {
                    throw new \stack_exception(\stack_string('missingprtnodename'));
                }
                if ($strictmoodlecompatibility && !preg_match('/^-?\d+$/', (string) $node->name)) {
                    throw new \stack_exception(\stack_string('prtnodenameinteger', (string) $node->name));
                }
                $newnode = new \stdClass();

                $newnode->nodename = isset($node->name) ? (string) $node->name :
                    self::get_default('node', 'name', '0');
                if ($includetests && array_key_exists((int) $newnode->nodename, $data->nodes)) {
                    throw new \stack_exception(\stack_string('multiplenodes', [
                        'prt' => $data->name,
                        'node' => $newnode->nodename,
                    ]));
                }
                $newnode->description = isset($node->description) ? (string) $node->description :
                    self::get_default('node', 'description', '');
                if ($includetests && mb_strlen($newnode->description) > 255) {
                    throw new \stack_exception(\stack_string('description_err'));
                }
                self::parse_answertest($node);
                $newnode->answertest = isset($node->answertest) ? (string) $node->answertest :
                    self::get_default('node', 'answertest', 'AlgEquiv');
                self::parse_answertest($newnode);
                $newnode->sans = isset($node->sans) ? (string) $node->sans :
                    self::get_default('node', 'sans', 'ans1');
                $newnode->tans = isset($node->tans) ? (string) $node->tans :
                    self::get_default('node', 'tans', 'ta1');
                if ($strictmoodlecompatibility && (!isset($node->sans) || !isset($node->tans))) {
                    throw new \stack_exception(\stack_string(!isset($node->sans) ? 'sansrequired' : 'tansrequired'));
                }
                if ($includetests) {
                    self::assert_valid_cas_string($newnode->sans, 'sansrequired');
                    self::assert_valid_cas_string($newnode->tans, 'tansrequired');
                }
                $newnode->testoptions = isset($node->testoptions) ? (string) $node->testoptions :
                    self::get_default('node', 'testoptions', '');
                $testoptions = trim($newnode->testoptions);
                if ($includetests) {
                    $optionsrequired = \stack_ans_test_controller::required_atoptions($newnode->answertest);
                    if ($optionsrequired === true && $testoptions === '') {
                        throw new \stack_exception(\stack_string('testoptionsrequired'));
                    }
                    if ($optionsrequired !== false && strlen($testoptions) > 255) {
                        throw new \stack_exception(\stack_string('testoptionsinvalid', \stack_string('strlengtherror')));
                    }
                    if ($optionsrequired === true || ($optionsrequired === 'optional' && $testoptions !== '')) {
                        $casstring = \stack_ast_container::make_from_teacher_source(
                            'null',
                            '',
                            new \stack_cas_security()
                        );
                        $answertest = new \stack_ans_test_controller($newnode->answertest, $casstring, $casstring);
                        [$valid, $message] = $answertest->validate_atoptions($testoptions);
                        if (!$valid) {
                            throw new \stack_exception(\stack_string('testoptionsinvalid', $message));
                        }
                    }
                }
                $newnode->quiet = isset($node->quiet) ? self::parseboolean($node->quiet) :
                    self::get_default('node', 'quiet', false);

                $newnode->truescoremode = (array) $node->truescoremode ?
                    (string) $node->truescoremode : self::get_default('node', 'truescoremode', '=');
                $newnode->truescore = (array) $node->truescore ?
                (string) $node->truescore : self::get_default('node', 'truescore', '1.0');
                $newnode->truepenalty = (array) $node->truepenalty ?
                    (string) $node->truepenalty : self::get_default('node', 'truepenalty', null);
                if ($strictmoodlecompatibility) {
                    $newnode->truepenalty = \stack_utils::fix_approximate_thirds($newnode->truepenalty);
                }
                $newnode->truenextnode = (array) $node->truenextnode ?
                    (string) $node->truenextnode : self::get_default('node', 'truenextnode', '-1');
                $newnode->trueanswernote = isset($node->trueanswernote) ?
                    (string) $node->trueanswernote : self::get_default('node', 'trueanswernote', '');
                $newnode->truefeedback = isset($node->truefeedback->text) ?
                    (string) $node->truefeedback->text : self::get_default('node', 'truefeedback', '');
                $newnode->truefeedbackformat =
                    (string) $node->truefeedback['format'] ?
                    (string) $node->truefeedback['format'] : self::get_default('node', 'truefeedbackformat', 'html');
                if ($includetests) {
                    self::assert_valid_castext(
                        $newnode->truefeedback,
                        $data->name . 'truefeedback[' . $newnode->nodename . ']'
                    );
                    if ($truefeedbackformat === null) {
                        $truefeedbackformat = $newnode->truefeedbackformat;
                    } else if ($strictmoodlecompatibility && $truefeedbackformat != $newnode->truefeedbackformat) {
                        throw new \stack_exception(\stack_string('allnodefeedbackmustusethesameformat'));
                    }
                }

                $newnode->falsescoremode = (array) $node->falsescoremode ?
                    (string) $node->falsescoremode : self::get_default('node', 'falsescoremode', '=');
                $newnode->falsescore = (array) $node->falsescore ? (string) $node->falsescore :
                    self::get_default('node', 'falsescore', '0.0');
                $newnode->falsepenalty = (array) $node->falsepenalty ?
                    (string) $node->falsepenalty : self::get_default('node', 'falsepenalty', null);
                if ($strictmoodlecompatibility) {
                    $newnode->falsepenalty = \stack_utils::fix_approximate_thirds($newnode->falsepenalty);
                }
                $newnode->falsenextnode = (array) $node->falsenextnode ?
                    (string) $node->falsenextnode : self::get_default('node', 'falsenextnode', '-1');
                $newnode->falseanswernote = isset($node->falseanswernote) ?
                    (string) $node->falseanswernote : self::get_default('node', 'falseanswernote', '');
                $newnode->falsefeedback = isset($node->falsefeedback->text) ?
                    (string) $node->falsefeedback->text : self::get_default('node', 'falsefeedback', '');
                $newnode->falsefeedbackformat =
                    (string) $node->falsefeedback['format'] ?
                    (string) $node->falsefeedback['format'] :
                    self::get_default('node', 'falsefeedbackformat', 'html');
                if ($includetests) {
                    self::assert_valid_castext(
                        $newnode->falsefeedback,
                        $data->name . 'falsefeedback[' . $newnode->nodename . ']'
                    );
                }

                if ($includetests) {
                    foreach (['truescore', 'falsescore'] as $field) {
                        $score = $newnode->{$field};
                        if (is_numeric($score) && ($score < 0 || $score > 1)) {
                            throw new \stack_exception(\stack_string('scoreerror'));
                        }
                    }
                    foreach (['truepenalty', 'falsepenalty'] as $field) {
                        $penalty = $newnode->{$field};
                        if ('' != $penalty && is_numeric($penalty) && ($penalty < 0 || $penalty > 1)) {
                            throw new \stack_exception(\stack_string('penaltyerror2'));
                        }
                    }
                    foreach (['trueanswernote', 'falseanswernote'] as $field) {
                        $answernote = $newnode->{$field};
                        if ($strictmoodlecompatibility && !isset($node->{$field})) {
                            throw new \stack_exception(\stack_string('answernoterequired'));
                        }
                        if ($answernote === '') {
                            throw new \stack_exception(\stack_string('answernoterequired'));
                        }
                        if (str_contains($answernote, '|')) {
                            throw new \stack_exception(\stack_string('answernote_err'));
                        }
                        if (str_contains($answernote, ';') || str_contains($answernote, ':')) {
                            throw new \stack_exception(\stack_string('answernote_err2'));
                        }
                        if (in_array($answernote, $answernotes, true)) {
                            throw new \stack_exception(\stack_string('answernoteunique'));
                        }
                        $answernotes[] = $answernote;
                    }
                }

                $data->nodes[(int) $newnode->nodename] = $newnode;
            }
            if ($includetests) {
                $warnings = array_merge($warnings, self::normalise_and_validate_prt_graph($data));
            }

<<<<<<< HEAD
            // Choose the first node as Moodle does when it imports and saves a question,
            // using the same function, so that the API and Moodle run the same tree.
            $prtnodes = [];
            foreach ($data->nodes as $nodename => $newnode) {
                foreach (['truenextnode' => 'True', 'falsenextnode' => 'False'] as $field => $type) {
                    if ($newnode->$field != -1 && !array_key_exists((int) $newnode->$field, $data->nodes)) {
                        // Moodle's import sets a missing next node to stop and marks the question broken.
                        $newnode->$field = '-1';
                        $question->isbroken = true;
                    }
                }
                $prtnodes[$nodename] = [$newnode->description, $newnode->truenextnode, $newnode->falsenextnode];
            }
            $graph = \stack_abstract_graph::from_prt_nodes($prtnodes);
            if ($graph->get_prt_first_node() === null) {
                // Moodle's import refuses a PRT with no root.
                throw new \stack_exception(\stack_string('noroots'));
            }
            if (count($graph->get_roots()) > 1 || $graph->get_broken_cycles()) {
                // Moodle's import marks the question as broken.
                $question->isbroken = true;
            }
            $data->firstnodename = (string) $graph->get_prt_first_node();

            $question->prts[(string) $prtdata->name] = new \stack_potentialresponse_tree_lite(
=======
            $question->prts[$data->name] = new \stack_potentialresponse_tree_lite(
>>>>>>> dev
                $data,
                $prtvalue,
                $question
            );
        }

        if ($includetests) {
            foreach ($xmldata->question->hint as $index => $hint) {
                $hinttext = isset($hint->text) ? (string) $hint->text :
                    (isset($hint->hintcontent->text) ? (string) $hint->hintcontent->text : '');
                self::assert_valid_castext($hinttext, 'hint[' . $index . ']');
            }
        }

        $deployedseeds = [];
        foreach ($xmldata->question->deployedseed as $seed) {
            $deployedseeds[] = (int) $seed;
        }

        $question->deployedseeds = $deployedseeds;
        $testcases = [];

        if ($includetests) {
            $testcasenumbers = [];
            foreach ($xmldata->question->qtest as $test) {
                $testinputs = [];
                foreach ($test->testinput as $testinput) {
                    $testiname = isset($testinput->name) ? (string) $testinput->name :
                        self::get_default('testinput', 'name', 'ans1');
                    $testivalue = (array) $testinput->value ? (string) $testinput->value :
                        self::get_default('testinput', 'value', '');
                    $testinputs[$testiname] = $testivalue;
                }
                $testdescription = isset($test->description) ? (string) $test->description :
                    self::get_default('qtest', 'description', '');
                if ($strictmoodlecompatibility && !isset($test->testcase)) {
                    throw new \stack_exception(\stack_string('missingtestcasenumber'));
                }
                $testtestcase = isset($test->testcase) ? (string) $test->testcase :
                    self::get_default('qtest', 'testcase', '1');
                if (in_array($testtestcase, $testcasenumbers, true)) {
                    throw new \stack_exception(\stack_string('duplicatetestcase', $testtestcase));
                }
                $testcasenumbers[] = $testtestcase;
                $testcase = new \stack_question_test($testdescription, $testinputs, $testtestcase);
                foreach ($test->expected as $expected) {
                    $testename = isset($expected->name) ? (string) $expected->name :
                        self::get_default('expected', 'name', 'prt1');
                    $expectedpenalty = (array) $expected->expectedpenalty ?
                        (string) $expected->expectedpenalty :
                        self::get_default('expected', 'expectedpenalty', null);
                    if ($strictmoodlecompatibility) {
                        $expectedpenalty = \stack_utils::fix_approximate_thirds($expectedpenalty);
                    }
                    $testcase->add_expected_result(
                        $testename,
                        new \stack_potentialresponse_tree_state(
                            1,
                            true,
                            (array) $expected->expectedscore ?
                                (string) $expected->expectedscore :
                                self::get_default('expected', 'expectedscore', null),
                            $expectedpenalty,
                            '',
                            [
                                (array) $expected->expectedanswernote ?
                                (string) $expected->expectedanswernote :
                                self::get_default('expected', 'expectedanswernote', ''),
                            ]
                        )
                    );
                }
                $testcases[] = $testcase;
            }
        }

        return ['question' => $question, 'testcases' => $testcases, 'warnings' => $warnings];
    }

    /**
     * Splits an answertest string into its components and adds the fields to the node.
     * @param mixed $node
     * @return void
     */
    public static function parse_answertest(&$node) {
        if (substr($node->answertest, 0, 2) === 'AT') {
            [$answertest, $sans, $tans, $testoptions] = self::split_answertest($node->answertest);
            $node->answertest = substr($answertest, 2);
            $node->sans = $sans;
            $node->tans = $tans;
            $node->testoptions = $testoptions;
        }
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    private static function handlefiles(\SimpleXMLElement $files) {
        $data = [];

        foreach ($files as $file) {
            // Strip any path components and remove characters that are unsafe in a filename.
            $name = basename((string) $file['name']);
            $name = preg_replace(self::BAD_FILENAME_CHARACTERS, '-', $name);
            if ($name === '' || $name === '.' || $name === '..') {
                continue;
            }
            $data[$name] = (string) $file;
        }

        return $data;
    }

    /**
     * Collect files attached to Moodle XML text fields.
     *
     * @param \SimpleXMLElement $question XML question element.
     * @return array filename => base64 content.
     */
    private static function collect_files(\SimpleXMLElement $question): array {
        $files = [];
        $textfields = [
            'questiontext', 'generalfeedback', 'specificfeedback', 'questionnote', 'questiondescription',
            'prtcorrect', 'prtpartiallycorrect', 'prtincorrect',
        ];

        foreach ($textfields as $field) {
            foreach ($question->{$field} as $element) {
                $files = array_merge($files, self::handlefiles($element->file));
            }
        }
        foreach ($question->prt as $prt) {
            foreach ($prt->node as $node) {
                foreach (['truefeedback', 'falsefeedback'] as $field) {
                    foreach ($node->{$field} as $element) {
                        $files = array_merge($files, self::handlefiles($element->file));
                    }
                }
            }
        }
        foreach ($question->hint as $hint) {
            $files = array_merge($files, self::handlefiles($hint->file));
            foreach ($hint->hintcontent as $content) {
                $files = array_merge($files, self::handlefiles($content->file));
            }
        }

        return $files;
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    private static function parseboolean(\SimpleXMLElement $element) {
        $v = (string) $element;
        if ($v === "0") {
            return false;
        }
        if ($v === "1") {
            return true;
        }

        throw new \stack_exception(\get_string('api_invalid_bool', 'qtype_stack'));
    }

    /**
     * Apply Moodle XML import's question-name cleaning.
     *
     * @param string $name XML question name.
     * @return string Cleaned question name.
     */
    private static function clean_moodle_question_name(string $name): string {
        $name = trim(strip_tags($name));
        if (mb_strlen($name, 'UTF-8') > 255) {
            $name = mb_substr($name, 0, 248, 'UTF-8');
            $lastbreak = max(
                mb_strrpos($name, ' ', 0, 'UTF-8'),
                mb_strrpos($name, '.', 0, 'UTF-8')
            );
            if ($lastbreak > 0) {
                $name = mb_substr($name, 0, $lastbreak + 1, 'UTF-8');
            }
            $name .= '...';
        }
        return $name;
    }

    /**
     * Returns the default value for a question property.
     *
     * @param string $defaultcategory The category of the property required - question, input, prt, node, qtest.
     * @param string $defaultname The name of the property.
     * @param mixed $default The fallback where the API default file has no value.
     * @return mixed The default value.
     */
    public static function get_default($defaultcategory, $defaultname, $default) {
        // If we're in the STACK library in Moodle we can't load YML.
        if (!get_config('qtype_stack', 'stackapi')) {
            $value = $default;
        } else {
            if (!self::$defaults) {
                self::$defaults = Yaml::parseFile(__DIR__ . '/../questiondefaults.yml');
            }

            $value = $default;
            if (isset(self::$defaults[$defaultcategory][$defaultname])) {
                $value = self::$defaults[$defaultcategory][$defaultname];
            } else if (
                $defaultcategory === 'node' && in_array($defaultname, ['sans', 'tans', 'testoptions'])
            ) {
                $answertest = self::get_default('node', 'answertest', '');
                if (substr($answertest, 0, 2) === 'AT') {
                    [$answertest, $sans, $tans, $testoptions] = self::split_answertest($answertest);
                    if ($defaultname === 'sans') {
                        $value = $sans;
                    } else if ($defaultname === 'tans') {
                        $value = $tans;
                    } else if ($defaultname === 'testoptions') {
                        $value = $testoptions;
                    }
                }
            }
        }
        if (self::$resolveddefaults !== null) {
            self::$resolveddefaults[$defaultcategory][$defaultname] = $value;
        }
        return $value;
    }

    /**
     * Parse an XML or YAML question definition with limits suitable for untrusted API input.
     *
     * @param string $definition XML or YAML question definition.
     * @param bool $validatexmltextfields Whether to apply strict Moodle XML portability checks.
     * @return SimpleXMLElement parsed question definition.
     */
    private static function parse_question_definition(
        string $definition,
        bool $validatexmltextfields = false
    ): SimpleXMLElement {
        self::assert_source_size($definition);

        if (strpos($definition, '<question type=') !== false) {
            $xmldata = self::parse_xml_definition($definition, $validatexmltextfields);
        } else {
            $xmldata = self::yaml_to_xml($definition);
        }

        self::trim_xml_text_fields($xmldata);
        self::assert_xml_node_limit($xmldata);
        return $xmldata;
    }

    /**
     * Reject XML features that are unsafe for untrusted API input and parse the document.
     *
     * @param string $xml raw XML.
     * @param bool $validatexmltextfields Whether to apply strict Moodle XML portability checks.
     * @return SimpleXMLElement parsed XML document.
     */
    private static function parse_xml_definition(string $xml, bool $validatexmltextfields): SimpleXMLElement {
        self::assert_no_doctype($xml);

        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;

            if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new \stack_exception(\get_string('api_invalid_xml', 'qtype_stack'));
            }

            if ($validatexmltextfields) {
                self::assert_text_fields_are_strings($dom);
            }

            $xmldata = simplexml_import_dom($dom);
            if (!$xmldata instanceof SimpleXMLElement) {
                throw new \stack_exception(\get_string('api_invalid_xml', 'qtype_stack'));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $xmldata;
    }

    /**
     * Moodle XML text fields must contain a string, not nested XML elements.
     *
     * This is checked only by strict Moodle compatibility mode. Other routes
     * and ordinary /test retain their existing permissive handling of nested HTML.
     * HTML destined for Moodle must be escaped or wrapped in CDATA. SimpleXML
     * accepts nested HTML, unlike Moodle's importer which rejects the XML as
     * malformed question data.
     *
     * @param \DOMDocument $dom Parsed XML document.
     */
    private static function assert_text_fields_are_strings(\DOMDocument $dom): void {
        foreach ($dom->getElementsByTagName('text') as $textnode) {
            $parent = $textnode->parentNode;
            if (
                !$parent instanceof \DOMElement ||
                (!in_array($parent->tagName, self::TEXTFIELDS) &&
                    !in_array($parent->tagName, ['hint', 'hintcontent']))
            ) {
                continue;
            }

            foreach ($textnode->childNodes as $child) {
                if ($child instanceof \DOMElement) {
                    throw new \stack_exception(\get_string('api_xml_text_field_not_string', 'qtype_stack'));
                }
            }
        }
    }

    /**
     * Apply Moodle XML import's trimming to scalar text fields.
     *
     * @param \SimpleXMLElement $xmldata Parsed question definition.
     */
    private static function trim_xml_text_fields(\SimpleXMLElement $xmldata): void {
        foreach ($xmldata->xpath('//text') as $text) {
            if (count($text->children()) === 0) {
                $text[0] = trim((string) $text);
            }
        }
    }

    /**
     * Reject XML text formats which Moodle replaces with HTML during import.
     *
     * @param \SimpleXMLElement $question Question XML to inspect.
     */
    private static function assert_text_formats_are_portable(\SimpleXMLElement $question): void {
        $fields = [
            'questiontext', 'generalfeedback', 'specificfeedback', 'questionnote', 'questiondescription',
            'prtcorrect', 'prtpartiallycorrect', 'prtincorrect', 'hint', 'hintcontent',
        ];
        foreach ($fields as $field) {
            foreach ($question->{$field} as $element) {
                self::assert_text_format_is_portable($element);
            }
        }
        foreach ($question->prt as $prt) {
            foreach ($prt->node as $node) {
                foreach (['truefeedback', 'falsefeedback'] as $field) {
                    foreach ($node->{$field} as $element) {
                        self::assert_text_format_is_portable($element);
                    }
                }
            }
        }
    }

    /**
     * Reject one unrecognised XML text format.
     *
     * @param \SimpleXMLElement $element XML text-field wrapper.
     */
    private static function assert_text_format_is_portable(\SimpleXMLElement $element): void {
        if (!isset($element['format'])) {
            return;
        }
        $format = trim((string) $element['format']);
        if (!in_array($format, self::XML_TEXT_FORMATS, true)) {
            throw new \stack_exception(\stack_string('unknownxmltextformat', $format));
        }
    }

    /**
     * Require the input and validation placeholders that Moodle requires in
     * the question text.
     *
     * @param string $questiontext Question text to inspect.
     */
    private static function assert_validation_placeholders(string $questiontext): void {
        $multilang = new \stack_multilang();
        $languages = $multilang->languages_used($questiontext);
        if ($languages) {
            foreach ($languages as $language) {
                self::assert_validation_placeholders_in_text($multilang->filter($questiontext, $language));
            }
            return;
        }

        self::assert_validation_placeholders_in_text($questiontext);
    }

    /**
     * Require one input and validation placeholder for each input in one language's text.
     *
     * @param string $questiontext Question text to inspect.
     */
    private static function assert_validation_placeholders_in_text(string $questiontext): void {
        $inputs = array_count_values(\stack_utils::extract_placeholders($questiontext, 'input'));
        $validations = array_count_values(\stack_utils::extract_placeholders($questiontext, 'validation'));
        $inputnames = array_unique(array_merge(array_keys($inputs), array_keys($validations)));
        foreach ($inputnames as $inputname) {
            $inputcount = $inputs[$inputname] ?? 0;
            $validationcount = $validations[$inputname] ?? 0;
            if ($inputcount === 0) {
                throw new \stack_exception(\stack_string('questiontextmustcontain', "[[input:{$inputname}]]"));
            }
            if ($inputcount > 1) {
                throw new \stack_exception(\stack_string('questiontextonlycontain', "[[input:{$inputname}]]"));
            }
            if ($validationcount === 0) {
                throw new \stack_exception(\stack_string('questiontextmustcontain', "[[validation:{$inputname}]]"));
            }
            if ($validationcount > 1) {
                throw new \stack_exception(\stack_string('questiontextonlycontain', "[[validation:{$inputname}]]"));
            }
        }
    }

    /**
     * Require input definitions and question-text placeholders to correspond.
     *
     * Moodle discards an input definition which no longer has placeholders in
     * the question text. Conversely, a non-default input introduced only by
     * placeholders has no form configuration after import. Both cases are
     * rejected by /test as non-portable.
     *
     * @param string $questiontext Question text to inspect.
     * @param string[] $configuredinputs Names of the XML input definitions.
     */
    private static function assert_input_placeholders(string $questiontext, array $configuredinputs): void {
        $placeholders = array_unique(array_merge(
            \stack_utils::extract_placeholders($questiontext, 'input'),
            \stack_utils::extract_placeholders($questiontext, 'validation')
        ));
        foreach ($configuredinputs as $inputname) {
            if (!in_array($inputname, $placeholders, true)) {
                throw new \stack_exception(\stack_string('inputwillberemoved', $inputname));
            }
        }
        foreach ($placeholders as $inputname) {
            if (!in_array($inputname, $configuredinputs, true)) {
                throw new \stack_exception(\stack_string('inputmustbesetup', $inputname));
            }
        }
    }

    /**
     * Apply Moodle's question-text placeholder checks which are specific to
     * multilingual questions.
     *
     * @param string $questiontext Question text to inspect.
     * @param string $specificfeedback Specific feedback to inspect.
     */
    private static function assert_question_text_placeholders_are_portable(
        string $questiontext,
        string $specificfeedback
    ): void {
        $multilang = new \stack_multilang();
        $combinedtext = $questiontext . $specificfeedback;
        $languages = $multilang->languages_used($combinedtext);
        if ($languages) {
            $reference = null;
            foreach ($languages as $language) {
                $feedbacks = array_count_values(
                    \stack_utils::extract_placeholders($multilang->filter($combinedtext, $language), 'feedback')
                );
                if ($reference !== null && $feedbacks != $reference) {
                    throw new \stack_exception(\stack_string('questiontextfeedbacklanguageproblems'));
                }
                $reference = $feedbacks;
            }
        }

        $sloppytags = \stack_utils::extract_placeholders_sloppy($questiontext, 'input');
        $sloppytags = array_merge(\stack_utils::extract_placeholders_sloppy($questiontext, 'validation'), $sloppytags);
        $sloppytags = array_merge(\stack_utils::extract_placeholders_sloppy($questiontext, 'prt'), $sloppytags);
        foreach ($sloppytags as $placeholder) {
            throw new \stack_exception(\stack_string('questiontextplaceholderswhitespace', $placeholder));
        }

        $languages = $multilang->languages_used($questiontext);
        if ($languages) {
            $reference = null;
            foreach ($languages as $language) {
                $text = $multilang->filter($questiontext, $language);
                $inputs = array_count_values(\stack_utils::extract_placeholders($text, 'input'));
                $validations = array_count_values(\stack_utils::extract_placeholders($text, 'validation'));
                $names = array_unique(array_merge(array_keys($inputs), array_keys($validations)));
                $counts = [];
                foreach ($names as $name) {
                    $counts[$name] = [$inputs[$name] ?? 0, $validations[$name] ?? 0];
                }
                if ($reference !== null && $counts != $reference) {
                    throw new \stack_exception(\stack_string('inputlanguageproblems'));
                }
                $reference = $counts;
            }
        }
    }

    /**
     * Require every PRT feedback placeholder to be unique and to match a PRT.
     *
     * Moodle derives the PRTs to save from feedback placeholders. Consequently,
     * duplicate placeholders are invalid, a placeholder without configuration
     * cannot be saved, and a configured PRT without a placeholder is dropped.
     * The test route reports all of these portability problems.
     *
     * @param string $questiontext Question text to inspect.
     * @param string $specificfeedback Specific feedback to inspect.
     * @param string[] $prtnames Configured PRT names.
     */
    private static function assert_prt_feedback_placeholders(
        string $questiontext,
        string $specificfeedback,
        array $prtnames
    ): void {
        $feedbacks = array_count_values(
            \stack_utils::extract_placeholders($questiontext . $specificfeedback, 'feedback')
        );
        foreach ($feedbacks as $prtname => $count) {
            if ($count > 1) {
                throw new \stack_exception(
                    \stack_string('questiontextfeedbackonlycontain', "[[feedback:{$prtname}]]")
                );
            }
            if (!in_array($prtname, $prtnames, true)) {
                throw new \stack_exception(\stack_string('prtmustbesetup'));
            }
        }
        foreach ($prtnames as $prtname) {
            if (!isset($feedbacks[$prtname])) {
                throw new \stack_exception(\stack_string('prtwillberemoved', $prtname));
            }
        }
    }

    /**
     * Validate question-level CASText fields and the placeholders which are
     * invalid in each field.
     *
     * @param \qtype_stack_question $question Loaded question.
     * @param SimpleXMLElement $questiondata Source XML question element.
     * @param bool $strictmoodlecompatibility Whether Moodle-only checks apply.
     */
    private static function assert_valid_question_text_fields(
        \qtype_stack_question $question,
        SimpleXMLElement $questiondata,
        bool $strictmoodlecompatibility
    ): void {
        if (trim($question->questionvariables) !== '') {
            $inputnames = array_unique(array_merge(
                \stack_utils::extract_placeholders($question->questiontext, 'input'),
                \stack_utils::extract_placeholders($question->questiontext, 'validation')
            ));
            $keyval = new \stack_cas_keyval($question->questionvariables, $question->options, 1);
            if (!$keyval->get_valid($inputnames)) {
                throw new \stack_exception(implode(' ', $keyval->get_errors()));
            }
        }

        self::assert_valid_castext_field(
            $question->specificfeedback,
            'specificfeedback',
            \stack_string('specificfeedback'),
            ['input', 'validation']
        );
        self::assert_valid_castext_field(
            $question->generalfeedback,
            'generalfeedback',
            \get_string('generalfeedback', 'question'),
            ['input', 'validation', 'feedback']
        );

        $randomvariants = \qtype_stack_question::random_variants_check_with_includes(
            $question->questionvariables
        );
        if ($strictmoodlecompatibility && $randomvariants && $question->questionnote === '') {
            throw new \stack_exception(\stack_string('questionnotempty'));
        }
        if ($strictmoodlecompatibility && !isset($questiondata->questionnote->text) && $randomvariants) {
            throw new \stack_exception(\stack_string('questionnotempty'));
        }
        self::assert_valid_castext_field(
            $question->questionnote,
            'questionnote',
            \stack_string('questionnote'),
            ['input', 'validation', 'feedback']
        );

        self::assert_valid_castext_field(
            $question->questiondescription,
            'questiondescription',
            \stack_string('questiondescription'),
            ['input', 'validation', 'feedback']
        );
    }

    /**
     * Apply Moodle's CASText validation and reject placeholders which cannot
     * work in the field being validated.
     *
     * @param string $castext Source text to validate.
     * @param string $fieldname Field name for CASText error context.
     * @param string $fieldlabel Localised field name for placeholder errors.
     * @param string[] $forbiddenplaceholders Placeholder types forbidden in this field.
     */
    private static function assert_valid_castext_field(
        string $castext,
        string $fieldname,
        string $fieldlabel,
        array $forbiddenplaceholders = []
    ): void {
        self::assert_valid_castext($castext, $fieldname);
        foreach ($forbiddenplaceholders as $type) {
            if (\stack_utils::extract_placeholders($castext, $type)) {
                throw new \stack_exception(\stack_string(
                    'fieldshouldnotcontainplaceholder',
                    ['field' => $fieldlabel, 'type' => $type]
                ));
            }
        }
    }

    /**
     * Apply Moodle's CASText validation.
     *
     * @param string $castext Source text to validate.
     * @param string $fieldname Field name for CASText error context.
     */
    private static function assert_valid_castext(string $castext, string $fieldname): void {
        if ($castext && strpos($castext, '$$') !== false) {
            throw new \stack_exception(\stack_string('forbiddendoubledollars'));
        }

        $evaluatable = \castext2_evaluatable::make_from_source($castext, 'validation-' . $fieldname);
        if (!$evaluatable->get_valid()) {
            throw new \stack_exception($evaluatable->get_errors());
        }

        $unrecognisedtags = \stack_fact_sheets::get_unrecognised_tags($castext);
        if ($unrecognisedtags) {
            throw new \stack_exception(\stack_string(
                'unrecognisedfactstags',
                ['tags' => implode(', ', $unrecognisedtags)]
            ));
        }
        if ($evaluatable->get_errors()) {
            throw new \stack_exception($evaluatable->get_errors());
        }
    }

    /**
     * Apply Moodle's validation for a short CAS expression.
     *
     * @param string $casstring Source text to validate.
     * @param string $requiredmessage String identifier for a blank value.
     */
    private static function assert_valid_cas_string(string $casstring, string $requiredmessage): void {
        if (trim($casstring) === '') {
            throw new \stack_exception(\stack_string($requiredmessage));
        }
        if (strlen($casstring) > 255) {
            throw new \stack_exception(\stack_string('strlengtherror'));
        }
        $container = \stack_ast_container::make_from_teacher_source(
            $casstring,
            '',
            new \stack_cas_security()
        );
        if (!$container->get_valid()) {
            throw new \stack_exception($container->get_errors());
        }
        if (substr(trim($casstring), -1) === ';') {
            throw new \stack_exception(\stack_string('nosemicolon'));
        }
    }

    /**
     * Normalise and validate PRT graph structures before testing.
     *
     * Moodle changes a link to a missing node to stop during import. The API
     * test route does the same, reports the repair as a warning, and then runs
     * the tests against that repaired graph. It also uses the graph root rather
     * than XML node order, reporting when those differ. Other routes retain
     * their permissive loading behaviour.
     *
     * @param \stdClass $prtdata PRT data assembled by the loader.
     * @return array Warnings raised while normalising the graph.
     */
    private static function normalise_and_validate_prt_graph(\stdClass $prtdata): array {
        $warnings = [];
        $graph = new \stack_abstract_graph();
        foreach ($prtdata->nodes as $node) {
            foreach (
                [
                    'true' => $node->truenextnode,
                    'false' => $node->falsenextnode,
                ] as $branch => $nextnode
            ) {
                if ($nextnode != -1 && !array_key_exists((int) $nextnode, $prtdata->nodes)) {
                    $warnings[] = \stack_string('missingnextnode', [
                        'type' => ucfirst($branch),
                        'prt' => $prtdata->name,
                        'node' => $node->nodename,
                    ]);
                    $node->{$branch . 'nextnode'} = '-1';
                }
            }
            $graph->add_prt_node(
                (int) $node->nodename + 1,
                $node->description,
                $node->truenextnode == -1 ? null : (int) $node->truenextnode + 1,
                $node->falsenextnode == -1 ? null : (int) $node->falsenextnode + 1
            );
        }
        $graph->layout();

        $roots = $graph->get_roots();
        if (count($roots) === 0) {
            throw new \stack_exception(\stack_string('noroots'));
        }
        if (count($roots) > 1) {
            throw new \stack_exception(\stack_string('nodenotused'));
        }
        if ($graph->get_broken_cycles()) {
            throw new \stack_exception(\stack_string('nodeloopdetected'));
        }

        $root = (int) array_key_first($roots) - 1;
        $firstxmlnode = array_key_first($prtdata->nodes);
        if ($root !== $firstxmlnode) {
            $warnings[] = \stack_string('api_prt_root_order', [
                'prt' => $prtdata->name,
                'root' => $root,
                'first' => $firstxmlnode,
            ]);
        }
        $prtdata->firstnodename = (string) $root;

        return $warnings;
    }

    /**
     * Scan XML using a network-disabled reader and reject DTD usage.
     *
     * @param string $xml raw XML.
     */
    private static function assert_no_doctype(string $xml): void {
        $previous = libxml_use_internal_errors(true);
        $reader = new \XMLReader();
        try {
            if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new \stack_exception(\get_string('api_invalid_xml', 'qtype_stack'));
            }

            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new \stack_exception(\get_string('api_forbidden_doctype', 'qtype_stack'));
                }
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Reject oversized XML or YAML payloads before parsing.
     *
     * @param string $definition raw XML or YAML.
     */
    private static function assert_source_size(string $definition): void {
        if (strlen($definition) > self::MAX_SOURCE_BYTES) {
            throw new \stack_exception(\get_string('api_source_too_large', 'qtype_stack'));
        }
    }

    /**
     * Reject parsed documents that expand past a safe element count.
     *
     * @param SimpleXMLElement $xmldata parsed XML document.
     */
    private static function assert_xml_node_limit(SimpleXMLElement $xmldata): void {
        if (self::count_xml_nodes($xmldata) > self::MAX_XML_NODE_COUNT) {
            throw new \stack_exception(\get_string('api_too_many_nodes', 'qtype_stack'));
        }
    }

    /**
     * Count XML elements recursively.
     *
     * @param SimpleXMLElement $xmldata parsed XML document.
     * @return int number of elements in the document.
     */
    private static function count_xml_nodes(SimpleXMLElement $xmldata): int {
        $count = 1;
        foreach ($xmldata->children() as $child) {
            $count += self::count_xml_nodes($child);
            if ($count > self::MAX_XML_NODE_COUNT) {
                return $count;
            }
        }
        return $count;
    }

    /**
     * Converts a YAML string to a SimpleXMLElement object.
     *
     * @param string $yamlstring The YAML string to convert.
     * @return SimpleXMLElement The resulting XML object.
     * @throws \stack_exception If the YAML string is invalid.
     */
    public static function yaml_to_xml($yamlstring) {
        $yaml = Yaml::parse($yamlstring);
        if (!$yaml) {
            throw new \stack_exception(\get_string('api_invalid_yaml_or_xml', 'qtype_stack'));
        }
        $xml = new SimpleXMLElement("<?xml version='1.0' encoding='UTF-8'?><quiz></quiz>");
        $question = $xml->addChild('question');
        $question->addAttribute('type', 'stack');

        self::array_to_xml($yaml, $question);
        // Name is a special case. Has text tag but no format.
        $name = (string) $xml->question->name ? (string) $xml->question->name : self::get_default('question', 'name', 'Default');
        $xml->question->name = new SimpleXMLElement('<root></root>');
        $xml->question->name->text = $name;
        return $xml;
    }

    /**
     * Recursively converts an associative array to XML.
     */
    public static function array_to_xml($data, &$xml) {
        foreach ($data as $key => $value) {
            if (strpos($key, 'format') !== false && in_array(str_replace('format', '', $key), self::TEXTFIELDS)) {
                $nodekey = str_replace('format', '', $key);
                if (!isset($xml->$nodekey)) {
                    $xml->addChild($nodekey);
                    $xml->{$nodekey}['format'] = $value;
                } else {
                    continue;
                }
            } else if (in_array($key, self::TEXTFIELDS)) {
                // Convert basic YAML field to node with text and format fields.
                if ($key !== 'name') {
                    // Name is used in multiple places and sometimes has text property and sometimes not.
                    // Handled in yaml_to_xml().
                    $subnode = $xml->addChild($key);
                    $subvalue = ['text' => $value];
                    if (isset($data[$key . 'format'])) {
                        $subnode['format'] = $data[$key . 'format'];
                    }
                    self::array_to_xml($subvalue, $subnode);
                } else {
                    $xml->$key = $value;
                }
            } else if (in_array($key, self::ARRAYFIELDS)) {
                // Certain fields need special handling to strip out
                // numeric keys.
                foreach ($value as $element) {
                    if (is_array($element)) {
                        $subnode = $xml->addChild($key);
                        self::array_to_xml($element, $subnode);
                    } else {
                        $xml->addChild($key, $element);
                    }
                }
            } else if (is_array($value)) {
                $subnode = $xml->addChild($key);
                self::array_to_xml($value, $subnode);
            } else {
                if ($key === 'text') {
                    $textnode = $xml->addChild('text');
                    self::add_cdata($textnode, $value);
                } else {
                    $xml->$key = $value;
                }
            }
        }
    }

    /**
     * Converts a SimpleXMLElement object to an array for conversion to YAML.
     *
     * @param SimpleXMLElement The resulting XML object.
     * @return array The resulting array.
     */
    public static function xml_to_array($xmldata, &$output = []) {
        foreach ($xmldata as $key => $value) {
            if (in_array($key, self::TEXTFIELDS)) {
                if (isset($value->text)) {
                    $output[$key] = (string) $value->text;
                } else {
                    $output[$key] = (string) $value;
                }
                if (isset($xmldata->{$key}['format'])) {
                    $output[$key . 'format'] = (string) $xmldata->{$key}['format'];
                }
            } else if ($value instanceof SimpleXMLElement && $value->count()) {
                if (in_array($key, self::ARRAYFIELDS)) {
                    $output[$key][] = self::xml_to_array($value);
                } else {
                    $output[$key] = [];
                    self::xml_to_array($value, $output[$key]);
                }
            } else {
                if (in_array($key, self::ARRAYFIELDS)) {
                    $output[$key][] = (string) $value;
                } else {
                    $output[$key] = (string) $value;
                }
            }
        }
        return $output;
    }

    /**
     * Detects differences between the provided XML or YAML and the default question structure.
     *
     * @param string $xml The XML or YAML string to compare.
     * @param bool $includeuseddefaults Whether to include the defaults used in the result.
     * @return string|array The differences in YAML format, optionally with defaults used.
     */
    public static function detect_differences($xml, bool $includeuseddefaults = false) {
        if (!self::$defaults) {
                self::$defaults = Yaml::parseFile(__DIR__ . '/../questiondefaults.yml');
        }
        $xmldata = self::parse_question_definition($xml);

        if (count($xmldata->question) != 1) {
            $multipleerror = new \stack_exception(\get_string('api_invalid_question_count', 'qtype_stack'));
            $multipleerror->debuginfo = self::MULTIPLE_Q;
            throw $multipleerror;
        }

        if (((string) $xmldata->question->attributes()->type) !== "stack") {
            $nonstackerror = new \stack_exception(\get_string('api_not_stack_question', 'qtype_stack'));
            $nonstackerror->debuginfo = self::NON_STACK_Q;
            throw $nonstackerror;
        }
        self::$resolveddefaults = [];
        try {
            self::loadxml($xml);
            $resolveddefaults = self::$resolveddefaults;
        } finally {
            self::$resolveddefaults = null;
        }
        $questiondefaults = ($resolveddefaults['question'] ?? []) + self::$defaults['question'];
        $inputdefaults = ($resolveddefaults['input'] ?? []) + self::$defaults['input'];
        $prtdefaults = ($resolveddefaults['prt'] ?? []) + self::$defaults['prt'];
        $nodedefaults = ($resolveddefaults['node'] ?? []) + self::$defaults['node'];
        $qtestdefaults = ($resolveddefaults['qtest'] ?? []) + self::$defaults['qtest'];
        $testinputdefaults = ($resolveddefaults['testinput'] ?? []) + self::$defaults['testinput'];
        $expecteddefaults = ($resolveddefaults['expected'] ?? []) + self::$defaults['expected'];
        $plaindata = self::xml_to_array($xmldata);
        // NB: xml_to_array() represents an empty <question> element as an empty string. The
        // difference API treats that as a question with no explicitly supplied fields.
        if (!is_array($plaindata['question'])) {
            $plaindata['question'] = [];
        }
        $diff = self::obj_diff(self::$defaults['question'], $plaindata['question']);
        $useddefaults = [
            'question' => self::find_used_defaults($plaindata['question'], $questiondefaults),
            'input' => [],
            'prt' => [],
            'qtest' => [],
        ];

        $isquestiontext = isset($plaindata['question']['questiontext']);
        $isdefaultinput = preg_match(
            "/\[\[input:" . self::get_default('input', 'name', 'ans1') . "\]\]/",
            self::get_default('question', 'questiontext', '<p>Default question</p><p>[[input:ans1]] [[validation:ans1]]</p>')
        );
        $isrequesteddefaultinput = isset($plaindata['question']['questiontext']) && preg_match(
            "/\[\[input:" . self::get_default('input', 'name', 'ans1') . "\]\]/",
            $plaindata['question']['questiontext']
        );
        $isfeedback = isset($plaindata['question']['specificfeedback']);
        $isdefaultprt = preg_match(
            "/\[\[feedback:" . self::get_default('prt', 'name', 'prt1') . "\]\]/",
            self::get_default('question', 'specificfeedback', '[[feedback:prt1]]')
        );
        $isrequesteddefaultprt = isset($plaindata['question']['questiontext']) &&
            isset($plaindata['question']['specificfeedback']) &&
            preg_match(
                "/\[\[feedback:{" . self::get_default('prt', 'name', 'prt1') . "}\]\]/",
                $plaindata['question']['questiontext'] . $plaindata['question']['specificfeedback']
            );
        if (!empty($plaindata['question']['input'])) {
            $diffinputs = [];
            foreach ($plaindata['question']['input'] as $input) {
                $diffinput = self::obj_diff(self::$defaults['input'], $input);
                $diffinputs[] = $diffinput;
                $useddefaultinput = self::find_used_defaults($input, $inputdefaults);
                if ($useddefaultinput !== []) {
                    $inputname = $input['name'] ?? $inputdefaults['name'];
                    $useddefaults['input'][(string) $inputname] = $useddefaultinput;
                }
            }
            $diff['input'] = $diffinputs;
            // We need to create an input if questiontext contains [[input:ansnamedefault]] or
            // questiontext doesn't exist and default contains [[input:ansnamedefault]].
        } else if ((!$isquestiontext && $isdefaultinput) || $isrequesteddefaultinput) {
            $diff['input'] = [['name' => self::get_default('input', 'name', 'ans1'),
                'type' => self::get_default('input', 'type', 'algebraic'),
                'tans' => self::get_default('input', 'tans', 'ta1'),
                'forbidfloat' => self::get_default('input', 'forbidfloat', '1'),
                'requirelowestterms' => self::get_default('input', 'requirelowestterms', '0'),
                'checkanswertype' => self::get_default('input', 'checkanswertype', '0'),
                'mustverify' => self::get_default('input', 'mustverify', '1'),
                'showvalidation' => self::get_default('input', 'showvalidation', '1')]];
            $useddefaults['input'][(string) $inputdefaults['name']] =
                self::find_used_defaults([], $inputdefaults);
        } else {
            $diff['input'] = [];
            if (self::get_default('question', 'defaultgrade', 1) !== 0) {
                $diff['defaultgrade'] = '0';
                $useddefaults['question']['defaultgrade'] = '0';
            } else {
                unset($diff['defaultgrade']);
            }
        }
        if (!array_key_exists('specificfeedback', $plaindata['question'])) {
            $useddefaults['question']['specificfeedback'] = (
                ((!$isquestiontext && $isdefaultinput) || $isrequesteddefaultinput) ?
                self::get_default('question', 'specificfeedback', '[[feedback:prt1]]') : ''
            );
        }
        if (!empty($plaindata['question']['prt'])) {
            $diffprts = [];
            foreach ($plaindata['question']['prt'] as $prt) {
                $diffprt = self::obj_diff(self::$defaults['prt'], $prt);
                $useddefaultprt = self::find_used_defaults($prt, $prtdefaults);
                $useddefaultnodes = [];
                foreach ($prt['node'] ?? [] as $node) {
                    $diffnode = self::obj_diff(self::$defaults['node'], $node);
                    $useddefaultnode = self::find_used_defaults($node, $nodedefaults);
                    if ($useddefaultnode !== []) {
                        $nodename = $node['name'] ?? $nodedefaults['name'];
                        $useddefaultnodes[(string) $nodename] = $useddefaultnode;
                    }
                    if (substr($diffnode['answertest'], 0, 2) === 'AT') {
                        unset($diffnode['sans']);
                        unset($diffnode['tans']);
                        unset($diffnode['testoptions']);
                    }
                    if (
                        substr(self::get_default('node', 'answertest', 'AlgEquiv'), 0, 2) === 'AT' &&
                            substr($diffnode['answertest'], 0, 2) !== 'AT'
                    ) {
                        // This occurs if answertest set in XML but summary in defaults.
                        // We need to build a summary from supplied XML fields and default summary.
                        $diffanswertest = isset($node['answertest']) ?
                            'AT' . $node['answertest'] :
                            self::split_answertest(self::get_default('node', 'answertest', 'AlgEquiv'))[0];
                        $diffsans = isset($node['sans']) ? $node['sans'] : self::get_default('node', 'sans', 'ans1');
                        $difftans = isset($node['tans']) ? $node['tans'] : self::get_default('node', 'tans', 'ta1');
                        $difftestoptions = isset($node['testoptions']) ?
                            $node['testoptions'] : self::get_default('node', 'testoptions', '');
                        $diffnode['answertest'] =
                            "{$diffanswertest}({$diffsans},{$difftans}" .
                            ($difftestoptions !== '' ? ",{$difftestoptions}" : '') . ')';
                        unset($diffnode['sans']);
                        unset($diffnode['tans']);
                        unset($diffnode['testoptions']);
                    }

                    $diffprt['node'][] = $diffnode;
                }
                if ($useddefaultnodes !== []) {
                    $useddefaultprt['node'] = $useddefaultnodes;
                }
                $diffprts[] = $diffprt;
                if ($useddefaultprt !== []) {
                    $prtname = $prt['name'] ?? $prtdefaults['name'];
                    $useddefaults['prt'][(string) $prtname] = $useddefaultprt;
                }
            }
            $diff['prt'] = $diffprts;
            // We need to create a PRT if questiontext contains [[input:ansnamedefault]] or
            // questiontext doesn't exist and default contains [[input:ansnamedefault]].
        } else if (
            ((!$isfeedback && $isdefaultprt) || $isrequesteddefaultprt) &&
            ((!$isquestiontext && $isdefaultinput) || $isrequesteddefaultinput)
        ) {
            $prtnode = ['name' => self::get_default('node', 'name', '0'),
                    'answertest' => self::get_default('node', 'answertest', 'AlgEquiv'), ];
            if (substr($prtnode['answertest'], 0, 2) !== 'AT') {
                $prtnode['sans'] = self::get_default('node', 'sans', 'ans1');
                $prtnode['tans'] = self::get_default('node', 'tans', 'ta1');
            }
            $prtnode['quiet'] = self::get_default('node', 'quiet', '0');
            $diff['prt'] = [['name' => self::get_default('prt', 'name', 'prt1'),
                'autosimplify' => self::get_default('prt', 'autosimplify', '1'),
                'feedbackstyle' => self::get_default('prt', 'feedbackstyle', '1'),
                'node' => [$prtnode]]];
            $defaultprt = self::find_used_defaults([], $prtdefaults);
            $defaultprt['node'] = [
                (string) $nodedefaults['name'] => self::find_used_defaults([], $nodedefaults),
            ];
            $useddefaults['prt'][(string) $prtdefaults['name']] = $defaultprt;
        } else {
            $diff['prt'] = [];
        }
        if (!empty($plaindata['question']['deployedseed'])) {
            $deployedseed = [];
            foreach ($plaindata['question']['deployedseed'] as $seed) {
                $deployedseed[] = (string) $seed;
            }
            if (count($deployedseed)) {
                $diff['deployedseed'] = $deployedseed;
            }
        }
        if (!empty($plaindata['question']['qtest'])) {
            $difftests = [];
            foreach ($plaindata['question']['qtest'] as $test) {
                $difftest = [];
                $difftest['testcase'] = $test['testcase'] ?? self::$defaults['qtest']['testcase'];
                $difftest = array_merge($difftest, self::obj_diff(self::$defaults['qtest'], $test));
                $useddefaulttest = self::find_used_defaults($test, $qtestdefaults);
                $useddefaulttestinputs = [];
                foreach ($test['testinput'] ?? [] as $tinput) {
                    $difftinput = [];
                    $difftinput['name'] = $tinput['name'] ?? self::$defaults['testinput']['name'];
                    $difftinput = array_merge($difftinput, self::obj_diff(self::$defaults['testinput'], $tinput));
                    $difftest['testinput'][] = $difftinput;
                    $useddefaulttestinput = self::find_used_defaults(
                        $tinput,
                        $testinputdefaults
                    );
                    if ($useddefaulttestinput !== []) {
                        $testinputname = $tinput['name'] ?? $testinputdefaults['name'];
                        $useddefaulttestinputs[(string) $testinputname] = $useddefaulttestinput;
                    }
                }
                if ($useddefaulttestinputs !== []) {
                    $useddefaulttest['testinput'] = $useddefaulttestinputs;
                }
                $useddefaultexpected = [];
                foreach ($test['expected'] ?? [] as $texpected) {
                    $difftexpected = [];
                    $difftexpected['name'] = $texpected['name'] ?? self::$defaults['expected']['name'];
                    $difftexpected = array_merge($difftexpected, self::obj_diff(self::$defaults['expected'], $texpected));
                    $difftest['expected'][] = $difftexpected;
                    $useddefaultexpectedresult = self::find_used_defaults(
                        $texpected,
                        $expecteddefaults
                    );
                    if ($useddefaultexpectedresult !== []) {
                        $expectedname = $texpected['name'] ?? $expecteddefaults['name'];
                        $useddefaultexpected[(string) $expectedname] = $useddefaultexpectedresult;
                    }
                }
                if ($useddefaultexpected !== []) {
                    $useddefaulttest['expected'] = $useddefaultexpected;
                }
                $difftests[] = $difftest;
                if ($useddefaulttest !== []) {
                    $testcase = $test['testcase'] ?? $qtestdefaults['testcase'];
                    $useddefaults['qtest'][(string) $testcase] = $useddefaulttest;
                }
            }
            $diff['qtest'] = $difftests;
        }
        $yaml = Yaml::dump($diff, 10, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK | Yaml::DUMP_COMPACT_NESTED_MAPPING);
        if ($includeuseddefaults) {
            foreach ($useddefaults as $key => $value) {
                if ($value === []) {
                    unset($useddefaults[$key]);
                }
            }
            return [
                'diff' => $yaml,
                'useddefaults' => self::used_defaults_to_object($useddefaults),
            ];
        }
        return $yaml;
    }

    /**
     * Find default fields that are absent from a question definition.
     *
     * @param array $data The question data.
     * @param array $defaults The defaults to compare with the question data.
     * @return array The defaults used by the API.
     */
    private static function find_used_defaults(array $data, array $defaults): array {
        $useddefaults = [];
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $data)) {
                $useddefaults[$key] = $value;
            } else if (is_array($value) && is_array($data[$key])) {
                $nested = self::find_used_defaults($data[$key], $value);
                if ($nested !== []) {
                    $useddefaults[$key] = $nested;
                }
            }
        }
        return $useddefaults;
    }

    /**
     * Convert the used-default hierarchy into objects for JSON output.
     *
     * Identifier maps may have numeric names, for example node `0` or testcase
     * `1`. PHP arrays convert those keys to integers and JSON encodes a
     * sequential array as a list, so cast every level to an object explicitly.
     *
     * @param array $useddefaults The used defaults hierarchy.
     * @return object The hierarchy represented exclusively with JSON objects.
     */
    private static function used_defaults_to_object(array $useddefaults): object {
        foreach ($useddefaults as $key => $value) {
            if (is_array($value)) {
                $useddefaults[$key] = self::used_defaults_to_object($value);
            }
        }
        return (object) $useddefaults;
    }

    /**
     * Compares two objects and returns the differences as an array.
     *
     * @param object $obj1 The first object to compare.
     * @param object $obj2 The second object to compare.
     * @return array An associative array of differences.
     */
    public static function obj_diff($obj1, $obj2): array {
        $a1 = (array) $obj1;
        $a2 = (array) $obj2;
        return self::arr_diff($a1, $a2);
    }

    /**
     * Compares two arrays and returns the differences as an associative array.
     *
     * @param array $a1 The first array to compare.
     * @param array $a2 The second array to compare.
     * @return array An associative array of differences.
     */
    public static function arr_diff($a1, $a2): array {
        $r = [];
        foreach ($a1 as $k => $v) {
            if (in_array($k, self::ALWAYS_SHOWN)) {
                if (array_key_exists($k, $a2)) {
                    $r[$k] = $a2[$k];
                } else {
                    $r[$k] = $v;
                }
                continue;
            }
            if (array_key_exists($k, $a2)) {
                if (is_array($v)) {
                    $rad = self::arr_diff($v, (array) $a2[$k]);
                    if (count($rad)) {
                        $r[$k] = $rad;
                    }
                    // Required to avoid rounding errors due to the
                    // conversion from string representation to double.
                } else if (is_double($v)) {
                    if (abs($v - $a2[$k]) > 0.000000000001) {
                        $r[$k] = $a2[$k];
                    }
                } else {
                    if ($v != $a2[$k]) {
                        $r[$k] = $a2[$k];
                    }
                }
            }
        }
        return $r;
    }

    /**
     * Adds a CDATA section to an XML node if the value contains special characters.
     *
     * @param SimpleXMLElement $xml The XML node to add the CDATA to.
     * @param string $value The value to add as CDATA.
     */
    public static function add_cdata(&$xml, $value) {
        if (!empty($value) && htmlspecialchars($value, ENT_COMPAT) != $value) {
            $node = dom_import_simplexml($xml);
            $no = $node->ownerDocument;
            $node->appendChild($no->createCDATASection($value));
        } else {
            $xml[0] = $value;
        }
    }

        /**
         * Split a string into a 4-item array such that:
         * 'AAAA(X(X,X)XX, YYY, ZZZ, WWW)'
         * becomes:
         * [0] => 'AAAA'
         * [1] => 'X(X,X)XX'
         * [2] => 'YYY'
         * [3] => 'ZZZ, WWW'
         * @param string $answertest
         * @return array
         */
    public static function split_answertest($answertest) {
        $result = [];
        $firstbracketpos = strpos($answertest, '(');
        $result[] = substr($answertest, 0, $firstbracketpos);
        $testprops = substr($answertest, $firstbracketpos + 1, strrpos($answertest, ')') - $firstbracketpos - 1);
        $bracketlevel = 0;
        $current = '';
        $count = 0;
        $len = strlen($testprops);
        for ($i = 0; $i < $len; $i++) {
            $char = $testprops[$i];
            if ($char === '(') {
                $bracketlevel++;
                $current .= $char;
            } else if ($char === ')') {
                $bracketlevel--;
                $current .= $char;
            } else if ($char === ',' && $bracketlevel === 0 && $count < 2) {
                $result[] = trim($current);
                $current = '';
                $count++;
            } else {
                $current .= $char;
            }
        }
        $result[] = trim($current);
        // Ensure always 4 items.
        while (count($result) < 4) {
            $result[] = '';
        }
        return $result;
    }
}
