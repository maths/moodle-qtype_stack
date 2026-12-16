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

use qtype_stack_testcase;
use stack_exception;
use stack_utils;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/test_base.php');
require_once(__DIR__ . '/../locallib.php');
require_once(__DIR__ . '/../stack/utils.class.php');
require_once(__DIR__ . '/../stack/cas/cassession2.class.php');

/**
 * Unit tests for stack_utils.
 *
 * @package    qtype_stack
 * @copyright 2012 The Open Unviersity.
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 * @group qtype_stack
 * @covers \stack_utils
 */
final class stack_utils_test extends qtype_stack_testcase {
    public function test_check_bookends(): void {

        $this->assertSame('left', stack_utils::check_bookends('x+1)^2', '(', ')'));
        $this->assertSame('right', stack_utils::check_bookends('(x+1', '(', ')'));
        $this->assertSame('left', stack_utils::check_bookends('(y^2+1))', '(', ')'));
        $this->assertSame('left', stack_utils::check_bookends('[sin(x)+1)', '(', ')'));
        $this->assertSame('right', stack_utils::check_bookends('[sin(x)+1)', '[', ']'));
        $this->assertSame(true, stack_utils::check_bookends('x+1', '(', ')'));
        $this->assertSame(true, stack_utils::check_bookends('x+1', '[', ']'));
        $this->assertSame(true, stack_utils::check_bookends('x+1', '{', '}'));
        $this->assertSame(true, stack_utils::check_bookends('(sin(x)+1)', '[', ']'));
        $this->assertSame(true, stack_utils::check_bookends('(sin(x)+1)', '(', ')'));
        $this->assertSame(true, stack_utils::check_bookends('[sin(x)+1)', '{', '}'));
    }

    public function test_check_nested_bookends(): void {

        $this->assertTrue(stack_utils::check_nested_bookends(''));
        $this->assertTrue(stack_utils::check_nested_bookends('x+1'));
        $this->assertTrue(stack_utils::check_nested_bookends('(sin(x)+1)'));
        $this->assertTrue(stack_utils::check_nested_bookends('[sin(x)+1]'));
        $this->assertTrue(stack_utils::check_nested_bookends('{}[]()'));
        $this->assertTrue(stack_utils::check_nested_bookends('{[()]}'));
        $this->assertTrue(stack_utils::check_nested_bookends('{[()(()[(){}((){})])]}'));

        $this->assertFalse(stack_utils::check_nested_bookends('('));
        $this->assertFalse(stack_utils::check_nested_bookends(')'));
        $this->assertFalse(stack_utils::check_nested_bookends('x+1)'));
        $this->assertFalse(stack_utils::check_nested_bookends('(sin(x+1)'));
        $this->assertFalse(stack_utils::check_nested_bookends('[sin(x]+1)'));
        $this->assertFalse(stack_utils::check_nested_bookends('{}[()'));
        $this->assertFalse(stack_utils::check_nested_bookends('{[()(()[(){}((){})]))]}'));
    }

    public function test_substring_between(): void {

        $this->assertEquals(['[hello]', 0, 6], stack_utils::substring_between('[hello] world!', '[', ']'));
        $this->assertEquals(['[world]', 6, 12], stack_utils::substring_between('hello [world]!', '[', ']'));
        $this->assertEquals(['[world]', 8, 14], stack_utils::substring_between('[hello] [world]!', '[', ']', 8));
        $this->assertEquals(['[world]', 8, 14], stack_utils::substring_between('[hello] [world]!', '[', ']', 1));

        $this->assertEquals(['$hello$', 0, 6], stack_utils::substring_between('$hello$ world!', '$', '$'));
        $this->assertEquals(['$world$', 6, 12], stack_utils::substring_between('hello $world$!', '$', '$'));
        $this->assertEquals(['$world$', 8, 14], stack_utils::substring_between('$hello$ $world$!', '$', '$', 8));
        $this->assertEquals(['$ $', 6, 8], stack_utils::substring_between('$hello$ $world$!', '$', '$', 1));

        $this->assertEquals(['[he[ll]o]', 0, 8], stack_utils::substring_between('[he[ll]o] world!', '[', ']'));
        $this->assertEquals(
            ['[[[]w[o]r[[l]d]]]', 6, 22],
            stack_utils::substring_between('hello [[[]w[o]r[[l]d]]]!', '[', ']')
        );
    }

