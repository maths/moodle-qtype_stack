# Repository guidance for AI agents

This repository contains STACK, an open-source computer-aided assessment system for mathematics and STEM, integrated with Moodle, ILIAS and available as an API.

## STACK question authoring

When creating, editing, reviewing or debugging a STACK question, read and follow `agents/stack_essentials.md` before proceeding. This document defines the essential requirements for authoring valid, robust and testable STACK questions.

## Improving STACK itself

Agents are expected to suggest changes to STACK, not only to work around it.  Whenever a question needs a workaround for a defect or a missing feature, whenever the same hand-written code appears in two or three questions, and whenever the documentation or an error message misleads you, read `agents/stack_upstream.md` and draft the change for the user: a minimal reproduction, a proposed test and a change-log entry.  Never post to GitHub yourself.

## Changes between STACK versions

`agents/changelog.json` records every significant change in STACK's functionality since 4.14.0: new features, fixes, changes in behaviour which may need questions to be edited, and known defects not yet fixed, with a workaround where there is one.  Before relying on a feature, or working around a defect, compare an entry's `version` with the installed STACK's `$plugin->version` (in `version.php`): the change is present when the installed version is at least the entry's.  An entry whose version is `"master"` is on `master` but not yet released: if it changes contributed Maxima code (`stack/maxima/contrib`) or a CASText template, it is available now to questions that load the file with `stack_include_contrib` or `template://`, which fetch it from `master` on GitHub, once the question is compiled again.  Releases are made from `dev`, so read the copy on the `dev` branch, https://raw.githubusercontent.com/maths/moodle-qtype_stack/dev/agents/changelog.json, which also lists changes made since the installed release.

When you change STACK's functionality, add an entry in the same commit.  Run `php cli/changelog.php --check` to check the file.
