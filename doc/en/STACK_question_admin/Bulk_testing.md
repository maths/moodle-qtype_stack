# Bulk testing STACK questions on your site

You can bulk test all question tests on all variants of all STACK questions by using the bulk-test script.  There are two ways to bulk test.

1. Bulk test all questions in a course or category.  To do this, access STACK's "adminui" page (or the plugin setting page) `[...]/question/type/stack/adminui/index.php`
2. Bulk test all questions in a particular quiz.  Follow the link from the question dashboard to see quizzes in which that question is used.

To make use of the bulk test users require the capability `qtype/stack:usediagnostictools` via Moodle's capability system.

Bulk testing does the following.

1. Check the STACK question for features which are no longer supported, such as the "mul" input option or the RegExp answer test, and suggest an alternative where there is one.  A few checks only apply to questions older than a given version, so they use the question's `stackversion` number: the version of the STACK plug-in _last used_ to edit the question (see [the STACK version stamp](../Moodle/Import_Export.md#the-stack-version-stamp)).
2. Run all question tests on all variants of each STACK question.
3. Catch any run-time errors generated in the above.
4. List questions with deficiencies:
  * No question tests
  * No deployed variants
  * Missing general feedback (worked solution)

A report is generated with links to the question dashboard for each question.

## Bulk test all STACK questions

Moodle site-admins can bulk test all STACK questions on a site. This is typically slow, and so is not available to general users.  Indeed, we recommend this is done using the command line.

    [...]/question/type/stack/cli/bulktestall.php

On Linux consider using "screen" to run this bulk test in the background.  Typically this process is done as part of upgrade acceptance testing.

Site admins will find a link "Run all the question tests for all the questions in the system (slow, admin only)" at the bottom of the bulk-test web index page.  However, running all the tests on a large site is typically too slow.

### Command line options

Run `php cli/bulktestall.php --help` for the full list.  The main options are these.

* `--id=n` starts from the question with id `n`, to resume a run which stopped.
* `--addtags` adds `[[todo]]` blocks to questions needing attention (see below).
* `--library-php` tests the STACK question library (`samplequestions/stacklibrary`) instead of the questions on the site: each file is imported as a temporary question, checked by the PHP validation and the upgrade checks, then deleted.  `--library` does the same, and also runs all the question tests on all deployed seeds.  `--path=dir` tests only the library files below `dir`, and `--dir=folder` tests any folder of Moodle XML files instead of the library.
* `--json` prints a report on every question as JSON, instead of the summary (see below).
* `--exitcode` exits with status 1 if anything failed, for use in scripts.

## The JSON report

With `--json`, the bulk tester prints one report on every question it tests, as JSON on standard output, for scripts and other tools to read.  Nothing else is printed on standard output (when testing the library, progress messages go to standard error), so save the report with a redirect.

    php cli/bulktestall.php --json > report.json
    php cli/bulktestall.php --library --json > library.json

The report is an object with three fields.

* `allpassed`: `true` if every question passed.
* `timetaken`: the seconds the whole run took.
* `questions`: a list with one entry for each question, in the order tested.

Each entry in `questions` has these fields.

* `key`: unique within the run.  For a question on the site, its id.  For a library file, its path within the library, followed by `#` and the question's position in the file if the file holds more than one question.
* `source`: `bank` for a question on the site, `library` for a library file.
* `questionid`, `filename`, `name`, `qtype`, `contextid`: which question it is.  A question which is not a STACK question is reported, but not tested.
* `passed`: `false` if the question failed to import, load or upgrade, or failed a question test.  Warnings, and missing tests, feedback or seeds, do not make it fail.
* `importerrors`, `importwarnings`, `loaderror`, `upgradeerrors`: why the question could not be imported, loaded or upgraded.  If there are upgrade errors, nothing else is checked.
* `validation` (HTML) and `warnings` (a list of plain-text messages): the warnings from the validation.
* `isbroken`, `nogeneralfeedback`, `nodeployedseeds`, `notests`: the deficiencies listed above.
* `hastodo`, `todotags`: whether the question has `[[todo]]` blocks, and their tags.
* `testsrun`: whether the question tests were run.
* `seeds`: one entry for each deployed seed tested (a single entry, with `seed` null, if the question has no deployed seeds).  Each gives `seed`, `passed`, the number of `passes` and `fails`, a `message`, runtime `errors`, `failingtests` (test case number and why it failed), and `testcases`: the full details of every test case run, passed or not, including the inputs and the outcome of each potential response tree, with the expected and actual score, penalty and answer note.  A question with inputs but no question tests gets the default test, "the teacher's answer gets full marks", whose `testcase` is null.
* `time`: the seconds taken to test the question.