    public function test_all_substring_between(): void {

        $this->assertEquals([], stack_utils::all_substring_between('hello world!', '[', ']'));
        $this->assertEquals(['hello'], stack_utils::all_substring_between('[hello] world!', '[', ']'));
        $this->assertEquals(['hello', 'world'], stack_utils::all_substring_between('[hello] [world]!', '[', ']'));

        $this->assertEquals([], stack_utils::all_substring_between('hello world!', '$'));
        $this->assertEquals(['hello'], stack_utils::all_substring_between('$hello$ world!', '$'));
        $this->assertEquals(['hello', 'world'], stack_utils::all_substring_between('$hello$ $world$!', '$'));

        // This is current behaviour, but I am not sure it is correct.
        $this->assertEquals(['hello', 'wor'], stack_utils::all_substring_between('[he[llo] [wor]ld]!', '[', ']'));
    }

    public function test_replace_between(): void {

        $this->assertEquals('hello world!', stack_utils::replace_between('hello world!', '[', ']', []));
        $this->assertEquals('[goodbye] world!', stack_utils::replace_between('[hello] world!', '[', ']', ['goodbye']));
        $this->assertEquals(
            '[goodbye] [all]!',
            stack_utils::replace_between('[hello] [world]!', '[', ']', ['goodbye', 'all'])
        );

        $this->assertEquals('hello world!', stack_utils::replace_between('hello world!', '$', '$', []));
        $this->assertEquals('$goodbye$ world!', stack_utils::replace_between('$hello$ world!', '$', '$', ['goodbye']));
        $this->assertEquals(
            '$goodbye$ $all$!',
            stack_utils::replace_between('$hello$ $world$!', '$', '$', ['goodbye', 'all'])
        );

        $this->expectException(stack_exception::class);
        $this->assertEquals('goodbye all!', stack_utils::replace_between('$hello$ $world$!', '$', '$', ['1', '2', '3']));
    }

    public function test_underscore(): void {

        $this->assertEquals('hello_world!', stack_utils::underscore('hello world!'));
        $this->assertEquals('he_he_hello_world_', stack_utils::underscore('he-he-hello world!', ['!']));
    }

    public function test_list_to_array(): void {

        // Do not recurse over lists.
        $a = [];
        $strin = '';
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $a = [];
        $strin = '[]';
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $a = ['1'];
        $strin = '[1]';
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $a = ['1', '2'];
        $strin = '[1,2]';
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $strin = '[x^2, sin(x)]';
        $a = ['x^2', ' sin(x)'];
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $a = ['1', 'x+y'];
        $strin = '[1,x+y]';
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $a = ['[1,2]'];
        $strin = '[[1,2]]';
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $strin = '[[1,2,3], {x^2,x^3}]';
        $a = ['[1,2,3]', ' {x^2,x^3}'];
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $a = ['1', '1/sum([1,3])', 'matrix([1],[2])'];
        $strin = '[1,1/sum([1,3]),matrix([1],[2])]';
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        // Recurse over lists.
        $strin = '[[1,2,3], {x^2,x^3}]';
        $a = [['1', '2', '3'], ' {x^2,x^3}'];
        $this->assertEquals($a, stack_utils::list_to_array($strin, true));

        // Ignore strings within lists, especially those with commas.
        $strin = '["Hello world", a, "Hello, world!"]';
        $a = ['"Hello world"', ' a', ' "Hello, world!"'];
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $strin = '["Annoying things: [a,b)","{","Very annoying: \\" this one."]';
        $a = ['"Annoying things: [a,b)"', '"{"', '"Very annoying: \\" this one."'];
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $strin = '[   "Annoying things: [a,b)" ,"{","Very annoying: \\" this one."   ,C]';
        $a = ['   "Annoying things: [a,b)" ', '"{"', '"Very annoying: \\" this one."   ', 'C'];
        $this->assertEquals($a, stack_utils::list_to_array($strin, false));

        $strin = '[[],["","A"],A,"\""]';
        $a = [[], ['""', '"A"'], 'A', '"\""'];
        $this->assertEquals($a, stack_utils::list_to_array($strin, true));
    }

    public function test_decompose_rename_operation_identity(): void {

        $this->assertEquals([], stack_utils::decompose_rename_operation(
            ['a' => 'a', 'b' => 'b']
        ));
    }

    public function test_decompose_rename_operation_no_overlap(): void {

        $this->assertEquals(['a' => 'c', 'b' => 'd'], stack_utils::decompose_rename_operation(
            ['a' => 'c', 'b' => 'd']
        ));
    }

