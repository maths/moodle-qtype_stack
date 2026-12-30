## Equivalence answer tests ##

The prototype test is to establish if two expressions are _algebraically equivalent_.  This page documents this, and similar, equivalence tests.

The ability to decide if two expressions are equivalent is crucial.  There are many useful senses when trying to assess students' answers.

Assume a teacher has asked a student to expand out \((x+1)^2\) and the response they have from one student is \(x^2+x+x+1\). This is "correct" in the sense that it is algebraically equivalent to \((x+1)^2\) and is in expanded form (actually two separate mathematical properties) but "incorrect" in the sense that the student has not _gathered like terms_ by performing an addition \(x+x\). What about a response \(2x+x^2+1\)?  This is, arguably, better in the sense that the terms are gathered, but the student here did not _order_ the terms to write their expression in canonical form. Hence, we need quite a number of different answer tests to establish equality in various senses of the word.

This list is in approximate order of the size of the equivalence classes from most to least restrictive.

| Test                                              | Description (see below for more details)
| ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------
| CasEqual                                          | Are the [parse trees](../Expression_tree_display.md) of the two expressions equal?
| [EqualComAss](Rule_based.md)                      | Are they equal up to commutativity and associativity of addition and multiplication, together with their inverses minus and division?
| [EqualComAssRules](Rule_based.md)                 | Are they equal up to commutativity, associativity and with optional rules such as \(0\times x \rightarrow 0\)?
| AlgEquivNouns                                     | Are they _algebraically equivalent_, preserving noun forms of operators, e.g. `diff`?
| AlgEquiv                                          | Are they _algebraically equivalent_?
| SubstEquiv                                        | Can we find a substitution of the variables of \(ex_2\) into \(ex_1\) which renders \(ex_1\) algebraically equivalent to \(ex_2\)?
| SameType                                          | Are the two expressions of the same [types of object](../../CAS/Maxima_background.md#Types_of_object)?  Note that this test works recursively over the entire expression.

### AlgEquiv {#AlgEquiv}

This is the most commonly used test.  The pseudo code (for mathematical _expressions_ at least) is

    If
      simplify(ex1-ex2) = 0
    then
      true
    else
      false.

This test will work with a variety of [types of object](../../CAS/Maxima_background.md#Types_of_object), including lists, sets, equations, inequalities and matrices.

* This test disregards whether [simplification](../../CAS/Simplification.md) is switched on, it always fully simplifies all its arguments.
* Use `AlgEquiv(predicate(ex),true)` with [predicate functions](../../CAS/Predicate_functions.md), to test the result is true.  But note that many predicate functions only work without simplification!  In particular, testing for "form" such as scientific notation needs `simp:false`, in which case use `EqualComAss(predicate(ex),true)` rather than algebraic equivalence.

Note: exactly what this answer test does depends on what objects are given to it.  In particular the pseudo code above only applies to expressions.  We cannot subtract one list or set from another, so we have to use other tests.

For sets, the CAS simplifies each element and compares the two sets structurally.  If they are not identical, each remaining element of one set which is an expression is compared with the elements of the other set using algebraic equivalence, in both directions.  So \(\{\tfrac{1}{2}+\tfrac{\sqrt{5}}{2}\}\) and \(\{\tfrac{1+\sqrt{5}}{2}\}\) are equivalent, as are \(\{-4(1+i)\}\) and \(\{-4-4i\}\), and \(\{(x-a)^{6000}\}\) and \(\{(a-x)^{6000}\}\).  Elements which are not expressions, such as lists, equations and inequalities, are only compared structurally.  A student's set containing two forms of the same element, such as \(\{\tfrac{1}{2}+\tfrac{\sqrt{5}}{2}, \tfrac{1+\sqrt{5}}{2}\}\), is equivalent to the set \(\{\tfrac{1+\sqrt{5}}{2}\}\).  If the sets are not equivalent and have different numbers of elements, the answer note is `ATSet_wrongsz`.  The [Sets](Other.md#Sets) answer test gives more detailed feedback, including on duplicate elements.

Equations and expressions are very different.  Two equations are equivalent if they have the same roots with the same multiplicity of roots.  For example, \((x-2)^2=0\) and \(x=2\) are not considered to be equivalent.  Similarly \(a^3b^3=0\) is not \(a=0 \text{ or } b=0\).  To establish equivalence of equations we use the pseudo code

    If
      numberp( (lhs(ex1)-rhs(ex1))/(lhs(ex2)-rhs(ex2)) )
    then
      true
    else
      false.

That is to say, we turn the equation `ex1` into an expression `x1:simplify(lhs(ex1)-rhs(ex1))` and the equation `ex2` into an expression `x2:simplify(lhs(ex2)-rhs(ex2))`, and then simplify the ratio of the two numerators of `x1` and `x2`, i.e. `num(x1)/num(x2)` (with some edge case detection of course).  If this is a number then we have cancelled algebraic factors precisely, and roots match (with multiplicity).  Notice we do not actually "solve" the equations during this process, thereby side-stepping the decidability question.  (We would need a separate test to ignore multiplicity of roots.)

In calculating the ratio `x1/x2` we use Maxima's simplifier, which may be modified by commands like `assume`.  However, since we do not actually solve the equations we do not use `assume` to reject solutions themselves.  For example, in the following situation

    assume(x>0);
    eq1: a = (c*x^3)/x;
    eq2: a*x = c*x^3;

`eq1` does not have \(0\) as a solution, whereas `eq2` does have \(0\) as a solution, the ratio simplifies to `1/x` indicating that `eq2` has a zero solution which is not balanced by a corresponding solution in `eq1`.   Since the equations are never solved, the `assume(x>0)` never comes into play here.  (We would need a separate test to use `assume` statements and reject roots.)

Inequalities are turned into sets of real numbers they represent.  When this is done it is indicated by the answer note `ATInequality_solver.`  If you want `a>1` to be _not_ the same as `x>1` then you need to test in a more syntactic way, not using algebraic equivalence.

Sets whose elements are lists or equations are not compared element by element.  For example, \(\{[-\frac{\sqrt{2}}{\sqrt{3}},0]\}\) and \(\{[-\frac{2}{\sqrt{6}},0]\}\) are considered to be different.  If you want these to be considered the same, you need to write them in a canonical form.   Instead of passing in just the sets, use the answer test to compare the following.

    ev(radcan({[-sqrt(2)/sqrt(3),0]}),simp);
    ev(radcan({[-2/sqrt(6),0]}),simp);

Why doesn't the test automatically apply `radcan`?  If we always did this, then \(\{(x-a)^{6000}\}\) and \(\{(a-x)^{6000}\}\) would be expanded out, which would break the system.  Since, in a given situation, we know a lot about what a student is likely to answer we can apply an appropriate form.   There isn't one rule which will work here, unfortunately.

There are also some cases which Maxima can't establish as being equivalent.  For example \[ \sqrt[3]{\sqrt{108}+10}-\sqrt[3]{\sqrt{108}-10} = 2.\]  As Maxima code

    (sqrt(108)+10)^(1/3)-(sqrt(108)-10)^(1/3)

This is Cardano's example from Ars Magna, but currently the AlgEquiv test cannot establish these are equivalent.  There are some other examples in the test suite which fail for mathematical reasons.  In cases like this, where you know you have a number, you may need to supplement the AlgEquiv test with another numerical test.

Another way is to write your own simplification, suited to the answers you expect, in the feedback variables of the PRT.  For example, the test denests radicals nested two deep, such as \(\sqrt{19+6\sqrt{10}} = 3+\sqrt{10}\), but not all radicals nested three deep.  In particular, \(\sqrt{2+4\sqrt{19+6\sqrt{10}}} = 2+\sqrt{10}\), but the AlgEquiv test cannot establish this.  Such answers are very unusual.  If you do expect them, denest the student's answer in the feedback variables

    sa1: sqrtdenest(sa);

and compare `sa1` with the teacher's answer, using AlgEquiv.

If you want `sa1` itself in its simplest form, for example to display it, then you also need to expand.  The following is \(3\), and again the AlgEquiv test cannot establish this directly.

    sa: sqrt(-(2*sqrt(10)*sqrt(6*sqrt(10)+19))+2^(3/2)*sqrt(6*sqrt(10)+19)-2^(3/2)*sqrt(10)+6*sqrt(10)+31)-sqrt(2);

Denest, expand and denest again, as in

    sa1: sqrtdenest(expand(radcan(sqrtdenest(sa))));

Here `sa1` is \(3\).  The test does not do this for you, because `expand` (like `radcan` above) can lead to computational explosion.  For example, comparing \((x-3)^{5999}\) with \((x-3)^{6000}\) by expanding both would break the system, while the AlgEquiv test rejects them quickly.  The teacher, however, knows which answers to expect in their question, and can expand the student's answer when they know this will not lead to a hideous expansion.

We recommend you do _not_ use algebraic equivalence testing for floating point numbers.  Instead use one of the [numerical tests](Numerical.md).  Examples of why algebraic equivalence fails when you might expect it to pass, e.g. `ATAlgEquiv(452,4.52*10^2)` (Maxima 5.44.0, November 2022), are given in the documentation on [numerical rounding](../../CAS/Numbers.md).

In establishing equivalence with zero, this test tries to factor the expression and then check whether any of the factors are zero.  This works very well most of the time.  Expanding out expressions is not used, indeed we avoid operations that lead to expression growth.

* Expanding out expressions is a problem, e.g. try `expand((x-a)^100-(x-b^100));` 
* Factoring expressions can also be a problem, e.g. try `factor(%e^(10*k)-%e^(10*x));`, or `factor(x^105-1)` in Maxima.
* Use of `trigexpand` can also lead to computational explosion, e.g. try `trigexpand:true; trigsimp(sin(100*k));`

If you have an expression with large exponents, then this can cause a problem when algebraic equivalence testing uses factoring leading to a timeout.  You can avoid factoring using this variable in the feedback variable section of the PRT.

    algebraic_equivalence_factorp:false;

You can avoid using trigexpand using this global variable.

    algebraic_equivalence_trigexpandp:false;

These settings will reduce the "strength" of the test, but will avoid timeouts caused by expression explosion caused by the use of `factor`.


### EqualComAss ###

A particularly useful test is to establish that two expressions are equal up to commutativity and associativity of addition and multiplication, together with their inverses minus and division.  For example, under this test
\( x+y = y+x \text{ but } x+x \neq 2x\).
Please see the [separate documentation](Rule_based.md).

### AlgEquivNouns ###

Algebraic equivalence evaluates as much as possible, to try to establish equivalence.  This means, e.g. that `diff(y,x)` is always evaluated to \(0\).  If you use AlgEquivNouns then noun forms of operators are not evaluated, so `diff(y,x)` will be evaluated but `'diff(y,x)` and `noundiff(y,x)` will not.

Even with this answer test `noundiff(y,x)` and `noundiff(y(x),x)` are different!

!!! warning
    Logic nouns such as `nounand` are still evaluated by this test!  Sorry, but logical noun functions are dealt with internally in a very different way than Maxima noun functions such as `'diff(y,x)` and the parallel `noundiff`.  Use a different test, such as `EqualComAss`.

It was the need to selectively evaluate some nouns but not others that led to the development of the [rule-based answer tests](Rule_based.md) to deal with the need for these options in a coherent way.

### CasEqual ###

The CAS returns the result of the simple Maxima command

    if StudentAnswer=TeacherAnswer then true else false.

There is no explicit simplification here (unlike AlgEquiv).
This test always assumes [simplification](../../CAS/Simplification.md) is off, i.e. `simp:false`, regardless of any question settings.  If this is too strict, use `ev(ex,simp)` in the arguments to simplify them explicitly first.
When simplification is off this test effectively tests whether the parse trees are identical.

!!! warning
    The behaviour of this test relies on the internal representation of expressions by Maxima, rather than an explicit mathematical property such as "equivalence".  Explicit properties should be tested in preference to using this test!

### SubstEquiv ###

Can we find a substitution of the variables of \(ex_2\) into \(ex_1\) which renders \(ex_1\) algebraically equivalent to \(ex_2\)?

* Because we have to test every possibility, the algorithm is factorial in the number of variables.  For this reason, the test only works for 4 or fewer variables.
* This test makes a substitution then uses AlgEquiv.
* If you add an answer test option (not required) in the form of a list of variables, these variables will be "fixed" during the comparison.  The list of variables is removed from both lists of the teacher's and student's variable lists before any comparison.
  * `ATSubstEquiv(x=A+B, x=a+b)` will match with `[A = a,B = b,x = x]`.
  * `ATSubstEquiv(x=A+B, x=a+b, [x])` will match with `[A = a,B = b]`.
  * `ATSubstEquiv(y=A+B, x=a+b, [x])` will not match since `x` in the teacher's answer is fixed here, but does not occur in the student's answer.

The optional argument, which must be a list of variables, is useful if you want to establish that a student has used arbitrary constants in \(A\sin(x)+B\cos(x)\) but make sure \(x\) really stays as \(x\).


### SysEquiv ###

The SysEquiv (system equivalence) test takes in two lists of polynomial equations in any number of variables and determines whether the two systems have the same set of solutions.
This is done using the theory of Gröbner bases to determine whether the ideals generated by the two systems are equal.
As the test allows for polynomials in several variables, it can cope with the intersections of the conic sections, as well as a large number of geometrically interesting curves.

* This test does not check if the student actually "fully solved" the equations!  E.g. \[ [x^2=1] \equiv [(x-1)\cdot (x+1)=0] \] under this test.
* This test disregards whether [simplification](../../CAS/Simplification.md) is switched on, it only simplifies its arguments where required.
This allows the test to list equations in feedback that the student has erroneously included in their system.
* You can allow the student to include "redundant assignments".  For example, if you have `[90=v*t,90=(v+5)*(t-1/4)]` but the student has `[d=90,d=v*t,d=(v+5)*(t-1/4)])` then the systems are not equivalent, because the student has an extra variable.  Use `stack_eval_assignments` to eliminate explicit assignments of the form `var=num` and evaluate the other expression in this context.
