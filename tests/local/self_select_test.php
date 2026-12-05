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

declare(strict_types=1);

namespace mod_confprogram\local;

use advanced_testcase;
use mod_confprogram\api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for reviewer self-select allocation (MoodleMoot Japan 2027 spec): the list, the
 * cap of reviewers needed per submission, and the server-side refusals.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(self_select::class)]
final class self_select_test extends advanced_testcase {
    /** @var \stdClass The confprogram record */
    private \stdClass $confprogram;

    /** @var int The confsubmissions instance id */
    private int $confsubmissionsid;

    /**
     * A self-select instance needing two reviewers per submission.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
            'allocationmethod'    => self_select::METHOD_SELFSELECT,
            'reviewersneeded'     => 2,
        ]);
        $this->confprogram = $DB->get_record('confprogram', ['id' => $confprogram->id], '*', MUST_EXIST);
        $this->confsubmissionsid = (int) $confsubmissions->id;
    }

    /**
     * A submission by a fresh user.
     *
     * @param string $status Its status
     * @return int The submission id
     */
    private function create_submission(string $status = 'submitted'): int {
        global $DB;

        return (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $this->confsubmissionsid,
            'userid'          => $this->getDataGenerator()->create_user()->id,
            'title'           => 'Self-select Talk',
            'abstract'        => 'Abstract.',
            'status'          => $status,
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
    }

    /**
     * The defaults: a new instance is manual with two reviewers needed.
     */
    public function test_defaults_are_manual_and_two(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $instance = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $cm->id,
        ]);
        $record = $DB->get_record('confprogram', ['id' => $instance->id]);

        $this->assertFalse(self_select::is_enabled($record));
        $this->assertSame(2, self_select::reviewers_needed($record));
        $this->assertSame(self_select::RESULT_UNAVAILABLE, self_select::select(
            $record,
            (int) $confsubmissions->id,
            $this->create_submission(),
            (int) $this->getDataGenerator()->create_user()->id
        ));
    }

    /**
     * Two reviewers fill a submission that needs two; the third is refused, the submission
     * drops out of the third reviewer's list, and only two assignments exist.
     */
    public function test_submission_closes_once_it_has_enough_reviewers(): void {
        global $DB;

        $submissionid = $this->create_submission();
        [$first, $second, $third] = [
            $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user(),
        ];

        $open = self_select::get_open_submissions($this->confprogram, $this->confsubmissionsid, (int) $third->id);
        $this->assertSame([$submissionid], array_map(static fn($row): int => (int) $row->submission->id, $open));
        $this->assertSame(0, $open[0]->reviewercount);

        $this->assertSame(
            self_select::RESULT_OK,
            self_select::select($this->confprogram, $this->confsubmissionsid, $submissionid, (int) $first->id)
        );
        $open = self_select::get_open_submissions($this->confprogram, $this->confsubmissionsid, (int) $third->id);
        $this->assertSame(1, $open[0]->reviewercount);
        // The reviewer who took it no longer sees it in the list: it is in their queue.
        $this->assertSame([], self_select::get_open_submissions($this->confprogram, $this->confsubmissionsid, (int) $first->id));

        $this->assertSame(
            self_select::RESULT_OK,
            self_select::select($this->confprogram, $this->confsubmissionsid, $submissionid, (int) $second->id)
        );
        $this->assertSame([], self_select::get_open_submissions($this->confprogram, $this->confsubmissionsid, (int) $third->id));
        $this->assertSame(
            self_select::RESULT_FULL,
            self_select::select($this->confprogram, $this->confsubmissionsid, $submissionid, (int) $third->id)
        );

        $this->assertSame(2, $DB->count_records('confprogram_assignment', ['submissionid' => $submissionid]));
        $this->assertSame(2, $DB->count_records('confprogram_assignment', ['submissionid' => $submissionid, 'selfselected' => 1]));
        $this->assertContains(
            $submissionid,
            api::get_assigned_submission_ids_for_user((int) $this->confprogram->id, (int) $first->id)
        );
    }

    /**
     * The race: two reviewers pass the "is there room" check for the last place at the same
     * moment. The later insert must not hold a place beyond the number needed, so select()
     * removes it again. Simulated by inserting the competing row between the check and the
     * place test, which is what holds_place() decides on.
     */
    public function test_race_for_the_last_place_keeps_the_cap(): void {
        global $DB;

        $submissionid = $this->create_submission();
        $confprogramid = (int) $this->confprogram->id;
        [$a, $b, $c] = [
            $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user(),
        ];
        api::assign_reviewer($confprogramid, $submissionid, (int) $a->id, true);
        // B and C both saw one place left; both inserts land.
        $bid = api::assign_reviewer($confprogramid, $submissionid, (int) $b->id, true);
        $cid = api::assign_reviewer($confprogramid, $submissionid, (int) $c->id, true);

        $this->assertTrue(self_select::holds_place($confprogramid, $submissionid, $bid, 2));
        $this->assertFalse(self_select::holds_place($confprogramid, $submissionid, $cid, 2));
        $this->assertSame(3, $DB->count_records('confprogram_assignment', ['submissionid' => $submissionid]));
    }

    /**
     * Unvetted, withdrawn, decided and other-instance submissions are never offered and are
     * refused on the server; a Resubmit decision keeps a submission open.
     */
    public function test_only_open_submissions_are_offered(): void {
        $reviewer = $this->getDataGenerator()->create_user();
        $decider = $this->getDataGenerator()->create_user();
        $confprogramid = (int) $this->confprogram->id;

        $unvetted = $this->create_submission();
        api::set_unvetted($confprogramid, $unvetted, (int) $decider->id);
        $withdrawn = $this->create_submission('withdrawn');
        $accepted = $this->create_submission();
        api::record_decision($confprogramid, $accepted, 'accept', 1, (int) $decider->id);
        $resubmit = $this->create_submission();
        api::record_decision($confprogramid, $resubmit, 'resubmit', 1, (int) $decider->id);

        $offered = array_map(
            static fn($row): int => (int) $row->submission->id,
            self_select::get_open_submissions($this->confprogram, $this->confsubmissionsid, (int) $reviewer->id)
        );
        $this->assertSame([$resubmit], $offered);

        foreach ([$unvetted, $withdrawn, $accepted] as $submissionid) {
            $this->assertSame(
                self_select::RESULT_UNAVAILABLE,
                self_select::select($this->confprogram, $this->confsubmissionsid, $submissionid, (int) $reviewer->id)
            );
        }
        // A submission from another confsubmissions instance.
        $this->assertSame(
            self_select::RESULT_UNAVAILABLE,
            self_select::select($this->confprogram, $this->confsubmissionsid + 1000, $resubmit, (int) $reviewer->id)
        );
    }
}
