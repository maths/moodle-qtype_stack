<?php
// This file is part of Stateful
//
// Stateful is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Stateful is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Stateful.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Add description here!
 * @package    qtype_stack
 * @copyright  2017 Matti Harjula.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 */

declare(strict_types=1);

defined('MOODLE_INTERNAL') || die();

/* CASText2 parser utils */

require_once(__DIR__ . '/CTP_classes.php');
require_once(__DIR__ . '/processor.class.php');
require_once(__DIR__ . '/castext2_placeholder_holder.class.php');
require_once(__DIR__ . '/../../utils.class.php');
require_once(__DIR__ . '/autogen/parser.mbstring.php');

// phpcs:ignore moodle.Commenting.MissingDocblock.Class
class castext2_parser_utils {
    // For the cases where you need to define the format.
    // In general it is either MD or anything else. For now we
    // have no other special cases.
    // Intentionally matching Moodle values.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Constant
    const MDFORMAT = FORMAT_MARKDOWN;
    // phpcs:ignore moodle.Commenting.MissingDocblock.Constant
    const RAWFORMAT = FORMAT_HTML;

    // Does the whole compile process.
    // Basically when compiling we need to know if Markdown is in use and
    // some blocks may need details. That is why we have those parameters.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function compile(string $castext, $format = null, $options = null): MP_Node {
        if ($castext === '' || $castext === null) {
            return new MP_String('');
        }

        $ast = self::parse($castext, $format);
        $ast = self::position_remap($ast, $castext);
        $root = stack_cas_castext2_special_root::make($ast);
        return $root->compile($format, $options);
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function get_casstrings(string $castext): array {
        if ($castext === '' || $castext === null) {
            return [];
        }

        $ast  = self::parse($castext);
        $root = stack_cas_castext2_special_root::make($ast);
        $css  = [];

        $collectstrings = function ($node) use (&$css) {
            foreach ($node->validate_extract_attributes() as $cs) {
                $css[] = $cs;
            }
            return true;
        };
        $root->callbackRecurse($collectstrings);
        return $css;
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function has_todoblocks(string $castext): bool {
        if ($castext === '' || $castext === null) {
            return false;
        }

        $ast  = self::parse($castext);
        $root = stack_cas_castext2_special_root::make($ast);
        $hastodo  = false;

        $findtodos = function ($node) use (&$hastodo) {
            if ($node instanceof stack_cas_castext2_todo) {
                $hastodo = true;
                return true;
            }
            return true;
        };
        $root->callbackRecurse($findtodos);
        return $hastodo;
    }

    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function get_todoblocks(string $castext): array {
        if ($castext === '' || $castext === null) {
            return [];
        }

        $ast  = self::parse($castext);
        $root = stack_cas_castext2_special_root::make($ast);
        $tags  = [];

        $collecttags = function ($node) use (&$tags) {
            if (!($node instanceof stack_cas_castext2_todo)) {
                return true;
            }
            foreach ($node->extract_todo() as $tag) {
                $tags[] = $tag;
            }
            return true;
        };
        $root->callbackRecurse($collecttags);
        $tags = array_unique($tags);
        sort($tags);
        return $tags;
    }

    /**
     * Blocks whose contents are not HTML, so their contents are not checked by html_tag_problems().
     * Mostly JavaScript, JSON or LaTeX, where "<" is common, and Markdown or Moodle auto-format
     * (markdownformat, moodleformat, and demarkdown, demoodle into which they are converted), where
     * "<" may start an autolink.  The {@...@}, {#...#} and [[comment]] nodes (latex, raw, comment)
     * have no children in the parser, but are listed here for clarity.  [[htmlformat]] is HTML, and
     * is checked.
     */
    const HTML_OPAQUE_BLOCKS = [
        'ascii', 'comment', 'demarkdown', 'demoodle', 'escape', 'geogebra', 'javascript', 'jsstring',
        'jsxgraph', 'latex', 'markdownformat', 'moodleformat', 'parsons', 'raw', 'script', 'style',
        'textdownload',
    ];

    /** HTML elements which have no end tag. */
    const HTML_VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'keygen', 'link', 'meta',
        'param', 'source', 'track', 'wbr',
    ];

    /** HTML elements whose end tag may be left out.  They are not checked at all. */
    const HTML_OPTIONAL_END_ELEMENTS = [
        'body', 'caption', 'colgroup', 'dd', 'dt', 'head', 'html', 'li', 'optgroup', 'option',
        'p', 'rb', 'rp', 'rt', 'rtc', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr',
    ];

