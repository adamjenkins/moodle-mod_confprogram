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
 * Reviewer self-select allocation (MoodleMoot Japan 2027 spec, owner 2026-12-05): with the
 * instance's allocationmethod set to 'selfselect', a reviewer sees the submissions that still
 * need reviewers and picks the ones they want to review. A submission closes to
 * self-selection once it has confprogram.reviewersneeded reviewers ("Self-select closes a
 * submission once it has enough reviewers", decided in chat), and a reviewer can never pick
 * a submission they present on (see conflict).
 *
 * Every rule is checked again in select() on the server; the list is only a view of it. Two
 * reviewers taking the last place at the same moment are serialised by a lock per
 * submission, and the count is checked again after the insert, so a submission never ends
 * up with more self-selected reviewers than it needs even where locking is unavailable.
 *
 * Manual allocation is untouched: an organiser can still assign anyone on assign.php in
 * either mode, past the number needed.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class self_select {
    /** @var string Manual allocation (the behaviour before self-select existed). */
    public const METHOD_MANUAL = 'manual';

    /** @var string Reviewer self-select allocation. */
    public const METHOD_SELFSELECT = 'selfselect';

    /** @var string select() result: the reviewer is now assigned. */
    public const RESULT_OK = 'ok';

    /** @var string select() result: the submission already has the reviewers it needs. */
    public const RESULT_FULL = 'full';

    /** @var string select() result: the reviewer is a presenter on the submission. */
    public const RESULT_PRESENTER = 'presenter';

    /** @var string select() result: not open to self-selection (wrong instance, unvetted, decided...). */
    public const RESULT_UNAVAILABLE = 'unavailable';

    /** @var string select() result: another reviewer is choosing the same submission right now. */
    public const RESULT_BUSY = 'busy';

    /**
     * Whether an instance uses reviewer self-select.
     *
     * @param \stdClass $confprogram The confprogram record
     * @return bool
     */
    public static function is_enabled(\stdClass $confprogram): bool {
        return ($confprogram->allocationmethod ?? self::METHOD_MANUAL) === self::METHOD_SELFSELECT;
    }

    /**
     * How many reviewers each submission needs (at least 1).
     *
     * @param \stdClass $confprogram The confprogram record
     * @return int
     */
    public static function reviewers_needed(\stdClass $confprogram): int {
        return max(1, (int) ($confprogram->reviewersneeded ?? 2));
    }

    /**
     * The distinct users assigned to review a submission: direct assignments plus members of
     * assigned reviewer groups.
     *
     * @param int $confprogramid The confprogram instance id
     * @param int $submissionid The mod_confsubmissions confsubmissions_submission id
     * @return int[] User ids
     */
    public static function get_reviewer_ids(int $confprogramid, int $submissionid): array {
        $userids = [];
        foreach (api::get_assignments($confprogramid, $submissionid) as $assignment) {
            if (!empty($assignment->reviewerid)) {
                $userids[(int) $assignment->reviewerid] = (int) $assignment->reviewerid;
            } else if (!empty($assignment->reviewergroupid)) {
                foreach (groups_get_members((int) $assignment->reviewergroupid, 'u.id') as $member) {
                    $userids[(int) $member->id] = (int) $member->id;
                }
            }
        }
        return array_values($userids);
    }

    /**
     * The submissions a reviewer may still choose, each with its reviewer count: in this
     * instance's call, not withdrawn, not unvetted, not decided (a Resubmit decision keeps it
     * open), not already assigned to this reviewer, not one they present on, and short of the
     * reviewers it needs.
     *
     * @param \stdClass $confprogram The confprogram record
     * @param int $confsubmissionsid The mod_confsubmissions instance id this confprogram vets
     * @param int $userid The reviewer
     * @return \stdClass[] Rows with ->submission and ->reviewercount, in submission order
     */
    public static function get_open_submissions(\stdClass $confprogram, int $confsubmissionsid, int $userid): array {
        global $DB;

        $confprogramid = (int) $confprogram->id;
        $needed = self::reviewers_needed($confprogram);

        $submissions = submissions_api::get_submissions_for_instance($confsubmissionsid);
        $unvetted = $DB->get_fieldset_select('confprogram_unvetted', 'submissionid', 'confprogram = ?', [$confprogramid]);
        foreach ($unvetted as $submissionid) {
            unset($submissions[(int) $submissionid]);
        }
        $submissions = array_filter($submissions, static fn($s): bool => $s->status !== 'withdrawn');
        if (!$submissions) {
            return [];
        }

        $latest = rounds::get_latest_decisions($confprogramid, array_keys($submissions));
        $mine = api::get_assigned_submission_ids_for_user($confprogramid, $userid, false);
        $presenting = conflict::filter_presenter_submissions($userid, array_keys($submissions));

        $rows = [];
        foreach ($submissions as $submissionid => $submission) {
            $submissionid = (int) $submissionid;
            $decision = $latest[$submissionid] ?? null;
            if ($decision !== null && $decision->decision !== 'resubmit') {
                continue;
            }
            if (in_array($submissionid, $mine, true) || in_array($submissionid, $presenting, true)) {
                continue;
            }
            $count = count(self::get_reviewer_ids($confprogramid, $submissionid));
            if ($count >= $needed) {
                continue;
            }
            $rows[] = (object) ['submission' => $submission, 'reviewercount' => $count];
        }

        return $rows;
    }

    /**
     * Assigns a reviewer to a submission they chose, re-checking every rule on the server.
     *
     * @param \stdClass $confprogram The confprogram record
     * @param int $confsubmissionsid The mod_confsubmissions instance id this confprogram vets
     * @param int $submissionid The chosen submission (untrusted)
     * @param int $userid The reviewer
     * @return string One of the RESULT_* constants
     */
    public static function select(\stdClass $confprogram, int $confsubmissionsid, int $submissionid, int $userid): string {
        global $DB;

        $confprogramid = (int) $confprogram->id;
        if (!self::is_enabled($confprogram) || $confprogram->phase !== 'review') {
            return self::RESULT_UNAVAILABLE;
        }

        $submission = submissions_api::get_submission($submissionid);
        if (!$submission || (int) $submission->confsubmissions !== $confsubmissionsid || $submission->status === 'withdrawn') {
            return self::RESULT_UNAVAILABLE;
        }
        if ($DB->record_exists('confprogram_unvetted', ['confprogram' => $confprogramid, 'submissionid' => $submissionid])) {
            return self::RESULT_UNAVAILABLE;
        }
        $decision = rounds::get_latest_decision($confprogramid, $submissionid);
        if ($decision !== null && $decision->decision !== 'resubmit') {
            return self::RESULT_UNAVAILABLE;
        }
        if (conflict::is_presenter($userid, $submissionid)) {
            return self::RESULT_PRESENTER;
        }
        if (api::is_user_assigned($confprogramid, $submissionid, $userid)) {
            // Already theirs: nothing to do, and not a refusal.
            return self::RESULT_OK;
        }

        $needed = self::reviewers_needed($confprogram);
        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_confprogram_selfselect');
        $lock = $lockfactory->get_lock('submission_' . $submissionid, 5);
        if (!$lock) {
            return self::RESULT_BUSY;
        }

        try {
            if (count(self::get_reviewer_ids($confprogramid, $submissionid)) >= $needed) {
                return self::RESULT_FULL;
            }

            $assignmentid = api::assign_reviewer($confprogramid, $submissionid, $userid, true);

            // Second guard, for sites whose lock factory does not serialise across servers:
            // the self-selected rows beyond the number needed, by id, lose their place.
            if (!self::holds_place($confprogramid, $submissionid, $assignmentid, $needed)) {
                $DB->delete_records('confprogram_assignment', ['id' => $assignmentid, 'confprogram' => $confprogramid]);
                return self::RESULT_FULL;
            }
        } finally {
            $lock->release();
        }

        return self::RESULT_OK;
    }

    /**
     * Whether a just-inserted self-selected assignment is within the number needed, counting
     * every reviewer who was there before it (organiser-assigned ones included) first.
     *
     * @param int $confprogramid The confprogram instance id
     * @param int $submissionid The submission
     * @param int $assignmentid The new confprogram_assignment id
     * @param int $needed Reviewers needed
     * @return bool
     */
    public static function holds_place(int $confprogramid, int $submissionid, int $assignmentid, int $needed): bool {
        global $DB;

        $earlier = $DB->get_records_select(
            'confprogram_assignment',
            'confprogram = ? AND submissionid = ? AND id < ?',
            [$confprogramid, $submissionid, $assignmentid]
        );
        $userids = [];
        foreach ($earlier as $assignment) {
            if (!empty($assignment->reviewerid)) {
                $userids[(int) $assignment->reviewerid] = true;
            } else if (!empty($assignment->reviewergroupid)) {
                foreach (groups_get_members((int) $assignment->reviewergroupid, 'u.id') as $member) {
                    $userids[(int) $member->id] = true;
                }
            }
        }

        return count($userids) < $needed;
    }
}
