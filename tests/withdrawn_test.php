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

namespace mod_confprogram;

use mod_confprogram\local\decision_report;
use mod_confprogram\local\rounds;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A withdrawn submission is out of circulation: no decision, no review, no place in the review
 * lists (owner, 2026-12-14: "If they're withdrawn, they're withdrawn. They're out. They're not
 * available for review. They're not available for a decision to be made.").
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(decision_report::class)]
#[CoversClass(api::class)]
final class withdrawn_test extends \advanced_testcase {
    /** @var \stdClass The confprogram course module */
    private \stdClass $cm;

    /** @var int The confprogram id */
    private int $confprogramid;

    /** @var int The confsubmissions id */
    private int $confsubmissionsid;

    /** @var int The submission still in the running */
    private int $activeid;

    /** @var int The withdrawn submission */
    private int $withdrawnid;

    /** @var \stdClass A reviewer assigned to both */
    private \stdClass $reviewer;

    /**
     * Two submissions in the Review phase, both assigned to one reviewer. The second was given an
     * Accept decision (not yet notified) and was then withdrawn by its speaker.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $confsubmissions = $generator->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $generator->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
            'phase'               => 'review',
        ]);
        $this->cm = get_coursemodule_from_instance('confprogram', $confprogram->id);
        $this->confprogramid = (int) $confprogram->id;
        $this->confsubmissionsid = (int) $confsubmissions->id;

        $ids = [];
        foreach (['Still in the running', 'Withdrawn talk'] as $title) {
            $ids[] = (int) $DB->insert_record('confsubmissions_submission', (object) [
                'confsubmissions' => $confsubmissions->id,
                'userid'          => $generator->create_user()->id,
                'title'           => $title,
                'abstract'        => 'Abstract.',
                'status'          => 'submitted',
                'timecreated'     => time(),
                'timemodified'    => time(),
            ]);
        }
        [$this->activeid, $this->withdrawnid] = $ids;

        $this->reviewer = $generator->create_user();
        $generator->enrol_user($this->reviewer->id, $course->id, 'teacher');
        api::assign_reviewer($this->confprogramid, $this->activeid, (int) $this->reviewer->id);
        api::assign_reviewer($this->confprogramid, $this->withdrawnid, (int) $this->reviewer->id);
        api::record_decision($this->confprogramid, $this->withdrawnid, 'accept', 1, (int) get_admin()->id);

        // Withdrawing notifies the organisers: caught by the sinks, never sent.
        $messages = $this->redirectMessages();
        $emails = $this->redirectEmails();
        \mod_confsubmissions\api::set_status($this->withdrawnid, 'withdrawn');
        $messages->close();
        $emails->close();
    }

    /**
     * Renders one of the plugin's pages as the current user.
     *
     * @param string $script The page file name
     * @param array $params GET parameters besides the cm id
     * @return string The page HTML
     */
    private function render_page(string $script, array $params = []): string {
        // The page's require_once('../../config.php') is a no-op under PHPUnit, so the globals
        // config.php would declare are declared here for the included script.
        global $CFG, $DB, $USER, $COURSE, $SITE, $PAGE, $OUTPUT;

        $_GET = ['id' => $this->cm->id] + $params;
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $PAGE = new \moodle_page();
        $OUTPUT = $script === 'assign.php' ? new \core_renderer($PAGE, RENDERER_TARGET_GENERAL) : new \bootstrap_renderer();
        \mod_confprogram\local\field_formatter::reset_caches();

        $previouscwd = getcwd();
        chdir($CFG->dirroot . '/mod/confprogram');
        ob_start();
        try {
            require($CFG->dirroot . '/mod/confprogram/' . $script);
        } finally {
            $html = ob_get_clean();
            chdir($previouscwd);
            $_GET = [];
        }
        return $html;
    }

    /**
     * The Decision report does not list it, whatever its decision.
     */
    public function test_decision_report_leaves_it_out(): void {
        $this->setAdminUser();

        $html = $this->render_page('decisions.php', ['decisionstatus' => 'all']);

        $this->assertStringContainsString('Still in the running', $html);
        $this->assertStringNotContainsString('Withdrawn talk', $html);
    }

    /**
     * A decision for it is refused on the server, even from a crafted request.
     */
    public function test_single_decision_is_refused(): void {
        $saved = decision_report::apply_single_decision(
            $this->confprogramid,
            $this->confsubmissionsid,
            $this->withdrawnid,
            'reject',
            [],
            (int) get_admin()->id
        );

        $this->assertFalse($saved);
        $this->assertSame('accept', rounds::get_latest_decision($this->confprogramid, $this->withdrawnid)->decision);
    }

    /**
     * A bulk decision skips it and decides the others.
     */
    public function test_bulk_decision_skips_it(): void {
        $count = decision_report::apply_bulk_decision(
            $this->confprogramid,
            $this->confsubmissionsid,
            [$this->withdrawnid, $this->activeid],
            'reject',
            [],
            (int) get_admin()->id
        );

        $this->assertSame(1, $count);
        $this->assertSame('accept', rounds::get_latest_decision($this->confprogramid, $this->withdrawnid)->decision);
        $this->assertSame('reject', rounds::get_latest_decision($this->confprogramid, $this->activeid)->decision);
    }

    /**
     * No reviewer can be assigned to it.
     */
    public function test_reviewer_assignment_is_refused(): void {
        $other = $this->getDataGenerator()->create_user();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:submissionwithdrawn', 'mod_confprogram'));
        api::assign_reviewer($this->confprogramid, $this->withdrawnid, (int) $other->id);
    }

    /**
     * No reviewer group can be assigned to it.
     */
    public function test_reviewer_group_assignment_is_refused(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->cm->course]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:submissionwithdrawn', 'mod_confprogram'));
        api::assign_reviewer_group($this->confprogramid, $this->withdrawnid, (int) $group->id);
    }

    /**
     * Assign reviewers does not list it.
     */
    public function test_assign_page_leaves_it_out(): void {
        $this->setAdminUser();

        $html = $this->render_page('assign.php');

        $this->assertStringContainsString('Still in the running', $html);
        $this->assertStringNotContainsString('Withdrawn talk', $html);
    }

    /**
     * The reviewer's queue does not list it, though they were assigned before it was withdrawn.
     * The queue (review.php without a submission, which ends in exit and so cannot be required
     * here) lists exactly these ids.
     */
    public function test_review_queue_leaves_it_out(): void {
        $this->assertSame(
            [$this->activeid],
            api::get_assigned_submission_ids_for_user($this->confprogramid, (int) $this->reviewer->id)
        );
    }

    /**
     * The review form refuses it.
     */
    public function test_review_form_refuses_it(): void {
        $this->setUser($this->reviewer);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:submissionwithdrawn', 'mod_confprogram'));
        $this->render_page('review.php', ['submissionid' => $this->withdrawnid]);
    }

    /**
     * Its decision is kept, but no notification is pending or sent for it: the speaker who
     * withdrew is not told they were accepted.
     */
    public function test_no_pending_notification_for_it(): void {
        $this->assertSame(0, api::count_pending_notifications($this->confprogramid));
        $this->assertSame('accept', rounds::get_latest_decision($this->confprogramid, $this->withdrawnid)->decision);
    }

    /**
     * The unvetted page does not offer it.
     */
    public function test_unvetted_page_leaves_it_out(): void {
        $this->setAdminUser();

        $html = $this->render_page('unvetted.php');

        $this->assertStringContainsString('Still in the running', $html);
        $this->assertStringNotContainsString('Withdrawn talk', $html);
    }
}
