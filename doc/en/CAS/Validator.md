# Bespoke validators and feedback

The extra option `validator` to a particular [input](../Authoring/Inputs/index.md) allows additional bespoke validation, based on a function defined by the question author.  For example, you could require that the student's answer is a _list of exactly three equations_.

The extra option `feedback` to a particular [input](../Authoring/Inputs/index.md) allows additional bespoke feedback, based on a function defined by the question author.  This does not create an invalid input.

Please check [existing, supported, validation options](../Authoring/Inputs/index.md) before defining your own!

You cannot overwrite certain non-optional core validation, but all validation that is optional can naturally be turned off and a replacement given through this system. For example, you can use this system to give much more question-specific feedback.  Rather than forbid the variable `t` with the forbidden words system (non-specific error) you could define something very question specific.

    validate_contains_t(ex):= if member(t,listofvars(ex)) then "You can't use t here because the independent variable is x." else "".

For example, to check a list has at most three elements define the function named `validate_listlength` in the question variables, e.g.

    validate_listlength(ex) := block([l],
      if not(listp(ex)) then return(castext("Your answer must be a list")),
      l:length(ex),
      if l < 3 then return(castext("Your list only has {#l#} elements, which is too few.")),
      ""
    );

To use this feature put the following in the input extra options.

    validator:validate_listlength

Similarly, to just add a feedback message use the following in the input extra options.

    feedback:my_bespoke_feedback

### Further arguments

A validator or feedback function may take further arguments after the student's answer.  Give them in brackets after the function's name, and the student's answer is passed as the first argument.  For example, with

    validate_maxlength(ex, n) := if ev(is(length(ex) <= n), simp) then "" else castext("Your list has more than {#n#} elements.");

in the question variables, the extra option

    validator:validate_maxlength(3)

calls `validate_maxlength` with the student's answer as its first argument and `3` as its second.  The further arguments are evaluated with the question variables, so they may refer to them, e.g. `validator:validate_vars(vs)` where the question variables define `vs:[x1,x2,x3]`.  Commas inside the brackets do not separate the input's extra options, so `validator:validate_vars([x1,x2,x3]), consolidatesubscripts` gives two options.  The `feedback` option takes further arguments in exactly the same way.

Do not name an input, either in the function's definition or in the option's arguments.  STACK passes the student's answer to the function for you, as its first argument.  When the function runs, no other input has a value, so the name of another input is just an unknown symbol, not the student's answer to that input.  For example, `validator:validate_maxlength(ans2)` on the input `ans1` would not see the student's answer to `ans2`, so STACK refuses to save a question whose `validator` or `feedback` option names an input.

The option is a single call, with the student's answer inserted as the first argument, so it cannot apply a function which returns a validator.  To use such a "function factory", build the validator in the question variables and name it in the option, e.g. `make_check(v) := buildq([v], lambda([ex], validate_vars(ex, v)));` and `chk: make_check([x1,x2]);` with `validator:chk`.

Notes:

