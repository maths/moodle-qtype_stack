# Accessibility for Question Authors

It is important that we make course materials and content as accessible as possible. Higher education institutions have a legal responsibility to ensure their content meets accessibility standards. This page gives guidelines and resources on what we can do to improve accessibility.
Authoring accessible STACK questions is simpler than writing accessible materials from scratch, particularly in comparison to PDF LaTeX documents.

* When authoring STACK questions, we are able to take advantage of the work done by the Moodle community, detailed in their [policies page](http://docs.moodle.org/dev/Accessibility).
* When displaying mathematics in STACK, we use LaTeX rendered using MathJax. Details of what accessibility features this supports are given on the [MathJax website](https://docs.mathjax.org/en/latest/basic/accessibility.html).
* STACK itself uses very simple CSS and HTML form fields, which is considered a gold standard for accessibility, due to user adaptability.

However, this is not the whole picture. Colleagues must still consider accessibility when authoring questions.

Please consider/check the following key points:

* Images:
  * If inserting a screenshot, consider if you could format the information  you wish to communicate using HTML, e.g. code snippets and mathematical equations.
  * Add meaningful alternative text to all non-text objects, in particular images. This can be done using `<img src="/path/to.img.jpg" alt="Alt text">` in HTML, or `![Alt text](/path/to/img.jpg)` in markdown.
  * It is important that this text conveys the information that the figure would have if viewed. If there is text in the image then this must be given. Do not paraphrase this text. See [useful guidance on alternative text](https://accessibility.huit.harvard.edu/describe-content-images).
* Links: Please add text to links rather than a full `https://` link, as it slows down screen reader users and makes navigation using verbal commands very difficult. However, avoid link text such as 'here' or 'read more', make each link distinguishable from other links on the page, and make it as clear as you can where the link leads just from the text. See [useful link text guidance](https://www.norfolk.gov.uk/article/44520/Links-and-link-text).
* Colour:
  * Do not use colour alone to convey meaning e.g. in a plot.
  * Ensure your text has contrast levels of at least 4.5:1; this can be easily checked with the [WebAIM contrast checker](https://webaim.org/resources/contrastchecker/).
* JSXGraphs:
  * A JSXGraph board is a figure, so a student who cannot see it needs the same information in another form. Give it as text in the question, next to the board. Describe what the student needs from the figure to answer the question, not what it looks like. For example, "The graph of \(y=f(x)\) crosses the \(x\)-axis at \(x=-2\) and \(x=3\), and has a minimum at \((1/2, -25/4)\)." In a randomised question, write the description with the question variables, as you do the figure, so that the two always agree. STACK displays the board in an iframe, so text in the question cannot be attached to the board with `aria-describedby`: put the description immediately before or after it. Visible text helps every student, not only those using a screen reader.
  * Give the board a short name with the `title` attribute in the board setup, for example `title: 'Graph of y = f(x)'`. JSXGraph marks the board as a region and uses the title as its accessible name. A title names the figure; it is not alternative text, and does not replace the description. The JSXGraph version included with STACK ignores a `description` attribute.
  * Write mathematics in names and labels in words where its structure matters: a screen reader may read \(x^2\) as "x 2", so write "x squared".
  * Do not refer to colour alone, for example "the red curve". Label curves on the board itself, with their `name`, rather than with a colour key.
  * Interactive boards must work without a mouse.
    * Once a point or slider has the keyboard focus, the arrow keys move it, 10 pixels a press by default. JSXGraph leaves points and sliders out of the tab order, so a keyboard user cannot reach them: give each element the student should move `tabindex: 0`. A point bound to an input with `stack_jxg.bind_point` updates the input after a keyboard move, just as after a drag. Custom code needs care: a keyboard move fires the point's `drag` and `keydrag` events, but not `up`, so code that records the answer in an `up` handler must also listen to `keydrag`.
    * A step of 10 pixels rarely lands on an exact value: on a board 400 pixels wide showing \(-5\) to \(5\), eight presses move a point to \(x=2.015\), not \(2\). If the answer is a point of a grid, give the point `snapToGrid: true`, and each press then moves it one grid step, by default 1 unit; set `snapSizeX` and `snapSizeY` for another step. Otherwise, mark the answer with a tolerance.
    * A slider moves 10 pixels a press too, and then rounds its value to its `snapWidth`. If 10 pixels is more than one step, a keyboard user cannot reach every value: a slider from 3 to 100 drawn 100 pixels long moves 10 a press. If it is less than half a step, the slider does not move at all. Make the slider long enough that one step is about 10 pixels, or change the step for the whole board with `keyboard: {enabled: true, dx: ..., dy: ...}` in the board setup, and check that every value can be reached with the arrow keys.
    * Name each such element, for example `aria: {enabled: true, label: 'Point A'}`. The label can be a function, so that the name gives the current position, for example
      `A.setAttribute({aria: {enabled: true, label: () => 'Point A at (' + A.X().toFixed(1) + ', ' + A.Y().toFixed(1) + ')'}});`
      set after `A` is created. JSXGraph updates the name as the point moves; whether a screen reader announces each change depends on the screen reader.
    * Where the board is bound to an input, the input holds the student's answer as text. Consider leaving it visible, with a label, so that a student can type the answer instead of moving the point, and can read the position after moving it. If you hide the input, give the student another way to answer.
    * Avoid tasks that need a click on the board, for example to add points: add an `add point` button instead.
  * Check every interactive board with the keyboard alone, and with a screen reader.
  
Detailed guidance on digital accessibility is given by the WCAG 2.1 Accessibility Guidelines.

