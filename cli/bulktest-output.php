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
 * Process the JSON report written by cli/bulktestall.php --json, leaving only the problems:
 * as a pruned JSON report, or with --summary as a compact summary for people to read.
 *
 * The report on a whole site or library can be hundreds of megabytes, so it is read as a
 * stream: one question at a time is decoded, pruned and written out.
 *
 * A question is kept if it failed (import, load, upgrade or test failure), or, unless
 * --failures-only is given, if it has anything else the bulk tester reports: import or
 * validation warnings, isbroken, nogeneralfeedback, nodeployedseeds or notests.
 * Within a kept question, seeds which passed with no runtime errors are removed, and within
 * a kept seed, test cases which passed are removed. The pass and fail counts of each kept
 * seed are left as they were.
 *
 * The summary gives the totals, then one block for each question kept: failures first, then
 * questions with only warnings. A test case which fails in the same way for several seeds is
 * listed once, with the seeds.
 *
 * @package    qtype_stack
 * @subpackage cli
 * @copyright  2026 The University of Edinburgh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// This script needs nothing from Moodle, so it does not load config.php, and can be run anywhere.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/**
 * Print an error message on standard error, and exit with status 1.
 *
 * @param string $message the message.
 */
function stack_bulk_output_error(string $message): void {
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$getopt = getopt('h', ['help', 'input:', 'output:', 'failures-only', 'summary'], $restindex);
if ($getopt === false || $restindex < $argc) {
    stack_bulk_output_error('Unknown option or argument: ' . implode(' ', array_slice($argv, $restindex)) .
        "\nUse --help for help.");
}
$options = [
    'help' => isset($getopt['h']) || isset($getopt['help']),
    'input' => $getopt['input'] ?? false,
    'output' => $getopt['output'] ?? false,
    'failures-only' => isset($getopt['failures-only']),
    'summary' => isset($getopt['summary']),
];
// The shell does not expand ~ in --input=~/file, so expand a leading ~/ here.
$home = getenv('HOME');
foreach (['input', 'output'] as $name) {
    if (is_string($options[$name]) && $home && ($options[$name] === '~' || str_starts_with($options[$name], '~/'))) {
        $options[$name] = $home . substr($options[$name], 1);
    }
}

if ($options['help'] || !$options['input']) {
    echo "Process the JSON report from cli/bulktestall.php --json, leaving only the problems.\n
Use with --input=file to name the JSON report (required).\n
Use with --output=file to write to file (by default, standard output).\n
Use with --summary to write a compact summary for people to read, instead of a pruned JSON report.\n
Use with --failures-only to keep only questions which failed, and not those which only have
warnings (validation or import warnings, isbroken, no general feedback, no deployed seeds,
no tests).\n
Without --summary, a count of what was removed is printed on standard error.\n";
    exit($options['help'] ? 0 : 1);
}

/**
 * Reads a JSON document from a stream one value at a time, without decoding all of it.
 *
 * @copyright  2026 The University of Edinburgh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stack_json_stream_reader {
    /** @var int the number of bytes read from the stream at a time. */
    const CHUNKSIZE = 1048576;

    /** @var resource the stream. */
    private $fh;

    /** @var string the part of the stream read but not yet consumed (from $pos). */
    private string $buf = '';

    /** @var int the position of the next unconsumed byte in $buf. */
    private int $pos = 0;

    /**
     * Constructor.
     *
     * @param resource $fh the stream to read.
     */
    public function __construct($fh) {
        $this->fh = $fh;
    }

    /**
     * Read the next chunk of the stream, discarding what has been consumed.
     *
     * @return bool false at the end of the stream.
     */
    private function fill(): bool {
        $chunk = fread($this->fh, self::CHUNKSIZE);
        if ($chunk === false || $chunk === '') {
            return false;
        }
        $this->buf = substr($this->buf, min($this->pos, strlen($this->buf))) . $chunk;
        $this->pos = 0;
        return true;
    }

    /**
     * Skip white space, and return the next character without consuming it.
     *
     * @return string|null the character, or null at the end of the stream.
     */
    public function peek(): ?string {
        while (true) {
            $this->pos += strspn($this->buf, " \t\r\n", $this->pos);
            if ($this->pos < strlen($this->buf)) {
                return $this->buf[$this->pos];
            }
            if (!$this->fill()) {
                return null;
            }
        }
    }

    /**
     * Skip white space, then consume one character, which must be one of those given.
     *
     * @param string $allowed the characters allowed.
     * @return string the character consumed.
     */
    public function expect(string $allowed): string {
        $c = $this->peek();
        if ($c === null || strpos($allowed, $c) === false) {
            throw new RuntimeException('Invalid JSON: expected one of ' . $allowed . ', found ' .
                ($c === null ? 'the end of the file' : $c));
        }
        $this->pos++;
        return $c;
    }

    /**
     * Skip anything before the first '{', such as notices printed before the report.
     *
     * @return int the number of bytes skipped.
     */
    public function skip_to_object(): int {
        $skipped = 0;
        while (true) {
            $n = strcspn($this->buf, '{', $this->pos);
            $this->pos += $n;
            $skipped += $n;
            if ($this->pos < strlen($this->buf)) {
                return $skipped;
            }
            if (!$this->fill()) {
                throw new RuntimeException('Invalid JSON: no object found.');
            }
        }
    }

    /**
     * Consume the next JSON value, and return its text undecoded.
     *
     * @return string the JSON text of the value.
     */
    public function read_value(): string {
        $c = $this->peek();
        if ($c === null) {
            throw new RuntimeException('Invalid JSON: unexpected end of the file.');
        }
        $text = '';
        $start = $this->pos;
        $depth = 0;
        $instring = false;
        $scalar = false;
        if ($c === '"') {
            $instring = true;
        } else if ($c === '{' || $c === '[') {
            $depth = 1;
        } else {
            $scalar = true;
        }
        if (!$scalar) {
            $this->pos++;
        }

        while (true) {
            $len = strlen($this->buf);
            if ($this->pos >= $len) {
                // An escape at the end of a chunk sets $pos one past it.
                $over = $this->pos - $len;
                $text .= substr($this->buf, $start);
                $this->pos = $len;
                if (!$this->fill()) {
                    if ($scalar) {
                        return $text;
                    }
                    throw new RuntimeException('Invalid JSON: unexpected end of the file.');
                }
                $start = 0;
                $this->pos = $over;
                continue;
            }
            if ($scalar) {
                $this->pos += strcspn($this->buf, ",]} \t\r\n", $this->pos);
                if ($this->pos < $len) {
                    break;
                }
                continue;
            }
            if ($instring) {
                $this->pos += strcspn($this->buf, '"\\', $this->pos);
                if ($this->pos >= $len) {
                    continue;
                }
                if ($this->buf[$this->pos] === '\\') {
                    $this->pos += 2;
                    continue;
                }
                $this->pos++;
                $instring = false;
                if ($depth === 0) {
                    break;
                }
                continue;
            }
            $this->pos += strcspn($this->buf, '{}[]"', $this->pos);
            if ($this->pos >= $len) {
                continue;
            }
            $ch = $this->buf[$this->pos];
            $this->pos++;
            if ($ch === '"') {
                $instring = true;
            } else if ($ch === '{' || $ch === '[') {
                $depth++;
            } else {
                $depth--;
                if ($depth === 0) {
                    break;
                }
            }
        }
        return $text . substr($this->buf, $start, $this->pos - $start);
    }
}

