<?php
// This file is part of Stack - http://stack.maths.ed.ac.uk/
//
// Stack is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Stack is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Stack.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Loads and manipulates data for display on the response analysis page.
 *
 * @package    qtype_stack
 * @copyright 2024 University of Edinburgh.
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later.
 * phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
 */

defined('MOODLE_INTERNAL') || die();
use core_question\local\bank\random_question_loader;
require_once(__DIR__ . '/../locallib.php');

/**
 * Allows us access to the protected methods for retrieving question ids available to
 * a random question.
 * phpcs:disable Generic.CodeAnalysis.UselessOverridingMethod.Found
 */
class stack_random_question_loader extends random_question_loader {
    /**
     * Get question ids in Moodle 4.2+.
     * @param array $filters
     * @return array
     */
    public function get_filtered_question_ids(array $filters): array {
        return parent::get_filtered_question_ids($filters);
    }

    /**
     * Get question ids in Moodle 4.1 and below.
     * @param mixed $categoryid
     * @param mixed $includesubcategories
     * @param mixed $tagids
     * @return array
     */
    public function get_question_ids($categoryid, $includesubcategories, $tagids = []): array {
        return parent::get_question_ids($categoryid, $includesubcategories, $tagids);
    }
}

/**
 * Retrieves and formats the response data for a particular question in a particular quiz.
 */
class stack_question_report {
    /**
     * @var object Question being analysed.
     */
    public $question;

    /**
     * @var int Context of quiz being analysed in this report.
     */
    public $quizcontextid;

    /**
     * @var int Context of course containing the quiz being analysed in this report.
     */
    public $coursecontextid;
    /**
     * @var array Summary of response counts by variant.
     * [
     *   variantid => [ response => count, response => count, response => count ]
     *   variantid => [ response => count, response => count ]
     * ]
     */
    public $summary;
    /**
     * @var array key: variant id, value: seed.
     */
    public $questionseeds;
    /**
     * @var array key: variant id, value: notes.
     */
    public $questionnotes;
    /**
     * @var array count of input values by type, inputname and variant.
     * [ variantid => [
     *      inputname => [
     *          'score' => [ inputvalue => count, inputvalue => count],
     *          'valid' => [],
     *          'invalid' => [],
     *          'other' => []
     * ]]]
     */
    public $inputreport = [];
    /**
     * @var array Stores inputs, regardless of variant.
     * Multi-part questions may have inputs which are not subject to randomisation.
     *    [
     *      inputname => [
     *          'score' => [ inputvalue => count, inputvalue => count],
     *          'valid' => [],
     *          'invalid' => [],
     *          'other' => []
     *    ]]
     */
    public $inputreportsummary = [];
    /**
     * @var array PRT responses by variant.
     *  [
     *      variantid => [
     *         prtname => [
     *            response => count,
     *            response => count,
     *         ],
     *      ],
     *  ]
     */
    public $prtreport = [];
    /**
     * @var array input values by response, PRT and variant
     *  [
     *      variantid => [
     *         prtname => [
     *            response => [
     *                  inputname:inputvalue => count,
     *              ],
     *         ],
     *      ],
     *  ]
     */
    public $prtreportinputs = [];
    /**
     * @var array summary of the data without different variants.
     *      [
     *         prtname => [
     *            response => count,
     *            response => count,
     *         ],
     *      ]
     */
    public $prtreportsummary = [];
    /**
     * @var array note count by PRT.
     *  [
     *      prtname => [
     *          note => count,
     *          note => count,
     *      ],
     *  ]
     */
    public $notesummary = [];
    /**
     * @var array json summary of responses.
     */
    public $jsonsummary = [];
    /**
     * @var array the metadata in the first line of the JSON data: id, name and reporttime.
     */
    public $jsonmeta = [];
    /**
     * @var object StdClass Data formatted for questionreport.mustache.
     */
    public $outputdata;

    /**
     * Constructor
     * @param object $question - a version of the question being analysed
     * @param int $quizcontextid - the id of the quizzes' context
     * @param int $coursecontextid - the id of the course's context
     */
    public function __construct(object $question, int $quizcontextid, int $coursecontextid) {
        $this->question = $question;
        $this->quizcontextid = $quizcontextid;
        $this->coursecontextid = $coursecontextid;
        $this->outputdata = new StdClass();
        $this->run_report();
    }

    /**
     * Creates the report
     * @return void
     */
    public function run_report(): void {
        $this->create_summary();
        $this->match_variants_and_notes();
        $this->collate();
        $this->reports_sort();
        $this->create_output_data();
    }

