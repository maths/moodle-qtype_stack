# Inclusions

STACK provides a mechanism for sharing code between questions.  For example, you can include small libraries of Maxima functions, dedicated to specific topics, in the question variables.

There is a tension between (i) reusing libraries of functions between questions and (ii) the self-contained material principle present in [the future proof guidelines](../STACK_question_admin/Future_proof.md).  This is an advanced topic. 

!!! note "Nested inclusions are not supported"
    Currently, inclusions within inclusions are not supported, due to loop detection and security validation reasons.

## Inclusions life-cycle

For all current types of inclusions the inclusion happens at the time of question compilation, which means that the source will be fetched when the question gets compiled and will stay in the cached compilation product.  Compilation happens during _the first use_ of the question after it has been saved or the cache has been purged.

The inclusion logic will not track changes to the external source material.  If one wants to fetch it again one must re-compile the question, either by purging the caches or by editing the question.

During export we export only the _source address_.  The exported material will only work if the address is accessible at the end that imports it.

## Inclusions within text

The simpler inclusion type is the CASText2 include-block, which will simply place CASText2-code from a given address at the block's location. Note that one may need to be careful with the format of the context and included code, the include logic assumes that the code is of the same format as the context, so if your included content is in Markdown-format including it directly to HTML-context may cause trouble.

A typical use case would be to have a JSXGraph or GeoGebra plotting logic that expects that certain variables contain parameters for plotting and one would then simply make sure that one would populate those parameters before inclusion of the plotting
logic for example like this:

```
First plot the first plot with the values defined earlier.
[[include src="http://example.com/fragments/myplot.txt"/]]

Then include the same plotting logic but change the parameters to plot something else.
[[define plot_fun="theotherfun" plot_param1="something"/]]
[[include src="http://example.com/fragments/myplot.txt"/]]

```

As the included content can be of a different format (Markdown etc.) than the context into which it gets included it is recommended that the included content defines its own format. For example, wrapping itself in one of the new format controlling blocks `[[moodleformat]]`, `[[htmlformat]]` or `[[markdownformat]]`, thus allowing whatever format content to be included within another format's content. Note that at this time identification of math-mode is not quite ready to understand all of these context switches.


## Inclusions within CAS-logic

You can also include code into keyvals, i.e. question-variables or into feedback-variables. This type of an inclusion will act just as if written directly by the question author at that place in the code. If one writes this type of an inclusion within an if-statement it will simply get written open within an if-statement, the `if` will only decide if it executes, but it will still take that space and bandwidth.

The included material must follow all the rules of normal STACK keyvals.

1. Large amounts of code will affect performance.  The internal Maxima code is pre-compiled but question variables are interpreted at runtime.
2. All the identifiers bound in included code will be subject to checks just as if you typed them in.
3. Identifiers in your code will be marked as forbidden-words for the students. So particular care should be taken when choosing identifiers in such shared logic between questions.  Do not use names a student might need to type in another, un-related, question!
4. Code is loaded when you save the question, not when a student uses the question.  Hence code is cached in the question.  Updates to an external library will therefore not affect existing questions.  That cache will not invalidate unless you (a) update the STACK plugin (which clears all cached/compiled questions), (b) save the question (which again downloads the code).
5. Include the library of every contributed function you call, wherever you call it: in the question variables, the feedback variables and test cases.  Without the inclusion the call does not cause an error: it remains unevaluated, and answer tests or test cases fail without saying why.

!!! note
    `stack_include()` does no "tree-shaking" to remove unnecessary code.  If you include a massive library of functions that you do not use the question will still have to load those functions into the CAS and that may take some time.  For libraries in STACK's `stack/contribsrc/` folder, use `stack_require()` instead to load only the functions you use: see "Loading only the functions you use" below.  If you have libraries, used in many questions, please consider contributing these to the core of STACK.

To include external CAS code call the `stack_include()` - function with a string argument.  The argument must be a raw string, containing the URL of the code.  You cannot reference a variable containing such a string. For example,

```
a: rand(3)+2;
/* Load logic to tune the presentation. */
stack_include("http://example.com/fragments/mytexputrules.txt");
/* Load some special randomisation functions. */
stack_include("http://example.com/fragments/mymatrixrand.txt");
m: mymatrix_rand_integer_invertible(a);
```

You may not use evaluation flags with `stack_include()`: while the included code may have them, the inclusion call cannot be used to apply flags to all the included content.

The function `stack_include_contrib()` will load the files contained in the [STACK Maxima contrib folder](https://github.com/maths/moodle-qtype_stack/tree/master/stack/maxima/contrib) in the master branch on GitHub. In particular the argument of `stack_include_contrib()` has this URL prepended: `https://raw.githubusercontent.com/maths/moodle-qtype_stack/master/stack/maxima/contrib/`

Hence, the following are completely equivalent

    stack_include("https://raw.githubusercontent.com/maths/moodle-qtype_stack/master/stack/maxima/contrib/validators.mac");
    stack_include_contrib("validators.mac");

Notes:

1. We will try to keep files in the contrib folder small, and stable.
2. We intend to move commonly used contributed code into the core in due course.  At that point we will localise language strings for automatic translation.
3. Please contact the developers about naming conventions.  For example, external validators should start the function name with `validator_`.
4. If you wish to use the libraries locally, on your server, prepend the file name with `contribl://`, e.g. `stack_include("contribl://matchlib.mac");` will load the local file, not the file on GitHub.  This is mostly for local development, before code is pushed to the master branch.  We advise against this for live questions.

### Loading only the functions you use: `stack_require()`

Some contributed libraries are kept in STACK's `stack/contribsrc/` folder, with a manifest listing what each function needs.  From these, `stack_require()` loads only the functions you name, and whatever they depend on.  For example,

    stack_require("rand_matrix", ["rand_diagonalizable"]);
    M: rand_diagonalizable(3, 2);

loads `rand_diagonalizable` and the one function it calls, rather than the 19 functions of `rand_matrix.mac`.  The question compiles faster, and its compiled code is smaller.  Name several libraries in one statement:

    stack_require("rand_matrix", ["rand_diag", "rand_orth"], "otherlib", ["other_function"]);

The libraries available, and their functions, are listed in [contributed libraries](../CAS/ContribLibraries/index.md).  `stack_require()` uses the copy of the library installed with STACK, not GitHub.  These libraries can also still be included whole with `stack_include_contrib()` or `contribl://`, except those the list marks as `stack_require` only, which need another library.

When a question includes the whole of such a library, its edit form and the bulk tester suggest the `stack_require()` line to use instead, listing the functions the question uses.  It looks at the question's own code everywhere: question and feedback variables, PRTs, the question text and feedback, and inputs' validators.  It cannot see a function whose name is built while the question runs, for example with `concat`, so check the question tests still pass after changing.  If the question uses none of the library's functions, the warning says so instead.

More details, for those writing libraries, are in [granular inclusions](../Developer/Granular_inclusions.md).

### Sandbox testing

Note that `stack_include()` has no Maxima-side equivalent so you cannot simply copy-paste your question-variables into Maxima to debug things. You will need to manually do that inclusion.

`stack_include_contrib()` will load the packages from the local STACK files, when you set up the sandbox. Make sure you have the latest code in your sandbox as you may have stale versions of contributed (and other core) files on your local machine.