/**
 * Whether a question's report shows a problem.
 *
 * @param array $report the report on one question.
 * @param bool $failuresonly if true, only failures count, not warnings.
 * @return bool
 */
function stack_bulk_output_has_problem(array $report, bool $failuresonly): bool {
    if (empty($report['passed']) || !empty($report['importerrors']) || !empty($report['loaderror'])
            || !empty($report['upgradeerrors']) || !empty($report['isbroken'])) {
        return true;
    }
    foreach ($report['seeds'] ?? [] as $seed) {
        if (empty($seed['passed']) || !empty($seed['errors'])) {
            return true;
        }
    }
    if ($failuresonly) {
        return false;
    }
    return !empty($report['importwarnings']) || !empty($report['warnings']) || !empty($report['validation'])
        || !empty($report['nogeneralfeedback']) || !empty($report['nodeployedseeds']) || !empty($report['notests']);
}

/**
 * Remove the passing seeds and test cases from the report on one question.
 *
 * @param array $report the report on one question.
 * @param array $counts the counts of what was removed, updated.
 * @return array the pruned report.
 */
function stack_bulk_output_question(array $report, array &$counts): array {
    if (!isset($report['seeds']) || !is_array($report['seeds'])) {
        return $report;
    }
    $seeds = [];
    foreach ($report['seeds'] as $seed) {
        $testcases = $seed['testcases'] ?? [];
        if (!empty($seed['passed']) && empty($seed['errors'])) {
            $counts['seeds']++;
            $counts['testcases'] += count($testcases);
            continue;
        }
        $kept = [];
        foreach ($testcases as $testcase) {
            if (!empty($testcase['passed'])) {
                $counts['testcases']++;
            } else {
                $kept[] = $testcase;
            }
        }
        $seed['testcases'] = $kept;
        $seeds[] = $seed;
    }
    $report['seeds'] = $seeds;
    return $report;
}

