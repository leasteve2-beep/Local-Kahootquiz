<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Hook callbacks for local_kahootquiz.
 *
 * @package     local_kahootquiz
 * @copyright   2026 itslearning365
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kahootquiz;

use core\hook\output\before_standard_head_html_generation;

/**
 * Flags Kahoot-mode quiz pages and injects the display CSS/JS directly.
 *
 * Deliberately avoids three things that all turned out to be broken or
 * unreliable on this platform during testing:
 * - $PAGE->cm (empty at hook-dispatch time on mod/quiz/attempt.php here,
 *   even though $PAGE->pagetype and the request's cmid param are correct)
 * - extend_navigation() (never fires on attempt.php's nav-tree-less layout)
 * - $PAGE->add_body_class() called from an output-generation hook (throws
 *   "Cannot call add_body_class after output has been started" — by the
 *   time head-content hooks run, the body tag's classes are already
 *   finalised elsewhere in the render pipeline; this isn't platform-
 *   specific, it's just not what this hook point is for)
 *
 * Instead: detect via pagetype + the raw cmid/id request parameter, and
 * inject the CSS (and a small inline script) directly into <head> via
 * this hook's own add_html() — since injection is already conditional
 * on the enabled check, there's no need for body-class scoping at all.
 */
class hook_callbacks {
    /**
     * Listener for \core\hook\output\before_standard_head_html_generation.
     *
     * @param before_standard_head_html_generation $hook
     */
    public static function before_standard_head_html_generation(before_standard_head_html_generation $hook): void {
        global $PAGE, $DB;

        $pagetype = (string) $PAGE->pagetype;
        $relevantpagetypes = ['mod-quiz-attempt', 'mod-quiz-review', 'mod-quiz-summary', 'mod-quiz-view',
            'mod-quiz-reviewquestion'];
        if (!in_array($pagetype, $relevantpagetypes, true)) {
            return;
        }

        $cmid = optional_param('cmid', 0, PARAM_INT);
        if (!$cmid) {
            // view.php conventionally uses 'id' rather than 'cmid'.
            $cmid = optional_param('id', 0, PARAM_INT);
        }
        if (!$cmid) {
            // review.php, reviewquestion.php (the teacher's per-question popup
            // from the Results report) and others can be opened with only
            // ?attempt= (and &slot=) and NO cmid/id, so work the course
            // module out from the attempt.
            $attemptid = optional_param('attempt', 0, PARAM_INT);
            if ($attemptid) {
                $cmid = (int) $DB->get_field_sql(
                    "SELECT cm.id
                       FROM {quiz_attempts} qa
                       JOIN {course_modules} cm ON cm.instance = qa.quiz
                       JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                      WHERE qa.id = :attemptid",
                    ['attemptid' => $attemptid],
                    IGNORE_MISSING
                );
            }
        }
        if (!$cmid) {
            return;
        }

        static $settings = null;
        if ($settings === null) {
            $settings = $DB->get_record('local_kahootquiz', ['cmid' => $cmid]);
        }

        if (empty($settings) || empty($settings->enabled)) {
            return;
        }

        $autocheck = !empty($settings->autocheck);
        $autonext = !empty($settings->autonext);

        $csspath = __DIR__ . '/../styles/kahootquiz.css';
        $css = is_readable($csspath) ? file_get_contents($csspath) : '';

        // With auto-next on, the Previous/Next buttons are never needed.
        // (The per-question Check button is hidden by a CSS class that the
        // JS adds only to questions it has successfully wired for auto-check,
        // so a question the JS can't handle always keeps its Check button.)
        // Attempt page ONLY: mod/quiz/summary.php wraps its "Return to
        // attempt" and "Submit all and finish" buttons in the same
        // .submitbtns class, so hiding it there leaves students unable to
        // finish the quiz. (Also keeps review/view pages untouched.)
        if ($autocheck && $autonext && $PAGE->pagetype === 'mod-quiz-attempt') {
            $css .= "\n.submitbtns { display: none !important; }\n";
        }

        // Number of correct answers per question, so multi-answer
        // (checkbox) questions can auto-check once that many are chosen.
        $required = [];
        $debug = ['pagetype' => (string) $PAGE->pagetype, 'cmid' => $cmid];
        if ($autocheck && $PAGE->pagetype === 'mod-quiz-attempt') {
            $required = self::get_required_counts(optional_param('attempt', 0, PARAM_INT), $debug);
        } else {
            $debug['skipped'] = 'autocheck off or not an attempt page';
        }

        $config = [
            'autocheck' => $autocheck,
            'autonext' => $autonext,
            'required' => (object) $required,
            'debug' => $debug,
            'hintone' => get_string('choosenanswer', 'local_kahootquiz'),
            'hintmany' => get_string('choosenanswers', 'local_kahootquiz', '{n}'),
            'singledelay' => 250,
            'multidelay' => 700,
            'nextdelay' => 1800,
        ];
        $json = json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

        $js = str_replace('__KAHOOT_CONFIG__', $json, self::get_js());

        $hook->add_html('<style>' . $css . '</style><script>' . $js . '</script>');
    }