    /**
     * A minimal check that the HTML tags in a castext are balanced: each opening tag has its
     * closing tag, in the right order.  This is a lint, not a validator.  STACK's own syntax is
     * taken out first, using the castext parser: [[blocks]] are dropped but their contents kept,
     * {@...@}, {#...#}, [[input:...]] and similar are dropped, as are the contents of the blocks in
     * HTML_OPAQUE_BLOCKS, which include [[markdownformat]] and [[moodleformat]].  Then HTML comments, <script>, <style> and <textarea> elements, and
     * LaTeX in \(...\), \[...\], $$...$$ and \begin{...}...\end{...} are dropped, except for any <tex-html>...</tex-html> in the
     * LaTeX, which is how MathJax 4 includes HTML in an equation.  Void elements and elements whose end tag
     * is optional (such as <p>, <li> and <td>) are ignored, because leaving out their end tag is
     * valid HTML.  Tags written <x/> (as in SVG and MathML) count as closed.
     *
     * The branches of an [[if]] block are alternatives: each is checked from the state before the
     * block, and the branches must leave the same tags open.  So a tag opened in every branch and
     * closed once after the block is fine.  An [[if]] without [[else]] has an empty else branch.
     *
     * @param string $castext the raw castext, as the author wrote it.
     * @return array of problems, each [type, tag, othertag], in the order they occur.
     *      type is 'unclosed', 'unopened', 'misnested' or 'branches'; othertag is only set for
     *      'misnested'; tag is null for 'branches'.
     */
    public static function html_tag_problems(string $castext): array {
        if (trim($castext) === '' || strpos($castext, '<') === false) {
            return [];
        }
        try {
            $ast = self::parse($castext);
        } catch (Throwable $e) {
            // Castext which does not parse is reported elsewhere.
            return [];
        }
        $html = self::html_without_equations(self::html_markup_only(self::html_skeleton($ast)));

        // Tokens: the [[if]] markers from html_skeleton(), and tags.  In a tag, a quoted attribute
        // value may contain ">".  A tag never spans an [[if]] marker.
        $tokenpattern = '/[\x01\x02\x03]|<(\/?)([a-zA-Z][a-zA-Z0-9:-]*)' .
            '((?:[^>"\'\x01-\x03]|"[^"\x01-\x03]*"|\'[^\'\x01-\x03]*\')*)>/';
        preg_match_all($tokenpattern, $html, $tokens, PREG_SET_ORDER);

        $problems = [];
        // The tags open now, outermost first.
        $open = [];
        // Tags closed early by a misnested closing tag: their own closing tag, later, is not reported again.
        $closedearly = [];
        // One frame for each [[if]] block we are inside: the state before it, and the state at the end of each branch.
        $frames = [];
        foreach ($tokens as $token) {
            if ($token[0] === "\x01") {
                $frames[] = ['start' => [$open, $closedearly], 'ends' => []];
                continue;
            }
            if ($token[0] === "\x02" || $token[0] === "\x03") {
                if ($frames === []) {
                    // The markers were broken, e.g. by LaTeX around a block.  Ignore them.
                    continue;
                }
                $frame = array_pop($frames);
                $frame['ends'][] = [$open, $closedearly];
                if ($token[0] === "\x02") {
                    [$open, $closedearly] = $frame['start'];
                    $frames[] = $frame;
                    continue;
                }
                [$open, $closedearly] = $frame['ends'][0];
                foreach ($frame['ends'] as $end) {
                    if ($end[0] !== $open) {
                        $problems[] = ['branches', null, null];
                        break;
                    }
                }
                continue;
            }
            $name = strtolower($token[2]);
            if (in_array($name, self::HTML_VOID_ELEMENTS) || in_array($name, self::HTML_OPTIONAL_END_ELEMENTS)) {
                continue;
            }
            if ($token[1] === '') {
                if (substr(rtrim($token[3]), -1) !== '/') {
                    $open[] = $name;
                }
                continue;
            }
            // A closing tag.
            $i = array_search($name, array_reverse($open, true), true);
            if ($i === false) {
                if (!empty($closedearly[$name])) {
                    $closedearly[$name]--;
                } else {
                    $problems[] = ['unopened', $name, null];
                }
                continue;
            }
            // Close $name, reporting any tag opened inside it which is still open.
            for ($j = count($open) - 1; $j > $i; $j--) {
                $problems[] = ['misnested', $name, $open[$j]];
                $closedearly[$open[$j]] = ($closedearly[$open[$j]] ?? 0) + 1;
            }
            $open = array_slice($open, 0, $i);
        }
        foreach ($open as $name) {
            $problems[] = ['unclosed', $name, null];
        }
        return $problems;
    }