/**
 * Encode a value as pretty-printed JSON, indented to sit at the given depth.
 *
 * @param mixed $value the value.
 * @param int $depth the depth of nesting at which it appears.
 * @return string the JSON.
 */
function stack_bulk_output_encode($value, int $depth): string {
    $json = json_encode(
        $value,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE |
            JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
    );
    return str_replace("\n", "\n" . str_repeat('    ', $depth), $json);
}


/**
 * Turn a message, which may be HTML, into one line of plain text.
 *
 * @param mixed $message the message.
 * @return string the text.
 */
function stack_bulk_output_text($message): string {
    if (!is_scalar($message)) {
        $message = json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    $text = html_entity_decode(strip_tags((string) $message), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text));
}

/**
 * The label for a question in the summary: its library file, or its id in the question bank.
 *
 * @param array $report the report on one question.
 * @return string the label.
 */
function stack_bulk_output_label(array $report): string {
    $name = stack_bulk_output_text($report['name'] ?? '');
    if (($report['source'] ?? '') === 'library' || isset($report['filename'])) {
        return ($report['key'] ?? $report['filename'] ?? '?') . ($name === '' ? '' : ' (' . $name . ')');
    }
    return 'Question ' . ($report['questionid'] ?? $report['key'] ?? '?') . ($name === '' ? '' : ': ' . $name);
}

/**
 * Describe why one test case failed: a line naming it, then one line for each reason.
 *
 * @param array $testcase one entry of the testcases field of a seed.
 * @return string the description, with the lines separated by newlines.
 */