    public function test_decompose_rename_operation_shift(): void {

        $this->assertSame(['x3' => 'x4', 'x2' => 'x3', 'x1' => 'x2'], stack_utils::decompose_rename_operation(
            ['x1' => 'x2', 'x2' => 'x3', 'x3' => 'x4']
        ));
    }

    public function test_decompose_rename_operation_simple_swap(): void {

        $this->assertEquals(['a' => 'temp1', 'b' => 'a', 'temp1' => 'b'], stack_utils::decompose_rename_operation(
            ['a' => 'b', 'b' => 'a']
        ));
    }

    public function test_decompose_rename_operation_cycle_temp_already_used(): void {

        $this->assertEquals(
            ['temp1' => 'temp4', 'temp3' => 'temp1', 'temp2' => 'temp3', 'temp4' => 'temp2'],
            stack_utils::decompose_rename_operation(
                ['temp1' => 'temp2', 'temp2' => 'temp3', 'temp3' => 'temp1']
            )
        );
    }

    public function test_decompose_rename_operation_complex(): void {

        $this->assertEquals([
            'i' => 'j', 'h' => 'i', 'a' => 'temp1', 'e' => 'a', 'g' => 'e', 'temp1' => 'g',
            'd' => 'temp2', 'f' => 'd', 'temp2' => 'f',
        ], stack_utils::decompose_rename_operation(
            ['a' => 'g', 'b' => 'b', 'd' => 'f', 'e' => 'a', 'f' => 'd', 'g' => 'e', 'h' => 'i', 'i' => 'j']
        ));
    }

    public function test_all_substring_strings(): void {

        $this->assertEquals(["test", "testb"], stack_utils::all_substring_strings("stringa:\"test\" and stringb:\"testb\""));
        $this->assertEquals(["", "\\\""], stack_utils::all_substring_strings("stringa:\"\" and stringb:\"\\\"\""));
    }

    public function test_eliminate_strings(): void {

        $this->assertEquals('before""after', stack_utils::eliminate_strings('before"inside"after'));
        $this->assertEquals('""after', stack_utils::eliminate_strings('"atstart"after'));
        $this->assertEquals('before""', stack_utils::eliminate_strings('before"atend"'));
        $this->assertEquals('""', stack_utils::eliminate_strings('""'));
        $this->assertEquals('stringa:"" and stringb:""', stack_utils::eliminate_strings("stringa:\"test\" and stringb:\"testb\""));
        $this->assertEquals('stringa:"" and stringb:""', stack_utils::eliminate_strings("stringa:\"\" and stringb:\"\\\"\""));
        $this->assertEquals('ssubst("","",x)', stack_utils::eliminate_strings('ssubst("times",",",x)'));
    }

    public function test_maxima_string_to_php_string(): void {

        $this->assertEquals('', stack_utils::maxima_string_to_php_string('""'));
        $this->assertEquals('foo', stack_utils::maxima_string_to_php_string('"foo"'));
        $this->assertEquals('"foo', stack_utils::maxima_string_to_php_string('"\"foo"'));
        $this->assertEquals('a\b', stack_utils::maxima_string_to_php_string('"a\\\\b"'));
        $this->assertEquals('a\"b', stack_utils::maxima_string_to_php_string('"a\\\\\"b"'));
        $this->assertEquals('\(a\\\\b\)', stack_utils::maxima_string_to_php_string('"\\\\(a\\\\\\\\b\\\\)"'));
        // A trailing backslash, issue #1910.
        $this->assertEquals('x\\', stack_utils::maxima_string_to_php_string('"x\\\\"'));
        $this->assertEquals('\\\\', stack_utils::maxima_string_to_php_string('"\\\\\\\\"'));
        $this->assertEquals('\\', stack_utils::maxima_string_to_php_string('"\\\\"'));

        // Round trip.
        foreach (['', 'foo', '"', '\\', 'x\\', '\\\\', '\\"', '"\\', 'a\\"b\\\\', '\\\\[2pt]'] as $s) {
            $this->assertEquals($s, stack_utils::maxima_string_to_php_string(stack_utils::php_string_to_maxima_string($s)));
        }
    }

