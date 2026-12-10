# STACK-API

This folder contains a standalone REST-API for integration of STACK into external systems.  This API was originally designed for the specific needs of the Dynexite examination system.

## Deployment

### Docker

The STACK API has been designed to be deployed using Docker. Pre-made images are publicly available via a gitlab registry under the identifier `https://hub.docker.com/u/stackmaths`. The used Dockerfile is available in the [/api/docker folder of the codebase](https://github.com/maths/moodle-qtype_stack/blob/master/api/docker/).

E.g. see `hub.docker.com/r/mathinstitut/goemaxima` for images.

> :warning: **NOTE**: The pre-built images rely on a recent version of the apache2 webserver, which requires a linux kernel version of 3.17 or newer on the Docker host.

The image requires maxima to be available via http. The URL can be configured via the environment variable `MAXIMA_URL` and defaults to `http://maxima:8080/maxima`. An example docker-compose file deploying both stack and maxima in the goemaxima variant is provided below:

```
version: "4.0"
services:
  maxima:
    image: mathinstitut/goemaxima:2024072400-latest
    tmpfs:
      - "/tmp"
    restart: unless-stopped
    cap_add:
      - SETGID
      - SETUID
    cap_drop:
      - ALL
    environment:
      GOEMAXIMA_QUEUE_LEN: 32
    read_only: true
  stack:
    image: stackmaths/stackapi:2024072400-latest
    restart: unless-stopped
    ports:
      - '3080:80'
```

### Manual

The application can also be installed manually, although this variant has only undergone limited testing. Prerequisites are a working installation of PHP 8 and [composer](https://getcomposer.org/):

- Copy the content of this repository to your target server. Only the `./api/public` directory should be publicly accessible.
- Install the required dependencies by performing `composer install` inside the `./api/` directory.
- Copy `./api/config_sample.txt_` into a file `./api/config.php` and adapt to your needs.
- Access the api via the `api/public/index.php` file.

## Usage instructions

The STACK service implemented in this repository provides a stateless REST-API with five distinct routes, which all expect and produce `application/json` requests/responses:

- POST /render: Render a STACK question
- POST /grade: Grade user input for a question
- POST /validate: Validate a user's input
- POST /download: Serves a file for questions that have download links
- POST /test: Run a questions tests against all deployed variants
- POST /diff: Return the difference between the submitted question and API defaults, together with the defaults used

### Render route

The `POST /render` route is used to render a given question. It expects a JSON document in the post body, which must contain the following fields:

- `questionDefinition`: The Moodle-XML-Export of a single STACK question. For all routes, the question does not need to be complete. The API will supply defaults
for all fields so minimum required XML is `<quiz><question type="stack"></question></quiz>`. A YAML representation of the differences between the question and the defaults
can also be used. (See [Diff Route](#diff-route).) Any non-empty YAML will do e.g. `name: YAML Question`.
- `seed`: Seed to choose a question variant. Must be contained in the list of deployed variants. If
  no seed is provided, the first deployed variant is used.
- `lang`: Optional language code used for STACK `[[lang]]` blocks and translated strings. If omitted, the `Accept-Language` HTTP header is used as before.
- `renderInputs`: String. Response will include HTML renders of the inputs if value other than ''. The input divs will have the value added as a prefix to their name attribute.
- `fullRender`: Array consisting of a string prefix for validation divs and a string prefix for feedback divs e.g. `['validationprefix','feedbackprefix']` (`renderInputs` must also be set.) Response `questionrender` and `questionsamplesolutiontext` will be the full HTML render of the question with the inputs inserted in the correct place, full plot URLs, placeholders replaced with HTML and iframes included. Iframes will still need to be registered on the front
end to be displayed properly. (`stackjsvle.js->register_iframe()` using the first array entry for each iframe in the response as the iframeid.)
- `readOnly`: boolean. Determines whether rendered inputs are read only.

The response is again a JSON document, with the following fields:

- a string field `questionrender`, containing the rendered question text
- a string field `questionsamplesolutiontext`, containing the rendered general feedback of the question
- a string map `questionassets`, containing the assets used in the question, see [Plots/Assets](#plotsassets)
- a map field `questioninputs` mapping an input name to its configuration
- an int field `questionseed` indicating the seed used for this response
- an int array `questionvariants` containing all variant seeds of the question
- an array of arrays `iframes` of arguments to create iframes to hold JS panels e.g. JSXGraph, GeoGebra
- a boolean field `isinteractive`, indicating if the question contains elements preventing a static representation. If true, a printed version of the question would make no sense
- a string field `questionnote`, containing the rendered questionnote of the question
- an object field `aboutapi`, containing version metadata for the API and bundled Maxima instance

The `aboutapi` object contains:

- `stackmaxima`: The configured STACK Maxima version.
- `stackapi`: The configured API version identifier.

The input configuration consists of the following fields:

- `validationtype`: A number indicating the configured validation type of the input. Possible values are 0 (hidden), 1 (with variable list), 2 (without variable list) and 3 (compact)
- `samplesolution`: A map from strings to strings, containing the model answer of the input, in its input form. Input types which are rendered as only one input field, contain only an empty string as key, which is mapped to the model answer. More complex input types contain multiple entries, corresponding to different sub inputs, e.g. for matrix entries, or checkboxes.
- `samplesolutionrender`: The rendered model answer, as latex code.
- `configuration`: A map of configuration options. See below.

#### Input Configuration Keys

The following keys can be contained inside the input configuration options. The availability depends on the type of the input. Please consult the STACK documentation to check which options are supported by which types, if availability is not explicitly specified below:

- `type`: Indicates the type of the input, e.g. `algebraic`. Present for all inputs. Possible values are: `algebraic`, `boolean`, `checkbox`, `dropdown`, `equiv`, `matrix`, `notes`, `numerical`, `radio`, `singlechar`, `string`, `textarea`, `units` and `varmatrix`.
- `boxWidth`: Specifies the desired box size of the input.
- `align` If the input is supposed to be `left` or `right` aligned.
- `syntaxHint`: The configured Syntax hint of the input.
- `syntaxHintType`: If the Syntax hint should be displayed as a placeholder, or as initial value. Supported for the types `algebraic, numerical, string, units`
- `options`: Key-Value Object containing the options for choice like input types. Supportet for the types `checkbox, dropdown, radio`
- `matrixbrackets`: The desired matrix bracket style. One of `matrixroundbrackets`, `matrixsquarebrackets`, `matrixcurlybrackets`, `matrixbarbrackets`, `matrixnobrackets`. Supported for the types `matrix` and  `varmatrix`
- `casValueType`: The Maxima constructor returned by a matrix input: `matrix`, `column_vector`, `row_vector`, or `aug_matrix`. Supported for the types `matrix` and `varmatrix`.
- `blocks`: For a fixed `matrix` input with `casValueType: "aug_matrix"`, an ordered array of blocks, each with `type` (`matrix`, `column_vector`, or `row_vector`) and `columns` (its width). Use the widths to place separators between blocks; `width` and `height` describe the complete grid.
- `blockTypes`: For a `varmatrix` input with `casValueType: "aug_matrix"`, the ordered block constructors (`matrix`, `column_vector`, or `row_vector`). Block widths are supplied by the student's response; column-vector blocks must have one column and row-vector blocks require one row.
- `blockSeparator`: For an augmented `varmatrix` input, the separator between blocks in each row: `|`.
- `width`: Width of the input matrix. Supported for the `matrix` type.
- `height` Height of the input matrix. Supported for the `matrix` type.


### Grade route

The `POST /grade` route is used to score a given input for a question. The route expects a JSON document in the post body, which must contain the following fields:

- `questionDefinition`: The Moodle-XML-Export of a single STACK question.
- `seed`: Seed to choose a question variant. Must be contained in the list of deployed variants. If
  no seed is provided, the first deployed variant is used.
- `lang`: Optional language code used for STACK `[[lang]]` blocks and translated strings. If omitted, the `Accept-Language` HTTP header is used.
- `answers`: A map from string to string, containing the answers.

For input rendered as single fields, one entry inside the `answers` map, with the input name as key is expected. More complex input types use multiple entries, with the input name as a prefix, e.g. matrix inputs.

The grading route returns the following fields:

- a boolean field `isgradable`, indicating if the question could be graded. Possibly false e.g. because of missing inputs
- a float field `score` containing the obtained score. (Also contained in scores but kept here for backward compatibility.)
- a map from the PRT names to floats `scores`, containing the marks for each part. `score['total']` contains the total score for the question.
- a map from the PRT names to floats `scoreweights`, containing the weighting for each part. `scoreweights['total']` contains the default total mark for the question. The mark for a question part is its `score[prt] * scoreweights[prt] * scoreweights['total']`.
- a string field `specificfeedback` containing the rendered specific feedback text
- a map from the PRT names to strings `prts`, containing the rendered PRT feedback
- a map from the PRT names to objects `prtresults`, containing structured PRT grading data. Each entry includes `score`, `penalty`, `answernotes` (the full answer-note path as an array), `prtanswernotes` (the PRT-node answer notes only), `errors`, and `fverrors`.
- a string map `gradingassets`, containing a list of assets used in the grading response, see [Plots/Assets](#plotsassets)
- a string field `responsesummary` containing a summary of response. (See [Reporting](../doc/en/Authoring/../STACK_question_admin/Reporting.md).)
- an array of arrays `iframes` of arguments to create iframes to hold JS panels e.g. JSXGraph, GeoGebra

### Validate route

The `POST /validate` route is used to get validation feedback for a single input of a question. The route expects a JSON document in the post body containing the following fields:

- `questionDefinition`: The Moodle-XML-Export of a single STACK question.
- `inputName`: The name of the input to be validated.
- `lang`: Optional language code used for STACK `[[lang]]` blocks and translated strings. If omitted, the `Accept-Language` HTTP header is used.
- `answers`. A map from string to string, containing the answers.

The validation route returns a string field `Validation` with the corresponding rendered output and an array of arrays `iframes` of arguments to create iframes to hold JS panels e.g. JSXGraph, GeoGebra.

### Download route

The `POST /download` route is used to download files created by questions.

- `questionDefinition`: The Moodle-XML-Export of a single STACK question.
- `seed`: Seed to choose a question variant. Must be contained in the list of deployed variants. If
  no seed is provided, the first deployed variant is used.
- `filename` - as specified in the question definition and included in the question render.
- `fileid` - as specified by the question render.

The requested file is returned.

### Test route

The `POST /test` route is used to run a question's test cases.

- `questionDefinition`: The Moodle-XML-Export of a single STACK question.
- `lang`: Optional language code used for STACK `[[lang]]` blocks and translated strings. If omitted, the `Accept-Language` HTTP header is used.
- `strictMoodleCompatibility`: Optional boolean, default `false`. Set this to `true` to validate definitions against Moodle XML-import behaviour and apply Moodle's import normalisations where they affect testing (for example, legacy one-third penalty rounding and question-name cleaning). Without it, `/test` uses API defaults for omitted fields and reports only problems that prevent the API question from being tested reliably. Moodle also defaults many omitted fields; strict mode concerns omissions where Moodle requires a value or would use a materially different result.

The test route returns the following fields:

- string: `name`: The name of the question.
- string: `messages`: Question level error messages.
- boolean: `isupgradeerror`: Are there any issues related to questions being non-compliant with a STACK upgrade?
- string: `warnings`: Question level warnings which did not stop the tests, for example a question last edited with a newer version of STACK than the API's.
- boolean: `isgeneralfeedback`: Does the question have general feedback?
- boolean: `isdeployedseeds`: Does the question have deployed seeds?
- boolean: `israndomvariants`: Does the question use random variants?
- boolean: `istests`: Does the question have tests?
- object: `results`: The test results for each each seed, keyed by seed. If the question does not have random variants, there will be a single entry keyed `noseed`.

In the `results` object, each seed will key an object:
- int|null: `passes`: Number of tests passed.
- int|null: `fails`: Number of tests failed.
- string: `messages`: Seed level error message. Includes summaries from the test, runtime errors and general feedback errors.
- object: `outcomes`: Gives detailed breakdown of test result. Entries keyed by `<testcase>`.

In the outcomes object, each test will key an object:
- boolean: `passed`: Did the test pass?
- string: `reason`: Reason for failure. A test empty message or the part of the output (e.g. score) which doesn't match the expected result.
- object: `inputs`: Keyed by input name. Details of the inputs and their values.
- object: `outcomes`: Keyed by PRT name. Details of the outcomes and expected outcomes for each PRT. Each PRT outcome includes the legacy delimiter-separated `answernote` string, plus structured `answernotes` and `prtanswernotes` arrays.

Example result object:
```
"563119235": {
    "passes": 1,
    "fails": 0,
    "messages": "",
    "outcomes": {
        "1": {
            "passed": true,
            "reason": "",
            "inputs": {
                "ans1": {
                    "inputexpression": "ans1",
                    "inputentered": "1.6486",
                    "inputmodified": "1.6486",
                    "inputdisplayed": "\\[ 1.6486 \\]",
                    "inputstatus": "Score",
                    "errors": ""
                }
            },
            "outcomes": {
                "prt1": {
                    "outcome": true,
                    "score": 1,
                    "penalty": 0,
                    "answernote": "prt1-1-T",
                    "answernotes": ["prt1-1-T"],
                    "prtanswernotes": ["prt1-1-T"],
                    "expectedscore": 1,
                    "expectedpenalty": 0,
                    "expectedanswernote": "prt1-1-T",
                    "feedback": "",
                    "reason": ""
                }
            }
        }
    }
}
  ```

If a question has no tests but has inputs, a default test will be run to check the model answers. Where the question has PRTs, the test expects every PRT to return a score of 1.

#### Interpreting `/test` results in automated question authoring

An HTTP success or positive `passes` count does **not** establish that author-supplied question tests ran. The `istests` field indicates whether explicit test cases were loaded. If no test cases are supplied and the question has inputs, the API runs an unsaved fallback check using the teacher's answers. Where the question has PRTs, it expects full marks from every PRT. This does not check how other answers are graded. With neither test cases nor inputs, nothing runs, and `passes` and `fails` are both 0.

The following **suggested client-side reporting labels are not fields returned by the API**. The first four examples correspond to cases in the existing [API controller tests](../tests/api_controller_test.php); they are not results of a new API run. The fifth is the early return in `api/controller/TestController.php` for a random question without deployed seeds.

| Observed response (selected fields) | Suggested report | Scope |
| --- | --- | --- |
| `istests: false`, `results.noseed.passes: 1`, `fails: 0` | **DEFAULT_CHECK_ONLY** | Teacher-answer fallback passed; no explicit tests were run. |
| `istests: true`, `results.noseed.fails: 2` | **EXPLICIT_TESTS_FAILED** | At least one supplied test failed. |
| `isupgradeerror: true`, `results: []` | **NOT_VERIFIED** | Validation stopped testing; no successful run can be inferred. |
| `istests: true`, a returned seed has `passes: 4`, `fails: 0`, and empty `messages` | **CHECK_THIS_SEED** | Check the case-level `outcomes` and the other expected seeds before claiming coverage. |
| `israndomvariants: true`, `isdeployedseeds: false`, `results: []` | **NOT_VERIFIED** | The question is random but has no deployed variants, so no test ran. No error is reported: `isupgradeerror` is `false` and `messages` is empty. |

A client may report **explicit question tests passed for the evaluated seeds** only if `istests` is `true`, `isupgradeerror` is `false`, top-level `messages` is empty, and `results` contains a non-empty set of seed results. For **every** reported seed, require non-null `passes > 0`, `fails: 0`, empty seed-level `messages`, non-empty `outcomes`, and `passed: true` on every reported test case. Require `passes + fails` to equal the number of reported test-case outcomes. Missing, inconsistent, or empty results are **inconclusive**, not passes. Explicit failed cases or non-empty error messages must be reported rather than hidden by other passing cases. The top-level `warnings` field, for example for a question stamped with a newer STACK version than the API's, does not stop the tests and is not an error, but should be reported.

For a claim covering **all deployed variants**, additionally check that `israndomvariants` / `isdeployedseeds` and the returned seed keys are consistent with the deployed seeds in the submitted question. On STACK 4.14.0 and earlier, `/test` builds the variant of the first deployed seed only and runs every seed's tests against it, so on those versions send one request per deployed seed, each with a copy of the question holding that single `<deployedseed>`. A successful test result certifies only the evaluated test cases; it does not establish mathematical correctness for all possible answers. See [testing and quality control](../doc/en/STACK_question_admin/Testing.md) for guidance on including both correct-answer and incorrect-answer test cases.

### Diff route

The `POST /diff` route is used to compare a question with defaults.

- `questionDefinition`: The Moodle-XML-Export of a single STACK question or a YAML diff output.

The return object:

- `diff`: A YAML representation of the differences between the sent question and the API defaults.
- `useddefaults`: A JSON object containing the default fields used by the API. Non-empty
  `question`, `input`, `prt`, and `qtest` objects are returned. `input` and `prt` are keyed by
  name, PRT `node` objects are keyed by name, and `qtest` objects are keyed by testcase;
  their `testinput` and `expected` objects are keyed by name. If an identifier itself was
  defaulted, that default is included in the corresponding object.

As the API fills in defaults, the diff output is all that is needed to re-send the question to the API via any route. There is a minimum definition returned by the diff route even if fields match the default. The example below is for a default question with a single input, PRT and node but fields will be shown for every input, prt and node in a more complex question.

```
name: Default
questionsimplify: '1'
input:
  - name: ans1
    type: algebraic
    tans: ta1
    forbidfloat: '1'
    requirelowestterms: '0'
    checkanswertype: '0'
    mustverify: '1'
    showvalidation: '1'
prt:
  - name: prt1
    autosimplify: '1'
    feedbackstyle: '1'
    node:
      - name: '0'
        answertest: AlgEquiv
        sans: ans1
        tans: ta1
        quiet: '0'
```

#### STACK fragments and YAML representation

**Under development** - Defaults, how they're handled and YAML layout may change.

The API accepts questions is a Moodle XML format i.e. `<quiz><question type="stack"></question></quiz>`. Missing fields will be filled
in from the `questiondefaults.yml` file. If there are no inputs or PRTs, a single one of each will be created. There will be no tests by default.
- Input: `name: ans1, type: algebraic,
  tans: ta1`
- PRT: `name: prt1`
- node: `name: 0, answertest: AlgEquiv, sans: ans1, tans: ta1`

If the API does not find XML in the required format it will attempt to interpret the file as YAML, again filling in blanks from the default
file as with the XML. Fields are slightly different than from XML - rather than some fields having `text` and `format` children, there are
`field` and `fieldformat` fields e.g.
```
<specificfeedback>
  <text><p>[[feedback:prt1]]</p></text>
  <format>html</format>
</specificfeedback>`
```
becomes
```
specificfeedback: <p>[[feedback:prt1]]</p>
specificfeedbackformat: html
```

NB Things get tricky with quotes around YAML fields. In the above example, the API YAML parser can handle `<p>[[feedback:prt1]]</p>`
and `'[[feedback:prt1]]'` but `[[feedback:prt1]]` throws an error. Using the diff route on `<p>[[feedback:prt1]]</p>` returns `'<p>[[feedback:prt1]]</p>'`. Meanwhile:
```
specificfeedback: |-
  [[feedback:prt2]]
    Lorem ipsum
```
is returned without quotes and
```
specificfeedback: |-
  [[feedback:prt2]]
```
is returned as
```
specificfeedback: '[[feedback:prt2]]'
```
This will undoubtedly cause confusion at some point but may be unavoidable.

See [test question](../tests/fixtures/questionyml.yml) for sample YAML layout.

#### Answer test summary

Additionally you can supply answer tests for your questions in a summary format when using YAML:
```
ATanswertest(sans,tans,testoptions)
```
The diff route will return the answer tests in the same format as supplied. If none are supplied it will
use the format of the default file.

If using summary format in the default file, do so like this:
```
  answertest: ATAlgEquiv(ans1,ta1)
  # sans, tans, testoptions will not be used but need to be here for diff compatibility
  # with questions which have them rather than the summary answertest.
  sans:
  tans:
  testoptions:
```

### Rendered CASText format

The API returns rendered CASText as parts of its responses in multiple places. The CASText is output as a single string in an intermediate format, which cannot be directly fed to browsers for display, and requires further processing. Applications using the API have to handle the following cases:

- **Latex**: The rendered CASText can contain Latex code, which must be rendered before being displayed to the user, e.g. by MathJax. Latex blocks are always enclosed by either `\[ <latex> \]` for display mode latex, or `\( <latex> \)` for inline mode.
- **Substitution Tokens**: The rendered CASText can contain substitution tokens, indicating where inputs, input validations or PRT feedback should be inserted. These tokens have the format `[[type:name]]`, where type can be either `feedback`, `input` or `validation`, and name corresponds to the input or PRT name. It is up to the embedding application to replace these tokens with the appropriate content, depending on the context.
- **Images**: The rendered CASText can contain image tags, which have to be processed as described below: [Plots/Assets](#plotsassets)


### Plots/Assets

Any plots generated by stack during rendering or grading, as well as static images embedded inside the question are output as image tags inside the rendered CASText, with a generated filename specified as the src attribute. This ensures that the outputs of the render and grading routes are completely deterministic, which is a desirable property, e.g. to detect duplicate question variants. The API response furthermore includes a mapping from the generated name to a randomized filename, which can be used to retrieve the image, inside the `questionassets` or `gradingassets` respectively. The images can be downloaded under the url `/plots/<filename>.<type>`. It is up to the embedding application to download these images, and replace the generated names with a usable url for viewing the question.

### Multi language content

The API currently supports outputting German and English localization, both for internal messages and as part of multi-language questions. To control which language is selected for render, grade, validate, and test requests, include the `lang` property in the JSON request body. If not present, the `Accept-Language` HTTP header is parsed as before. If neither is present, the default language is English. Note, in order to add additional languages, you will need to
set `$CFG->supportedlanguages`. For development you will need to include the Moodle language pack directly inside the appropriate `/lang/??`. These will be downloaded
automatically on production build.

### Errors

If an error occurs during processing of a request, a response with a single JSON field `message` and an appropriate http response code is returned. The provided message is intended for user display.

### Limitations

- If a question uses randomization, it has to contain deployed variants.
- Grading is only done if all inputs are present and valid (which implies non-empty in most cases).

## Implementation Details

The implementation of the STACK-Service is based on the source code of the STACK-Moodle-Plugin. One of the design goals is to minimize the required maintenance effort for upgrading to new STACK releases in the future. To reach this goal, all new code resides in the [/api]() folder, and modifications to already existing files have been kept to a minimum as far as possible.

The implementation of the API is based on the [Slim](https://www.slimframework.com/) micro framework, which is used for routing, error handling and similar boilerplate tasks. The framework is initialized inside the `./api/public/index.php` file, where middlewares and route controllers are registered. All added classes reside under the `api` namespace and can be autoloaded.

Inside the api directory the code is further split in multiple directories:

- `controller`: Contains the controllers classes for the different routes.
- `docker`: Contains files related to the containerization of the service.
- `dtos`: Contains DTO classes defining the response formats of the routes.
- `emulation`: Contains files related to the emulation of moodle functionality.
- `public`: Contains directly web accessible files.
- `util`: Contains different utility classes.
- `vendor`: Contains composer dependencies.

### Dependencies

Code dependencies of the api implementation are managed using composer. At runtime the service itself is stateless and only depends on an instance of the maxima CAS, which is expected to be reachable via http, under an url provided via the `MAXIMA_URL` environment variable, or `http://maxima:8080/maxima` by default.

### Docker based development setup

To ease the development process, the Dockerfile contained in the repository contains multiple stages for development, profiling and production deployment. To start developing using a docker container, start the docker-compose stack defined in the file [docker-compose.dev.yml](/api/docker/docker-compose.dev.yml). E.g.

    docker compose -f docker-compose.dev.yml build
    docker compose -f docker-compose.dev.yml up

The required development image will automatically be built. After the stack started, you will be able to access the service via http://localhost:3080. Any performed changes in the PHP code will be visible live. Note, that Maxima is provided by a geomaxima docker image, and this image will _not_ reflect local changes.  The development build also contains the xdebug extension, which is configured to connect to `host.docker.internal` as a debugger, which will resolve to the locale machines ip address when using docker desktop. Please note that the performance of the development setup will be significantly worse than in production.

### Docker production setup

A production image of the API can be built using `docker-compose.stack.prod.yml`. This then needs renamed, tagged and pushed to a suitable repository on Docker hub.

    docker compose -f docker-compose.stack.prod.yml build
    docker tag docker-stack your-repo/imagename:tag
    docker push your-repo/imagename:tag

At this point a user should just need a working Docker setup and an up-to-date `docker-compose.yml` file that points to the goemaxima and stack-api images:

    docker compose -f docker-compose.yml up

This will download the goemaxima and stack-api images and run the containers in an enclosing container. Obviously, config will be the same as for whoever built the stack-api Docker image.

The goemaxima image in `docker-compose.dev.yml` and `docker-compose.yml` must have the same version number as the STACK code, `$plugin->version` in `version.php`. The API reads its own version numbers from the code (`version.php` and `stack/maxima/stackmaxima.mac`), so `config.php` only needs them to override that. The build needs an `api/config.php`: copy `config_sample.txt` if you have none.

A GitHub workflow, `.github/workflows/publish_api_image.yml`, builds and publishes `stackmaths/stackapi:<version>-latest` when a release tag is pushed.

Pre-built API images are available on Docker Hub at `stackmaths/stackapi`.

### High level overview

When a function of the API is invoked, the contained question definition in the moodle xml format is first converted to an instance of `qtype_stack_question`, by the `StackQuestionLoader` class. After the question has been parsed, it is initialized with the provided seed via a call to `initialise_question_from_seed`. If any runtime errors occur an exception is thrown and will be returned to the user.

After that, for the render route, all desired outputs are extracted from the questions via their access functions, and undergo a post-processing process, in which any contained multi-language tags are substituted, and urls to images are replaced according to the desired output format. Any statically included assets (pluginfiles) are extracted and are treated equally to generated plots.

For the validation route, the `get_input_state` function is called for the requested input, and its output is passed to the `render_validation` function of the input.

For the grading route, the controller iterates over the PRTs of the questions, and calls the `get_prt_result` method for each of them, with the answers provided in the request as parameter. If the evaluation returned an error, or not all necessary inputs are contained in the request, according to the `has_necessary_prt_inputs` function, a response with `isgradable` set to false is returned. Otherwise, the scores of the PRTs are aggregated, and the generated feedback undergoes the same post-processing process as described for the render route.

### Moodle Emulation

To allow the stack-moodle-plugin to work standalone, some classes and functions which are normally part of moodle itself have been emulated. All source-code written for this purpose is contained in the `emulation` directory. The central entry point to load the emulation layer is the file `MoodleEmulation.php`, which is loaded via `require_once` on the index page. The following individual pieces have been emulated:

- The files questionlib.php and weblib.php have been created as stubs.
- Some constants defined inside of moodle have been copied.
- The `html_writer` class, and some other outputting functions.
- Some functions related to localization.
- The plugin settings
- The moodle_exception class

### Basic frontend

A basic frontend is provided at `http://localhost:3080/stack.php`. This should allow you to load the STACK sample questions and try them out. This requires API specific versions of `cors.php` and `stackjsvle.js` (to access files and create iframes) which are in the public folder.

`http://localhost:3080/bulktest.php` provides a front end for selecting a folder of STACK question files and running their included tests, similar to the STACK bulk test functionality in Moodle. Select **Strict Moodle compatibility** to send `strictMoodleCompatibility: true` with every test request in that run.

### Private API demo

The private API demo in `api/private-demo` is a demonstration of serving questions without exposing their Moodle XML to the browser. The browser sends either a `questionId` from a generated manifest, or a `questionPath` relative to the configured question library. These values are resolved to the local XML on the server side and then forwarded as STACK API requests to a private API container. The intermediate server also proxies generated plot/static assets back to the browser.

The production-style compose file exposes only the frontend container on port 80:

    cd api/docker
    docker compose -f docker-compose.demo-private.yml build
    docker compose -f docker-compose.demo-private.yml up

After startup the demo is available at `http://localhost/`. The API container is reachable only inside the Docker network; the frontend container calls it using `STACK_PRIVATE_DEMO_API_URL`, which defaults to `http://api`.

The question library location is configured with the `STACK_PRIVATE_DEMO_LIBRARY` environment variable. It defaults to `stacklibrary`, meaning `samplequestions/stacklibrary`. Set it to another directory name under `samplequestions` in the compose file, for example `stackdemo`, to serve `samplequestions/stackdemo` instead. After changing this value, rebuild `question-manifest.json` so the public catalogue and opaque question ids match the selected library.

Pages:

`notes.php` - An example of a course notes web page with embedded STACK questions.

`index.php` - Allows a search of the library and display of any question.

For local development, use the development compose file:

    cd api/docker
    docker compose -f docker-compose.demo-private.dev.yml build
    docker compose -f docker-compose.demo-private.dev.yml up

The development stack exposes the frontend at `http://localhost:3081/`, bind-mounts the relevant source folders, and rebuilds `api/private-demo/public/assets/question-manifest.json` on startup if it is missing. To rebuild the manifest manually after changing the configured STACK question library, run:

    php api/private-demo/build_manifest.php

The demo exposes these frontend routes:

- `GET /demo/questions`: returns the public question catalogue. Each entry includes `questionId`, `name`, `filename`, and `category`; the XML path is not included.
- `GET /embed?questionId=<id>`: renders a single embeddable question frame using a manifest id.
- `GET /embed?questionPath=<path>`: renders a single embeddable question frame using a question-library-relative XML path.
- `POST /demo/render`, `POST /demo/validate`, `POST /demo/grade`, `POST /demo/download`, and `POST /demo/diff`: proxy the corresponding STACK API route. Requests must include exactly one of `questionId` or `questionPath`; `questionDefinition` is rejected by the demo frontend.
- `GET /demo/plot.php/<filename>`: proxies generated plots and static question assets from the private API container.
- `GET /cors.php?name=<asset>` and `GET /demo/cors.php?name=<asset>`: serve CORS helper assets needed by iframe content.

To set up your own notes site, things you need to do include:

- Add questions in a folder in `samplequestions`.
- Set `STACK_PRIVATE_DEMO_LIBRARY` in Docker compose file.
- Build the manifest by running Docker compose. That will create question ids.
- Create pages similar to notes.php in the public folder.
- Update home.php page to link to your notes.
- If you don't want your questions searchable or the question manifest publicly available, comment out the `/demo/questions` route in `index.php`.

### Modifications of existing STACK code

The implementation of the standalone api required some modifications to existing STACK code, which could cause issues with future upstream patches. All performed modifications are documented in this section.

#### Input types

To allow the API to return appropriate data describing input configuration, the abstract `stack_input` class has been extended with the following methods:

- `get_api_solution($tavalue)`: Returns the model answer of the input in the same format in which it would be input by the user
- `get_api_solution_render($tadisplay, $ta)`: Returns a rendered version of the model answer of this input.
- `render_api_data($tavalue)`: Returns an array of configuration options which should be exposed via the API.

The `get_api_solution` and `get_api_solution_render` functions have sensible default implementations, which are only overwritten for more complex input types. The `render_api_data` function on the other hand is abstract, and needs to be implemented by each concrete input type individually.

#### Escalated visibility

To be accessible directly, the following property/method visibility have been promoted to public:

- The `search` property inside the `stack_multilang` class.
- The `has_necessary_prt_inputs` function of the `qtype_stack_question` class.

#### Minor changes in STACK 4.6.0

- Some new language keys have been added.
- Some imports inside the `question.php` and `mathsoutputfilterbase.class.php` files have been wrapped inside an if statement, to only be performed in non-API contexts.
- A new `get_ta_render_for_input` function has been added to the `qtype_stack_question` class.
- A new `pluginfiles` property has been added to the `qtype_stack_question` class.
- `iframe.block.php` handles plot URLs and iframe creation conditional on context (i.e API vs not API).
- `textdownload.block.php` sets the document link href conditionally on context.
- A new `mathsoutputapi.class.php` file has been added.