function stack_bulk_output_testcase(array $testcase): string {
    $label = $testcase['testcase'] === null ? 'Default test' : 'Test ' . $testcase['testcase'];
    $description = stack_bulk_output_text($testcase['description'] ?? '');
    if ($description !== '') {
        $label .= ' "' . $description . '"';
    }
    $parts = [];
    if (($testcase['reason'] ?? '') !== '') {
        $parts[] = stack_bulk_output_text($testcase['reason']);
    }
    foreach ($testcase['inputs'] ?? [] as $name => $input) {
        $errors = stack_bulk_output_text($input['errors'] ?? '');
        if ($errors !== '') {
            $parts[] = 'input ' . $name . ' (' . stack_bulk_output_text($input['inputstatus'] ?? '') . '): ' . $errors;
        }
    }
    foreach ($testcase['outcomes'] ?? [] as $prt => $outcome) {
        if (!empty($outcome['outcome'])) {
            continue;
        }
        $diffs = [];
        foreach (['score', 'penalty'] as $field) {
            $expected = $outcome['expected' . $field] ?? null;
            $actual = $outcome[$field] ?? null;
            if ($expected !== null && $expected !== '' && (string) (float) $expected !== (string) (float) $actual) {
                $diffs[] = $field . ' ' . stack_bulk_output_text($actual ?? 'none') . ', expected ' .
                    stack_bulk_output_text($expected);
            }
        }
        $expectednote = stack_bulk_output_text($outcome['expectedanswernote'] ?? '');
        if ($expectednote !== '') {
            $diffs[] = 'note "' . stack_bulk_output_text($outcome['answernote'] ?? '') . '", expected "' . $expectednote . '"';
        }
        if (!$diffs && ($outcome['reason'] ?? '') !== '') {
            $diffs[] = stack_bulk_output_text($outcome['reason']);
        }
        $parts[] = $prt . ($diffs ? ': ' . implode('; ', $diffs) : '');
    }
    return $label . ($parts ? ":\n" . implode("\n", $parts) : ': failed');
}

/**
 * Summarise the report on one question, for people to read.
 *
 * @param array $report the report on one question, not pruned.
 * @return string[] the lines of the summary.
 */
function stack_bulk_output_summarise(array $report): array {
    $lines = [];
    foreach ($report['importerrors'] ?? [] as $message) {
        $lines[] = 'Import error: ' . stack_bulk_output_text($message);
    }
    foreach ($report['importwarnings'] ?? [] as $message) {
        $lines[] = 'Import warning: ' . stack_bulk_output_text($message);
    }
    if (!empty($report['loaderror'])) {
        $lines[] = 'Load error: ' . stack_bulk_output_text($report['loaderror']);
    }
    if (!empty($report['upgradeerrors'])) {
        $lines[] = 'Upgrade error: ' . stack_bulk_output_text($report['upgradeerrors']);
    }
    $warnings = $report['warnings'] ?? [];
    if (!$warnings && !empty($report['validation'])) {
        $warnings = [$report['validation']];
    }
    foreach ($warnings as $message) {
        $lines[] = 'Warning: ' . stack_bulk_output_text($message);
    }
    $flags = [];
    foreach (['isbroken' => 'broken', 'nogeneralfeedback' => 'no general feedback',
            'nodeployedseeds' => 'no deployed seeds', 'notests' => 'no tests'] as $field => $flag) {
        if (!empty($report[$field])) {
            $flags[] = $flag;
        }
    }
    if ($flags) {
        $lines[] = 'Flags: ' . implode(', ', $flags);
    }

    // The same failure for several seeds is listed once, with the seeds.
    $seeds = $report['seeds'] ?? [];
    $failures = [];
    $failedseeds = 0;
    foreach ($seeds as $seed) {
        $messages = [];
        foreach ($seed['errors'] ?? [] as $error) {
            $messages[] = 'Runtime error: ' . stack_bulk_output_text($error);
        }
        foreach ($seed['testcases'] ?? [] as $testcase) {
            if (empty($testcase['passed'])) {
                $messages[] = stack_bulk_output_testcase($testcase);
            }
        }
        if (empty($seed['passed']) && !$messages) {
            $messages[] = stack_bulk_output_text($seed['message'] ?? 'failed');
        }
        if ($messages) {
            $failedseeds++;
        }
        foreach ($messages as $message) {
            $failures[$message][] = $seed['seed'] ?? null;
        }
    }
    if ($failedseeds > 0 && count($seeds) > 1) {
        $lines[] = "Failed for {$failedseeds} of " . count($seeds) . ' seeds:';
    }
    $indent = ($failedseeds > 0 && count($seeds) > 1) ? '  ' : '';
    foreach ($failures as $message => $seedlist) {
        $message = explode("\n", $message);
        $seedlist = array_filter($seedlist, fn($s) => $s !== null);
        $which = '';
        if (count($seeds) > 1 && count($seedlist) === count($seeds)) {
            $which = ' [all seeds]';
        } else if ($seedlist) {
            $which = ' [seed' . (count($seedlist) > 1 ? 's ' : ' ') . implode(', ', $seedlist) . ']';
        }
        if (str_ends_with($message[0], ':')) {
            $message[0] = substr($message[0], 0, -1) . $which . ':';
        } else {
            $message[0] .= $which;
        }
        $lines[] = $indent . array_shift($message);
        foreach ($message as $line) {
            $lines[] = $indent . '  ' . $line;
        }
    }
    return $lines;
}

