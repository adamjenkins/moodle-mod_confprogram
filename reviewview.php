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
 * One completed review, read-only, for the organiser deciding on it: the filled rubric
 * (or other grading form) with every criterion and the score this reviewer gave each, so a
 * zero flagged in the decision report can be compared with the rest of that reviewer's
 * scores (MoodleMoot Japan 2027 spec, owner 2026-12-05). Opened from decisions.php.
 *
 * Gated like the decision report (mod/confprogram:decide); the reviewer's name follows the
 * same blind-review rule as the report (mod/confprogram:viewidentity).
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confprogram/lib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

use mod_confprogram\local\decision_report;
use mod_confprogram\local\identity;
use mod_confprogram\local\rubric_text;
use mod_confsubmissions\api as submissions_api;

$id = required_param('id', PARAM_INT);
$reviewid = required_param('reviewid', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'confprogram');
$confprogram = $DB->get_record('confprogram', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/confprogram:decide', $context);

// The review must belong to this instance and be completed (a placeholder row, opened but
// never submitted, has gradinginstanceid 0).
$review = $DB->get_record('confprogram_review', ['id' => $reviewid, 'confprogram' => $confprogram->id]);
if (!$review || (int) $review->gradinginstanceid === 0) {
    throw new \moodle_exception('invalidrecord', 'error', '', 'confprogram_review');
}
$submission = submissions_api::get_submission((int) $review->submissionid);
if (!$submission) {
    throw new \moodle_exception('invalidrecord', 'error', '', 'confsubmissions_submission');
}

$pageurl = new moodle_url('/mod/confprogram/reviewview.php', ['id' => $cm->id, 'reviewid' => $review->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confprogram->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('completedreview', 'mod_confprogram', format_string($submission->title)), $headinglevel);

if (identity::can_view_identity($context)) {
    $reviewer = \core_user::get_user((int) $review->reviewerid);
    $reviewerlabel = $reviewer ? fullname($reviewer) : '-';
} else {
    // The report numbers reviewers by their order in the round; use the same number here.
    $reviewerlabel = get_string('anonymousreviewer', 'mod_confprogram', 1);
    $roundreviews = array_values(\mod_confprogram\api::get_reviews_for_round(
        (int) $confprogram->id,
        (int) $review->submissionid,
        (int) $review->round
    ));
    foreach ($roundreviews as $index => $roundreview) {
        if ((int) $roundreview->id === (int) $review->id) {
            $reviewerlabel = get_string('anonymousreviewer', 'mod_confprogram', $index + 1);
        }
    }
}

$summary = [
    get_string('reviewer', 'mod_confprogram') => s($reviewerlabel),
    get_string('round', 'mod_confprogram') => (int) $review->round,
    get_string('grade', 'mod_confprogram') => $review->grade !== null ? format_float($review->grade, 2) : '-',
];
$zeroscores = decision_report::get_zero_scores($context, [$review]);
if (!empty($zeroscores[(int) $review->id])) {
    $summary[get_string('zeroscores', 'mod_confprogram')] = html_writer::span(
        s(implode(', ', $zeroscores[(int) $review->id])),
        'badge bg-danger'
    );
}
echo html_writer::start_tag('dl', ['class' => 'row']);
foreach ($summary as $label => $value) {
    echo html_writer::tag('dt', $label, ['class' => 'col-sm-3']);
    echo html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
}
echo html_writer::end_tag('dl');

// The filled grading form, read-only. render_grade() with $cangrade = true shows every
// level of every criterion with its score, the chosen level marked (the rubric's
// DISPLAY_REVIEW mode), which is what comparing a zero with the other scores needs. The
// itemid is the review row id, as in review.php.
$gradingmanager = get_grading_manager($context, 'mod_confprogram', 'review');
$method = $gradingmanager->get_active_method();
$controller = $method ? $gradingmanager->get_controller($method) : null;
$rendered = '';
if ($controller && $controller->is_form_available()) {
    rubric_text::localise_definition($controller, $context);
    $rendered = $controller->render_grade($PAGE, (int) $review->id, null, '', true);
}
echo $OUTPUT->heading(get_string('reviewscoring', 'mod_confprogram'), $headinglevel + 1);
echo $rendered !== '' ? $rendered : $OUTPUT->notification(get_string('nocriteriondetail', 'mod_confprogram'), 'info');

if ((int) $confprogram->overallfeedback && trim((string) $review->feedback) !== '') {
    echo $OUTPUT->heading(get_string('overallfeedback', 'mod_confprogram'), $headinglevel + 1);
    echo $OUTPUT->box(format_text($review->feedback, $review->feedbackformat, ['context' => $context]));
}

echo $OUTPUT->single_button(
    new moodle_url('/mod/confprogram/decisions.php', ['id' => $cm->id]),
    get_string('backtodecisionreport', 'mod_confprogram'),
    'get'
);

echo $OUTPUT->footer();
