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
 * Tests for the presenter conflict of interest (MoodleMoot Japan 2027 spec): a presenter
 * or co-author can never review their own submission, on every allocation path.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(conflict::class)]
#[CoversClass(api::class)]
final class conflict_test extends advanced_testcase {
    /** @var \stdClass The confprogram record */
    private \stdClass $confprogram;

    /** @var int The confsubmissions instance id */
    private int $confsubmissionsid;

    /** @var \stdClass The course */
    private \stdClass $course;

    /**
     * A course with a confsubmissions/confprogram pair.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $this->course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $this->course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $this->course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
            'allocationmethod'    => self_select::METHOD_SELFSELECT,
            'reviewersneeded'     => 2,
        ]);
        $this->confprogram = $DB->get_record('confprogram', ['id' => $confprogram->id], '*', MUST_EXIST);
        $this->confsubmissionsid = (int) $confsubmissions->id;
    }

    /**
     * A submission by $submitter with the given speakers.
     *
     * @param \stdClass $submitter The submitting user
     * @param array $speakers Speaker rows for sync_speakers()
     * @return int The submission id
     */
    private function create_submission(\stdClass $submitter, array $speakers = []): int {
        global $DB;

        $id = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $this->confsubmissionsid,
            'userid'          => $submitter->id,
            'title'           => 'Conflict Talk',
            'abstract'        => 'Abstract.',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        if ($speakers) {
            \mod_confsubmissions\api::sync_speakers($id, $speakers);
        }
        return $id;
    }

    /**
     * The submitter, a linked co-author and a manual co-author matched by email (any case)
     * are presenters; a name-only manual speaker matches nobody; an outsider is not one.
     */
    public function test_is_presenter_matches_submitter_linked_and_email_coauthors(): void {
        $submitter = $this->getDataGenerator()->create_user();
        $linked = $this->getDataGenerator()->create_user();
        $byemail = $this->getDataGenerator()->create_user(['email' => 'coauthor@example.com']);
        $namesake = $this->getDataGenerator()->create_user(['firstname' => 'Grace', 'lastname' => 'Hopper']);
        $outsider = $this->getDataGenerator()->create_user();

        $submissionid = $this->create_submission($submitter, [
            ['userid' => $linked->id],
            ['name' => 'Someone Else', 'email' => ' CoAuthor@Example.COM '],
            ['name' => 'Grace Hopper'],
        ]);

        $this->assertTrue(conflict::is_presenter((int) $submitter->id, $submissionid));
        $this->assertTrue(conflict::is_presenter((int) $linked->id, $submissionid));
        $this->assertTrue(conflict::is_presenter((int) $byemail->id, $submissionid));
        $this->assertFalse(conflict::is_presenter((int) $namesake->id, $submissionid));
        $this->assertFalse(conflict::is_presenter((int) $outsider->id, $submissionid));
    }

    /**
     * Manual allocation: assign_reviewer() refuses a co-author, and writes nothing.
     */
    public function test_manual_assignment_refuses_coauthor(): void {
        global $DB;

        $submitter = $this->getDataGenerator()->create_user();
        $coauthor = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_submission($submitter, [['userid' => $coauthor->id]]);

        try {
            api::assign_reviewer((int) $this->confprogram->id, $submissionid, (int) $coauthor->id);
            $this->fail('A co-author was assigned to review their own submission.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:reviewerispresenter', $e->errorcode);
        }
        $this->assertFalse($DB->record_exists('confprogram_assignment', ['submissionid' => $submissionid]));

        $this->expectException(\moodle_exception::class);
        api::assign_reviewer((int) $this->confprogram->id, $submissionid, (int) $submitter->id);
    }

    /**
     * Self-select: a co-author is refused on the server, and the submission is not offered
     * to them in the list.
     */
    public function test_self_select_refuses_coauthor(): void {
        global $DB;

        $submitter = $this->getDataGenerator()->create_user();
        $coauthor = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_submission($submitter, [['userid' => $coauthor->id]]);

        $open = self_select::get_open_submissions($this->confprogram, $this->confsubmissionsid, (int) $coauthor->id);
        $this->assertSame([], $open);

        $result = self_select::select($this->confprogram, $this->confsubmissionsid, $submissionid, (int) $coauthor->id);
        $this->assertSame(self_select::RESULT_PRESENTER, $result);
        $this->assertFalse($DB->record_exists('confprogram_assignment', ['submissionid' => $submissionid]));
    }

    /**
     * Group assignment: a reviewer group that includes a co-author is assigned, but the
     * co-author's queue leaves the submission out while other members keep it.
     */
    public function test_group_assignment_leaves_coauthor_out_of_queue(): void {
        $submitter = $this->getDataGenerator()->create_user();
        $coauthor = $this->getDataGenerator()->create_user();
        $colleague = $this->getDataGenerator()->create_user();
        $submissionid = $this->create_submission($submitter, [['userid' => $coauthor->id]]);

        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        foreach ([$coauthor, $colleague] as $member) {
            $this->getDataGenerator()->enrol_user($member->id, $this->course->id, 'teacher');
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        }
        api::assign_reviewer_group((int) $this->confprogram->id, $submissionid, (int) $group->id);

        $this->assertSame([], api::get_assigned_submission_ids_for_user((int) $this->confprogram->id, (int) $coauthor->id));
        $this->assertSame(
            [$submissionid],
            api::get_assigned_submission_ids_for_user((int) $this->confprogram->id, (int) $colleague->id)
        );
    }
}
