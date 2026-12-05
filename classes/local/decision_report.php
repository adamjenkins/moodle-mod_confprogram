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

namespace mod_confprogram\local;

use mod_confprogram\api;
use mod_confsubmissions\api as submissions_api;

/**
 * Data layer behind decisions.php's table and assign.php's "resubmitted"
 * filter mode. Kept out of both page scripts so it's independently
 * unit-testable, matching this plugin's existing display_list.php/
 * grid_data.php convention.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class decision_report {
    /**
     * Decorates each submission with its current round, latest decision, and
     * this round's completed reviews -- everything decisions.php's table needs
     * per row, computed once so callers don't repeat the round/decision/review
     * lookups themselves.
     *
     * @param int $confprogramid The confprogram instance id
     * @param array $submissions Id-keyed raw submission objects
     * @return array Id-keyed \stdClass rows: ->submission, ->round, ->latestdecision, ->reviews
     */
    public static function decorate_submissions(int $confprogramid, array $submissions): array {
        $result = [];
        foreach ($submissions as $id => $submission) {
            $round = rounds::get_current_round($confprogramid, (int) $id);
            $result[$id] = (object) [
                'submission'     => $submission,
                'round'          => $round,
                'latestdecision' => rounds::get_latest_decision($confprogramid, (int) $id),
                'reviews'        => api::get_reviews_for_round($confprogramid, (int) $id, $round),
            ];
        }
        return $result;
    }

    /**
     * Filters an already-decorated set down to a single decision-status bucket.
     *
     * @param array $decorated The id-keyed output of decorate_submissions()
     * @param string $status '' or 'all' (no filter), 'none' (no decision yet), or a decision value
     * @return array The same id-keyed shape, filtered
     */
    public static function filter_by_decision_status(array $decorated, string $status): array {
        if ($status === '' || $status === 'all') {
            return $decorated;
        }

        return array_filter($decorated, function (\stdClass $row) use ($status): bool {
            if ($status === 'none') {
                return $row->latestdecision === null;
            }
            return $row->latestdecision !== null && $row->latestdecision->decision === $status;
        });
    }

    /**
     * The average of a submission's reviewer scores: the mean of the completed reviews'
     * grades, ignoring reviews with no grade. "Over <grade>" in the bulk selection means
     * this average (MoodleMoot Japan 2027 spec, decided in chat).
     *
     * @param \stdClass[] $reviews confprogram_review rows (e.g. a decorated row's ->reviews)
     * @return float|null The average, or null when no review has a grade
     */
    public static function average_grade(array $reviews): ?float {
        $grades = [];
        foreach ($reviews as $review) {
            if ($review->grade !== null) {
                $grades[] = (float) $review->grade;
            }
        }
        return $grades ? array_sum($grades) / count($grades) : null;
    }

    /**
     * The submissions "Select all over <grade>" ticks: those whose average reviewer score
     * reaches the passing grade (a passing grade of 60 passes an average of exactly 60).
     * Submissions with no graded review are never selected.
     *
     * @param array $decorated The id-keyed output of decorate_submissions()
     * @param float $passinggrade The passing grade
     * @return int[] Submission ids
     */
    public static function ids_at_or_over(array $decorated, float $passinggrade): array {
        $ids = [];
        foreach ($decorated as $id => $row) {
            $average = self::average_grade($row->reviews);
            if ($average !== null && $average >= $passinggrade) {
                $ids[] = (int) $id;
            }
        }
        return $ids;
    }

    /**
     * The criteria each review scored zero, for the report's zero-score flag. Reads the
     * filled rubric (a level worth 0 points) or marking guide (a score of 0) behind each
     * completed review's grading instance.
     *
     * @param \context $context The confprogram module context, for multilang criterion text
     * @param \stdClass[] $reviews Completed confprogram_review rows
     * @return array<int, string[]> Plain-text criterion names keyed by review id; reviews
     *     with no zero are absent
     */
    public static function get_zero_scores(\context $context, array $reviews): array {
        global $DB;

        $reviewbyinstance = [];
        foreach ($reviews as $review) {
            if (!empty($review->gradinginstanceid)) {
                $reviewbyinstance[(int) $review->gradinginstanceid] = (int) $review->id;
            }
        }
        if (!$reviewbyinstance) {
            return [];
        }

        $dbman = $DB->get_manager();
        [$insql, $params] = $DB->get_in_or_equal(array_keys($reviewbyinstance));
        $rows = [];
        if ($dbman->table_exists('gradingform_rubric_fillings')) {
            $rows = array_merge($rows, array_values($DB->get_records_sql(
                "SELECT f.id, f.instanceid, c.description, c.sortorder
                   FROM {gradingform_rubric_fillings} f
                   JOIN {gradingform_rubric_levels} l ON l.id = f.levelid
                   JOIN {gradingform_rubric_criteria} c ON c.id = f.criterionid
                  WHERE f.instanceid $insql AND l.score = 0
               ORDER BY c.sortorder, f.id",
                $params
            )));
        }
        if ($dbman->table_exists('gradingform_guide_fillings')) {
            $rows = array_merge($rows, array_values($DB->get_records_sql(
                "SELECT f.id, f.instanceid, c.shortname AS description, c.sortorder
                   FROM {gradingform_guide_fillings} f
                   JOIN {gradingform_guide_criteria} c ON c.id = f.criterionid
                  WHERE f.instanceid $insql AND f.score = 0
               ORDER BY c.sortorder, f.id",
                $params
            )));
        }

        $result = [];
        foreach ($rows as $row) {
            $reviewid = $reviewbyinstance[(int) $row->instanceid];
            $result[$reviewid][] = rubric_text::format((string) $row->description, $context);
        }
        return $result;
    }

    /**
     * Filters a raw (non-decorated) id-keyed submission set down to only
     * those whose latest decision is 'resubmit'. Shared by decisions.php's
     * "start a new round" bulk-link count and assign.php's ?resubmitted=1
     * filter mode -- both need the identical set.
     *
     * @param int $confprogramid The confprogram instance id
     * @param array $submissions Id-keyed raw submission objects
     * @return array The same id-keyed shape, filtered to resubmit-decided ones
     */
    public static function filter_resubmitted(int $confprogramid, array $submissions): array {
        $result = [];
        foreach ($submissions as $id => $submission) {
            $latest = rounds::get_latest_decision($confprogramid, (int) $id);
            if ($latest !== null && $latest->decision === 'resubmit') {
                $result[$id] = $submission;
            }
        }
        return $result;
    }

    /**
     * Records the same decision for every valid submission in a batch,
     * re-verifying instance membership and unvetted-exclusion per id. Unvetted
     * ids are skipped: they are accepted automatically and take no decision. An invalid
     * id in the batch is silently skipped, not an error -- a stale or crafted
     * id must never abort the whole batch or leak which ids were valid,
     * mirroring assign.php's existing assigngroup bulk handler.
     *
     * @param int $confprogramid The confprogram instance id
     * @param int $confsubmissionsinstanceid The confsubmissions instance this confprogram vets
     * @param array $submissionids The submitted batch of ids (untrusted)
     * @param string $decision One of accept/reject/resubmit/waitlist
     * @param array $unvettedids submissionids still awaiting vetting, to exclude
     * @param int $userid The user recording the decision
     * @return int How many submissions actually got a decision recorded
     */
    public static function apply_bulk_decision(
        int $confprogramid,
        int $confsubmissionsinstanceid,
        array $submissionids,
        string $decision,
        array $unvettedids,
        int $userid
    ): int {
        if (!in_array($decision, ['accept', 'reject', 'resubmit', 'waitlist'], true)) {
            return 0;
        }

        $count = 0;
        foreach (self::get_bulk_targets($confprogramid, $confsubmissionsinstanceid, $submissionids, $unvettedids) as $target) {
            $submissionid = (int) $target->submission->id;
            $round = rounds::get_current_round($confprogramid, $submissionid);
            api::record_decision($confprogramid, $submissionid, $decision, $round, $userid);
            $count++;
        }

        return $count;
    }

    /**
     * The no-JavaScript bulk confirmation: every submission the decision will change, with
     * its current status and the new decision, in a box that scrolls when the list is long,
     * then "Do you wish to continue?" with Continue (posts the batch again with
     * bulkconfirmed=1) and Cancel (back to the report). The dialog in decisions.js shows the
     * same list.
     *
     * @param \stdClass[] $targets get_bulk_targets() rows, at least one
     * @param string $decision One of accept/reject/resubmit/waitlist
     * @param \moodle_url $action Where Continue posts (decisions.php)
     * @param array $hidden Extra fields to carry (id and the report filters)
     * @param \moodle_url $cancelurl Where Cancel goes
     * @return string HTML
     */
    public static function render_bulk_confirmation(
        array $targets,
        string $decision,
        \moodle_url $action,
        array $hidden,
        \moodle_url $cancelurl
    ): string {
        global $OUTPUT;

        $count = count($targets);
        $decisionlabel = get_string('decision_' . $decision, 'mod_confprogram');
        $stringkey = ($decision === 'resubmit' ? 'confirmbulkdecisionresubmit' : 'confirmbulkdecision')
            . ($count === 1 ? 'one' : '');
        $intro = get_string(
            $stringkey,
            'mod_confprogram',
            $decision === 'resubmit' ? $count : (object) ['decision' => $decisionlabel, 'count' => $count]
        );
        // The stronger Resubmit warning stays: its emails go at once.
        $html = $OUTPUT->notification($intro, $decision === 'resubmit' ? 'warning' : 'info', false);

        $table = new \html_table();
        $table->head = [
            get_string('title', 'mod_confsubmissions'),
            get_string('bulkcurrentstatus', 'mod_confprogram'),
            get_string('bulknewdecision', 'mod_confprogram'),
        ];
        $table->attributes['class'] = 'generaltable mb-0';
        foreach ($targets as $target) {
            $table->data[] = [
                format_string($target->submission->title),
                $target->latestdecision
                    ? get_string('lastdecision', 'mod_confprogram', [
                        'decision' => get_string('decision_' . $target->latestdecision->decision, 'mod_confprogram'),
                        'round'    => $target->latestdecision->round,
                    ])
                    : get_string('nodecisionyet', 'mod_confprogram'),
                $decisionlabel,
            ];
        }
        $html .= \html_writer::div(\html_writer::table($table), 'mod_confprogram-bulk-list mb-3', ['tabindex' => 0]);
        $html .= \html_writer::tag('p', get_string('bulkcontinue', 'mod_confprogram'), ['class' => 'fw-bold']);

        $html .= \html_writer::start_tag('form', ['method' => 'post', 'action' => $action->out_omit_querystring()]);
        $fields = $hidden + [
            'sesskey'           => sesskey(),
            'applybulkdecision' => 1,
            'bulkconfirmed'     => 1,
            'bulkdecision'      => $decision,
        ];
        foreach ($fields as $name => $value) {
            $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
        foreach ($targets as $target) {
            $html .= \html_writer::empty_tag('input', [
                'type'  => 'hidden',
                'name'  => 'submissionids[]',
                'value' => $target->submission->id,
            ]);
        }
        $html .= \html_writer::tag('button', get_string('continue'), ['type' => 'submit', 'class' => 'btn btn-primary me-2']);
        $html .= \html_writer::link($cancelurl, get_string('cancel'), ['class' => 'btn btn-secondary']);
        $html .= \html_writer::end_tag('form');

        return $html;
    }

    /**
     * The submissions a bulk decision would change, each with its latest decision, by the
     * same rules apply_bulk_decision() applies: in this instance, not unvetted, each id
     * once. The bulk confirmation (decisions.php without JavaScript) lists exactly these.
     *
     * @param int $confprogramid The confprogram instance id
     * @param int $confsubmissionsinstanceid The confsubmissions instance this confprogram vets
     * @param array $submissionids The submitted batch of ids (untrusted)
     * @param array $unvettedids submissionids flagged unvetted in this instance
     * @return \stdClass[] Rows with ->submission and ->latestdecision (null if undecided)
     */
    public static function get_bulk_targets(
        int $confprogramid,
        int $confsubmissionsinstanceid,
        array $submissionids,
        array $unvettedids
    ): array {
        $unvettedids = array_map('intval', $unvettedids);

        $targets = [];
        foreach ($submissionids as $submissionid) {
            $submissionid = (int) $submissionid;
            if (isset($targets[$submissionid]) || in_array($submissionid, $unvettedids, true)) {
                continue;
            }
            $submission = submissions_api::get_submission($submissionid);
            if (!$submission || (int) $submission->confsubmissions !== $confsubmissionsinstanceid) {
                continue;
            }
            $targets[$submissionid] = (object) [
                'submission'     => $submission,
                'latestdecision' => rounds::get_latest_decision($confprogramid, $submissionid),
            ];
        }

        return array_values($targets);
    }

    /**
     * Records one decision for one submission: decisions.php's per-row "Save decision"
     * handler. Unvetted submissions are refused: since the MoodleMoot Japan 2027 spec
     * (owner, 2026-12-05) they are accepted automatically and never appear in the decision
     * report (see api::is_accepted()), so there is no decision to make. (From 0.1.4 until
     * then an organiser recorded their Accept here.) Instance membership is still
     * re-verified, so a crafted id from another course is refused.
     *
     * @param int $confprogramid The confprogram instance id
     * @param int $confsubmissionsinstanceid The confsubmissions instance this confprogram vets
     * @param int $submissionid The submission to decide (untrusted)
     * @param string $decision One of accept/reject/resubmit/waitlist
     * @param array $unvettedids submissionids flagged unvetted in this instance
     * @param int $userid The user recording the decision
     * @return bool Whether a decision was recorded
     */
    public static function apply_single_decision(
        int $confprogramid,
        int $confsubmissionsinstanceid,
        int $submissionid,
        string $decision,
        array $unvettedids,
        int $userid
    ): bool {
        if (!in_array($decision, ['accept', 'reject', 'resubmit', 'waitlist'], true)) {
            return false;
        }
        if (in_array($submissionid, array_map('intval', $unvettedids), true)) {
            return false;
        }

        $submission = submissions_api::get_submission($submissionid);
        if (!$submission || (int) $submission->confsubmissions !== $confsubmissionsinstanceid) {
            return false;
        }

        $round = rounds::get_current_round($confprogramid, $submissionid);
        api::record_decision($confprogramid, $submissionid, $decision, $round, $userid);
        return true;
    }
}
