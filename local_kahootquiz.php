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
 * Language strings for local_kahootquiz.
 *
 * @package     local_kahootquiz
 * @copyright   2026 itslearning365
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Kahoot-style quiz display';
$string['enablekahootmode'] = 'Kahoot-style display';
$string['enablekahootmode_desc'] = 'Show multiple choice and true/false answers as a coloured grid of buttons instead of radio buttons/checkboxes';
$string['enablekahootmode_help'] = 'When enabled, multiple choice and true/false questions in this quiz are displayed as a grid of coloured buttons, each labelled with a letter (A, B, C...) instead of the standard radio button or checkbox list. Answer images, shuffling and all other question behaviour are unaffected — this only changes the visual presentation.

Enabling this also sets the quiz\'s question behaviour to "Immediate feedback" and its "During the attempt" review options to show only "Whether correct" — both are reapplied every time the quiz is saved while this is checked.';
$string['autocheck'] = 'Automatically check response';
$string['autocheck_desc'] = 'Check the answer automatically as soon as an option is selected, without waiting for the student to click Check';
$string['autocheck_help'] = 'When enabled, selecting an answer immediately submits it for checking — the student doesn\'t need to click the Check button separately. For single-answer and true/false questions this happens on the first selection. For multiple-answer questions it happens once the student has selected as many options as there are correct answers. Works best with "One question per page", since checking submits the whole page\'s answers together.';
$string['autonext'] = 'Automatically move to next question';
$string['autonext_desc'] = 'Move to the next question automatically a couple of seconds after the answer is checked';
$string['autonext_help'] = 'When enabled, after a question has been checked (and the correct/incorrect feedback briefly shown), the quiz automatically advances to the next question without the student needing to click Next.';
$string['choosenanswer'] = 'Choose 1 answer';
$string['choosenanswers'] = 'Choose {$a} answers';
$string['warnquestionsperpage'] = 'Auto-check and auto-next work best with "New page: Every question" in Layout — this quiz currently shows more than one question per page. You can fix this via Quiz administration > Edit quiz > Repaginate.';
$string['privacy:metadata'] = 'The local Kahoot quiz plugin does not store any personal data. It only stores display preferences (enabled/disabled, autocheck, autonext) against a quiz course module.';
