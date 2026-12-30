# Granular inclusion based contrib libraries

The [inclusion logic provided by `stack_include`](../Authoring/Inclusions.md) is meant for small blocks that are expected to be fully active. This presents a problem when one might have a large toolbox of related tools and does not want to bring the whole thing into the question to slow things down. Granular inclusions are an option for selectively bringing in items, typically functions, from such larger toolboxes with only the dependencies those items might need.

To effectively use this functionality one needs to have pre-processed libraries, from which one then loads items into the question. This page tries to go over the tools provided for managing such libraries.

## How it works?

Firstly, we take all the source code of the library, possibly multiple files of it and parse it with a tool that identifies any local dependencies in that set of files. That mapping is then stored as a `.stacklib` file. When one then requests something to be included we simply fetch that part and all things it refers from such a file or multiple such files if there are separately declared external dependencies. For an example, if we have the following "library":

```
/**
 * A function
 * @param[integer] x, a param
 * @return[boolean] returns something
 */
predicatex(x) := if ev(is(x < 1),simp) then true else foobar(x);

/**
 * A function
 * @param[integer] x, a param
 * @return[boolean] returns something
 */
foobar(x) := block([simp:true],
	/* @require lib2/fun1 lib2/fun2 */
	return is(fun1(x) < fun2(x))
);

/* Tests are not part of the included content, so they can sit beside the function
 * they test: see "Unit tests for libraries" below.
 */
s_test_case(simp) := is(foobar(3)=false);
```
Then we would get a requirement mapping like this, where the reference for `foobar` is automatically identified, but the `lib2` references need to be declared with an annotation:
```
'predicatex' -> ['local/foobar']
'foobar' -> ['lib2/fun1', 'lib2/fun2']
```

With such a mapping, existing as a `.stacklib` file in the expected place, one can then use the `stack_require` macro to load in a function and all its requirements, lets call the upper sample `lib1`:
```
stack_require("lib1", ["predicatex"]);
``` 

You can require multiple identifiers at the same time or separately, in singular or multiple `stack_require` calls. The preferred way is to write a singular `stack_require` statement unless you are requiring things into the preamble (i.e., when using `%_stack_preamble_end`), if so only bring in the relevant bits into it and load the rest after that.

```
stack_require("validator_lib", ["validator1"]);
...
%_stack_preamble_end;
...
stack_require(
	"heavy_stuff", ["bigtool1","bigtool2"],
	"other_stuff", ["that_other_thing"],
	"validator_lib", ["extra_tools"]
);
...
```
That latter `stack_require` will be aware of things loaded by the previous one, and won't reload them or their shared dependencies, as long as they exists in the same block of code, e.g., in question variables. In general, if you are going to need something later in the questions, e.g., in feedback variables do load it together, to the question scope, with everything else, only in the case of very rarely activating PRTs does it make some limited sense to keep whatever they need as a separate load inside them, however, that is not a sensible optimisation.

### Preamble in libraries

In addition to STACKs own preamble, used to separate the part of question variables that needs to be present during validation, libraries can also have preamble logic, which executes during the load of that library. Anything, that is present in the code of that library that is not a definition of a function (using the `:=` operator) or a variable (using the `:` operator), will be considered part of the preamble. That preamble will be considered as a requirement for all function and variable definitions in that specific file, using `stack_require` to bring in any identifier that was defined in a file with such content will also bring in that content. This feature can be useful to trigger definition of specific `texput` rules or other rules needed by the library.

As an example of this in action, loading parts of the linear algebra libraries will trigger the loading of the defintion of `stack_linear_algebra_declare` and following that the execution of that specific command, leading to certain rules to come into play.

Note that any `@require` annotations in the preamble are naturally also requirements for all the items defined in the library. Do note that the `@require` annotations are only extracted from comments inside statements and from the comment immediately before the statement, and in the case of tests only from internal comments.

### Bulk loading identifiers

There is no `*` identifier to automatically load everything from a library, i.e., you can't say `stack_require("libary",["*"])`, that would be silly for a tool that aims to minimise extra things to load. If the library developer has a real need to load subsets of the library, i.e., multiple items that don't require each other and thus automatically load together, they can use the `@require` annotation logic to declare dependencies and connect multiple items to an identifier.
``` 
/**
 * Loads the common toolbox for X.
 * @require local/A local/E local/G lib3/Y
 */
toolboxX: true;
```
After which requiring the identifier `toolboxX` would bring in all the referenced items. Hopefully, those items represent only a small subset of the library and are all used when loaded.



## Where libraries live

Each library has a folder of its own, `stack/contribsrc/<name>/`, holding its sources and its generated manifest:

