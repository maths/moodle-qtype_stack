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
 * Behat steps definitions for STACK.
 *
 * @package   qtype_stack
 * @category  test
 * @copyright 2014 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');
require_once(__DIR__ . '/../fixtures/apifixtures.class.php');

use Moodle\BehatExtension\Exception\SkippedException;
use PHPUnit\Framework\Assert;

/**
 * Steps definitions related with the question bank management.
 *
 * @package   qtype_stack
 * @category  test
 * @copyright 2014 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qtype_stack extends behat_base {
    /**
     * Convert page names to URLs for steps like 'When I am on the "[identifier]" "[page type]" page'.
     *
     * Recognised page names are:
     * | pagetype       | name meaning              | description                      |
     * | analysis       | Course name > question    | The question analysis page       |
     * | latest preview | Question name             | The latest question version preview |
     * | latest edit    | Question name             | The latest question version edit page |
     *
     * @param string $page identifies which type of page this is, e.g. 'Course competencies'.
     * @param string $identifier identifies the particular page, e.g. 'C1'.
     * @return moodle_url the corresponding URL.
     * @throws Exception with a meaningful error message if the specified page cannot be found.
     */
    protected function resolve_page_instance_url(string $page, string $identifier): moodle_url {
        switch (strtolower($page)) {
            case 'analysis':
                $identifiers = explode('>', $identifier);
                $identifiers = array_map('trim', $identifiers);
                if (count($identifiers) < 2) {
                    throw new Exception("The specified section $identifier is not valid and should be coursename > question.");
                }
                [$courseidentifier, $questionidentifier] = $identifiers;
                $questionid = $this->get_question_id($questionidentifier);
                $courseid = $this->get_course_id($courseidentifier);
                return new moodle_url('/question/type/stack/questiontestreport.php', [
                    'questionid' => $questionid,
                    'courseid' => $courseid,
                ]);

            case 'latest preview':
            case 'latest edit':
                [$questionid, $contextparam, $contextid] = $this->find_latest_question_by_name($identifier);
                $path = strtolower($page) === 'latest preview'
                    ? '/question/bank/previewquestion/preview.php'
                    : '/question/bank/editquestion/question.php';
                return new moodle_url($path, ['id' => $questionid, $contextparam => $contextid]);

            default:
                throw new Exception("Unrecognised page type '{$page}'");
        }
    }

    /**
     * Find the latest question version with the given name and where it is stored.
     *
     * Unlike the core Behat question page resolver, this supports questions that
     * have multiple versions with the same name.
     *
     * @param string $questionname the question name.
     * @return array question id, a string 'cmid' or 'courseid', and its value.
     */
    protected function find_latest_question_by_name(string $questionname): array {
        global $DB;

        // The name identifies a question bank entry in these test fixtures.
        // Moodle permits several versions with that name, so choose any version
        // first, then use the question bank API to find the entry's latest
        // version. This API is available in all supported Moodle versions.
        $questions = $DB->get_records('question', ['name' => $questionname], 'id', 'id', 0, 1);
        if (!$questions) {
            throw new Exception('There is no question with name "' . $questionname . '".');
        }

        $questionid = reset($questions)->id;
        $versions = question_bank::get_all_versions_of_question($questionid);
        $questionid = reset($versions)->questionid;
        $question = question_bank::load_question_data($questionid);
        $context = context_helper::instance_by_id($question->contextid);
        if ($context->contextlevel == CONTEXT_MODULE) {
            return [$questionid, 'cmid', $context->instanceid];
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            return [$questionid, 'courseid', $context->instanceid];
        }

        throw new coding_exception('Unsupported context level ' . $context->contextlevel);
    }

    /**
     * This step looks to see if there is information about a Maxima configuration
     * for testing in the config.php file. If there is, it sets STACK up to use
     * that. If not, it skips this scenario.
     *
     * @When /^I set up STACK using the PHPUnit configuration$/
     */
    public function isetupstackusingthephpunitconfiguration() {
        // The require_once is here, this file may be required by behat before including /config.php.
        require_once(__DIR__ . '/../fixtures/test_maxima_configuration.php');

        if (!qtype_stack_test_config::is_test_config_available()) {
            throw new SkippedException('To run the STACK tests, ' .
                    ' you must define a Maxima configuration in config.php.');
        }

        qtype_stack_test_config::setup_test_maxima_connection();
    }

    /**
     * Select a question category using the Moodle version's existing form step.
     *
     * @When I select the STACK question category :category
     * @param string $category category name.
     */
    public function i_select_the_stack_question_category(string $category): void {
        $questioncontext = behat_context_helper::get('behat_core_question');
        if (method_exists($questioncontext, 'i_apply_question_bank_filter')) {
            $this->execute('behat_core_question::i_apply_question_bank_filter', ['Category', $category]);
        } else {
            $this->execute('behat_forms::i_set_the_field_to', ['Select a category', $category]);
        }
    }

    /**
     * Get the xpath for a given input element.
     * @param string $name the input name, like 'ans1'.
     * @return string the xpath expression.
     */
    protected function input_xpath($name) {
        return "//div[starts-with(@class, 'que stack')]" .
                "//*[(self::select and contains(@id, '_{$name}') or (self::input and contains(@id, '_{$name}'))" .
                " or (self::textarea and contains(@id, '_{$name}')))]";
    }

    /**
     * Get the xpath for a given input element in the Moodle app.
     * @param string $name the input name, like 'ans1'.
     * @return string the xpath expression.
     */
    protected function input_app_xpath($name) {
        return "//section[starts-with(@class, 'que stack')]" .
                "//*[(self::select and contains(@id, '_{$name}') or (self::input and contains(@id, '_{$name}'))" .
                " or (self::textarea and contains(@id, '_{$name}')))]";
    }

    /**
     * Set the response for a given input.
     *
     * @param string $identifier the text of the item to drag. E.g. '2:answer'.
     * @param string $value the response to give.
     *
     * @Given /^I set the input "(?P<name>[^"]*)" to "(?P<value>[^"]*)" in the STACK question$/
     */
    public function i_set_the_part_to_in_the_combined_question($name, $value) {
        $formscontext = behat_context_helper::get('behat_forms');
        $formscontext->i_set_the_field_with_xpath_to($this->input_xpath($name), $value);
    }

    /**
     * Check an answer value
     *
     * @param string $name name of input
     * @param string $value the expected
     *
     * @Given /^I check the input "(?P<name>[^"]*)" is '(?P<value>[^']*)'$/
     */
    public function i_check_input_value($name, $value) {
        $js = <<<EOF
            return (function() {
                let value = document.querySelector('input[id$="$name"]').value;
                return value;
            })();
        EOF;
        $formvalue = $this->evaluate_script($js);
        if ($formvalue !== $value) {
            throw new \Exception("Expected input value '$value' but got '$formvalue'.");
        }
    }

    /**
     * Set a checkbox without clicking it.
     *
     * @param string $fieldname the visible label of the checkbox.
     * @param string $value 1 to check the box, 0 to uncheck it.
     *
     * @When /^I set the checkbox "(?P<fieldname>[^"]*)" to "(?P<value>[01])"$/
     */
    public function i_set_the_checkbox_to(string $fieldname, string $value): void {
        $field = $this->getSession()->getPage()->findField($fieldname);
        if ($field === null) {
            throw new \Exception("Field '$fieldname' not found.");
        }

        $checked = $value === '1';

        $xpath = json_encode(str_replace(["\r\n", "\r", "\n"], ' ', $field->getXpath()));
        $checkedjs = $checked ? 'true' : 'false';
        $js = <<<EOF
            (function() {
                const field = document.evaluate({$xpath}, document, null,
                        XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;
                if (!field) {
                    return;
                }
                field.checked = {$checkedjs};
                field.dispatchEvent(new Event('input', {bubbles: true}));
                field.dispatchEvent(new Event('change', {bubbles: true}));
            })();
        EOF;
        $this->execute_script($js);
    }

    /**
     * Check an iframe element value
     *
     * @param string $id id of element
     * @param string $value the expected
     *
     * @Given /^I check the value of iframe element "(?P<id>[^"]*)" is '(?P<value>[^']*)'$/
     */
    public function i_check_element_value($id, $value) {
        $generalcontext = behat_context_helper::get('behat_general');
        $generalcontext->switch_to_iframe('stack-iframe-1');
        $js = <<<EOF
            return (function() {
                let el = document.getElementById("$id");
                return el ? el.textContent : null;
            })();
        EOF;
        $formvalue = $this->evaluate_script($js);
        $this->getSession()->switchToWindow();
        $formvalue = str_replace(["\r\n", "\r", "\n"], '\n', $formvalue);
        if ($formvalue !== $value) {
            throw new \Exception("Expected element value '$value' but got '$formvalue'.");
        }
    }

    /**
     * Check an iframe element value contains one of three substrings.
     *
     * @param string $id id of element
     * @param string $value1 first expected substring
     * @param string $value2 second expected substring
     * @param string $value3 third expected substring
     *
     * phpcs:disable moodle.Files.LineLength.TooLong
     * @Given /^I check the value of iframe element "(?P<id>[^"]*)" contains one of '(?P<value1>[^']*)' or '(?P<value2>[^']*)' or '(?P<value3>[^']*)'$/
     * phpcs:enable moodle.Files.LineLength.TooLong
     */
    public function i_check_element_value_contains_one_of($id, $value1, $value2, $value3) {
        $generalcontext = behat_context_helper::get('behat_general');
        $generalcontext->switch_to_iframe('stack-iframe-1');
        $js = <<<EOF
            return (function() {
                let el = document.getElementById("$id");
                return el ? el.textContent : null;
            })();
        EOF;
        $formvalue = $this->evaluate_script($js);
        $this->getSession()->switchToWindow();
        $formvalue = str_replace(["\r\n", "\r", "\n"], '\n', $formvalue);
        // MathJax versions differ in where they insert invisible multiplication characters.
        [$formvalue, $value1, $value2, $value3] = str_replace("\u{2062}", '', [$formvalue, $value1, $value2, $value3]);
        if (
            strpos($formvalue, $value1) === false &&
            strpos($formvalue, $value2) === false &&
            strpos($formvalue, $value3) === false
        ) {
            throw new \Exception("Expected element value to contain one of '$value1'," .
                " '$value2' or '$value3' but got '$formvalue'.");
        }
    }

    /**
     * Check a hidden value
     *
     * @param string $name name of hidden field.
     * @param string $value the expected value with current year replaced with XXXX.
     *
     * @Given /^I check the hidden input "(?P<name>[^"]*)" is '(?P<value>[^']*)'$/
     */
    public function i_check_hidden_value($name, $value) {
        $year = date('Y');
        $value = str_replace('XXXX', $year, $value);
        $js = <<<EOF
            return (function() {
                let value = document.querySelector('[name="$name"]').value;
                return value;
            })();
        EOF;
        $formvalue = $this->evaluate_script($js);
        Assert::assertEquals($value, $formvalue);
    }

    /**
     * Check that the active element matches a CSS selector.
     *
     * @Then /^the focused element should be "(?P<selector>[^"]*)" "css_element"$/
     */
    public function the_focused_element_should_be(string $selector): void {
        $selectorjson = json_encode($selector);
        $matches = $this->spin(function ($context, $selectorjson) {
            $js = <<<EOF
                return (function() {
                    const expected = document.querySelector({$selectorjson});
                    const active = document.activeElement;
                    if (!expected || !active) {
                        return false;
                    }
                    return expected === active;
                })();
            EOF;
            return (bool) $context->evaluate_script($js);
        }, $selectorjson, 5, new \Exception('Expected focused element to match "' . $selector . '".'));
        Assert::assertTrue((bool) $matches);
    }

    /**
     * Set the response for a given input in the Moodle app.
     *
     * @param string $identifier the text of the item to drag. E.g. '2:answer'.
     * @param string $value the response to give.
     *
     * @Given /^I set the input "(?P<name>[^"]*)" to "(?P<value>[^"]*)" in the STACK app question$/
     */
    public function i_set_the_part_to_in_the_combined_question_in_app($name, $value) {
        $formscontext = behat_context_helper::get('behat_forms');
        $formscontext->i_set_the_field_with_xpath_to($this->input_app_xpath($name), $value);
    }

    /**
     * Set a multiline response for a given input.
     *
     * @param string $name name of the input
     * @param PyStringNode $value
     *
     * @Given /^I set the STACK input "(?P<name>[^"]*)" to multiline:$/
     */
    public function i_set_multiline($name, $value) {
        $formscontext = behat_context_helper::get('behat_forms');
        $formscontext->i_set_the_field_with_xpath_to($this->input_xpath($name), (string)$value);
    }

    /**
     * Set a multiline response for a given input in the app.
     *
     * @param string $name name of the input
     * @param PyStringNode $value
     *
     * @Given /^I set the STACK input "(?P<name>[^"]*)" to multiline in app:$/
     */
    public function i_set_multiline_in_app($name, $value) {
        $formscontext = behat_context_helper::get('behat_forms');
        $formscontext->i_set_the_field_with_xpath_to($this->input_app_xpath($name), (string)$value);
    }

    /**
     * Drag a JSX element on top of another one.
     *
     * @param string $elementnameinput1 name of input holding JSXelement id.
     * @param string $elementnameinput2 name of input holding JSXelement id.
     *
     * @When /^I drag JSXelement "(?P<element1>[^"]*)" to JSXelement "(?P<element2>[^"]*)"$/
     *
     */
    public function i_drag_jsx_element($elementnameinput1, $elementnameinput2) {
        $js = <<<EOF
            return (function() {
                let element1Id = document.querySelectorAll('[id$="_$elementnameinput1"]')[0].value;
                let element2Id = document.querySelectorAll('[id$="_$elementnameinput2"]')[0].value;
                return [element1Id, element2Id];
            })();
        EOF;
        $ids = $this->evaluate_script($js);
        $generalcontext = behat_context_helper::get('behat_general');
        $generalcontext->switch_to_iframe('stack-iframe-1');
        $generalcontext->i_drag_and_i_drop_it_in(
            "#jxgbox_{$ids[0]}",
            'css_element',
            "#jxgbox_{$ids[1]}",
            'css_element'
        );
    }

    /**
     * Check all images exist. Will require page reset afterwards.
     *
     * @param string $number Number of images
     * @param string $imgclass Class of ancestor element of images to check
     * @Given /^I check "(?P<number>[^"]*)" "(?P<imgclass>[^"]*)" images are loadable in the STACK question$/
     */
    public function i_check_images_are_loadable($number, $imgclass) {
        $classselector = ($imgclass) ? '.' . $imgclass . ' ' : '';
        $imageelements = $this->getSession()->getPage()->findAll('css', $classselector . 'img');
        $urls = [];
        foreach ($imageelements as $image) {
            $imgurl = $image->getAttribute('src');
            array_push($urls, $imgurl);
        }
        foreach ($urls as $url) {
            $this->execute('behat_general::i_visit', [$url]);
        }
        if (count($urls) !== (int) $number) {
            throw new \Exception("Expected $number images but found " . count($urls) . ".");
        }
    }

    /**
     * Create a site library containing a small multi-question Moodle XML file.
     *
     * @Given /^the STACK Behat question set site library exists$/
     */
    public function the_stack_behat_question_set_site_library_exists(): void {
        global $CFG;

        $dir = $CFG->dataroot . '/stack/sitelibrary/behat_question_set';
        make_writable_directory($dir);
        file_put_contents(
            $dir . '/Question-set-library-test.xml',
            stack_api_test_data::get_question_string('libraryquestionset')
        );

        cache::make('qtype_stack', 'librarycache')->purge();
    }

    /**
     * Look up the id of a question from its name.
     *
     * @param string $questionname the question name, for example 'Question 1'.
     * @return int corresponding id.
     */
    protected function get_question_id(string $questionname): int {
        global $DB;

        if (!$id = $DB->get_field('question', 'id', ['name' => $questionname])) {
            throw new Exception('There is no question with name "' . $questionname . '".');
        }
        return $id;
    }
}
