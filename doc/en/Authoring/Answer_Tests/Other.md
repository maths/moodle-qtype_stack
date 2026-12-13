# Other answer tests

There are a small number of answer tests for specific situations.

### Sets ###

This test deals with equality of sets.  The algebraic equivalence functions give very minimal feedback.  This test is designed to give much more detailed feedback on what is and _is not_ included in the student's answer.  Hence, this essentially tells the student what is missing.  This kind of feedback is tedious to generate without this test.

The test simplifies both sets, and does a comparison based on the simplified versions.  The comparison relies on `ev(..., simp, nouns)` to undertake the simplification.  If you need stronger simplification (e.g. trig) then you will need to add this to the arguments of the function first.

Elements which are still different after simplification, and are expressions, are then compared with algebraic equivalence, in both directions.  So \(\{\tfrac{1}{2}+\tfrac{\sqrt{5}}{2}\}\) and \(\{\tfrac{1+\sqrt{5}}{2}\}\) are equal sets.  Elements which are not expressions, such as lists, equations and inequalities, are only compared structurally.  The feedback lists the elements of the student's set which are not equivalent to any element of the teacher's set, and the elements of the teacher's set which are missing.

If the student's set contains two forms of the same element, such as \(\{5, 5(1+i)-5i\}\), the test gives the answer note `ATSets_duplicates` and tells the student.  Duplicates do not make the answer wrong: \(\{5, 5(1+i)-5i\}\) and \(\{5\}\) are equal sets.

### Equiv and EquivFirst ###

These answer tests are used with [equivalence reasoning](../../Specialist_tools/Equivalence_reasoning/index.md).  See the separate documentation.

### PropLogic ###

An answer test designed to deal with [propositional logic](../../Topics/Propositional_Logic.md).  See the separate documentation.

### Validator ###

STACK allows question authors to create [bespoke validator](../../CAS/Validator.md) functions to validate students' input.  These functions take the student's answer as their first argument, optionally followed by further arguments, and return a string.  The empty string `""` indicates the string is "valid", and a non-empty string indicates the string is invalid.  The non-empty string is then an error message.

Validator functions can be re-used in the validator answer test.

1. The `SAns` field is passed as an argument to the answer test named in the test _options_.
2. The `TAns` field must be non-empty, but is ignored by the test.
3. The Test options must be the _name_ of a validator function, e.g. `validate_nofunctions`, optionally followed by further arguments in brackets, e.g. `validate_vars([x1,x2,x3])`.  These take the same values as an input's [`validator` option](../../CAS/Validator.md#further-arguments): the student's answer is passed as the first argument, so do not include it.
4. If the result is the empty string, the test returns `true`, and you proceed down the true PRT branch.
5. If the result is a non-empty string, the test returns `false`, and you proceed down the false PRT branch.  The non-quiet version of the answer test appends the validator output to the feedback message.

Unlike an input's `validator` option, the further arguments here may name inputs, because the inputs have values when the PRT runs.  For example, `validate_vars(listofvars(ans2))` tests whether the answer being tested uses only the variables in the student's answer `ans2`.

For example, if you want to test if a student has used a general, undefined, function (such as \(f(x)\)) rather than a known mathematical function (such as \(\sin(x)\)) then you can use the supported validator `validate_nofunctions`.