```
stack/contribsrc/rand_matrix/
    rand_matrix.mac          the code: functions and variables, and their tests
    rand_matrix_test.mac     optional: tests kept apart from the code
    rand_matrix_intro.md     optional: an introduction for the documentation
    rand_matrix.stacklib     generated: the manifest
```

A library may have several code files and several test files. Name every file with the library's name as a prefix. A file whose name ends in `_test.mac` is a test file; every other `.mac` file is code. The files are read in this order, which decides the order of the generated files: `<name>.mac` first, then the other code files alphabetically, then `<name>_test.mac`, then the other test files alphabetically.

From the sources the builder generates, besides the manifest:

* `stack/maxima/contrib/<name>.mac`: the whole library, every code file concatenated after a header saying it is generated, with any tests left out. This is the file `stack_include("contribl://<name>.mac")` and `stack_include_contrib("<name>.mac")` load, so a library moved into `contribsrc/` keeps working for questions that include it whole. A library that requires another library does not have this file, because `stack_include` could not bring in the other library: such a library is for `stack_require` only, and the list of libraries says so.
* `doc/en/CAS/ContribLibraries/<name>.md`, its reference documentation, and `doc/en/CAS/ContribLibraries/index.md`, the list of libraries.
* The "ContribLibraries" section of `doc/meta_en.json`: the title and description of each of those pages. The description is the first sentence of `<name>_intro.md`, if the library has one. The rest of `meta_en.json` is maintained by hand.

Never edit a generated file. Edit the sources in `contribsrc/` and rebuild.

## The command line tool

The builder needs a working STACK installation inside Moodle, since it reads Moodle's `config.php`. From the STACK folder:

```
php cli/contriblibbuilder.php <name>
```

It reads `stack/contribsrc/<name>/` and writes the generated files listed above. Then it lists any function call it cannot account for (see "Checking function calls" below). To build a library kept somewhere else, such as a test fixture, give its folder; only the manifest and the documentation are written, into that folder:

```
php cli/contriblibbuilder.php lib1 --src=tests/fixtures/stack_require/lib1
```

Run the builder after every change to a library's sources, and commit the generated files with the sources. A unit test fails if they differ (see "Keeping generated files up to date").

### Moving an existing library into `contribsrc/`

1. `git mv` the library and its test file from `stack/maxima/contrib/` to `stack/contribsrc/<name>/`.
2. Run the builder.
3. `git diff stack/maxima/contrib/<name>.mac` should show only the new header line: questions that include the library whole see no change.
4. Read the manifest's `requires` lists, and run the tests (below).

Do not move a library that needs another library while questions still include it whole. The builder would not generate `stack/maxima/contrib/<name>.mac`, and those questions would fail when next compiled.

## Checking function calls

A dependency the builder misses would fail silently: the call would stay unevaluated when a question runs. So the builder lists every function an item or a test calls that nothing accounts for, and a unit test fails until each one is resolved. A call is accounted for if it is to:

* an item of the same library, or of a library named in an `@require` annotation;
* a parameter of the function, a `block` local, a `lambda` argument, or a function the item defines itself;
* a function STACK knows: in the security map, or defined in STACK's own Maxima code (`stack/maxima/*.mac` and `*.lisp`).

Otherwise, declare it with an annotation in any comment of the library, its names on the same line:

* `/* @external name1 name2 */` for a Maxima function STACK does not list;
* `/* @inert name1 name2 */` for a function deliberately left undefined and used as data, which needs no documentation;
* `@inertfunction[] name(args)` in a documentation comment, for an inert function that should appear in the documentation, as in `stack/maximasrc`.

Functions from another contributed library, such as `validate_numeric` in `validators.mac`, are not STACK's own: declare them with `@require`. Often the warning is simply a misspelt name.

## Libraries being developed

`stack_require("<name>", [...])` checks that the library's manifest is up to date: the same source files, with the same checksums. If the manifest is missing or older than the sources, the library is built from its sources when the question compiles, so a library can be used while it is being written. This is slower, once per request, and the question's edit form and the bulk tester warn the author:

```
Library "rand_matrix" has no up-to-date manifest, so it is built from its sources when this question compiles. [...]
```

A library that cannot be built is an error, and the question cannot be saved until it is fixed. The healthcheck page lists every library in `contribsrc/` with the state of its manifest.

## Keeping generated files up to date

The unit test `test_contribsrc_outputs_up_to_date` rebuilds every library in memory and fails if any generated file differs from the committed one: the manifest, `stack/maxima/contrib/<name>.mac`, the documentation or its metadata. It also fails if `stack/maxima/contrib/<name>.mac` exists for a library that requires another. This stops a release shipping a stale manifest or a hand-edited generated file. The message names the command to run.