    /** HTML elements which MathJax accepts in an equation, outside <tex-html>. */
    const HTML_EQUATION_ELEMENTS = ['br', 'wbr'];

    /**
     * A <tex-html> element, or one of its tags on its own.  MathJax 4 can include HTML in an equation as
     * <tex-html>...</tex-html>, when a site has enabled its texhtml extension.
     */
    const TEX_HTML_PATTERN = '<tex-html\b[^>]*>.*?<\/tex-html\s*>|<\/?tex-html\b[^>]*>';

    /**
     * The pattern of an equation: \(...\), \[...\], $$...$$ or an environment, \begin{...}...\end{...}, which MathJax
     * also displays when it is not inside delimiters.  MathJax does this for an environment of any name.
     * A <tex-html> element is matched whole, because the HTML in it may contain equations of its own.
     * An environment inside another of the same name is not matched up: the first \end ends the equation.
     *
     * @param string $end what else may end the equation, e.g. '|$' for the end of the text.  This does not apply to an
     *      environment, because MathJax leaves \begin without a matching \end as text.
     * @return string the pattern, without delimiters, for use with the modifiers "is".
     */
    private static function equation_pattern(string $end = ''): string {
        $texhtml = '<tex-html\b[^>]*>.*?<\/tex-html\s*>';
        return '\\\\\((?:[^\\\\<]++|' . $texhtml . '|<|\\\\(?!\)))*+(?:\\\\\)' . $end . ')' .
            '|\\\\\[(?:[^\\\\<]++|' . $texhtml . '|<|\\\\(?!\]))*+(?:\\\\\]' . $end . ')' .
            '|\$\$(?:[^$<]++|' . $texhtml . '|<|\$(?!\$))*+(?:\$\$' . $end . ')' .
            '|\\\\begin\{(?<environment>[^{}<>]+)\}(?:[^\\\\<]++|' . $texhtml . '|<|\\\\(?!end\{\k<environment>\}))*+' .
            '\\\\end\{\k<environment>\}';
    }

    /**
     * Drop HTML comments, and the elements whose contents are not markup.  The patterns are deliberately simple.
     *
     * @param string $html
     * @return string
     */
    private static function html_markup_only(string $html): string {
        $html = preg_replace('/<!--.*?(-->|$)/s', ' ', $html);
        $html = preg_replace('/<!\[CDATA\[.*?(\]\]>|$)/s', ' ', $html);
        return preg_replace('/<(script|style|textarea)\b[^>]*>.*?(<\/\1\s*>|$)/is', ' ', $html);
    }

    /**
     * Drop equations, but keep any <tex-html> elements in them, because their contents are HTML.
     *
     * @param string $html
     * @return string
     */
    private static function html_without_equations(string $html): string {
        return preg_replace_callback('/' . self::equation_pattern('|$') . '/is', function ($equation) {
            preg_match_all('/' . self::TEX_HTML_PATTERN . '/is', $equation[0], $elements);
            $kept = ' ';
            foreach ($elements[0] as $element) {
                // The HTML may contain equations of its own.
                $kept .= self::html_without_equations($element) . ' ';
            }
            return $kept;
        }, $html);
    }

    /**
     * Find equations which the browser or MathJax will not display, because of a "<" in them.
     *
     * Castext is HTML, so in \(n<m\) the browser reads "<m" as the start of a tag, and the rest of the equation and
     * the text up to the next ">" are lost.  A "<" followed by a space, a digit, a backslash or a brace is safe.
     * MathJax ignores an equation which contains a complete HTML tag, such as \(a<b>c\), other than <br> and <wbr>.
     * MathJax 4 can include HTML in an equation as <tex-html>...</tex-html>, so any HTML is accepted there, and only
     * the equations inside that HTML are checked.
     *
     * Like html_tag_problems() this is a lint of the raw castext, with STACK's own syntax taken out first.
     *
     * @param string $castext the raw castext, as the author wrote it.
     * @return array of problems, each [type, equation, tag], in the order they occur.  type is 'lessthan' for a "<"
     *      directly before a letter, or 'tag' for a complete HTML tag, which is then given as tag (otherwise null).
     *      equation is the LaTeX without its delimiters, or without \begin{...} and \end{...}, not escaped for HTML.
     */
    public static function html_equation_problems(string $castext): array {
        if (trim($castext) === '' || strpos($castext, '<') === false) {
            return [];
        }
        try {
            $ast = self::parse($castext);
        } catch (Throwable $e) {
            // Castext which does not parse is reported elsewhere.
            return [];
        }
        return self::equation_problems(self::html_markup_only(self::html_skeleton($ast)));
    }