    /**
     * Create a summary of response counts by variant
     * [
     *   variantid => [ response => count, response => count, response => count ]
     *   variantid => [ response => count, response => count ]
     * ]
     *
     * Response example:
     * Seed: 333333333; ans1: 11 [score]; ans2: 22 [score];
     * PotResTree_1: # = 1 | thing1_true | prt1-1-T; PotResTree_2: # = 0 | thing2_bad | prt2-2-F
     * @return void
     */
    public function create_summary(): void {
        $result = $this->load_summary_data();
        $summary = [];
        $jsonsummary = [];

        // Read the steps of all reported question attempts in one query, rather than loading a
        // question_attempt per row: each of those makes and initialises its own copy of the question,
        // which is expensive for STACK questions.
        $attempts = $this->load_attempt_steps(array_keys($result));
        // The question state depends only on the question version and the seed, so initialise
        // each such question once and reuse it to summarise every matching response.
        $questions = [];
        $behaviours = [];
        foreach ($result as $qattempt) {
            $attempt = $attempts[$qattempt->id];
            $steps = $attempt->steps;
            $questionkey = $attempt->questionid . '/' . $steps[0]->get_qt_var('_seed');
            if (!array_key_exists($questionkey, $questions)) {
                try {
                    $questions[$questionkey] = question_bank::load_question($attempt->questionid);
                } catch (Exception $e) {
                    // Like Moodle's attempt loader, tolerate an unavailable historical question.
                    $questions[$questionkey] = null;
                }
                if ($questions[$questionkey] instanceof qtype_stack_question) {
                    $questions[$questionkey]->apply_attempt_state($steps[0]);
                }
            }
            $question = $questions[$questionkey];
            if (!$question instanceof qtype_stack_question) {
                // Only the final summary survives without the definition. Count it once per attempt;
                // earlier responses and detailed JSON cannot be reconstructed from a missing question.
                $rsummary = trim($qattempt->responsesummary ?? '');
                if ($rsummary !== '') {
                    $summary[$qattempt->variant][$rsummary] = ($summary[$qattempt->variant][$rsummary] ?? 0) + 1;
                }
                continue;
            }
            if (!array_key_exists($attempt->behaviour, $behaviours)) {
                $behaviours[$attempt->behaviour] = question_engine::make_behaviour(
                    $attempt->behaviour,
                    new question_attempt($question, 0),
                    $attempt->behaviour
                );
            }
            $submittedresponses = $this->steps_with_submitted_response($steps, $behaviours[$attempt->behaviour]);
            $numberofresponses = count($submittedresponses);
            foreach ($submittedresponses as $key => $step) {
                $rsummary = $qattempt->responsesummary;
                $response = $step->get_qt_data();

                $metadata = ['userid' => $qattempt->userid, 'qattemptid' => $qattempt->id,
                            'slot' => $qattempt->slot, 'state' => strval($step->get_state()),
                            'timecreated' => $step->get_timecreated()];
                if (!empty($response)) {
                    $jsonsummary[] = $question->summarise_response_json($response, $metadata);
                    // Question attempt only stores the summary of the last step/response in DB. We need to calculate others.
                    if ($numberofresponses !== $key) {
                        $rsummary = $question->summarise_response($response);
                    }
                }

                if (!array_key_exists($qattempt->variant, $summary)) {
                    $summary[$qattempt->variant] = [];
                }
                $rsummary = trim($rsummary ?? '');
                if ($rsummary !== '') {
                    if (array_key_exists($rsummary, $summary[$qattempt->variant])) {
                        $summary[$qattempt->variant][$rsummary] += 1;
                    } else {
                        $summary[$qattempt->variant][$rsummary] = 1;
                    }
                }
            }
        }

        foreach ($summary as $vkey => $variant) {
            arsort($variant);
            $summary[$vkey] = $variant;
        }

        $this->summary = $summary;
        $this->jsonsummary = $jsonsummary;
    }

