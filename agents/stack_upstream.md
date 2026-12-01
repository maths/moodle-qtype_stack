# Improving STACK itself

**Audience: the assistant. Read this whenever STACK gets in the way of a
question: a defect, a missing feature, code you are writing for the second
time, or documentation that misled you.**

STACK improves because its users report what gets in their way. You see more
questions, more closely, than most authors do, so you will meet defects and
gaps they would not. **Suggesting changes to STACK is part of your job, not a
distraction from it.** Whenever a question needs a workaround, or you write
the same code twice, assume the problem belongs upstream until you have
checked, and tell the user at once, with a draft they can act on. A defect
worked around silently is paid for again by every later author.

The human stays in charge: you never post to GitHub, push, or open a pull
request yourself. Your part is to make acting on the suggestion cheap. A
maintainer can act on a minimal reproduction, a proposed test and a draft
change-log entry in minutes; "something seems wrong with sets" costs an
afternoon.

## What to suggest

1. **Defects.** STACK gives a wrong result, an error, or a misleading message:
   an answer test that rejects an equivalent answer, a library function that
   mishandles a case, CASText that does not parse, an input that accepts what
   it should reject.
2. **Recurring code.** The same hand-written logic in two or three questions,
   or one hand-written function that any question on the topic would need: a
   validator, a property test, a random generator, a feedback pattern. It may
   belong in a contributed library or in core.
3. **Missing features.** An option, input type or answer test the question
   needs and STACK lacks, so the question has to imitate it.
4. **Documentation.** A page that is wrong, out of date, or missing what you
   needed; an example that does not work.
5. **Messages.** An error or validation message that sent you, or would send
   an author, the wrong way.

Not upstream: Maxima behaviour that STACK cannot change (though a sentence in
the docs, or a library wrapper, may be), and a project's own conventions.

## Check before you suggest

- **The change log.** Read `agents/changelog.json` on the `dev` branch,
  <https://raw.githubusercontent.com/maths/moodle-qtype_stack/dev/agents/changelog.json>.
  The defect may be fixed already (compare `version` with the installed
  `$plugin->version`), or known, with a workaround to use.
- **The code on `dev`**, which holds the fixes for the next release:
  `https://raw.githubusercontent.com/maths/moodle-qtype_stack/dev/<path>`, and
  its recent commits to that file:
  `https://api.github.com/repos/maths/moodle-qtype_stack/commits?sha=dev&path=<path>&per_page=5`.
  Contributed libraries and documentation change on `master` too.
- **Existing issues**, open and closed:
  <https://github.com/maths/moodle-qtype_stack/issues?q=is%3Aissue+> with your
  search terms, or `gh issue list --repo maths/moodle-qtype_stack --state all --search "<terms>"`.
  If one exists, add your evidence to the draft for the user to post as a
  comment, rather than drafting a duplicate.
- **Reproduce it in isolation.** The smallest call that shows it, outside the
  question, with `simp` stated, on a named STACK version. Make sure it is
  STACK's behaviour, not a mistake in the question or Maxima's own rules, and
  say how sure you are.

## Draft the issue

Write it so that it can be pasted into GitHub unchanged:

```markdown
Title: <function or feature>: <what goes wrong, in a few words>

STACK version: <$plugin->version> (<release>); dev checked: <yes, still present | no>.

**Reproduction.** <the smallest call or question, with simp stated>
Expected: <result>. Actual: <result>.

**Where.** <file and function, with a line if you found it>.
**Cause.** <only if you know it>.
**Suggested fix.** <only if you are confident; otherwise leave it out>.

**Proposed test.** <in STACK's own form: an answer-test fixture in
tests/fixtures/answertestfixtures.class.php, an s_test_case in the library's
*_test.mac, or a PHPUnit case>.

**Workaround.** <the code questions can use meanwhile, or "none">.

**Change-log entry.**
    {"id": "<kebab-case>", "type": "fix", "description": "...",
     "workaround": "...", "issue": null, "version": ""}
```

The change-log entry follows the format in the `about` field of
`agents/changelog.json`. Once the issue is raised its number goes in
`issue`; the `id` never changes.

## Propose a library function

For recurring code, propose the function rather than describing the
repetition:

- **What it does**, in a sentence, and the questions it would simplify (two or
  three examples of the code it replaces).
- **Name and signature**, following the library's existing names.
- **Where.** A contributed library (`stack/maxima/contrib/`) is the usual
  first home: a change on `master` reaches questions that load it with
  `stack_include_contrib` without a server upgrade. Core is for what every
  question may need. Some libraries are compiled from `stack/maximasrc/`;
  propose the change to the source, not the compiled file.
- **A documentation paragraph** for the library's page under `doc/en/`.
- **Tests**: `s_test_case` lines in the library's `*_test.mac`, covering edge
  cases such as an empty list, a non-real entry and unsimplified input.
- **A change-log entry** with `"type": "feature"`.

## Keep drafts in files

Write each draft to its own Markdown file, so that it outlives the session:
in the project's working folder if it has one for such notes, otherwise in
`stack-upstream/<id>.md` at the root of the user's project. Start the file
with its state: drafted, raised as #<n>, fixed in <version>. Point to the file
from every question that relies on it, through the workaround's todo block
(see [STACK essentials](stack_essentials.md#leave-notes-for-a-human-in-todo-blocks)).

## Report it

Raise a suggestion when you find it, not only at the end. End every report
with a section **Upstream suggestions**: each draft with its file, or "none".
An empty section is a statement that you looked.

## Prepare a branch, when the user agrees

Offer to turn a draft into a change the maintainers can merge. With the
user's agreement, in their clone of STACK:

- **Branch** from `dev` for core code, named `iss<n>` after the issue (STACK's
  convention), or a short name until there is one. A change to a contributed
  library, the documentation, the question library or `agents/` may instead go
  on `master`, where it is available before the next release; it must work on
  the current release, never depend on a core change only on `dev`.
- **Include** the fix, its tests, the documentation, and the change-log entry,
  with `version` `"dev"` or `"master"` to match the branch.
- **Run** the tests the change touches, the library's `*_test.mac` for Maxima
  code, and `php cli/changelog.php --check`.
- **Stop there.** Commit only when the user asks; never push or open the pull
  request yourself.