    /**
     * Find the problems for html_equation_problems() in HTML without STACK's own syntax.
     *
     * @param string $html
     * @return array
     */
    private static function equation_problems(string $html): array {
        // Match tags outside equations as well, so that an equation in an attribute, such as alt text, is passed over.
        $tag = '<\/?[a-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*+>';
        preg_match_all('/' . $tag . '|(?<equation>' . self::equation_pattern() . ')/is', $html, $matches);

        // A complete tag in an equation.  An attribute must have a value, or be one of the common boolean attributes,
        // because \(a<b and c>d\) is more likely to be two inequalities.
        $value = '(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)';
        $boolean = 'autofocus|checked|controls|disabled|hidden|multiple|readonly|required|selected';
        $attribute = '(?:[a-z_:][a-z0-9_:.-]*\s*=\s*' . $value . '|(?:' . $boolean . ')\b)';
        $equationtag = '/<\/?([a-z][a-z0-9:-]*)(?:\s+' . $attribute . ')*\s*\/?>/i';

        $problems = [];
        foreach (array_filter($matches['equation']) as $equation) {
            // Remove the delimiters, and the markers from html_skeleton().
            $latex = preg_replace('/^(?:\\\\begin\{[^{}]+\}|..)|(?:\\\\end\{[^{}]+\}|..)$/s', '', $equation);
            $latex = trim(str_replace(["\x01", "\x02", "\x03"], ' ', $latex));

            // The contents of <tex-html> are HTML, not LaTeX.
            preg_match_all('/' . self::TEX_HTML_PATTERN . '/is', $latex, $elements);
            $rest = preg_replace('/' . self::TEX_HTML_PATTERN . '/is', ' ', $latex);

            $found = null;
            $rest = preg_replace_callback($equationtag, function ($match) use (&$found) {
                if (!in_array(strtolower($match[1]), self::HTML_EQUATION_ELEMENTS)) {
                    $found = $found ?? $match[0];
                }
                return ' ';
            }, $rest);
            if (preg_match('/<[a-z]/i', $rest)) {
                $problems[] = ['lessthan', $latex, null];
            } else if ($found !== null) {
                $problems[] = ['tag', $latex, $found];
            }

            foreach ($elements[0] as $element) {
                $inside = preg_replace('/^<tex-html\b[^>]*>|<\/tex-html\s*>$/i', '', $element);
                $problems = array_merge($problems, self::equation_problems($inside));
            }
        }
        return $problems;
    }

    /**
     * The text of a castext AST with STACK's own syntax taken out, for html_tag_problems().
     * Each [[if]] block is marked: "\x01" where it starts, "\x02" between its branches and "\x03"
     * where it ends.
     * @param CTP_Node $node
     * @return string
     */
    private static function html_skeleton(CTP_Node $node): string {
        if ($node instanceof CTP_Raw) {
            return $node->value;
        }
        if ($node instanceof CTP_Block && in_array($node->name, self::HTML_OPAQUE_BLOCKS)) {
            return ' ';
        }
        if (!($node instanceof CTP_Root) && !($node instanceof CTP_Block)) {
            // Input, validation and feedback tags, and anything else which is not text.
            return ' ';
        }
        $children = $node->getChildren();
        if (!($node instanceof CTP_Block) || $node->name !== 'if') {
            $text = '';
            foreach ($children as $child) {
                $text .= self::html_skeleton($child);
            }
            return $text;
        }
        // An [[if]] block.  With [[elif]] or [[else]], the parser gives the length of each branch.
        $lengths = $node->parameters[' branch lengths'] ?? [count($children)];
        $tests = $node->parameters['test'] ?? null;
        $haselse = is_array($tests) && count($lengths) > count($tests);
        $branches = [];
        $k = 0;
        foreach ($lengths as $length) {
            $text = '';
            foreach (array_slice($children, $k, $length) as $child) {
                $text .= self::html_skeleton($child);
            }
            $branches[] = $text;
            $k += $length;
        }
        if (!$haselse) {
            $branches[] = '';
        }
        return "\x01" . implode("\x02", $branches) . "\x03";
    }

    // Postprocesses the result from CAS. For those that have not yet fully
    // parsed the response. Does not use the full maximaparser infrastructure
    // as the result is just an list of strings... well should be for all simple
    // blocks for now.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function postprocess_string(string $casresult, castext2_placeholder_holder $holder): string {
        if (mb_substr($casresult, 0, 1) === '"') {
            // If it was flat.
            return stack_utils::maxima_string_to_php_string($casresult);
        }

        $parsed = maxima_parser_utils::parse($casresult);

