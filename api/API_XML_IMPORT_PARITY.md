# API XML import parity audit

This records the audit of `api/util/StackQuestionLoader.php` against Moodle's
STACK XML importer (`questiontype.php::import_from_xml`) and Moodle's common
XML importer. It is deliberately a record of decisions as well as code
changes. The API is not a Moodle XML importer: an API definition may omit
values which the API supplies from `api/questiondefaults.yml`.

`POST /test` therefore has two validation levels. Its normal mode validates
problems that prevent the API from constructing or reliably testing a question.
Set `"strictMoodleCompatibility": true` to also validate Moodle XML-import
portability and apply Moodle import normalisations which affect test results.
This reports fields Moodle would reject, discard, or interpret differently,
including fields for which only the API supplies a default. The flag defaults
to `false`.

The loader's third argument mirrors this distinction where needed:
`StackQuestionLoader::loadxml($definition, true, true)`. It defaults to
`false` and is ignored unless the second argument is `true`.

Question-level authoring checks are deliberately centralised in
`assert_valid_question_text_fields()`. It validates the question variables and
the non-question-text CASText fields, applying each field's placeholder
restrictions in one place. Input, PRT and node checks remain next to the data
they validate, so that defaults can be applied before the checks run.

## Implemented

### All API routes

- Trim scalar XML `<text>` values in the same way as Moodle's XML importer.
- Default a missing input `<tans>` from `questiondefaults.yml`.
- Construct inputs with `runtime = false`, so choice-input teacher answers that
  are question variables are resolved when the question initialises, not while
  the XML definition is loaded.
- Cast both explicit and default input `<boxsize>` values to integers, matching
  Moodle's `(int)` cast during XML import.
- Collect embedded files from all text fields Moodle imports: question text,
  general/specific feedback, question note/description, standard PRT feedback,
  PRT-node feedback, and direct and legacy hints.

The other API routes load a definition only far enough to render, validate,
grade, download, or compare it. They deliberately retain their permissive
behaviour for authoring problems: clients should use `/test` when they need a
definition check. This avoids performing a complete static authoring audit on
every interactive API request.

### `/test` in both modes

These identify an unusable STACK question, not just an XML-import difference.
They deliberately do not make `/render`, `/validate`, `/download`, or grading
reject existing permissive input.

- Validate input parameters and input-specific options.
- Require each question-text input placeholder to have exactly one matching
  validation placeholder per language, and reject duplicate or orphaned
  input/validation placeholders within a language.
- Reject the invalid `mustverify=1` / `showvalidation=0` input combination.
- Reject duplicate input, PRT and PRT-node definitions.
- Validate question penalties, PRT values, node scores and node penalties to
  the same numeric bounds Moodle applies.
- Require answer notes; reject duplicate notes and notes containing Moodle's
  prohibited separator characters.
- Reject missing required answer-test options and options longer than 255
  characters.
- Enforce the 255-character limits for syntax hints and PRT-node descriptions.
- Validate answer-test option syntax when options are required or supplied.
- Validate question variables and PRT feedback variables as static keyvals.
- Validate CASText in question text, feedback, notes, descriptions, hints,
  syntax hints, and PRT-node feedback; also check placeholders which cannot
  work in their field.
- Check PRT graph links, roots, cycles and disconnected nodes. A link to an
  absent node is reported as a warning and changed to `-1` (stop), as Moodle's
  XML importer does, so tests run against the repaired graph. The route also
  warns when the graph root is not the first `<node>` in XML order, and tests
  from the computed root. Moodle does the same, but other API routes retain
  their existing first-XML-node behaviour, so they may produce a different
  result for such a definition.
- Check duplicate test-case numbers.

### Strict Moodle compatibility mode

These checks and normalisations run only when `/test` receives
`strictMoodleCompatibility: true`. They are portability diagnostics, not
errors in an API-only definition.

- Reject nested raw HTML/XML in recognised `<text>` fields. Escaped text and
  CDATA remain valid. This includes direct and legacy hint content.
- Reject unknown explicit XML text formats.
- Check input and PRT placeholder correspondence, including unreferenced
  definitions, missing configurations, duplicates, whitespace, and
  multilingual inconsistencies.
- Require `<name>` for every explicitly supplied input, PRT and PRT node, and
  check input and PRT naming rules plus numeric PRT-node names. When the whole
  input or PRT section is absent, Moodle synthesises its placeholder-driven
  default and strict mode does the same.
- Check metadata JSON and its length.
- Check the single PRT-node true-feedback format constraint.
- Require a question note when random question variables are used.
- Require test-case numbers to be present.
- Require input teacher answers, PRT-node student/teacher answers, and answer
  notes when they are absent from XML. Normal API mode uses its configured
  defaults for these fields.
- Clean question names with an API-local plain-text fallback and default an
  empty cleaned name through the API's configured question-name default. This
  avoids a standalone API dependency on Moodle's `PARAM_TEXT`, `core_text`,
  and `shorten_text` utilities.
- Normalise question, PRT-node, and test expected penalties near one third or
  two thirds to Moodle's canonical seven-decimal values.

## Deliberately not implemented

The following Moodle behaviours were reviewed and intentionally left out.

- **Raw HTML outside strict compatibility mode:** normal API routes and
  ordinary `/test` continue to accept it; strict mode reports that Moodle
  requires escaping or CDATA.
- **Missing score modes:** no change was made to score-mode defaults.
- **Site-dependent defaults:** the API continues to use the fixed values in
  `api/questiondefaults.yml`, rather than a Moodle site's STACK settings.
- **Question visibility (`<hidden>`):** ignored by the API.
- **Question id number and question-bank tags:** ignored by the API.
- **Hint records:** hints are not added to the API question object. Their files
  are nevertheless collected as listed above.
- **Legacy `<image>` / `<image_base64>`:** unsupported.
- **XML text-format normalisation:** recognised XML format names are retained;
  the API does not map them to Moodle format constants.
- **Embedded-file paths:** the API keeps its existing flat, sanitised filename
  model; it does not preserve Moodle XML file paths.
- **Missing input, PRT or PRT-node names:** normal API routes and ordinary
  `/test` remain permissive and use the configured identifier defaults. Strict
  mode rejects a missing name on an explicitly supplied element, as Moodle's
  importer does. This does not apply when the entire input or PRT section is
  absent: Moodle and strict mode can then create the placeholder-driven
  default.
- **Full Moodle `PARAM_TEXT` handling for question names:** the strict-mode
  fallback strips markup before truncating the name. It does not retain
  Moodle's valid multilingual markup in a question name.

## Scope and verification

- No compiled assets or bundles were changed.
- Regression coverage in `tests/api_stackquestionloader_test.php` and
  `tests/api_controller_test.php` covers normal and strict modes. Repeated
  question-level text-field failures are data-driven, rather than duplicating
  one test method per field and placeholder type.
- PHP syntax, whitespace, change-log checks, and the focused PHPUnit coverage
  pass for the edited files.