    /**
     * Test cases for test_count_missing_alttext.
     *
     * @return array of test cases.
     */
    public static function count_missing_alttext_cases(): array {
        return [
            [0, 'random <img alt="Hello world!" src="https://nowhere.com/images/image0.png" > stuff'],
            [0, 'random <IMG alt="Hello world!" src="https://nowhere.com/images/image0.png" > stuff'],
            [0, 'random <img ALT = "Hello world!" src="https://nowhere.com/images/image0.png" > stuff'],
            [0, 'random <img src="https://nowhere.com/images/image0.png" alt="Hello world!" /> stuff'],
            [1, 'random <img src = "https://nowhere.com/images/image0.png"> stuff'],
            [1, 'random <IMG src = "https://nowhere.com/images/image0.png"> stuff'],
            // Re the next line, generally alt="" is the right way to indicate that an image
            // is purely decorative, and screen readers should ignore it. However, I will
            // not change the intent of this code while just fixing a bug.
            [1, 'random <img alt = \'\' src="https://nowhere.com/images/image0.png" > stuff'],
            [1, 'random <img alt = \'  \' src="https://nowhere.com/images/image0.png" > stuff'],
            [2, 'random <img src="https://nowhere.com/images/image0.png" > stuff <img src="https://nowhere.com/image1.png" >'],
            [0, "<img src='!ploturl!stackplot-38527-796.svg' alt='Line gradient -1/3 though the points (5,-5)' width='450' />"],
            [0, 'test <img alt="It\'s mine!" src="https://nowhere.com/images/image0.png" > stuff'],
            [0, 'test <img alt=\'Say "hello".\' src="https://nowhere.com/images/image0.png" > stuff'],
            [0, 'test <imgination>stuff</imgination>'],
        ];
    }

    /**
     * Test count_missing_alttext.
     *
     * @param int $expectedcount Number of images without alt text we expect to find in the HTML.
     * @param string $html Some HTML to analyse.
     * @dataProvider count_missing_alttext_cases
     */
    public function test_count_missing_alttext(int $expectedcount, string $html): void {
        $this->assertEquals($expectedcount, stack_utils::count_missing_alttext($html));
    }

    /**
     * Test cases for test_rational_approximation.
     *
     * @return array of test cases.
     */
    public static function rational_approximation_cases(): array {
        return [
            [0.1, 4, [1, 10]],
            [1.3, 4, [13, 10]],
            [0.25, 4, [1, 4]],
            [0.37, 4, [37, 100]],
            [0.33333, 4, [1, 3]],
            [0.333, 4, [333, 1000]],
            [-0.1, 4, [-1, 10]],
            [3, 4, [3, 1]],
            [-7, 4, [-7, 1]],
            [2.718281828, 2, [19, 7]],
            [2.718281828, 4, [193, 71]],
            [2.718281828, 6, [2721, 1001]],
            // Fibonacci numbers for good measure.
            [1.618181818, 4, [89, 55]],
            [1.618181818, 3, [34, 21]],
            [1.618033963, 8, [6765, 4181]],
        ];
    }

    /**
     * Test rational_approximation
     *
     * @param float $n Number to be approximated.
     * @param int $accuracy Number of places to be returned.$this
     * @param array $expected Output of the test.
     * @dataProvider rational_approximation_cases
     */
    public function test_rational_approximation(float $n, int $accuracy, array $expected): void {
        $this->assertEquals($expected, stack_utils::rational_approximation($n, $accuracy));
    }

    public function test_split_options(): void {
        $this->assertEquals(['a', ' b:1', ' c'], stack_utils::split_options('a, b:1, c'));
        $this->assertEquals(['a', '', 'b'], stack_utils::split_options('a,,b'));
        // Commas inside brackets or strings do not separate options (issue #2013).
        $this->assertEquals(
            ['validator:validate_vars([x1,x2,x3])', ' consolidatesubscripts'],
            stack_utils::split_options('validator:validate_vars([x1,x2,x3]), consolidatesubscripts')
        );
        $this->assertEquals(['feedback:f({1,2},g(a,b))', 'simp'], stack_utils::split_options('feedback:f({1,2},g(a,b)),simp'));
        $this->assertEquals(['validator:f("a, b\", c")', 'simp'], stack_utils::split_options('validator:f("a, b\", c"),simp'));
        // An unclosed bracket keeps the rest of the field in one option, which is then reported as invalid.
        $this->assertEquals(['validator:f(x,simp'], stack_utils::split_options('validator:f(x,simp'));
    }

    public function test_parse_option(): void {
        $this->assertEquals(['simp', ''], stack_utils::parse_option('simp'));
        $this->assertEquals(['checkvars', '1'], stack_utils::parse_option('checkvars: 1'));
        // Split at the first colon only.
        $this->assertEquals(['validator', 'f([a:1])'], stack_utils::parse_option('validator:f([a:1])'));
    }
}