    /**
     * Works out how many answers are correct for each question in an attempt.
     *
     * Returns a map of question container id (as in the page DOM, e.g.
     * "question-299-1" = question-{usageid}-{slot}) to the number of answer
     * options with a positive grade fraction. Only ever reveals a COUNT,
     * never which options are correct. Any failure returns an empty array,
     * which just means "unknown" (those questions keep their Check button).
     *
     * @param int $attemptid quiz_attempts.id from the request
     * @return array<string,int>
     */
    private static function get_required_counts(int $attemptid, array &$debug): array {
        global $DB, $USER;

        $debug['attemptid'] = $attemptid;
        if (!$attemptid) {
            $debug['stop'] = 'no attempt param in request';
            return [];
        }

        try {
            $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], 'id, uniqueid, userid');
            if (!$attempt) {
                $debug['stop'] = 'quiz_attempts row not found';
                return [];
            }
            $debug['uniqueid'] = (int) $attempt->uniqueid;
            $debug['attemptuser'] = (int) $attempt->userid;
            $debug['currentuser'] = (int) $USER->id;
            if ((int) $attempt->userid !== (int) $USER->id) {
                $debug['stop'] = 'attempt belongs to a different user';
                return [];
            }

            $questions = $DB->get_records_sql(
                "SELECT qa.id, qa.slot, qa.questionid
                   FROM {question_attempts} qa
                   JOIN {qtype_multichoice_options} mo ON mo.questionid = qa.questionid
                  WHERE qa.questionusageid = :uniqueid",
                ['uniqueid' => $attempt->uniqueid]
            );
            $debug['multichoicequestions'] = count($questions);
            if (!$questions) {
                $debug['stop'] = 'no multichoice questions found for this usage';
                return [];
            }

            $questionids = array_values(array_unique(array_column($questions, 'questionid')));
            [$insql, $params] = $DB->get_in_or_equal($questionids, SQL_PARAMS_NAMED, 'qid');
            // NB: in question_answers the column is `question` (not `questionid`,
            // which is what the other question tables use) - confirmed via DESCRIBE.
            // Plain row fetch (no GROUP BY / aggregate / alias), counted in
            // PHP: the aggregate version threw a database read error on
            // this platform.
            $answers = $DB->get_recordset_select(
                'question_answers',
                "question $insql AND fraction > 0",
                $params,
                '',
                'id, question'
            );
            $counts = [];
            foreach ($answers as $ans) {
                $counts[$ans->question] = ($counts[$ans->question] ?? 0) + 1;
            }
            $answers->close();
            $debug['questionswithcorrectcount'] = count($counts);