        return self::postprocess_mp_parsed($parsed, null, $holder);
    }

    // Postprocesses the result from CAS. For those that have parsed the response
    // to PHP array/string form. Note that you need to give unescaped strings...
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function postprocess_parsed(
        array $casresult,
        ?castext2_processor $processor,
        castext2_placeholder_holder $holder
    ): string {
        if ($processor === null) {
            $processor = new castext2_default_processor();
        }
        return $processor->process($casresult[0], $casresult, $holder);
    }

    // Postprocesses AST style result, as often one includes stuff in larger structures.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function postprocess_mp_parsed(
        MP_Node $result,
        ?castext2_processor $processor,
        castext2_placeholder_holder $holder
    ): string {
        // Some common unpacking.
        if ($result instanceof MP_Root) {
            $result = $result->items[0];
        }
        if ($result instanceof MP_Statement) {
            $result = $result->statement;
        }
        if ($result instanceof MP_String) {
            return $result->value;
        }
        return self::postprocess_parsed(maxima_parser_utils::mp_to_php($result), $processor, $holder);
    }

    // Parses a string of castext code to an AST tree for use elsewhere.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function parse(string $code, $format = null): CTP_Root {
        $parser = new CTP_Parser();
        $ast    = $parser->parse($code);

        // As the base parser does not do math-mode paintting we need to
        // deal with it here.

        $ast = self::math_paint($ast, $code, $format);

        return $ast;
    }

    // Searches mathmode information and sets the nodes to match. Note that
    // This aims to ignore comments.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function math_paint(
        CTP_Root $ast,
        string $code,
        $format // In MD-mode we need double and triple slashes.
    ): CTP_Root {
        // These are the environments considered mathmode.
        static $mathmodeenvs = [
            'align', 'align*', 'alignat', 'alignat*',
            'eqnarray', 'eqnarray*', 'equation', 'equation*', 'gather',
            'gather*', 'multline', 'multline*',
        ];

        // Ensure that we have the correct coding.
        $old = mb_internal_encoding();
        if ($old !== 'UTF-8') {
            mb_internal_encoding('UTF-8');
        }

        // First identify skipped segments. i.e. ignore the contents of comments.
        $skipmap = [];
        // We track the format switches.
        $formatmap = [];
        $len = mb_strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $formatmap[$i] = $format;
        }

        $populateskipmap = function ($node) use (&$skipmap, &$formatmap, $code) {
            // First we skip the whole comment blocks.
            if ($node instanceof CTP_Block && $node->name === 'comment') {
                $skipmap[$node->position['start']] = $node->position['end'];
            } else if ($node instanceof CTP_Block) {
                // We should also ignore attributes to blocks as they will probably never
                // get to be outputted atleast at that position.
                foreach ($node->parameters as $key => $value) {
                    if ($node->name === 'if') {
                        // If is magical.
                        if ($key !== ' branch lengths' && $key === 'test') {
                            if (is_array($value)) {
                                foreach ($value as $item) {
                                    // These are the conditions for each branch.
                                    $skipmap[$item->position['start']] = $item
                                        ->position['end'];
                                }
                            } else {
                                // Single branch case.
                                $skipmap[$value->position['start']] = $value->
                                position['end'];
                            }
                        }
                    }
                }
                // Pick the nodes that affect formats and paint the areas that have changed their format.
                $fmt = null;
                switch ($node->name) {
                    case 'demoodle':
                    case 'moodleformat':
                    case 'htmlformat':
                    case 'jsxgraph':
                    case 'iframe':
                    case 'style':
                    case 'body':
                    case 'script':
                        $fmt = self::RAWFORMAT;
                        break;
                    case 'geogebra':
                        $fmt = self::RAWFORMAT;
                        break;
                    case 'demarkdown':
                    case 'markdownformat':
                        $fmt = self::MDFORMAT;
                }
                if ($fmt !== null) {
                    for ($i = $node->position['start']; $i <= $node->position['end']; $i++) {
                        $formatmap[$i] = $fmt;
                    }
                    if ($fmt === self::MDFORMAT) {
                        // We need to identify HTML-blocks and revert them to the correct format.
                        $content = mb_substr($code, $node->position['start'], $node->position['end'] - $node->position['start']);
                        $offset = mb_strpos($content, ']]') + 2; // Track the distance to the start of the block.
                        $content = mb_substr($content, $offset);
                        $lines = mb_split("\n", $content);
                        $endcond = false;
                        foreach ($lines as $line) {
                            $ll = mb_strlen($line);
                            if ($endcond === false) {
                                $type = self::is_html_block_markdown($line);
                                $endcond = $type;
                            }
                            // Remember that this may start and end at the same line.
                            // But the whole line is still in this context.
                            $endafter = false;
                            if ($endcond === null && trim($line) === '') {
                                $endafter = true;
                            } else if ($endcond !== false && $endcond !== null) {
                                foreach ($endcond as $endcon) {
                                    if (mb_stripos($endcon, $line) !== false) {
                                        $endafter = true;
                                    }
                                }
                            }

                            if ($endcond !== false) {
                                // If this line has an end cond then this line must be marked as RAW.
                                for ($i = 0; $i < $ll; $i++) {
                                    $formatmap[$i + $node->position['start'] + $offset] = self::RAWFORMAT;
                                }
                            }

                            if ($endafter) {
                                $endcond = false;
                            }
                            $offset = $offset + $ll + 1; // One for the line change.
                        }
                    }
                }
            }
            // TO-DO: we might also want to handle escapes and ignore {@...@} contents.
            return true;
        };
        $ast->callbackRecurse($populateskipmap);

        // Then we scan the string for mathmode status shifts.
        $i = 0; // The current char.
        $j = 0; // The current char with skipping taken into account.

        $skipped = ''; // A string that has had all the skipped parts removed.
        // First generate the skipped one. We use this to match long strings that
        // might go over a skipped bit.
        // Do a single splitting of the unicode string to chars.
        $chars = preg_split('//u', $code, -1, PREG_SPLIT_NO_EMPTY);
        while ($i < $len) {
            if (isset($skipmap[$i])) {
                $i = $skipmap[$i];
            } else {
                $skipped .= $chars[$i];
                $i = $i + 1;
            }
        }

        $activeformat = $format;
        $mathmodes = [0 => false, 1 => false];
        $mathmode  = false;
        $i         = 0;
        $lastslash = false;
        $doubleslash = false; // This for MD.
        $tripleslash = false; // This for MD.

        // Then the scan.
        while ($i < $len) {
            if (isset($formatmap[$i])) {
                // Switch format when need be.
                $activeformat = $formatmap[$i];
            }
            if (isset($skipmap[$i])) {
                $i = $skipmap[$i];
            } else {
                $c = $chars[$i];
                if ($c === '\\') {
                    if ($activeformat === self::MDFORMAT) {
                        if ($doubleslash) {
                            $lastslash = !$lastslash;
                            $doubleslash = false;
                            $tripleslash = true;
                        } else if ($lastslash) {
                            $lastslash = false;
                            $doubleslash = true;
                        } else if (!$tripleslash) {
                            $lastslash = true;
                        }
                    } else {
                        $lastslash = !$lastslash;
                    }
                }

                if (
                    (($lastslash && $activeformat !== self::MDFORMAT) ||
                        ($activeformat === self::MDFORMAT && ($doubleslash || $tripleslash))) && $c !== '\\'
                ) {
                    if (
                        ($lastslash && $activeformat !== self::MDFORMAT) ||
                            ($activeformat === self::MDFORMAT && $tripleslash)
                    ) {
                        if ($c === '[' || $c === '(') {
                            $mathmode = true;
                        }
                        if ($c === ']' || $c === ')') {
                            $mathmode = false;
                        }
                    }
                    if (
                        ($lastslash && $activeformat !== self::MDFORMAT) ||
                            ($activeformat === self::MDFORMAT && $doubleslash)
                    ) {
                        if ($c === 'b') {
                            // So do we have a \begin{ here?
                            $slice = mb_substr($skipped, $j);
                            if (mb_strpos($slice, 'begin{') === 0) {
                                foreach ($mathmodeenvs as $envname) {
                                    if (
                                        mb_strpos($slice, 'begin{' .
                                        $envname . '}') === 0
                                    ) {
                                        $mathmode = true;
                                        break;
                                    }
                                }
                            } else if ($activeformat == self::MDFORMAT) {
                                // Maybe that "{" has been escaped or one of them?
                                // The rules say it should be even though things do work without.
                                if (mb_strpos($slice, 'begin\\{') === 0) {
                                    foreach ($mathmodeenvs as $envname) {
                                        if (
                                            mb_strpos($slice, 'begin\\{' .
                                            $envname . '}') === 0
                                        ) {
                                            $mathmode = true;
                                            break;
                                        }
                                        if (
                                            mb_strpos($slice, 'begin\\{' .
                                            $envname . '\\}') === 0
                                        ) {
                                            $mathmode = true;
                                            break;
                                        }
                                    }
                                }
                            }
                        }
                        if ($c === 'e') {
                            // So do we have an \end{ here?
                            $slice = mb_substr($skipped, $j);
                            if (mb_strpos($slice, 'end{') === 0) {
                                foreach ($mathmodeenvs as $envname) {
                                    if (
                                        mb_strpos($slice, 'end{' . $envname
                                        . '}') === 0
                                    ) {
                                        $mathmode = false;
                                        break;
                                    }
                                }
                            } else if ($activeformat == self::MDFORMAT) {
                                // Maybe that "{" has been escaped or one of them?
                                // The rules say it should be even though things do work without.
                                if (mb_strpos($slice, 'end\\{') === 0) {
                                    foreach ($mathmodeenvs as $envname) {
                                        if (
                                            mb_strpos($slice, 'end\\{' .
                                            $envname . '}') === 0
                                        ) {
                                            $mathmode = true;
                                            break;
                                        }
                                        if (
                                            mb_strpos($slice, 'end\\{' .
                                            $envname . '\\}') === 0
                                        ) {
                                            $mathmode = true;
                                            break;
                                        }
                                    }
                                }
                            }
                        }
                    }
                    // Always zero these after finding a non slash char.
                    $lastslash = false;
                    $doubleslash = false;
                    $tripleslash = false;
                }

                $mathmodes[$i] = $mathmode;

                $i = $i + 1;
                $j = $j + 1;
            }
        }

        // Now we have the map for the mathmode of each char in the code.
        // Then to apply it.
        $paint = function ($node) use ($mathmodes, $formatmap) {
            if ($node->position !== null && isset($mathmodes[$node->position['start']])) {
                $node->mathmode = $mathmodes[$node->position['start']];
            }
            if ($node->position !== null && isset($formatmap[$node->position['start']])) {
                $node->paintformat = $formatmap[$node->position['start']];
            }
            return true;
        };
        $ast->callbackRecurse($paint);

        if ($old !== 'UTF-8') {
            mb_internal_encoding($old);
        }

        return $ast;
    }

    // This takes a top level list, set or group and splits it taking into account strings...
    // The original versions of those stack_utils functions should really be
    // resurrected as they did this already but were lost due to fear of strings.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function string_to_list(
        string $stringwithcommasandnesting,
        bool $deep = false
    ): array {
        $strings = stack_utils::all_substring_strings(
            $stringwithcommasandnesting
        );
        $safe = stack_utils::eliminate_strings(
            $stringwithcommasandnesting
        );
        $elems = stack_utils::list_to_array($safe, false);
        if (count($strings) == 0) {
            return $elems;
        }
        // If there were strings we need to inject them back.
        $c = 0;
        for ($i = 0; $i < count($elems); $i++) {
            $split = explode('""', $elems[$i]);
            if (count($split) > 1) {
                $toimplode = [];
                for ($j = 0; $j < count($split); $j++) {
                    $toimplode[] = $split[$j];
                    if ($j < (count($split) - 1)) {
                        $toimplode[] = $strings[$c];
                        $c            = $c + 1;
                    }
                }
                $elems[$i] = implode('"', $toimplode);
            }
            if ($deep) {
                $chr = mb_substr($elems[$i], 0, 1);
                if ($chr === '[' || $chr === '{') {
                    $elems[$i] = self::string_to_list($elems[$i], true);
                }
            }
        }
        return $elems;
    }

    // Takes a nested array with string valued elements assumed to
    // represent Maxima escaped strings and turns them to raw PHP-strings.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function unpack_maxima_strings(array $context): array {
        $r = [];
        foreach ($context as $value) {
            if (is_array($value)) {
                $r[] = self::unpack_maxima_strings($value);
            } else if (is_string($value)) {
                $r[] = stack_utils::maxima_string_to_php_string($value);
            } else {
                $r[] = $value;
            }
        }
        return $r;
    }

    // Reduces a list that has MP_String-elements mixed with other stuff.
    // By reduce we mean that it merges the adjacent MP_Strings to cut
    // down the parsers work.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function string_list_reduce(array $list, bool $ignorefirst = false): array {
        $r = [];
        $work = array_reverse($list);
        if ($ignorefirst) {
            $r[] = array_pop($work);
        }
        $tmp = null;
        while (count($work) > 0) {
            $item = array_pop($work);
            if ($item instanceof MP_String) {
                if ($tmp === null) {
                    $tmp = new MP_String($item->value);
                } else {
                    $tmp->value = $tmp->value . $item->value;
                }
            } else {
                if ($tmp !== null) {
                    $r[] = $tmp;
                }
                $r[] = $item;
                $tmp = null;
            }
        }
        if ($tmp !== null) {
            $r[] = $tmp;
        }
        return $r;
    }

    // Takes a raw tree and the matching source code and remaps the positions from char to line:linechar
    // use when you need to have pretty printed position data.
    // phpcs:ignore moodle.Commenting.MissingDocblock.Function
    public static function position_remap(CTP_Node $ast, string $code, ?array $limits = null) {
        if ($limits === null) {
            $limits = [];
            foreach (explode("\n", $code) as $line) {
                $limits[] = strlen($line) + 1;
            }
        }

        $trg = 0;
        if ($ast->position !== null && isset($ast->position['start'])) {
            $trg = $ast->position['start'];
        } else if ($ast->position === null) {
            $ast->position = [];
        }
        $c = 1;
        $l = 0;
        $count = 0;
        foreach ($limits as $ll) {
            $count += $ll;
            $l++;
            if ($trg < $count) {
                $count -= $ll;
                $c = $trg - $count;
                break;
            }
        }
        $c += 1;
        $ast->position['start'] = "$l:$c";
        if ($ast->position !== null && isset($ast->position['end'])) {
            $trg = $ast->position['end'];
        } else {
            $trg = mb_strlen($code);
        }
        $c = 1;
        $l = 0;
        $count = 0;
        foreach ($limits as $ll) {
            $count += $ll;
            $l++;
            if ($trg < $count) {
                $count -= $ll;
                $c = $trg - $count;
                break;
            }
        }
        $c += 1;
        $ast->position['end'] = "$l:$c";
        foreach ($ast->getChildren() as $node) {
            self::position_remap($node, $code, $limits);
        }

        return $ast;
    }

    /**
     * Checks if the line given is one of the types described in:
     * https://spec.commonmark.org/0.30/#html-block
     * Returns false if not, null if any blank line ends this block or an array of
     * substrings that are enough to make a line end this block.
     */
    public static function is_html_block_markdown($line) {
        static $tagnames = [
            'address', 'article', 'aside', 'base', 'basefont', 'blockquote', 'body',
            'caption', 'center', 'col', 'colgroup', 'dd', 'details', 'dialog', 'dir',
            'div', 'dl', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'frame',
            'frameset', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'header', 'hr', 'html',
            'iframe', 'legend', 'li', 'link', 'main', 'menu', 'menuitem', 'nav', 'noframes',
            'ol', 'optgroup', 'option', 'p', 'param', 'section', 'source', 'summary', 'table',
            'tbody', 'td', 'tfoot', 'th', 'thead', 'title', 'tr', 'track', 'ul',
        ];

        // Case 1.
        if (
            mb_stripos($line, '<pre') === 0 || mb_stripos($line, '<script') === 0 ||
            mb_stripos($line, '<style') === 0 || mb_stripos($line, '<textarea') === 0
        ) {
            return ['</pre>', '</script>', '</style>', '</textarea>'];
        }
        // Case 2.
        if (mb_stripos($line, '<!--') === 0) {
            return ['-->'];
        }
        // Case 3.
        if (mb_stripos($line, '<?') === 0) {
            return ['?>'];
        }
        // Case 4.
        if (mb_stripos($line, '<!') === 0 && mb_strlen($line) > 2 && ctype_alpha(mb_substr($line, 2, 1))) {
            return ['>'];
        }
        // Case 5.
        if (mb_stripos($line, '<![CDATA[') === 0) {
            return [']]>'];
        }
        // Case 6.
        if (mb_stripos($line, '</') === 0 || mb_stripos($line, '<') === 0) {
            $name = mb_substr($line, 1);
            if (mb_substr($name, 0, 1) === '/') {
                $name = mb_substr($name, 1);
            }
            foreach (['>', '/>', ' ', "\t", "\n"] as $nameend) {
                $tmp = mb_strpos($name, $nameend);
                if ($tmp !== false) {
                    $name = mb_substr($name, 0, $tmp);
                }
            }
            $name = strtolower($name);
            if (array_search($name, $tagnames) !== false) {
                return null;
            }
        }
        // Case 7.
        // TO-DO.

        // Not a case.
        return false;
    }

    /**
     * The inputs named by the [[parsons]] blocks in a CASText.
     * @param string|null $castext the CASText, e.g. a question text.
     * @return string[] the values of the blocks' input parameters, sorted, each once.
     */
    public static function get_parsons_block_inputs(?string $castext): array {
        if ($castext === '' || $castext === null) {
            return [];
        }

        $ast  = self::parse($castext);
        $root = stack_cas_castext2_special_root::make($ast);
        $names = [];

        $collectinputs = function ($node) use (&$names) {
            if ($node instanceof stack_cas_castext2_parsons && isset($node->params['input'])) {
                $names[] = trim((string) $node->params['input']);
            }
            return true;
        };
        $root->callbackRecurse($collectinputs);
        $names = array_unique($names);
        sort($names);
        return $names;
    }
}
