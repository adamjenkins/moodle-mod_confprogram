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

    /**
     * Give back (follow-up 1): a reviewer returns a submission they took, before reviewing
     * it. The place is freed and the submission is offered again; the unfinished rubric the
     * form created (placeholder review row, incomplete grading instance, its fillings) goes.
     */
    public function test_give_back_frees_the_place_and_discards_the_draft(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        // The rubric generator must run as a user.
        $this->setAdminUser();

        $confprogramid = (int) $this->confprogram->id;
        $submissionid = $this->create_submission();
        [$reviewer, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $this->assertSame(
            self_select::RESULT_OK,
            self_select::select($this->confprogram, $this->confsubmissionsid, $submissionid, (int) $reviewer->id)
        );

        // What opening the review form leaves behind, with a rubric half filled in.
        $cm = get_coursemodule_from_instance('confprogram', $confprogramid);
        $context = \context_module::instance($cm->id);
        /** @var \gradingform_rubric_generator $rubricgenerator */
        $rubricgenerator = $this->getDataGenerator()->get_plugin_generator('gradingform_rubric');
        $controller = $rubricgenerator->get_test_rubric($context, 'mod_confprogram', 'review');
        $reviewid = api::upsert_review($confprogramid, $submissionid, (int) $reviewer->id, 1, 0, null);
        $instance = $controller->get_or_create_instance(0, (int) $reviewer->id, $reviewid);
        $instance->update($rubricgenerator->get_test_form_data($controller, $reviewid, 1.0, 'Draft', 0.0, ''));
        $instanceid = (int) $instance->get_id();
        $this->assertTrue($DB->record_exists('gradingform_rubric_fillings', ['instanceid' => $instanceid]));

        $this->assertSame(
            self_select::RESULT_RETURNED,
            self_select::give_back($this->confprogram, $this->confsubmissionsid, $submissionid, (int) $reviewer->id)
        );

        $this->assertFalse($DB->record_exists('confprogram_assignment', ['submissionid' => $submissionid]));
        $this->assertFalse($DB->record_exists('confprogram_review', ['id' => $reviewid]));
        $this->assertFalse($DB->record_exists('grading_instances', ['id' => $instanceid]));
        $this->assertFalse($DB->record_exists('gradingform_rubric_fillings', ['instanceid' => $instanceid]));
        $offered = self_select::get_open_submissions($this->confprogram, $this->confsubmissionsid, (int) $other->id);
        $this->assertSame([$submissionid], array_map(static fn($row): int => (int) $row->submission->id, $offered));
        $this->assertSame(0, $offered[0]->reviewercount);
    }

    /**
     * Give back is refused once the review for the current round is complete, for an
     * organiser-made assignment, for someone else's, and in Display phase; nothing changes.
     */
    public function test_give_back_refusals(): void {
        global $DB;

        $confprogramid = (int) $this->confprogram->id;
        $reviewer = $this->getDataGenerator()->create_user();
        $stranger = $this->getDataGenerator()->create_user();

        $reviewed = $this->create_submission();
        self_select::select($this->confprogram, $this->confsubmissionsid, $reviewed, (int) $reviewer->id);
        api::upsert_review($confprogramid, $reviewed, (int) $reviewer->id, 1, 42, 80.0);
        $this->assertSame(
            self_select::RESULT_COMPLETED,
            self_select::give_back($this->confprogram, $this->confsubmissionsid, $reviewed, (int) $reviewer->id)
        );

        $organisers = $this->create_submission();
        api::assign_reviewer($confprogramid, $organisers, (int) $reviewer->id);
        $this->assertSame(
            self_select::RESULT_NOTYOURS,
            self_select::give_back($this->confprogram, $this->confsubmissionsid, $organisers, (int) $reviewer->id)
        );
        $this->assertSame(
            self_select::RESULT_NOTYOURS,
            self_select::give_back($this->confprogram, $this->confsubmissionsid, $reviewed, (int) $stranger->id)
        );

        $display = clone $this->confprogram;
        $display->phase = 'display';
        $this->assertSame(
            self_select::RESULT_UNAVAILABLE,
            self_select::give_back($display, $this->confsubmissionsid, $reviewed, (int) $reviewer->id)
        );

        $this->assertSame(2, $DB->count_records('confprogram_assignment', ['reviewerid' => $reviewer->id]));
    }

    /**
     * The cap (follow-up 1): the existing "maximum reviews per reviewer" also limits how many
     * submissions a reviewer takes. At the maximum the server refuses another, organiser
     * assignments count towards it, a per-reviewer override wins, giving one back frees a
     * slot, and 0 is unlimited.
     */
    public function test_maximum_reviews_caps_self_select(): void {
        global $DB;

        $confprogramid = (int) $this->confprogram->id;
        $DB->set_field('confprogram', 'defaultmaxreviews', 2, ['id' => $confprogramid]);
        $this->confprogram->defaultmaxreviews = 2;
        $reviewer = $this->getDataGenerator()->create_user();
        [$first, $second, $third] = [$this->create_submission(), $this->create_submission(), $this->create_submission()];

        api::assign_reviewer($confprogramid, $first, (int) $reviewer->id);
        $this->assertSame(
            self_select::RESULT_OK,
            self_select::select($this->confprogram, $this->confsubmissionsid, $second, (int) $reviewer->id)
        );
        $cap = self_select::cap_status($this->confprogram, $this->confsubmissionsid, (int) $reviewer->id);
        $this->assertSame([2, 2, true], [$cap->max, $cap->taken, $cap->atcap]);
        $this->assertSame(
            self_select::RESULT_ATCAP,
            self_select::select($this->confprogram, $this->confsubmissionsid, $third, (int) $reviewer->id)
        );
        $this->assertFalse(api::is_user_assigned($confprogramid, $third, (int) $reviewer->id));

        // Giving one back frees a slot.
        self_select::give_back($this->confprogram, $this->confsubmissionsid, $second, (int) $reviewer->id);
        $this->assertSame(
            self_select::RESULT_OK,
            self_select::select($this->confprogram, $this->confsubmissionsid, $third, (int) $reviewer->id)
        );

        // A per-reviewer override wins over the default.
        $DB->insert_record('confprogram_reviewermax', (object) [
            'confprogram' => $confprogramid,
            'userid'      => $reviewer->id,
            'maxreviews'  => 3,
        ]);
        $this->assertSame(
            self_select::RESULT_OK,
            self_select::select($this->confprogram, $this->confsubmissionsid, $second, (int) $reviewer->id)
        );
        $this->assertTrue(self_select::cap_status($this->confprogram, $this->confsubmissionsid, (int) $reviewer->id)->atcap);

        // 0 is unlimited.
        $DB->set_field('confprogram_reviewermax', 'maxreviews', 0, ['userid' => $reviewer->id]);
        $this->assertFalse(self_select::cap_status($this->confprogram, $this->confsubmissionsid, (int) $reviewer->id)->atcap);
        $this->assertSame(
            self_select::RESULT_OK,
            self_select::select($this->confprogram, $this->confsubmissionsid, $this->create_submission(), (int) $reviewer->id)
        );
    }
}
