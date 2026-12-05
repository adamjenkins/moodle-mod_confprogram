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

use mod_confsubmissions\api as submissions_api;

/**
 * Presenter conflict of interest: a user listed as a presenter on a submission, co-authors
 * included, may never review it (MoodleMoot Japan 2027 spec, owner 2026-12-05).
 *
 * A user is a presenter on a submission when any of these holds:
 * - they are its submitter (confsubmissions_submission.userid);
 * - a speaker row is linked to their account (confsubmissions_speaker.userid);
 * - a manually entered speaker (no linked account) has their email address, compared
 *   case-insensitively after trimming.
 * A manual speaker entered with a name only cannot be matched to an account, so it never
 * blocks anyone: there is nothing reliable to compare.
 *
 * Every allocation path (self-select, manual assign.php, group assignment) and the review
 * page itself ask this class, so the rule holds on the server whatever the UI shows.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class conflict {
    /**
     * Whether a user is listed as a presenter on a submission.
     *
     * @param int $userid The user id
     * @param int $submissionid The mod_confsubmissions confsubmissions_submission id
     * @return bool
     */
    public static function is_presenter(int $userid, int $submissionid): bool {
        return in_array($submissionid, self::filter_presenter_submissions($userid, [$submissionid]), true);
    }

    /**
     * Of a list of submissions, the ones a user is listed on as a presenter, in two queries.
     *
     * @param int $userid The user id
     * @param int[] $submissionids The mod_confsubmissions confsubmissions_submission ids
     * @return int[] The subset the user presents on
     */
    public static function filter_presenter_submissions(int $userid, array $submissionids): array {
        $submissionids = array_values(array_unique(array_map('intval', $submissionids)));
        if (!$submissionids || $userid <= 0) {
            return [];
        }

        $user = \core_user::get_user($userid, 'id, email');
        $email = $user ? self::normalise_email((string) $user->email) : '';

        $result = [];
        foreach (submissions_api::get_submissions($submissionids) as $submission) {
            if ((int) $submission->userid === $userid) {
                $result[(int) $submission->id] = (int) $submission->id;
            }
        }
        foreach (submissions_api::get_speakers_for_submissions($submissionids) as $submissionid => $speakers) {
            foreach ($speakers as $speaker) {
                $linked = !empty($speaker->userid) && (int) $speaker->userid === $userid;
                $byemail = empty($speaker->userid) && $email !== ''
                    && self::normalise_email((string) ($speaker->email ?? '')) === $email;
                if ($linked || $byemail) {
                    $result[(int) $submissionid] = (int) $submissionid;
                    break;
                }
            }
        }

        return array_values(array_intersect($submissionids, $result));
    }

    /**
     * Lower-cased, trimmed email address for comparison.
     *
     * @param string $email The address
     * @return string
     */
    private static function normalise_email(string $email): string {
        return \core_text::strtolower(trim($email));
    }
}