/**
 * Read the top level of the report, one entry at a time.
 *
 * Yields ['key', name, value] for each top-level entry except the questions, ['questions'] at
 * the start of the questions, ['question', report] for each question, and ['endquestions'].
 *
 * @param stack_json_stream_reader $reader the reader.
 * @return Generator
 */
function stack_bulk_output_entries(stack_json_stream_reader $reader): Generator {
    $reader->expect('{');
    while ($reader->peek() !== '}') {
        $key = json_decode($reader->read_value(), false, 512, JSON_THROW_ON_ERROR);
        $reader->expect(':');
        if ($key === 'questions' && $reader->peek() === '[') {
            $reader->expect('[');
            yield ['questions'];
            if ($reader->peek() === ']') {
                $reader->expect(']');
            } else {
                do {
                    yield ['question', json_decode($reader->read_value(), true, 512, JSON_THROW_ON_ERROR)];
                } while ($reader->expect(',]') === ',');
            }
            yield ['endquestions'];
        } else {
            yield ['key', $key, json_decode($reader->read_value(), true, 512, JSON_THROW_ON_ERROR)];
        }
        if ($reader->expect(',}') === '}') {
            break;
        }
    }
}

$in = @fopen((string) $options['input'], 'rb');
if ($in === false) {
    stack_bulk_output_error('Cannot read ' . $options['input']);
}
if ($options['output']) {
    $out = @fopen((string) $options['output'], 'wb');
    if ($out === false) {
        stack_bulk_output_error('Cannot write ' . $options['output']);
    }
} else {
    $out = STDOUT;
}

$failuresonly = (bool) $options['failures-only'];
$counts = ['questions' => 0, 'kept' => 0, 'seeds' => 0, 'testcases' => 0];
$reader = new stack_json_stream_reader($in);

