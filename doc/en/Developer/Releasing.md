# Releasing new STACK versions

!!! note
    These notes are designed for developers releasing a new version through the Moodle plugin database.  They are probably not useful for anyone else.

Release needs to be done for the whole "set".  Do we increment the numbers of all components, e.g. behaviours, or just the qtype_stack?

* for key releases, we do them all.
* for bug fixes just the question type.

## 0. Code on GitHub

The STACK code is stored on GitHub, e.g. in [https://github.com/maths/moodle-qtype_stack](https://github.com/maths/moodle-qtype_stack). In general the code branches are arranged as follows.

* The `master` branch should always be either (i) an official release, (ii) contain minor but critical bug fixes, or (iii) contain updates to the docs.  The STACK documentation on [https://docs.stack-assessment.org/](https://docs.stack-assessment.org/) auto-builds from the master branch, and so it is normal to update the docs between official releases.
* The `dev` branch normally contains features which will be in the next release.  The `dev` branch should normally work out of the box, but expect unfinished features and bugs!  
* Development of new features often takes place in a specific branch named to correspond to an issue in the [GitHub issue tracker](https://github.com/maths/moodle-qtype_stack/issues), normally forked from `dev`.  E.g. if you raise [issue 802](https://github.com/maths/moodle-qtype_stack/issues/802) then code related to this can start life in a branch `iss802`.  If you put `#802` in the commit message then GitHub will pick this up in the issue discussion.  New features can be merged back into `dev` before they are completely finished, but please do add documentation, unit tests etc. first and make sure we at least have consensus on the design!

Unless you want to discuss something confidential with the developers, please do raise issues on GitHub!

## 1. Pre-release checks

### Check

* Readme.md
* Check docs 
  - [development history](Development_history.md) and [development track](Development_track.md) `history/track`.
  - Write the release notes from the change log: see [the change log](#the-change-log) below.
  - Execute `php cli/answertests_docs.php` to update the static docs about answertests.
  - Execute `doc/maintenance.php` to search for broken links etc.
* Run `php cli/stacklibrarycheck.php` to check filenames in the stacklibrary do not have special characters, particularly `'` (which breaks the .zip download in the plugin directory!)
* Bulk test the question library: see "Bulk test the question library" below.
* Run `php cli/unicode_data_process.php` to update unicode mappings.
* Run `php cli/ast_test_generator.php` to confirm if auto-generated tests have not changed.
* Run `php cli/stack_maxima_compiler.php` to process `stack/maximasrc` and generate `stack/maxima/maximasrccompiled.mac`, the test version, and the documentation.
* Run Maxima unit tests for the `stack/maximasrc` content with `load("maximasrccompiled_tests.mac");`, it should say `"All tests successfully executed."`
* Run Maxima unit tests of contributed packages by re-defining `stacklocation` and running `s_test_case.mac` in the sandbox.  E.g.

````
    stacklocation:"/var/www/m501/public/question/type/stack"$
    load("s_test_case.mac");
````

* Run tests of JavaScript in `tests/jest`.  See `tests/jest/Readme.md`.
* Remove `QTYPE_STACK_TEST_CONFIG_CI_LIGHT` from CI config to run all unit tests.  (If this constant is defined, the tests are skipped).
* Run PHP [unit tests](Unit_tests.md).
* Run code checker.
* Is JSXGraph up to date? Check if the commit message for `corsscripts/jsxgraphcore.min.js` states the same version number as [jsxgraph.org](https://jsxgraph.org/).
* If needed re-build the minified JavaScript (e.g. `npx grunt --root=question/type/stack`).
* Check version of JSXGraph.
* Ensure that `db/upgrade.php` has no additions that are dated older than the last release but were not present in the last release.

### Bulk test the question library

Every question in the STACK question library (`samplequestions/stacklibrary`) should import, pass the PHP validation and the upgrade checks, and pass its question tests, on the code being released.  Check this on a development Moodle site running the release candidate, with a working CAS, after compiling the Maxima code (above).

    php cli/bulktestall.php --library-php
    php cli/bulktestall.php --library

* `--library-php` imports each file as a temporary question, runs the PHP validation and the upgrade checks, and deletes the question again.  It does not use the question tests, so it is quick: run it first and fix what it finds.
* `--library` does the same, and then runs all the question tests on all deployed seeds of each question.  This is slow on the whole library.
* `--path=dir` tests only the files below `dir` in the library, e.g. `--path=Topics/Calculus`, to re-check a part after fixing it.
* `--json` prints a report on every question as JSON instead.  Save it from the last release and from this one, and compare them, to see which questions have changed.  The report on the whole library is about 250MB: `php cli/bulktest-output.php --input=library.json --summary` summarises only the problems, and without `--summary` it writes a JSON report pruned to the problems.  See [the JSON report](../STACK_question_admin/Bulk_testing.md#the-json-report).

The results are those you would get by importing the whole library into a question bank and running the bulk tester on it, but nothing is left behind: the temporary questions and their category are deleted.  (On Moodle 5.0 and later, the first run creates the site's default question bank if it does not exist yet.)

The summary at the end lists files which failed to import, questions which failed on upgrade, validation warnings, failing tests, and questions with no tests, no general feedback, or random variants but no deployed seeds.  Fix the questions in the library, or STACK, before the release.  Missing tests or feedback are not failures, but are worth fixing in time.

### Check API

* Spin up the STACK API in Docker and check it still works with a selection of questions, including download and JSXGraph.
* Chances are it won't work because even the latest version of goemaxima is out of date.
* You will need to create a local up-to-date image of goemaxima:
  * Clone the goemaxima repo and create a folder stack/STACKVERSION e.g. `stack/2024072400` matching the latest STACK version.
  * Copy the stack/maxima folder from STACK into this new folder.
  * Create `maximalocal.mac.template` as described in `Adding_new_version.md` in goemaxima docs (or just copy from previous goemaxima version).
  * In `buildimage.sh` set `maximaver` and `sbclver` e.g. `maximaver="5.45.1" sbclver="2.2.6"`. (`maximaver` should match `maximalocal.mac.template`)
  * `./buildweb.sh` (You may need to install `go` first: `sudo snap install go --classic`).
  * `./buildimage.sh 2024072400` (If Docker struggles to fetch metadata `sudo vi ~/.docker/config.json` and change `credsStore` to `credStore`).
  * You should have now created a `goemaxima:2024072400-dev` image locally.
* Temporarily update STACK API locally:
  * Update maxima image in STACK API to `goemaxima:2024072400-dev` in `docker-compose.dev.yml`.
  * The API reads `stackmaximaversion` and `version` from `stack/maxima/stackmaxima.mac` and `version.php`, so `config.php` does not need them.
* `docker compose -f docker-compose.dev.yml up`

### Version numbers

 * version.php
 * stackmaxima.mac
 * Update Goemaxima docker image versions in `api/docker/docker-compose.dev.yml` and  `api/docker/docker-compose.yml`
   E.g. see `https://hub.docker.com/r/mathinstitut/goemaxima` for latest versions.


 * Run `php cli/getversionstring.php` and add output to `doc/en/Installation/STACK_versions.md`.
 * Change to `MATURITY_STABLE` in version.php
 * Check both the Moodle versions, and the required number. (https://moodledev.io/general/releases)  Update `Installation/index.md`

Commit all changes to git, e.g. "Update version number for the 4.6.0 release."

### The change log

Since 4.16.0 every significant change in functionality is recorded in `agents/changelog.json`, a file designed for AI agents, and the release notes in [development history](Development_history.md) are generated from it.  Each entry records the nature of the change, a workaround for earlier versions where there is one, the GitHub issue, and the version of the first release with the change, and empty for a known defect not yet fixed.  Before the release the version is `"dev"` for a change on `dev` only, and `"master"` for a change committed directly to `master` (documentation, the question library, contributed Maxima code, agents).  A change to contributed Maxima code or CASText templates on `master` is available between releases, to questions that load it with `stack_include_contrib` or `template://`, and `"master"` records that.  A change on `master` must never depend on a core change that is only on `dev`: it has to work on the current release.  Merging `master` into `dev` brings those entries with it, unchanged.  A change made on `dev` and then also committed to `master` changes from `"dev"` to `"master"`.  The format is described in the file's `about` field.

The steps below are run on `dev`, before it is merged into `master` for the release.

1. Run `php cli/changelog.php --check`.  The unit test `tests/changelog_test.php` runs the same checks.
2. Run `php cli/changelog.php --heading="Version 4.16.0 (2026120100)"`, with the new release name and `$plugin->version`, and put the output at the top of [development history](Development_history.md), adding any introduction by hand.  Edit the wording in `agents/changelog.json`, not in the history, and run it again.
3. Once `version.php` has the new number, run `php cli/changelog.php --release=2026120100`, with the same number.  This gives every `"master"` and `"dev"` entry that version.
4. Commit the change log with the version numbers.

## 2. Create new tag with version name

E.g. "v4.15.0".

* Push to GitHub.
* Push tags to GitHub 
 * TortoiseGit: pulldown from push
 * Linux: `git tag -a v4.15.0 -m "Update version number for the 4.15.0 release."`
 * Linux: `git push`
 * Linux: `git push --tags`

## 3. Moodle marketplace entry for the plugin

* Add a new version to the Moodle marketplace entry for the plugin.
* Copy [development history](Development_history.md) to marketplace release notes.

### 4. Releasing a new version of the API to take advantage of the new release

* Prompt to update the Goemaxima image, `mathinstitut/goemaxima:VERSION-latest`, where `VERSION` is `$plugin->version`.
* Pushing the release tag runs the GitHub workflow `publish_api_image`, which builds the API image from the tag and publishes it as `stackmaths/stackapi:VERSION-latest`.  Check the workflow succeeded and the image is on [Docker Hub](https://hub.docker.com/r/stackmaths/stackapi).  It needs the repository secrets `DOCKERHUB_USERNAME` and `DOCKERHUB_TOKEN`.  To publish an image for an earlier release, run the workflow by hand with that release's tag.
* Users need both images with the same `VERSION`: one API image for every release keeps the API usable whichever release a site runs.

