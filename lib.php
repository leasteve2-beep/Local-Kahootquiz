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
 * Library callbacks for local_kahootquiz.
 *
 * @package     local_kahootquiz
 * @copyright   2026 itslearning365
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Adds the "Kahoot-style display" checkbox to the quiz settings form.
 *
 * This callback is invoked by moodleform_mod for EVERY activity type's
 * edit form, so we must check modulename and bail out early otherwise.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function local_kahootquiz_coursemodule_standard_elements($formwrapper, $mform) {
    $cm = $formwrapper->get_current();
    if (empty($cm->modulename) || $cm->modulename !== 'quiz') {
        return;
    }

    $mform->addElement('header', 'local_kahootquiz_header', get_string('pluginname', 'local_kahootquiz'));
    $mform->addElement(
        'advcheckbox',
        'local_kahootquiz_enabled',
        get_string('enablekahootmode', 'local_kahootquiz'),
        get_string('enablekahootmode_desc', 'local_kahootquiz')
    );
    $mform->setType('local_kahootquiz_enabled', PARAM_INT);
    $mform->setDefault('local_kahootquiz_enabled', 0);
    $mform->addHelpButton('local_kahootquiz_enabled', 'enablekahootmode', 'local_kahootquiz');

    $mform->addElement(
        'advcheckbox',
        'local_kahootquiz_autocheck',
        get_string('autocheck', 'local_kahootquiz'),
        get_string('autocheck_desc', 'local_kahootquiz')
    );
    $mform->setType('local_kahootquiz_autocheck', PARAM_INT);
    $mform->setDefault('local_kahootquiz_autocheck', 0);
    $mform->addHelpButton('local_kahootquiz_autocheck', 'autocheck', 'local_kahootquiz');
    $mform->hideIf('local_kahootquiz_autocheck', 'local_kahootquiz_enabled', 'notchecked');

    $mform->addElement(
        'advcheckbox',
        'local_kahootquiz_autonext',
        get_string('autonext', 'local_kahootquiz'),
        get_string('autonext_desc', 'local_kahootquiz')
    );
    $mform->setType('local_kahootquiz_autonext', PARAM_INT);
    $mform->setDefault('local_kahootquiz_autonext', 0);
    $mform->addHelpButton('local_kahootquiz_autonext', 'autonext', 'local_kahootquiz');
    $mform->hideIf('local_kahootquiz_autonext', 'local_kahootquiz_enabled', 'notchecked');

    // Pre-populate with stored values when editing an existing quiz.
    // NOTE: on this "current" form-data object the course module id is
    // exposed as ->coursemodule, NOT ->id (->id isn't reliably set here).
    // Using ->id was the bug: it made this block a no-op, so the checkbox
    // always rendered back at its hardcoded default regardless of what
    // was actually saved in local_kahootquiz.
    if (!empty($cm->coursemodule)) {
        global $DB;
        $existing = $DB->get_record('local_kahootquiz', ['cmid' => $cm->coursemodule]);
        if ($existing) {
            $mform->setDefault('local_kahootquiz_enabled', $existing->enabled);
            $mform->setDefault('local_kahootquiz_autocheck', $existing->autocheck);
            $mform->setDefault('local_kahootquiz_autonext', $existing->autonext);
        }
    }
}

/**
 * Persists the checkbox values once the course module has been saved, and
 * — when Kahoot mode is enabled — forces two related quiz settings that
 * make sense for Kahoot-style delivery:
 *   1. Question behaviour = immediate feedback.
 *   2. Review options, "During the attempt" column = only "Whether
 *      correct" checked (everything else in that column unchecked).
 * These are re-applied every time the quiz is saved while enabled — so if
 * a teacher manually changes behaviour/review options later while Kahoot
 * mode stays checked, it gets reset back on next save. That's a deliberate
 * choice (keeps the "Kahoot-style" settings internally consistent) rather
 * than a one-time default; worth knowing if it ever seems to "undo" a
 * manual change.
 *
 * Note: this changes the quiz table directly via update_record() after
 * the normal save has already completed, rather than through quiz's own
 * update_instance() path — so it won't retroactively affect any attempts
 * already in progress (question behaviour is fixed per-attempt at start
 * time), and it bypasses whatever event/logging side effects the normal
 * quiz save path would have triggered for these two fields specifically.
 *
 * Fired after add/update_moduleinfo, so $data->coursemodule/$data->instance
 * are guaranteed set.
 *
 * @param stdClass $data data submitted from the module settings form
 * @param stdClass $course course object
 * @return stdClass unmodified $data (required by the callback contract)
 */
function local_kahootquiz_coursemodule_edit_post_actions($data, $course) {
    if (empty($data->modulename) || $data->modulename !== 'quiz') {
        return $data;
    }

    global $DB;
    $enabled = !empty($data->local_kahootquiz_enabled) ? 1 : 0;
    $autocheck = !empty($data->local_kahootquiz_autocheck) ? 1 : 0;
    $autonext = !empty($data->local_kahootquiz_autonext) ? 1 : 0;
    $existing = $DB->get_record('local_kahootquiz', ['cmid' => $data->coursemodule]);

    $record = new stdClass();
    $record->cmid = $data->coursemodule;
    $record->enabled = $enabled;
    $record->autocheck = $autocheck;
    $record->autonext = $autonext;
    $record->timemodified = time();

    if ($existing) {
        $record->id = $existing->id;
        $DB->update_record('local_kahootquiz', $record);
    } else {
        $DB->insert_record('local_kahootquiz', $record);
    }

    if ($enabled && !empty($data->instance)) {
        $quiz = $DB->get_record('quiz', ['id' => $data->instance]);
        if ($quiz) {
            // Bit values from mod_quiz_display_options / mod_quiz_admin_review_setting.
            $during = 0x10000;

            $quiz->preferredbehaviour = 'immediatefeedback';
            $quiz->reviewcorrectness = $quiz->reviewcorrectness | $during;
            $quiz->reviewattempt = $quiz->reviewattempt & ~$during;
            $quiz->reviewmarks = $quiz->reviewmarks & ~$during;
            $quiz->reviewspecificfeedback = $quiz->reviewspecificfeedback & ~$during;
            $quiz->reviewgeneralfeedback = $quiz->reviewgeneralfeedback & ~$during;
            $quiz->reviewrightanswer = $quiz->reviewrightanswer & ~$during;
            $quiz->reviewoverallfeedback = $quiz->reviewoverallfeedback & ~$during;

            $DB->update_record('quiz', $quiz);

            // Unlike the fields above, "questions per page" is NOT forced
            // automatically. Fixing it properly for an EXISTING quiz means
            // repaginating quiz_slots (a structural change to the quiz's
            // actual layout), not just flipping a flag — too invasive to
            // do silently behind the teacher's back. Warn instead and let
            // them fix it deliberately via the quiz's own Repaginate control.
            if (($autocheck || $autonext) && (int) $quiz->questionsperpage !== 1) {
                \core\notification::warning(get_string('warnquestionsperpage', 'local_kahootquiz'));
            }
        }
    }

    return $data;
}

/**
 * NOTE: activation logic previously lived here as
 * local_kahootquiz_before_standard_html_head(). That legacy callback was
 * deprecated in Moodle 4.4 in favour of the Hooks API
 * (\core\hook\output\before_standard_head_html_generation) — a compatibility
 * shim is supposed to keep old-style callbacks working, but it wasn't firing
 * reliably here, so the logic has moved to classes/hook_callbacks.php +
 * db/hooks.php, which is the correct approach for a 4.5+-only site anyway.
 */