            $result = [];
            foreach ($questions as $q) {
                if (isset($counts[$q->questionid])) {
                    $result['question-' . $attempt->uniqueid . '-' . $q->slot] = (int) $counts[$q->questionid];
                }
            }
            return $result;
        } catch (\Throwable $e) {
            $debug['exception'] = $e->getMessage();
            $debug['exceptiondetail'] = (string) ($e->debuginfo ?? '') . ' | ' . (string) ($e->error ?? '');
            return [];
        }
    }

    /**
     * The inline page script (nowdoc, so no PHP interpolation). The
     * placeholder __KAHOOT_CONFIG__ is replaced by a JSON object.
     *
     * Auto-check target: .im-controls button[type="submit"] (the immediate
     * feedback Check button; a <button>, not an <input>). Auto-next target:
     * .mod_quiz-next-nav (from core renderer.php).
     *
     * Rules:
     *  - radio questions (multichoice single-answer, true/false): check
     *    shortly after the first selection.
     *  - checkbox questions: check once the number of ticked options equals
     *    the number of correct answers (if known). If the student ticks
     *    MORE than that, the Check button is revealed so they can't get
     *    stuck. If the count is unknown, nothing is automated.
     *  - auto-next: only on the page load that directly follows a check
     *    (remembered in sessionStorage), never merely because a question
     *    is already answered, so Previous/revisiting doesn't bounce on.
     *
     * @return string
     */
    private static function get_js(): string {
        return <<<'JS'
(function () {
    var cfg = __KAHOOT_CONFIG__;
    var KEY = 'local_kahootquiz_justchecked';
    var LOG = '[local_kahootquiz]';

    console.log(LOG, 'config', cfg);
    console.log(LOG, 'server-side lookup trail', cfg.debug);
    console.log(LOG, 'required counts from server', cfg.required);

    function lookupRequired(que) {
        if (Object.prototype.hasOwnProperty.call(cfg.required, que.id)) {
            return cfg.required[que.id];
        }
        // Fallback: match on the trailing slot number if the usage id differs.
        var slot = que.id.split('-').pop();
        var found = 0;
        Object.keys(cfg.required).forEach(function (k) {
            if (k.split('-').pop() === slot) { found = cfg.required[k]; }
        });
        return found;
    }

    function store(op, val) {
        try {
            if (op === 'set') { window.sessionStorage.setItem(KEY, val); return null; }
            if (op === 'clear') { window.sessionStorage.removeItem(KEY); return null; }
            return window.sessionStorage.getItem(KEY);
        } catch (e) { return null; }
    }

    function checkButton(que) {
        return que.querySelector('.im-controls button[type="submit"]:not([disabled])');
    }

    function setup(que) {
        var answer = que.querySelector('.answer');
        if (!answer) { return; }

        var inputs = answer.querySelectorAll('input[type="radio"], input[type="checkbox"]');
        if (!inputs.length) { return; }
        var ismulti = inputs[0].type === 'checkbox';

        var sync = function () {
            answer.querySelectorAll(':scope > div[class^="r"]').forEach(function (row) {
                var input = row.querySelector('input[type="radio"], input[type="checkbox"]');
                row.classList.toggle('kahoot-selected', Boolean(input && input.checked));
            });
        };
        sync();
        answer.addEventListener('change', sync);

        var btn = checkButton(que);
        if (!btn) { console.log(LOG, que.id, 'no active Check button - skipping'); return; } // Already checked, or review page: nothing to automate.

        // Remember that a check happened (manual or automatic) so the next
        // page load knows to auto-advance.
        btn.addEventListener('click', function () { store('set', que.id); });

        var required = ismulti ? lookupRequired(que) : 1;
        console.log(LOG, 'question', que.id, {
            type: ismulti ? 'checkbox (multi-answer)' : 'radio (single/true-false)',
            options: inputs.length,
            requiredAnswers: required || 'UNKNOWN - no auto-check, Check button stays',
            autocheck: cfg.autocheck
        });

        if (ismulti && required > 0) {
            var hint = document.createElement('p');
            hint.className = 'kahoot-hint';
            hint.textContent = required === 1 ? cfg.hintone : cfg.hintmany.replace('{n}', required);
            answer.parentNode.insertBefore(hint, answer);
        }

        if (!cfg.autocheck || required < 1) { return; }

        if (cfg.autonext) {
            que.classList.add('kahoot-auto'); // CSS hides this question's Check button.
        }

        var timer = null;
        answer.addEventListener('change', function () {
            if (timer) { clearTimeout(timer); timer = null; }
            var count = answer.querySelectorAll('input:checked').length;
            console.log(LOG, que.id, 'selected', count, 'of', required, 'needed');
            que.classList.toggle('kahoot-show-check', count > required);
            if (count === required) {
                timer = setTimeout(function () { btn.click(); }, ismulti ? cfg.multidelay : cfg.singledelay);
            }
        });
    }

    function run() {
        var flagged = store('get');
        store('clear');

        var ques = document.querySelectorAll('.que.multichoice, .que.truefalse');
        console.log(LOG, 'questions found on page:', ques.length, Array.prototype.map.call(ques, function (q) { return q.id; }));
        ques.forEach(setup);

        if (cfg.autonext && flagged) {
            var que = document.getElementById(flagged);
            if (que && !checkButton(que)) {
                var nextbtn = document.querySelector('.mod_quiz-next-nav');
                if (nextbtn) {
                    setTimeout(function () { nextbtn.click(); }, cfg.nextdelay);
                }
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }
})();
JS;
    }
}