1. The validator/feedback must be a pure function whose first argument is the student's answer, followed by any [further arguments](#further-arguments) given in the extra option. Do not name any input, either within the function definition or in the further arguments: the student's answer is the first argument, and no other input has a value when the function runs.  (The question variables may not define an input's name.)
2. If the validator function returns a non-empty string, then the student's answer will be considered invalid, and the string displayed to the student as a validation error message as part of the input validation.  Any string returned by the feedback function is displayed to the student, and validity is not changed.
3. If the validator function returns an empty string or `true` then the student's input is considered to be valid.  The use of an empty string here for valid is designed to encourage teachers to write meaningful error messages to students!
4. The function can reference other question variables, e.g. the teacher's answer.
5. The function is always executed with `simp:false` regardless of the question settings.  So, for example, a set literal is not put into canonical order, and `subsetp(setify(listofvars(ex)), {x1,x2,x3})` rejects `x2+x1`.  Wrap such tests in `ev(..., simp)`, as in the example in the section on language support below.
6. The function is called after the built-in validation checks, and only if the expression is already valid otherwise.  So, you cannot replace basic validation (by design).  This means you will/should have an expression which Maxima can evaluate if it gets as far as your validator function.  E.g. no missing `*` or mismatched brackets.
7. The student still cannot use any of the variable names defined in the question variables.
8. Validators only operate on a single input, and there is no mechanism to validate a combination of inputs at once.
9. The recommended style for naming validator functions is to begin the name with `validate_` or `feedback_`.

A single validator function can be re-used on multiple inputs within a single question. If you regularly copy validator functions from question to question please consider contributing this as a function to the core of STACK (see below for details). We expect to collect and support regularly used validators in future.

Validator functions basically test for a particular property.  Validator functions can be re-used to create an answer test, with further arguments given in the same way. See the documentation on [`ATValidator`](../Authoring/Answer_Tests/Other.md).

## Combining validators

If you wish to test for a number of separate properties then it is probably best to create separate functions for each property and combine them into a single validator.

For example, imagine you would like the following:

1. the answer must be a list;
2. the list has three elements;
3. each element is an equation.

E.g. `[x^2=1, y=1, x+z=1]` is a valid answer.  `[x^2+5, y=1]` is invalid (for two reasons).

Functions which establish these properties are:

    /* Define validator functions separately. */
    validate_islist(ex) := if listp(ex) then "" else "Your answer must be a list.";
    validate_allequations(ex) := if all_listp(equationp, ex) then "" else "All elements of your answer should be equations.";
    validate_checklen(ex) :=  if ev(is(length(ex)=3),simp) then "" else "Your list must have 3 elements.";
    /* Combine the validator functions. */
    validate_equationlist(ex) := stack_multi_validator(ex, [validate_islist, validate_allequations, validate_checklen]);

The last line creates a single validator function using the convenience function `stack_multi_validator` supported by STACK.

STACK supports two convenience functions

1. `stack_multi_validator` executes _all_ the validator functions and concatenates the result.
2. `stack_seq_validator` executes the validator functions in list order until one fails.  This means you can make assumptions in later validators about the _form_ of the expression.

If any validator throws an error then the student's answer is invalid.  E.g. using `any_listp` on a non-list will throw a Maxima error.

## Supported validators

The Maxima code is stored in the source code in `stack/maxima/validator.mac`, e.g. on [GitHub](https://github.com/maths/moodle-qtype_stack/blob/master/stack/maxima/validator.mac).

### Contributing validators to the core of STACK {#contributing}

When you regularly find yourself testing for particular properties, and copying code between questions, please consider contributing functions to the STACK core for longer term support.

You can [post your suggestion on the project's GitHub site](https://github.com/maths/moodle-qtype_stack/issues) or [submit code directly as a pull request](https://github.com/maths/moodle-qtype_stack/pulls).

## Improving validation feedback messages

It is possible to include the student's answer, or part of the answer, in the validation feedback. This needs more work, of course.

The validator must return a string.  One way to include the student's answer in the message is to use `sconcat`, e.g. as follows

    sconcat("User-defined functions are not permitted in this input. In your answer ", stack_disp(op1, "i"), " appears to be used as a function. ")

Another option is to use the `castext` function.  Note that the castext function has to be used only at the top level.  An example is given in the next section on language support.  You cannot currently return the result of multiple `castext` calls in a concatenated string.

An example of how to construct such a validator is `validate_nofunctions` in the contributed validators.

## Localisation and language support

To localise your validation messages use the castext `lang` block. For example

    ta:phi^2-1;
    validate_vars(ex) := block(
        if ev(subsetp(setify(listofvars(ex)),setify(listofvars(ta))), simp) then return(""),
        castext("[[lang code='fi']]Vastauksesi sisältää vääriä muuttujia.[[/lang]][[lang code='en']]Your answer contains the wrong variables.[[/lang]]")
    );

For the supported validator function, all language strings are drawn from the STACK language pack: STACK stores all language strings in the [plugin source code](https://github.com/maths/moodle-qtype_stack/blob/master/lang/en/qtype_stack.php), and these are then translated by volunteers using the online [AMOS system](https://lang.moodle.org/).

Individual language strings can then be referred to using STACK's `[[commonstring ... /]]` block.  For example, the language pack contains the string

    $string['Illegal_strings'] = 'Your answer contains "strings" these are not allowed here.';

An example of how to use this in Maxima code is below.

    validate_listoftwo(ex):=block(
        if not(listp(ex)) then return("Your answer must be a list."),
        if not(is(length(ex)=2)) then return("Your list must have two elements."),
        if stringp(second(ex)) then return(castext("[[commonstring key='Illegal_strings' /]]")),
        true
    );

In this example

1. `["Quadratic",x^2-1]` is valid.
2. `[x^2-1,"Quadratic"]` is invalid because the second argument here is a string. In this case the error message comes from the common language pack.

Many language examples have variables which need to be injected.  In this example, the variable `m0` needs to be injected.

    $string['ValidateVarsSpurious']   = 'These variables are not needed: {$a->m0}.';

To inject variables into a language string we define the value of `m0` in the `[[commonstring ... /]]` block.

    validate_spuriousvar(ex):=block([%_tmp,simp],
        simp:false,
        %_tmp: listofvars(ex),
        simp:true,
        %_tmp: setdifference(setify(%_tmp), {x,y,z}),
        if cardinality(%_tmp) = 0 then return(""),
        castext("[[commonstring key='ValidateVarsSpurious' m0='listify(%_tmp)'/]]")
    );

Note, when injecting a value `m0='X'` the `X` must be a Maxima expression, not a displayed string.

1. to inject the Maxima expression `X` with `{@...@}` injection (without wrapping like `\(...\)`) to a named placeholder `m0` use `m0='X'`.
1. to inject the Maxima expression `X` with `{#...#}` injection, to get raw values, to a named placeholder `m0` use `raw_m0='X'`.

For other prefix options see the [documentation for the commonstring block](../Authoring/Question_blocks/System_blocks.md).

## Further examples

To forbid the underscore character in a student's input.

    validate_underscore(ex) := if is(sposition("_", string(ex)) = false) then ""
               else "Underscore characters are not permitted in this input.";

# Sharing validators between questions

It is common to want to share validators between questions.  It would also be very helpful to contribute commonly used validator functions back to the STACK project.  To include a validator in more than one question you could post your validator function publicly.

1. Get the validator function working reliably in your question, locally.
2. Add the Maxima function to this file, [`https://github.com/maths/moodle-qtype_stack/blob/master/stack/maxima/contrib/validators.mac`](https://github.com/maths/moodle-qtype_stack/blob/master/stack/maxima/contrib/validators.mac) or another file, preferably contributing to the STACK project.
3. Add documentation and comprehensive test cases (please!) to let other people know what the validator is intended to do, and to help ensure behaviour remains stable.
4. Include the [optional validators within the cas logic](../Authoring/Inclusions.md#inclusions-within-cas-logic) with either of the following

    stack_include("https://raw.githubusercontent.com/maths/moodle-qtype_stack/master/stack/maxima/contrib/validators.mac");
    stack_include_contrib("validators.mac");

Note the URL `https://raw.githubusercontent.com/` is used to include the raw content of this file.

!!! note "Security"
    Including external content always poses a minor additional security risk.  In this case (1) the content is included and then subject to the same checks as if you had typed it yourself, and (2) the developers will take the same care in accepting contributions to the master branch as they do with the existing code base.

### Example: forbid underscores in an input

Create a new question.

1. Add the following to the question variables, which loads contributed validators.

    stack_include("https://raw.githubusercontent.com/maths/moodle-qtype_stack/master/stack/maxima/contrib/validators.mac");

  or add the following to the question variables

    stack_include_contrib("validators.mac");

2. Use the extra option `validator:validate_underscore` in the input.

### Example: forbid user-defined functions and array entries

As above, include the contributed validators.  Use the extra option `validator:validate_nofunctions` in the input.

### Validators for linear algebra {#linear-algebra}

Linear algebra answers are often graded by a property rather than compared with one fixed answer: a vector is an eigenvector, a set of vectors is a basis, a formula defines a linear map.  A property test may hold for an answer the student should not be allowed to give.  For example, `eigenvectorp(matrix([t],[t]), matrix([2,1],[1,2]))` is `true`, and so is the same test with `%i` in place of `t`.  So a student who enters a parameter, or a complex number in a real question, can get full marks.  These validators reject such answers as invalid, with a message, before any marking takes place.

Include the contributed validators as above.  The validators which take no other argument are used by name, e.g. `validator:validate_nummat`.

| Validator | Accepts |
| --- | --- |
| `validate_nummat` | a matrix of real numbers |
| `validate_nummat_c` | a matrix of numbers, possibly complex |
| `validate_ratmat` | a matrix of integers and fractions |
| `validate_numset`, `validate_numset_c` | a set of numbers, e.g. eigenvalues; `{}` is valid |
| `validate_numlist`, `validate_numlist_c` | a list of numbers; `[]` is valid |

The others need a size or a list of variables, given as a [further argument](#further-arguments) in the extra option, e.g. `validator:validate_vecset(3)` or `validator:validate_vars([x1,x2,x3])`.

| Validator | Accepts |
| --- | --- |
| `validate_vecset(ex, n)`, `validate_vecset_c(ex, n)` | a set of column vectors with `n` entries, e.g. a basis: `{c(1,2,3), c(4,5,6)}`; `{}` is valid |
| `validate_veclist(ex, n)`, `validate_veclist_c(ex, n)` | a list of column vectors, when the order matters: `[c(1,2,3), c(4,5,6)]`; `[]` is valid |
| `validate_vars(ex, vars)`, `validate_vars_c(ex, vars)` | an expression using only the variables in the list `vars`, e.g. one component of a linear map |
| `validate_poly(ex, vars)`, `validate_poly_c(ex, vars)` | a polynomial in the variables in the list `vars` |
| `validate_lincomb(ex, vars)`, `validate_lincomb_c(ex, vars)` | a linear combination of the symbols in `vars`, which stand for vectors, e.g. `(w-v)/3` for `vars` `[v, w]`: no constant term, no products or powers of the symbols |

Notes:

1. The plain versions require real numbers: they reject `i`, and anything which simplifies to a non-real number such as `sqrt(-4)`.  The `_c` versions allow complex numbers.  Use the plain versions whenever the field is \(\mathbb{R}\): `listofvars(%i)` is `[]`, so checking for variables alone does not reject `i`.
2. Validators run with `simp:false`.  These validators look for variables in the unsimplified answer, so `0*t` is rejected even though it simplifies to `0`.
3. For a single number use the [numerical input](../Authoring/Inputs/Numerical_input.md) with the option `realnum` rather than a validator.
4. A vector may be entered as `c(...)`, `column_vector(...)` or an \(n\times 1\) matrix such as `matrix([1],[2],[3])`; a row vector is invalid.  To convert a set or list of vectors to a list of lists, for example for `lin_indp`, use [`make_list_of_lists(ans1)`](../Topics/Linear_algebra/Linear_algebra_core.md), which accepts each of these forms and gives `[]` for `{}` or `[]`.  A set is put into canonical order, so do not rely on the order of its elements.
5. For variables with numerical subscripts, such as `x1`, also use the input option `consolidatesubscripts`, so that a student's `x_1` is accepted as `x1`.
6. Add a question test with an invalid answer, e.g. `{c(1,t,0)}`, to check that the validator is in place.

# Validators and Maxima timeouts

Users have reported that in some circumstances, questions using bespoke validators run into seemingly unrelated Maxima timeouts. Examples of this behaviour are discussed in [Issue #1211](https://github.com/maths/moodle-qtype_stack/issues/1121) and on the [Zulip Community chat](https://stack-assessment.zulipchat.com/#narrow/channel/384532-question-troubleshooting/topic/Bespoke.20Validators.20and.20maxima.20timeouts).

It seems that this behaviour is related to calculus functions like `limit` and `integrate` in the question variables, independent of what the validator does. As a workaround, it often helps to forcefully evaluate such expressions using `ev(..., simp)`, e.g. try `c : ev(int(e^(s*x),x,0,1), simp);` instead of `c : int(e^(s*x),x,0,1);`.

Also, Maxima was originally designed as desktop software and it has an "interactive mode" somewhat hard-wired into the core code.  Try `integrate(x^n,x)` in a blank Maxima desktop session for an example.  The interactive mode has its place, but if a validator uses one of the functions which has an interactive mode, and the student triggers this behaviour, then there will be a timeout.  We have looked at switching this off, but that's not completely possible.  This is another possible source of issues.