try {
    $skipped = $reader->skip_to_object();
    if ($skipped > 0) {
        fwrite(STDERR, "Skipped {$skipped} bytes before the JSON report.\n");
    }

    if ($options['summary']) {
        $top = [];
        $sections = ['fail' => [], 'warn' => []];
        $tally = ['failed' => 0, 'warnings only' => 0, 'validation warnings' => 0, 'import warnings' => 0,
            'broken' => 0, 'no general feedback' => 0, 'no deployed seeds' => 0, 'no tests' => 0, 'not STACK' => 0];
        foreach (stack_bulk_output_entries($reader) as $entry) {
            if ($entry[0] === 'key') {
                $top[$entry[1]] = $entry[2];
            }
            if ($entry[0] !== 'question') {
                continue;
            }
            $report = $entry[1];
            $counts['questions']++;
            if (!is_array($report)) {
                continue;
            }
            if (isset($report['qtype']) && $report['qtype'] !== 'stack') {
                $tally['not STACK']++;
            }
            foreach (['warnings' => 'validation warnings', 'importwarnings' => 'import warnings', 'isbroken' => 'broken',
                    'nogeneralfeedback' => 'no general feedback', 'nodeployedseeds' => 'no deployed seeds',
                    'notests' => 'no tests'] as $field => $name) {
                if (!empty($report[$field])) {
                    $tally[$name]++;
                }
            }
            $failed = stack_bulk_output_has_problem($report, true);
            if ($failed) {
                $tally['failed']++;
            } else if (stack_bulk_output_has_problem($report, false)) {
                $tally['warnings only']++;
            }
            if (!stack_bulk_output_has_problem($report, $failuresonly)) {
                continue;
            }
            $counts['kept']++;
            $block = ($failed ? 'FAIL ' : 'WARN ') . stack_bulk_output_label($report) . "\n";
            foreach (stack_bulk_output_summarise($report) as $line) {
                $block .= '    ' . $line . "\n";
            }
            $sections[$failed ? 'fail' : 'warn'][] = $block;
        }

        $allpassed = $top['allpassed'] ?? null;
        $summary = 'Bulk test report: ' . $counts['questions'] . ' questions, ' . $tally['failed'] . ' failed, ' .
            $tally['warnings only'] . " with warnings only.\n";
        if ($allpassed !== null) {
            $summary .= 'All passed: ' . ($allpassed ? 'yes' : 'no') . '.';
        }
        if (isset($top['timetaken']) && is_numeric($top['timetaken'])) {
            $summary .= ' Time taken: ' . gmdate('G:i:s', (int) round($top['timetaken'])) .
                ($top['timetaken'] >= 86400 ? ' plus ' . intdiv((int) $top['timetaken'], 86400) . ' days' : '') . '.';
        }
        $summary .= "\n";
        $issues = [];
        foreach ($tally as $name => $n) {
            if ($n > 0 && $name !== 'failed' && $name !== 'warnings only') {
                $issues[] = "{$name}: {$n}";
            }
        }
        if ($issues) {
            $summary .= 'Questions with ' . implode('; ', $issues) . ".\n";
        }
        fwrite($out, $summary);
        if ($sections['fail']) {
            fwrite($out, "\n== Failures (" . count($sections['fail']) . ") ==\n\n" . implode("\n", $sections['fail']));
        }
        if ($sections['warn']) {
            fwrite($out, "\n== Warnings only (" . count($sections['warn']) . ") ==\n\n" . implode("\n", $sections['warn']));
        }
    } else {
        fwrite($out, '{');
        $first = true;
        $firstquestion = true;
        foreach (stack_bulk_output_entries($reader) as $entry) {
            switch ($entry[0]) {
                case 'key':
                    fwrite($out, ($first ? '' : ',') . "\n    " . stack_bulk_output_encode($entry[1], 1) . ': ' .
                        stack_bulk_output_encode($entry[2], 1));
                    $first = false;
                    break;
                case 'questions':
                    fwrite($out, ($first ? '' : ',') . "\n    \"questions\": [");
                    $first = false;
                    break;
                case 'question':
                    $report = $entry[1];
                    $counts['questions']++;
                    if (is_array($report) && !stack_bulk_output_has_problem($report, $failuresonly)) {
                        break;
                    }
                    $counts['kept']++;
                    if (is_array($report)) {
                        $report = stack_bulk_output_question($report, $counts);
                    }
                    fwrite($out, ($firstquestion ? '' : ',') . "\n        " . stack_bulk_output_encode($report, 2));
                    $firstquestion = false;
                    break;
                case 'endquestions':
                    fwrite($out, ($firstquestion ? '' : "\n    ") . ']');
                    break;
            }
        }
        fwrite($out, "\n}\n");
    }
} catch (Exception $e) {
    stack_bulk_output_error('Error reading ' . $options['input'] . ': ' . $e->getMessage());
}

fclose($in);
if ($out !== STDOUT) {
    fclose($out);
}

if (!$options['summary']) {
    fwrite(STDERR, "Questions read: {$counts['questions']}; kept: {$counts['kept']}; " .
        "removed: " . ($counts['questions'] - $counts['kept']) . " questions, " .
        "{$counts['seeds']} passing seeds and {$counts['testcases']} passing test cases.\n");
}