The full report is large, because it holds every test case on every seed, passed or not.  For the STACK question library it is about 250MB.

### Pruning and summarising the report

The script `cli/bulktest-output.php` reads the JSON report and keeps only the problems.  It does not need Moodle (run it anywhere PHP is installed), and it reads the report one question at a time, so it copes with a report of any size in a few seconds.

    php cli/bulktest-output.php --input=report.json --output=problems.json
    php cli/bulktest-output.php --input=report.json --summary --output=problems.txt

* Without `--summary` it writes a pruned JSON report, in the same format.  A question is kept if it failed, or if it has any warning or deficiency: validation or import warnings, broken, no general feedback, no deployed seeds, or no tests.  Within a question kept, it removes the seeds which passed with no runtime errors, and within a seed kept, the test cases which passed.  The `passes` and `fails` counts of each seed are left as they were.  A count of what was removed is printed on standard error.
* With `--summary` it writes a compact summary to read instead: the totals, then one block for each question kept, failures first and then questions with warnings only.  Each block names the question, its errors and warnings, and each failing test case, with the potential response trees whose outcome was wrong and how (score, penalty, answer note: actual and expected).  A test case which fails in the same way on several seeds is listed once, with its seeds.
* `--failures-only` keeps only the questions which failed, not those with warnings only.
* Without `--output`, the result goes to standard output.

For example, a summary of the library begins like this.

    Bulk test report: 3855 questions, 39 failed, 197 with warnings only.
    All passed: no. Time taken: 17:26:35.
    Questions with validation warnings: 33; no general feedback: 201; no deployed seeds: 5; no tests: 26; not STACK: 1296.

    == Failures (39) ==

    FAIL Algebra-Refresher/02-Factorisation-of-whole-numbers/AlgMap-2-4.xml (AlgMap-2.4)
        Failed for 7 of 7 seeds:
          Test 2 [all seeds]:
            prt1: note "1-0-F | 1-1-T (taken product by mistake)", expected "1-1-T (taken product by mistake)"

A typical use: read the summary to see what needs fixing, and give the pruned JSON report to a script, or to an assistant, which needs the full details of the failing test cases without the hundreds of megabytes of passing ones.

## Adding `[[todo]]` blocks

Running question tests is slow, and not all users have the capability `qtype/stack:usediagnostictools`.  For this reason, it is useful to be able to "tag" questions requiring attention with [`[[todo]]` blocks](../Authoring/Question_blocks/Static_blocks.md).

You can add in `[[todo]]` blocks to the question description listing problems as a one-off process.

* For the web page run the bulk-test on the chosen context, then run the page again with the option `&addtags=true` in the URL.  There is no web-form interface for this (advanced) option.
* For the CLI use the flag `--addtags`.

The purpose of adding `[[todo]]` blocks is (1) to find questions more easily without running the whole bulk test again, and (2) to enable people without the capability `qtype/stack:usediagnostictools` to find questions which we know need work.

The `[[todo]]` blocks are added for broken questions, problems with upgrade, runtime errors, missing seeds, missing tests and failing question tests.  The `[[todo]]` blocks are _not_ added for empty worked solutions.

These `[[todo]]` blocks are only added once, but it does change the DB entry for each question.  Use with care.

Any teacher with Moodle capability `moodle/question:editall` for a given context can find all questions with any `[[todo]]` blocks from STACK's "adminui" page. 

    [...]/question/type/stack/adminui/index.php

## Bulk test materials on other sites

It is possible to [bulk test materials on other sites](Testing_questions_on_other_sites.md).