A question compiled before a library changed keeps the old code in its compiled cache until it is recompiled, as with `stack_include`.

## Suggesting `stack_require` to authors

When a question's variables include the whole of a library that is in `contribsrc/`, its edit form and the bulk tester suggest the exact `stack_require` line to use instead. The line lists the library's items the question's own code uses anywhere: question and feedback variables, PRT nodes, every CASText field, and inputs' `validator` and `feedback` options. It leaves out items the question defines itself, and the library's internal dependencies, which `stack_require` brings in. Names built at run time, for example with `concat`, cannot be seen. So after changing, check the question's tests still pass. An include whose items are never used gets its own warning.

## Prototyping without the tool

If you are just developing a library and are able to serve the code files though an http(s) address you can use a special URL to compile the library manifest during question compilation. This is a method that can be useful when quickly iterating on your library code. However, that compilation will take time and does not produce persistent manifests nor documentation. It is also impossible to refer to such a runtime compiled library from other libraries.
```
stack_require("genmanifest: https://example.com/code1.mac https://example.com/code2.mac", ["fun1","fun2"]);
```
Note that you could use this to load older non granular libraries and try to extract parts from them, but there is no guarantee that that would work, i.e., some requirements might not be detectable by the automatic detection logic, and it would be slow during compile time.

## Remote library loading

The `stack_require` tool is primarily focused on fetching libraries from the local STACK installation, however, it can be made to fetch a `.stacklib` file from a remote http(s) address, just like `stack_include`. However, this requires that the address matches the following regexp pattern and that it only matches it once.
```
http.*/([a-zA-Z0-9_]+)\.stacklib
```
Basically, the name of the library must be obvious. The following addresses represent styles that might be in use:
```
https://example.com/stacklibs/lib1.stacklib
https://example.com/stacklibs/lib1.stacklib?version=2.2
https://example.com/stacklibs/lib1.stacklib/v2.2
``` 
The name is required to allow overriding of a local version of the same name for requirements of other libraries. Do note that you may not load the same libraryname from multiple sources (into the same keyval block) the following is an immediate compile time error.
```
/* This will be a compile time error due to library name collision. */
stack_require(
	"https://example.com/stacklibs/lib1.stacklib/v2.2", ["fun2"]
	"lib1", ["fun1"]
);
```


## Unit tests for libraries

A test has one of two forms.

* **Definition form**, for new libraries: each test is a definition `s_test_case(simp) := ...`, returning `true` if it passes. You may return a `"string"` with some information if it does not. Each test runs twice, with `simp` true and false. Put each test in the code, just after the function it tests. The builder leaves these tests out of `stack/maxima/contrib/<name>.mac`, each with the comment immediately before it. They can also go in a `_test.mac` file, which may then contain only such tests.

    Tests with the same requirements run in one session, so a test that changes a global variable can affect others. Make the variable local to the test: `s_test_case(simp) := block([contrib_data:[]], ...)`.
* **Call form**, only in a `_test.mac` file, which then holds no definition-form tests: the form `stack/maxima/s_test_case.mac` runs, also used by libraries in `stack/maxima/contrib/`. The file is a script: `load("<name>.mac")`, any set-up, and calls `s_test_case(expression, expected)`, `s_test_case_simp(expression, expected)` (compared with `simp:true`) or `s_test_case_error(...)`. The script runs under `simp:false`. As in `s_test_case.mac`, the whole script runs first, then each test call again. A `stack_randseed(n)` before any other statement fixes the random numbers; the builder records it as the script's seed, because questions may not call `stack_randseed`.

    Because the whole script runs before the tests are evaluated, every random value a test checks depends on everything earlier in the file. Editing or adding one test can change another test's expected value.

The [STACK PHPUnit](./Unit_tests.md) test suite runs the tests of every library in `stack/contribsrc/`, from their manifests, and reports any failures. `s_test_case.mac` also runs the call-form tests in `stack/contribsrc/*/*_test.mac`. It does not run definition-form tests.

If you wish to execute those tests you will need the full PHPUnit setup with functioning Maxima connected to it in some way. If you have that setup you may use the group `qtype_stack_require` to only execute tests related to these types of libraries, the tests will naturally also run with the normal `qtype_stack`-group. Basically, running the tests in the following way may speed up your process quite a lot:

```
vendor/bin/phpunit --group qtype_stack_require
```

The example libraries used by these tests are in `tests/fixtures/stack_require/`.
