# Unit tests

Unit testing for STACK comes in the following three parts.

* PHP Unit tests,
* Maxima unit tests,
* Test scripts exposed to the question author.

These three mechanisms aim to provide comprehensive testing of STACK.  The last category is a compromise, and are designed to expose the results of unit tests to question authors in a reasonably attractive manner to inform them of what each answer test is actually supposed to do.  Links to these tests are in the healthcheck page.

STACK uses the moodle-ci continuous integration mechanism via GitHub actions so that all unit tests are triggered when a commit is pushed to GitHub.

JavaScript unit tests added May 2026.

# PHP Unit tests

Moodle uses PHPUnit for its unit tests. Setting this up and getting it working is a bit of a pain, but you only have to follow the instructions in [the Moodle PHPUnit documentation](http://docs.moodle.org/dev/PHPUnit) once to get it working.

## STACK-specific set-up steps ##

Once you have executed

    php admin/tool/phpunit/cli/init.php

you need to edit the config.php file to add the following configuration
information near the end, but before the `require_once(dirname(__FILE__) . '/lib/setup.php');`.
Other options for the platform are `linux` and `linux-optimised`.

    /* Options for the platform are `linux` and `linux-optimised`. */
    define('QTYPE_STACK_TEST_CONFIG_PLATFORM',        'linux');
    /* It is essential that the MAXIMAVERSION and MAXIMACOMMAND match.
       That is, you must check that the command executed here really loads
       the version specified in MAXIMAVERSION.  Some unit tests are version
       dependent.  Do not use default.  */
    define('QTYPE_STACK_TEST_CONFIG_MAXIMAVERSION',   '5.42.0');
    define('QTYPE_STACK_TEST_CONFIG_MAXIMACOMMAND',   'timeout --kill-after=30s 30s maxima --use-version=5.42.0');
    define('QTYPE_STACK_TEST_CONFIG_MAXIMACOMMANDOPT',   '');
    define('QTYPE_STACK_TEST_CONFIG_MAXIMACOMMANDSERVER',   'http://pool.home:8080/MaximaPool/MaximaPool');
    define('QTYPE_STACK_TEST_CONFIG_CASTIMEOUT',      '20');
    define('QTYPE_STACK_TEST_CONFIG_MAXIMALIBRARIES', 'stats, distrib, descriptive, simplex');
    define('QTYPE_STACK_TEST_CONFIG_CASDEBUGGING',    '0');
    define('QTYPE_STACK_TEST_CONFIG_PLOTCOMMAND',     '');

    /* If this constant is defined we omit answer test and student input tests from the CI. */
    define('QTYPE_STACK_TEST_CONFIG_CI_LIGHT',        '1');

    define('QTYPE_STACK_TEST_CONFIG_CASRESULTSCACHE', 'db');
    define('QTYPE_STACK_TEST_CONFIG_CASPREPARSE', 'true');

You should probably copy the settings from Admin -> Plugins -> Question types -> STACK.
However, you can use the flexibility to have different configurations of STACK
for testing in order to test a new release of Maxima, for example.

If you want to run just the unit tests for STACK, you can use the command

    vendor/bin/phpunit --group qtype_stack

To make sure this keeps working, please annotate all test classes with

    /**
     * @group qtype_stack
     * @covers class_name
     */

To generate coverage reports you need to install xdebug.  Then modify php.ini configuration file to include xdebug.mode=coverage.

Commands are

    vendor/bin/phpunit --testsuite qtype_stack_testsuite --coverage-html folder-name 
    vendor/bin/phpunit question/type/stack/tests/test.php --coverage-html folder-name 

(where folder-name is the folder that you want to contain the report)

If, for some reason, you have the STACK code in your codebase, and you want to run other
unit tests on a server without Maxima installed, then you will get an error when you
try to install the PHPunit site. You can avoid that by putting

    define('QTYPE_STACK_TEST_CONFIG_PLATFORM',        'none');

in your config.php file. This will prevent the install from trying to create maxima-optimised.
It will also cause most of the STACK unit tests to be skipped.


## Stop resetting the dataroot directory


In `[...]/moodle/lib/phpunit/classes/util.php` 

    public static function reset_all_data() {

Comment out the line (currently 253).

    self::reset_dataroot();

This stops the unit tests from deleting the Maxima image files at each step.

## Making the tests faster ##

The tests will be very slow, because the Moodle PHPUnit integration keeps resetting
the database state between each test, so you get no benefit from the cache. To
get around that problem, you can use the option to connect to a different database
server for the cache. Modify the following to suit your system and put this near the end of your config.php file:

Note you need to make sure the `QTYPE_STACK_TEST_CONFIG_CASRESULTSCACHE` variable is only defined once.

    define('QTYPE_STACK_TEST_CONFIG_CASRESULTSCACHE',   'otherdb');
    define('QTYPE_STACK_TEST_CONFIG_CASCACHEDBTYPE',    $CFG->dbtype);
    define('QTYPE_STACK_TEST_CONFIG_CASCACHEDBLIBRARY', $CFG->dblibrary);
    define('QTYPE_STACK_TEST_CONFIG_CASCACHEDBHOST',    $CFG->dbhost);
    define('QTYPE_STACK_TEST_CONFIG_CASCACHEDBNAME',    $CFG->dbname);
    define('QTYPE_STACK_TEST_CONFIG_CASCACHEDBUSER',    $CFG->dbuser);
    define('QTYPE_STACK_TEST_CONFIG_CASCACHEDBPASS',    $CFG->dbpass);
    define('QTYPE_STACK_TEST_CONFIG_CASCACHEDBPREFIX',  $CFG->prefix);

To make sure the CAS cache is cleared after each unit test, revert back to the `db` settings for `QTYPE_STACK_TEST_CONFIG_CASRESULTSCACHE` as described above.  This will be slow...

## Running Moodle unit tests on other plugins without Maxima

It is possible that you want to install the `qtype_stack` PHP code, but not complete the installation of Maxima, and then run the PHP unit tests on a different plugin.  Trying to run unit tests on an incomplete install _should_ fail badly.  By default it does, and by design we have set it up to fail when you execute

    php admin/tool/phpunit/cli/init.php

on the whole Moodle site.  If you need to avoid this failure then

    define('QTYPE_STACK_TEST_CONFIG_PLATFORM', 'none');

within the config.php.  See [issue #1104](https://github.com/maths/moodle-qtype_stack/issues/1104) for discussion of this feature.

# Other configuration issues

Moodle overrides the PHP debug message settings.  To see errors and warnings, go to

    Site administration -> Development -> Debugging

and set the Debug messages option.

# Maxima unit tests

Maxima has a unit testing framework called "rtest".  One complication is that we need to run tests with and without [simplification](../CAS/Simplification.md).  To help with this, a batch file is provided to run the unit tests.

    \moodle\question\type\stack\stack\maxima\unittests_load.mac
    
To run this set up the [STACK-maxima-sandbox](../CAS/STACK-Maxima_sandbox.md) and load STACK's libraries.  Then type

    load("unittests_load.mac");

The output from these tests is written to `.ERR` files in `\moodle\question\type\stack\stack\maxima\`.
    
!!! note "False negatives with `simp:false`"
    Currently, with simplification false, there are a number of false negative results.  That is tests appear to fail, but do not.  This is because rtest is not designed to run with simp:false, and so does not correctly decide whether things are really the "same" or "different".

# Timing the code

Maxima has a range of functions for code profiling.  Put the following at the start of the file.

    timer(all)$

This adds all user-defined functions to the timer list.  

To time a single command

    ev(timer_info(abs_replace), simp);

To profile all user-defined commands execute:

    simp:true$
    T:timer_info()$

Find those commands actually called (based on T being the matrix above).

    S:sublist(rest(args(T)),lambda([a], not(is(third(a)=0))));

Sort by functions called most often.

    S:sort(S, lambda([a,b],third(a)>third(b)));

Sort by the time/call

    float_time(a):= if a=0 then 0 else first(args(a))$
    S:sort(S, lambda([a,b],float_time(second(a))>float_time(second(b))));
    
# Testing AJAX-specific problems

You need to output values to the file system, as the display can't manage this.  For example,

    file_put_contents("/tmp/log.txt", print_r($result, true));

# Testing the updated parser in STACK 4.3

In the STACK directory

    php cli/casstringtester.php --string="0..1"

# Testing JavaScript

In the tests/jest directory as a user with write permissions:
```
npm install
npm test
```

### GitHub API authentication

External-library requests use the encrypted GitHub library access token in STACK settings, in both
web and CLI execution. A library-specific token takes precedence over the default token. On HTTP
401/403/404 access failures, listing retries with the default token if present and different. Rate
limits, transport errors and server errors do not trigger fallback. Downloads use the credential
selected by the listing. Without either token, requests are anonymous.

GitHub requests require HTTPS on `api.github.com`, port 443, without embedded credentials.
Other URLs are rejected before any request; redirects are not followed.

CI passes its temporary `contents: read` token to `tests/fixtures/setup_github_token.php` on stdin.
The script saves the token through Moodle's encrypted setting. It generates a PHPUnit bootstrap that
loads the encrypted value through `forced_plugin_settings` after Moodle starts, then records it in
PHPUnit's reset state. The encryption key is stored outside the directories PHPUnit clears. CI removes
the generated bootstrap and key after the tests.
Code executed by tests can decrypt the credential; use only the temporary CI token when testing
contributions. STACK does not read a token from the environment.

Retrieval failures report the HTTP status, cURL error number and available numeric rate-limit headers.
The external-library tests display listing errors before accessing the returned files.