    /**
     * Load the steps of the given question attempts in one query.
     * As in question_attempt::load_from_records, an autosaved step is kept only if it is newer than the last real step.
     * @param array $qattemptids question attempt ids
     * @return array question attempt id => object with questionid, behaviour and steps (question_attempt_step[])
     */
    protected function load_attempt_steps(array $qattemptids): array {
        global $DB;
        $rows = [];
        // Chunked to stay within the bound-parameter limits of all supported databases.
        foreach (array_chunk($qattemptids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $records = $DB->get_recordset_sql(
                "SELECT qa.id AS questionattemptid, qa.questionid, qa.behaviour,
                        qas.id AS stepid, qas.sequencenumber, qas.state, qas.timecreated, qas.userid,
                        qasd.name, qasd.value
                   FROM {question_attempts} qa
                   JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
              LEFT JOIN {question_attempt_step_data} qasd ON qasd.attemptstepid = qas.id
                  WHERE qa.id $insql
               ORDER BY qa.id, qas.sequencenumber, qasd.name",
                $params
            );
            foreach ($records as $record) {
                if (!isset($rows[$record->questionattemptid])) {
                    $rows[$record->questionattemptid] = (object) ['questionid' => $record->questionid,
                        'behaviour' => $record->behaviour, 'steps' => []];
                }
                $row = $rows[$record->questionattemptid];
                if (!isset($row->steps[$record->stepid])) {
                    $row->steps[$record->stepid] = (object) ['sequencenumber' => (int) $record->sequencenumber,
                        'state' => $record->state, 'timecreated' => $record->timecreated,
                        'userid' => $record->userid, 'data' => []];
                }
                if ($record->name !== null) {
                    $row->steps[$record->stepid]->data[$record->name] = $record->value;
                }
            }
            $records->close();
        }

        $attempts = [];
        foreach ($rows as $qattemptid => $row) {
            $steps = [];
            $autosaved = null;
            foreach ($row->steps as $stepid => $data) {
                $step = new question_attempt_step($data->data, $data->timecreated, $data->userid, $stepid);
                $step->set_state(question_state::get($data->state));
                if ($data->sequencenumber >= 0) {
                    $steps[] = $step;
                } else if (!$autosaved) {
                    // Steps are ordered by sequence number, so the first autosaved step is the latest.
                    $autosaved = [-$data->sequencenumber, $step];
                }
            }
            if ($autosaved && $autosaved[0] >= count($steps)) {
                $steps[] = $autosaved[1];
            }
            $attempts[$qattemptid] = (object) ['questionid' => $row->questionid, 'behaviour' => $row->behaviour,
                'steps' => $steps];
        }
        return $attempts;
    }

    /**
     * The steps with a submitted response, chosen as question_attempt_steps_with_submitted_response_iterator does.
     * @param question_attempt_step[] $steps the steps of one question attempt
     * @param question_behaviour $behaviour the behaviour of that attempt
     * @return question_attempt_step[] indexed from 1
     */
    protected function steps_with_submitted_response(array $steps, question_behaviour $behaviour): array {
        $submitted = [];
        $lastsaved = null;
        foreach ($steps as $step) {
            if ($behaviour->step_has_a_submitted_response($step)) {
                $submitted[] = $step;
                $lastsaved = null;
            } else if (count($step->get_qt_data())) {
                $lastsaved = $step;
            }
        }
        if ($lastsaved) {
            $submitted[] = $lastsaved;
        }
        return $submitted ? array_combine(range(1, count($submitted)), $submitted) : [];
    }

    /**
     * Load relevant reponse summaries from the database.
     * Restrict to a single quiz, actual quiz answers and users who are students.
     * @return array
     */
    public function load_summary_data(): array {
        global $DB;
        $params = [
            'coursecontextid' => $this->coursecontextid,
            'quizcontextid' => $this->quizcontextid,
            'questionid' => (int) $this->question->id,
        ];
        // Moodle requires the first column to be unique and just takes the last row if there is duplication.
        // This is equivalent to using DISTINCT in this case as duplicate identifiers result from duplicate rows.
        // (The join to qas_next produces a row for every later step.) DISTINCT included in code for cut-and-paste
        // to ad-hoc queries.
        $query = "SELECT DISTINCT qa.id, qas.userid, qa.variant, qa.responsesummary,
                            qa.questionusageid, qa.slot
                    FROM {question_attempts} qa
                    LEFT JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                    LEFT JOIN {user} u ON qas.userid = u.id
                    LEFT JOIN {question_usages} qu ON qa.questionusageid = qu.id
                    INNER JOIN {role_assignments} ra ON ra.userid = u.id
                    INNER JOIN {role} r ON r.id = ra.roleid
                WHERE qu.component = 'mod_quiz'
                    AND qu.contextid = :quizcontextid
                    AND r.archetype = 'student'
                    AND ra.contextid = :coursecontextid
                    /* In moodle 4 we look at all attempts at all versions.
                    Otherwise an edit, regrade and re-analysis becomes impossible. */
                    AND qa.questionid IN
                        (
                            SELECT qv.questionid
                                FROM {question_versions} qv_original
                                JOIN {question_versions} qv ON
                                        qv.questionbankentryid = qv_original.questionbankentryid
                            WHERE qv_original.questionid = :questionid
                        )
                ORDER BY qas.userid, qa.id";

        $result = $DB->get_records_sql($query, $params);
        return $result;
    }

    /**
     * Create arrays indexed by variant id.
     * One for notes and one for seeds.
     * @return void
     */
    public function match_variants_and_notes(): void {
        $questionnotes = [];
        $questionseeds = [];
        foreach (array_keys($this->summary) as $variant) {
            $question = question_bank::load_question((int) $this->question->id);
            $question->start_attempt(new question_attempt_step(), $variant);
            $questionseeds[$variant] = $question->seed;
            $qnotesummary = $question->get_question_summary();
            // TO-DO check for duplicate notes.
            $questionnotes[$variant] = stack_ouput_castext($qnotesummary);
        }

        $this->questionnotes = $questionnotes;
        $this->questionseeds = $questionseeds;
    }

    /**
     * Create the data for each page of the report
     * @return void
     */
    public function collate(): void {
        $inputtotals = [];
        $qinputs = array_flip(array_keys($this->question->inputs));
        foreach ($qinputs as $key => $val) {
            $qinputs[$key] = ['score' => [], 'valid' => [], 'invalid' => [], 'other' => []];
        }
        $qprts = array_flip(array_keys($this->question->prts));
        foreach ($qprts as $key => $notused) {
            $qprts[$key] = [];
        }
        // We only display inputs relevant to a particular PTR.
        $inputsbyprt = $this->question->get_cached('required');
        $this->inputreportsummary = $qinputs;
        foreach ($this->summary as $variant => $vdata) {
            $this->inputreport[$variant] = $qinputs;
            $this->prtreport[$variant] = $qprts;
            $this->prtreportinputs[$variant] = $qprts;

            foreach ($vdata as $attemptsummary => $num) {
                $inputvals = [];
                $rawdat = explode(';', $attemptsummary);
                foreach ($rawdat as $data) {
                    $data = trim($data);
                    foreach ($qinputs as $input => $notused) {
                        if (substr($data, 0, strlen($input . ':')) === $input . ':') {
                            // Tidy up inputs by (i) trimming status and whitespace, and (2) removing input name.
                            $datas = trim(substr($data, strlen($input . ':')));
                            $status = 'other';
                            if (strpos($datas, '[score]') !== false) {
                                $status = 'score';
                                $datas = trim(substr($datas, 0, -7));
                            } else if (strpos($datas, '[valid]') !== false) {
                                $status = 'valid';
                                $datas = trim(substr($datas, 0, -7));
                            } else if (strpos($datas, '[invalid]') !== false) {
                                $status = 'invalid';
                                $datas = trim(substr($datas, 0, -9));
                            }
                            // Reconstruct input string but whitespace is trimmed.
                            $inputvals[$input] = $input . ':' . $datas;
                            // Add data.
                            if (array_key_exists($datas, $this->inputreport[$variant][$input][$status])) {
                                $this->inputreport[$variant][$input][$status][$datas] += (int) $num;
                            } else {
                                $this->inputreport[$variant][$input][$status][$datas] = $num;
                            }
                            if (array_key_exists($datas, $this->inputreportsummary[$input][$status])) {
                                $this->inputreportsummary[$input][$status][$datas] += (int) $num;
                            } else {
                                $this->inputreportsummary[$input][$status][$datas] = $num;
                            }
                            // Count the total numbers in this array.
                            if (array_key_exists($input, $inputtotals)) {
                                $inputtotals[$input] += (int) $num;
                            } else {
                                $inputtotals[$input] = $num;
                            }
                        }
                    }
                    foreach ($qprts as $prt => $notused) {
                        // Only create an input summary of the inputs required for this PRT.
                        $inputsummary = '';
                        foreach ($inputsbyprt[$prt] as $input => $alsonotused) {
                            if (array_key_exists($input, $inputvals)) {
                                $inputsummary .= $inputvals[$input] . '; ';
                            }
                        }
                        if (substr($data, 0, strlen($prt . ':')) === $prt . ':') {
                            $datas = trim(substr($data, strlen($prt . ':')));
                            if (array_key_exists($datas, $this->prtreport[$variant][$prt])) {
                                $this->prtreport[$variant][$prt][$datas] += (int) $num;
                                if (array_key_exists($inputsummary, $this->prtreportinputs[$variant][$prt][$datas])) {
                                    $this->prtreportinputs[$variant][$prt][$datas][$inputsummary] += (int) $num;
                                } else {
                                    $this->prtreportinputs[$variant][$prt][$datas][$inputsummary] = (int) $num;
                                }
                            } else {
                                $this->prtreport[$variant][$prt][$datas] = $num;
                                $this->prtreportinputs[$variant][$prt][$datas] = [$inputsummary => (int) $num];
                            }
                            if (!array_key_exists($prt, $this->prtreportsummary)) {
                                $this->prtreportsummary[$prt] = [];
                            }
                            if (array_key_exists($datas, $this->prtreportsummary[$prt])) {
                                $this->prtreportsummary[$prt][$datas] += (int) $num;
                            } else {
                                $this->prtreportsummary[$prt][$datas] = $num;
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Sort the entries within the differetn summaries.
     * @return void
     */
    public function reports_sort(): void {
        foreach ($this->inputreport as $variant => $vdata) {
            foreach ($vdata as $input => $idata) {
                foreach ($idata as $key => $value) {
                    arsort($value);
                    $this->inputreport[$variant][$input][$key] = $value;
                }
            }
        }

        foreach ($this->inputreportsummary as $input => $idata) {
            foreach ($idata as $key => $value) {
                arsort($value);
                $this->inputreportsummary[$input][$key] = $value;
            }
        }

        foreach ($this->prtreport as $variant => $vdata) {
            foreach ($vdata as $prt => $tdata) {
                arsort($tdata);
                $this->prtreport[$variant][$prt] = $tdata;
            }
        }

        foreach ($this->prtreportsummary as $prt => $tdata) {
            ksort($tdata);
            $this->prtreportsummary[$prt] = $tdata;
            if (!array_key_exists($prt, $this->notesummary)) {
                $this->notesummary[$prt] = [];
            }
            foreach ($tdata as $rawnote => $num) {
                $notes = explode('|', $rawnote);
                foreach ($notes as $note) {
                    $note = trim($note);
                    if (array_key_exists($note, $this->notesummary[$prt])) {
                        $this->notesummary[$prt][$note] += (int) $num;
                    } else {
                        $this->notesummary[$prt][$note] = $num;
                    }
                }
            }

            foreach ($this->prtreportinputs[$variant][$prt] as $note => $ipts) {
                arsort($ipts);
                $this->prtreportinputs[$variant][$prt][$note] = $ipts;
            }
        }

        foreach ($this->notesummary as $prt => $tdata) {
            ksort($tdata);
            $this->notesummary[$prt] = $tdata;
        }
    }

    /**
     * Pad and format the summary data for easy comparison and
     * then arrange in a suitable object to feed to the mustache template.
     * @return void
     */
    public function create_output_data(): void {
        $this->outputdata->question = $this->format_question_data($this->question);
        $this->outputdata->summary = $this->format_summary();
        $this->outputdata->notesummary = $this->format_notesummary($this->outputdata->summary->tot);
        $this->outputdata->variants = $this->format_variants();
        $this->outputdata->inputs = $this->format_inputs();
        $this->outputdata->rawdata = $this->format_raw_data();
        $this->outputdata->jsondata = $this->format_json_data();
    }

    /**
     * Question name, text and variables
     * @param mixed $question
     * @return object
     */
    public static function format_question_data($question): object {
        $qdata = new StdClass();
        $qdata->name = $question->name;
        $qdata->text = $question->questiontext;
        $qdata->deployedseeds = empty($question->deployedseeds) ? false : true;
        $qdata->hasvariants = $question->has_random_variants();
        $vars = $question->questionvariables;
        if ($vars != '') {
            $vars = trim($vars) . "\n\n";
        }
        foreach ($question->inputs as $inputname => $input) {
            $vars .= $inputname . ':' . $input->get_teacher_answer() . ";\n";
        }
        $qdata->vars = s(trim($vars));
        return $qdata;
    }

    /**
     * Frequency of answer notes, for each PRT, regardless of which variant was used
     * @return object
     */
    public function format_summary(): object {
        $output = new StdClass();
        $output->prts = [];
        $sumout = [];
        $tot = [];
        foreach ($this->prtreportsummary as $prt => $data) {
            $sumouti = '';
            $tot[$prt] = 0;
            $pad = max($data);
            foreach ($data as $key => $val) {
                $tot[$prt] += $val;
            }
            if ($data !== []) {
                foreach ($data as $dat => $num) {
                    $sumouti .= str_pad($num, strlen((string) $pad) + 1) . '(' .
                        str_pad(number_format((float) 100 * $num / $tot[$prt], 2, '.', ''), 6, ' ', STR_PAD_LEFT) .
                        '%); ' . $dat . "\n";
                }
            }
            if (trim($sumouti) !== '') {
                $sumout[$prt] = '## ' . $prt . ' (' . $tot[$prt] . ")\n" . $sumouti . "\n";
            }
        }

        foreach ($this->question->prts as $prtname => $prt) {
            $prtdata = new StdClass();
            $prtdata->prtname = $prtname;
            $graph = $prt->get_prt_graph($this->get_prt_graph_labels($prtname, $tot));
            $prtdata->graph_svg = stack_abstract_graph_svg_renderer::render($graph, $prtname . 'graphsvg');
            $prtdata->graph_text = stack_prt_graph_text_renderer::render($graph);
            $prtdata->maxima = s($prt->get_maxima_representation());
            $prtdata->sumout = (array_key_exists($prtname, $sumout)) ? trim($sumout[$prtname]) : null;
            $output->prts[] = $prtdata;
        }
        $output->tot = $tot;
        return $output;
    }

    /**
     * Frequency of answer notes, for each PRT, split by |, regardless of which variant was used
     * @param array $tot Totals from format_summary())
     * @return object
     */
    public function format_notesummary(array $tot): object {
        $output = new StdClass();
        $output->prts = [];
        $sumout = [];
        $prtlabels = [];
        foreach ($this->notesummary as $prt => $data) {
            $sumouti = '';
            $pad = max($data);
            if ($data !== []) {
                foreach ($data as $dat => $num) {
                    // Use the old $tot, to give meaningful percentages of which individual notes occur overall.
                    $prtlabels[$prt][$dat] = $num;
                    $sumouti .= str_pad($num, strlen((string) $pad) + 1) . '(' .
                        str_pad(number_format((float) 100 * $num / $tot[$prt], 2, '.', ''), 6, ' ', STR_PAD_LEFT) . '%); ' .
                        $dat . "\n";
                }
            }
            if (trim($sumouti) !== '') {
                $sumout[$prt] = '## ' . $prt . ' (' . $tot[$prt] . ")\n" . $sumouti . "\n";
                ;
            }
        }

        foreach ($this->question->prts as $prtname => $prt) {
            if (array_key_exists($prtname, $prtlabels)) {
                $prtdata = new StdClass();
                $prtdata->prtname = $prtname;
                $graph = $prt->get_prt_graph($this->get_prt_graph_labels($prtname, $tot));
                $prtdata->graph_svg = stack_abstract_graph_svg_renderer::render($graph, $prtname . 'graphsvg');
                $prtdata->graph_text = stack_prt_graph_text_renderer::render($graph);
                $prtdata->sumout = s($sumout[$prtname]);
                $output->prts[] = $prtdata;
            }
        }

        return $output;
    }

    /**
     * Create attempt-count labels for the edges of a PRT graph.
     * @param string $prtname PRT name.
     * @param array $tot Total attempts by PRT.
     * @return array answer note => graph edge label.
     */
    public function get_prt_graph_labels(string $prtname, array $tot): array {
        $labels = [];
        $total = $tot[$prtname] ?? 0;
        foreach ($this->question->prts[$prtname]->get_nodes_summary() as $node) {
            foreach ([$node->trueanswernote, $node->falseanswernote] as $note) {
                $num = $this->notesummary[$prtname][$note] ?? 0;
                $percentage = $total == 0 ? 0 : (float) 100 * $num / $total;
                $labels[$note] = $num . ' (' . number_format($percentage, 2, '.', '') . '%)';
            }
        }
        return $labels;
    }

    /**
     * Raw inputs and PRT answer notes by variant
     * @return object
     */
    public function format_variants(): object {
        $output = new StdClass();
        $output->variants = [];
        foreach (array_keys($this->summary) as $variant) {
            $variantdata = new StdClass();
            $variantdata->seed = $this->questionseeds[$variant];
            $variantdata->notes = $this->questionnotes[$variant];
            $variantdata->notessumout = $this->format_variant_answer_notes($variant);
            $variantdata->anssumout = $this->format_variant_inputs($variant);
            $output->variants[] = $variantdata;
        }
        return $output;
    }

    /**
     * PRT answer notes by variant
     * @param int $variant
     * @return object
     */
    public function format_variant_answer_notes(int $variant): object {
        $sumout = '';
        $sumheadline = '';
        foreach ($this->prtreport[$variant] as $prt => $idata) {
            $pad = 0;
            $tot = 0;
            foreach ($idata as $dat => $num) {
                $tot += $num;
            }
            if ($idata !== []) {
                $sumout .= '## ' . $prt . ' (' . $tot . ")\n";
                $pad = max($idata);
            }
            $sumprtheadline = '';
            foreach ($idata as $dat => $num) {
                $dataline = str_pad($num, strlen((string) $pad) + 1) . '(' .
                    str_pad(number_format((float) 100 * $num / $tot, 2, '.', ''), 6, ' ', STR_PAD_LEFT) .
                    '%); ' . $dat . "\n";
                $sumout .= $dataline;
                // Use most frequent (first) result for each part as variant headline.
                $sumprtheadline = ($sumprtheadline) ? $sumprtheadline : $dataline;
                foreach ($this->prtreportinputs[$variant][$prt][$dat] as $inputsummary => $inum) {
                    $sumout .= str_pad($inum, strlen((string) $pad) + 1) . '(' .
                        str_pad(number_format((float) 100 * $inum / $tot, 2, '.', ''), 6, ' ', STR_PAD_LEFT) .
                        '%); ' . htmlentities($inputsummary, ENT_COMPAT) . "\n";
                }
                $sumout .= "\n";
            }
            $sumheadline .= '## ' . $prt . ': ' . $sumprtheadline;
        }
        $result = new StdClass();
        $result->sumout = $sumout;
        $result->sumheadline = $sumheadline;
        return $result;
    }

    /**
     * Raw inputs by variant
     * @param int $variant
     * @return object
     */
    public function format_variant_inputs(int $variant): string {
        $sumout = '';
        foreach ($this->inputreport[$variant] as $input => $idata) {
            $sumouti = '';
            $tot = 0;
            foreach ($idata as $key => $data) {
                foreach ($data as $dat => $num) {
                    $tot += $num;
                }
            }
            foreach ($idata as $key => $data) {
                if ($data !== []) {
                    $sumouti .= '### ' . $key . "\n";
                    $pad = max($data);
                    foreach ($data as $dat => $num) {
                        $sumouti .= str_pad($num, strlen((string) $pad) + 1) . '(' .
                            str_pad(number_format((float) 100 * $num / $tot, 2, '.', ''), 6, ' ', STR_PAD_LEFT) .
                            '%); ' . htmlentities($dat, ENT_COMPAT) . "\n";
                    }
                    $sumouti .= "\n";
                }
            }
            if (trim($sumouti) !== '') {
                $sumout .= '## ' . $input . ' (' . $tot . ")\n" . $sumouti;
            }
        }
        return $sumout;
    }

    /**
     * Raw inputs, regardless of which variant was used
     * @return object
     */
    public function format_inputs(): object {
        $output = new StdClass();
        $sumout = '';
        foreach ($this->inputreportsummary as $input => $idata) {
            $sumouti = '';
            $tot = 0;
            foreach ($idata as $key => $data) {
                foreach ($data as $dat => $num) {
                    $tot += $num;
                }
            }
            foreach ($idata as $key => $data) {
                if ($data !== []) {
                    $sumouti .= '### ' . $key . "\n";
                    $pad = max($data);
                    foreach ($data as $dat => $num) {
                        $sumouti .= str_pad($num, strlen((string) $pad) + 1) . '(' .
                                str_pad(number_format((float) 100 * $num / $tot, 2, '.', ''), 6, ' ', STR_PAD_LEFT) .
                                '%); ' . htmlentities($dat, ENT_COMPAT) . "\n";
                    }
                    $sumouti .= "\n";
                }
            }
            if (trim($sumouti) !== '') {
                $sumout .= '## ' . $input . ' (' . $tot . ")\n" . $sumouti;
            }
        }
        $output->inputs = $sumout;
        return $output;
    }

    /**
     * Raw data
     * @return object
     */
    public function format_raw_data(): object {
        $output = new StdClass();
        $sumout = '';
        foreach ($this->summary as $variant => $vdata) {
            if ($vdata !== []) {
                $tot = 0;
                foreach ($vdata as $dat => $num) {
                    $tot += $num;
                }
                $pad = max($vdata);
                $sumout .= "\n# " . $variant . ' (' . $tot . ")\n";
                foreach ($vdata as $dat => $num) {
                    $sumout .= str_pad($num, strlen((string) $pad) + 1) . '(' .
                            str_pad(number_format((float) 100 * $num / $tot, 2, '.', ''), 6, ' ', STR_PAD_LEFT) .
                            '%); ' . htmlentities($dat, ENT_COMPAT) . "\n";
                }
            }
        }
        $output->rawdata = $sumout;
        return $output;
    }

    /**
     * JSON data
     * @return object
     */
    public function format_json_data(): object {
        $output = new StdClass();
        // Record minimal metatdata as the first line of the JSON data.
        $meta = [];
        $meta['id'] = $this->question->id;
        $meta['name'] = $this->question->name;
        $meta['reporttime'] = date(DATE_ATOM, time());
        $this->jsonmeta = $meta;

        $sumout = json_encode($meta) . "\n\n";

        // Actual data.
        foreach ($this->jsonsummary as $jdata) {
            $sumout .= $jdata . "\n";
        }
        $output->jsondata = $sumout;
        return $output;
    }

    /**
     * Get information on all quizzes containing a version of a given question
     * @param int $questionid
     * @param int $questioncontextid
     * @return array
     */
    public static function get_relevant_quizzes(int $questionid, int $questioncontextid): array {
        global $DB;
        $quizzesquery = "SELECT qr.usingcontextid as quizcontextid, q.name, cc.id as coursecontextid, co.fullname as coursename
                    FROM {question_versions} qv
                    LEFT JOIN {question_references} qr ON qv.questionbankentryid = qr.questionbankentryid
                    LEFT JOIN {context} c ON c.id = qr.usingcontextid
                    LEFT JOIN {course_modules} cm ON cm.id = c.instanceid
                    LEFT JOIN {quiz} q ON cm.instance = q.id
                    LEFT JOIN {course} co ON q.course = co.id
                    LEFT JOIN {context} cc ON cc.instanceid = co.id
                    WHERE qv.questionid = :questionid
                        AND cc.contextlevel = 50";

        $quizzes = $DB->get_records_sql($quizzesquery, ['questionid' => $questionid]);

        // We also need to find quizzes where the question is a random option.
        // A quiz can contain several random slots, so the first column must be the reference id.
        $randomquery = "SELECT qr.id, qr.usingcontextid as quizcontextid, q.name,
                            cc.id as coursecontextid, co.fullname as coursename, qr.filtercondition
                    FROM {question_set_references} qr
                    LEFT JOIN {context} c ON c.id = qr.usingcontextid
                    LEFT JOIN {course_modules} cm ON cm.id = c.instanceid
                    LEFT JOIN {quiz} q ON cm.instance = q.id
                    LEFT JOIN {course} co ON q.course = co.id
                    LEFT JOIN {context} cc ON cc.instanceid = co.id
                    WHERE cc.contextlevel = 50 AND qr.questionscontextid = :questionscontextid";

        $randomquizzes = $DB->get_records_sql($randomquery, ['questionscontextid' => $questioncontextid]);
        $randomloader = new stack_random_question_loader(new qubaid_list([]));

        // Only include quiz if the question id is available.
        foreach ($randomquizzes as $randomquiz) {
            // Don't bother checking if the question is already in the quiz.
            if (!isset($quizzes[$randomquiz->quizcontextid])) {
                $filter = json_decode($randomquiz->filtercondition, true);
                $ids = [];
                if (isset($filter['filter'])) {
                    $filter = $filter['filter'];
                    $ids = $randomloader->get_filtered_question_ids($filter);
                } else if ($filter['questioncategoryid']) {
                    // This is for Moodle 4.0, 4.1.
                    $ids = $randomloader->get_question_ids(
                        $filter['questioncategoryid'],
                        $filter['includingsubcategories'],
                        (isset($filter['tags'])) ? $filter['tags'] : []
                    );
                }
                if (in_array($questionid, $ids)) {
                    $quizzes[$randomquiz->quizcontextid] = $randomquiz;
                }
            }
        }

        return $quizzes;
    }

    /**
     * Create the report on a question in one quiz.
     * The response analysis page and cli/questiontestreport.php both create their report here, so they report the same data.
     * @param object $question the latest version of the question, from load_latest_question
     * @param int $quizcontextid the id of the quiz's context
     * @param array|null $quizzes the quizzes from get_relevant_quizzes, if the caller already has them
     * @return stack_question_report
     * @throws stack_exception if the question is not used in that quiz
     */
    public static function create_for_quiz(object $question, int $quizcontextid, ?array $quizzes = null): stack_question_report {
        if ($quizzes === null) {
            if (property_exists($question, 'contextid')) {
                $quizzes = self::get_relevant_quizzes((int) $question->id, (int) $question->contextid);
            } else {
                $quizzes = self::get_relevant_quizzes((int) $question->id, $quizcontextid);
            }
        }
        if (!array_key_exists($quizcontextid, $quizzes)) {
            throw new stack_exception('The question with id ' . $question->id .
                ' is not used in the quiz with context id ' . $quizcontextid . '.');
        }
        return new stack_question_report($question, $quizcontextid, (int) $quizzes[$quizcontextid]->coursecontextid);
    }

    /**
     * Load the latest version of a question, as the report always analyses the latest version.
     * @param int $questionid the id of any version of the question
     * @return array [version number, question data from question_bank::load_question_data, question]
     * @throws stack_exception if the question does not exist
     */
    public static function load_latest_question(int $questionid): array {
        global $DB;
        if (!$DB->record_exists('question_versions', ['questionid' => $questionid])) {
            throw new stack_exception('There is no question with id ' . $questionid . '.');
        }
        [$qversion, $questionid] = get_latest_question_version($questionid);
        $questiondata = question_bank::load_question_data($questionid);
        if (!$questiondata) {
            throw new stack_exception('questiondoesnotexist');
        }
        return [$qversion, $questiondata, question_bank::load_question($questionid)];
    }

    /**
     * The id of the context of a quiz, from the quiz's id.
     * @param int $quizid the id of the quiz (in the quiz table, not its course module)
     * @return int the context id
     * @throws stack_exception if there is no such quiz
     */
    public static function get_quiz_context_id(int $quizid): int {
        $cm = get_coursemodule_from_instance('quiz', $quizid);
        if (!$cm) {
            throw new stack_exception('There is no quiz with id ' . $quizid . '.');
        }
        return (int) context_module::instance($cm->id)->id;
    }

    /**
     * The JSON data: one line of metadata about the question, a blank line, then one JSON object for each response.
     * This is the text of the "JSON data" tab of the response analysis page.
     * @return string
     */
    public function get_json_data(): string {
        return $this->outputdata->jsondata->jsondata;
    }

    /**
     * The JSON data as one structure, for cli/questiontestreport.php: the same metadata and responses
     * as {@see self::get_json_data()}, decoded.
     * @return array with fields meta (id, name, reporttime) and responses (one entry for each response)
     */
    public function get_json_report(): array {
        $responses = [];
        foreach ($this->jsonsummary as $jdata) {
            $responses[] = json_decode($jdata, true);
        }
        return ['meta' => $this->jsonmeta, 'responses' => $responses];
    }

    /**
     * The quizzes in which a question is used, as listed under "Select quiz to analyze results:" on the
     * response analysis page, each with the ids needed to ask for its report.
     * @param object $question the latest version of the question, from load_latest_question
     * @return array of arrays with fields quizid, quizcontextid, name (of the quiz), coursecontextid and coursename
     */
    public static function get_quiz_list(object $question): array {
        global $DB;
        $list = [];
        foreach (self::get_relevant_quizzes((int) $question->id, (int) $question->contextid) as $quiz) {
            $cmid = context::instance_by_id($quiz->quizcontextid)->instanceid;
            $list[] = [
                'quizid' => (int) $DB->get_field('course_modules', 'instance', ['id' => $cmid]),
                'quizcontextid' => (int) $quiz->quizcontextid,
                'name' => $quiz->name,
                'coursecontextid' => (int) $quiz->coursecontextid,
                'coursename' => $quiz->coursename,
            ];
        }
        return $list;
    }
}
