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
 * Tests for \mod_confprogram\local\decision_report: the data layer behind
 * decisions.php's table and assign.php's "resubmitted" filter mode.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(decision_report::class)]
final class decision_report_test extends advanced_testcase {
    /**
     * Creates a course, a confsubmissions instance, and a confprogram instance
     * pointed at it. Mirrors \mod_confprogram\local\rounds_test's own helper.
     *
     * @return array{0: int, 1: int} [confprogramid, confsubmissionsid]
     */
    private function create_confprogram(): array {
        $course = $this->getDataGenerator()->create_course();
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);

        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);

        return [(int) $confprogram->id, (int) $confsubmissions->id];
    }

    /**
     * Inserts a bare confsubmissions_submission row directly (mirrors
     * \mod_confprogram\local\field_formatter_test's own helper).
     *
     * @param int $confsubmissionsid
     * @return \stdClass
     */
    private function create_submission(int $confsubmissionsid): \stdClass {
        global $DB;

        $userid = $this->getDataGenerator()->create_user()->id;
        $id = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissionsid,
            'userid'          => $userid,
            'trackid'         => null,
            'title'           => 'A Test Talk',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        return $DB->get_record('confsubmissions_submission', ['id' => $id]);
    }

    /**
     * A submission with no decision yet: round 1, null latestdecision, empty reviews.
     */
    public function test_decorate_submission_with_no_decision(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission = $this->create_submission($confsubmissionsid);

        $decorated = decision_report::decorate_submissions($confprogramid, [$submission->id => $submission]);

        $this->assertCount(1, $decorated);
        $row = $decorated[$submission->id];
        $this->assertSame($submission->id, $row->submission->id);
        $this->assertSame(1, $row->round);
        $this->assertNull($row->latestdecision);
        $this->assertSame([], $row->reviews);
    }

    /**
     * A submission decided 'resubmit' at round 1 is decorated as round 2, with
     * latestdecision populated -- matches \mod_confprogram\local\rounds's own
     * documented round-advancement rule.
     */
    public function test_decorate_submission_after_resubmit_decision(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        api::record_decision($confprogramid, (int) $submission->id, 'resubmit', 1, (int) $decider->id);

        $decorated = decision_report::decorate_submissions($confprogramid, [$submission->id => $submission]);

        $row = $decorated[$submission->id];
        $this->assertSame(2, $row->round);
        $this->assertNotNull($row->latestdecision);
        $this->assertSame('resubmit', $row->latestdecision->decision);
    }

    /**
     * Multiple submissions are each decorated independently, keyed by their own id.
     */
    public function test_decorate_multiple_submissions_independently(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission1 = $this->create_submission($confsubmissionsid);
        $submission2 = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        api::record_decision($confprogramid, (int) $submission1->id, 'accept', 1, (int) $decider->id);

        $decorated = decision_report::decorate_submissions($confprogramid, [
            $submission1->id => $submission1,
            $submission2->id => $submission2,
        ]);

        $this->assertCount(2, $decorated);
        $this->assertSame('accept', $decorated[$submission1->id]->latestdecision->decision);
        $this->assertNull($decorated[$submission2->id]->latestdecision);
    }

    /**
     * A submission with a completed review for its current round has that
     * review reflected in ->reviews -- the data source decisions.php's
     * condensed "Reviews" column renders from.
     */
    public function test_decorate_submission_includes_completed_review(): void {
        global $DB;
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission = $this->create_submission($confsubmissionsid);
        $reviewer = $this->getDataGenerator()->create_user();

        $DB->insert_record('confprogram_review', (object) [
            'confprogram'       => $confprogramid,
            'submissionid'      => $submission->id,
            'reviewerid'        => $reviewer->id,
            'round'             => 1,
            'gradinginstanceid' => 1,
            'grade'             => 7.5,
            'timecreated'       => time(),
            'timemodified'      => time(),
        ]);

        $decorated = decision_report::decorate_submissions($confprogramid, [$submission->id => $submission]);

        $row = $decorated[$submission->id];
        $this->assertCount(1, $row->reviews);
        $this->assertSame((int) $reviewer->id, (int) $row->reviews[array_key_first($row->reviews)]->reviewerid);
        $this->assertEqualsWithDelta(7.5, (float) $row->reviews[array_key_first($row->reviews)]->grade, 0.001);
    }

    /**
     * An empty status filters nothing -- returns every row unchanged.
     */
    public function test_filter_by_decision_status_empty_returns_all(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission = $this->create_submission($confsubmissionsid);
        $decorated = decision_report::decorate_submissions($confprogramid, [$submission->id => $submission]);

        $filtered = decision_report::filter_by_decision_status($decorated, '');

        $this->assertCount(1, $filtered);
    }

    /**
     * 'none' keeps only submissions with no decision recorded at all.
     */
    public function test_filter_by_decision_status_none(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $undecided = $this->create_submission($confsubmissionsid);
        $decided = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();
        api::record_decision($confprogramid, (int) $decided->id, 'accept', 1, (int) $decider->id);

        $decorated = decision_report::decorate_submissions($confprogramid, [
            $undecided->id => $undecided,
            $decided->id   => $decided,
        ]);

        $filtered = decision_report::filter_by_decision_status($decorated, 'none');

        $this->assertCount(1, $filtered);
        $this->assertArrayHasKey($undecided->id, $filtered);
    }

    /**
     * A real decision value keeps only submissions whose latest decision matches it.
     */
    public function test_filter_by_decision_status_specific_decision(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $accepted = $this->create_submission($confsubmissionsid);
        $rejected = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();
        api::record_decision($confprogramid, (int) $accepted->id, 'accept', 1, (int) $decider->id);
        api::record_decision($confprogramid, (int) $rejected->id, 'reject', 1, (int) $decider->id);

        $decorated = decision_report::decorate_submissions($confprogramid, [
            $accepted->id => $accepted,
            $rejected->id => $rejected,
        ]);

        $filtered = decision_report::filter_by_decision_status($decorated, 'accept');

        $this->assertCount(1, $filtered);
        $this->assertArrayHasKey($accepted->id, $filtered);
    }

    /**
     * At least so many completed reviews in the current round: reviews of an earlier round
     * do not count, 0 filters nothing, and a number nobody reaches leaves an empty list.
     */
    public function test_filter_by_min_reviews(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submissions = [];
        foreach ([0, 1, 2] as $count) {
            $submission = $this->create_submission($confsubmissionsid);
            $submissions[$submission->id] = $submission;
            for ($i = 0; $i < $count; $i++) {
                $reviewer = $this->getDataGenerator()->create_user();
                api::upsert_review($confprogramid, (int) $submission->id, (int) $reviewer->id, 1, 1, 90.0);
            }
        }
        [$none, $one, $two] = array_keys($submissions);
        $ids = static fn(int $min): array => array_keys(decision_report::filter_by_min_reviews(
            decision_report::decorate_submissions($confprogramid, $submissions),
            $min
        ));

        $this->assertSame([$none, $one, $two], $ids(0));
        $this->assertSame([$one, $two], $ids(1));
        $this->assertSame([$two], $ids(2));
        $this->assertSame([], $ids(3));

        // Sent back for a new round: its two reviews belong to the old one.
        api::record_decision($confprogramid, $two, 'resubmit', 1, (int) $reviewer->id);
        $this->assertSame([$one], $ids(1));
    }

    /**
     * filter_resubmitted() keeps only submissions whose latest decision is
     * 'resubmit', operating on raw (non-decorated) submissions.
     */
    public function test_filter_resubmitted_keeps_only_resubmit_decided(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $resubmitted = $this->create_submission($confsubmissionsid);
        $accepted = $this->create_submission($confsubmissionsid);
        $undecided = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();
        api::record_decision($confprogramid, (int) $resubmitted->id, 'resubmit', 1, (int) $decider->id);
        api::record_decision($confprogramid, (int) $accepted->id, 'accept', 1, (int) $decider->id);

        $filtered = decision_report::filter_resubmitted($confprogramid, [
            $resubmitted->id => $resubmitted,
            $accepted->id    => $accepted,
            $undecided->id   => $undecided,
        ]);

        $this->assertCount(1, $filtered);
        $this->assertArrayHasKey($resubmitted->id, $filtered);
        $this->assertSame($resubmitted->id, $filtered[$resubmitted->id]->id);
    }

    /**
     * No resubmit-decided submissions in the input means an empty result, not an error.
     */
    public function test_filter_resubmitted_empty_when_none_match(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $accepted = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();
        api::record_decision($confprogramid, (int) $accepted->id, 'accept', 1, (int) $decider->id);

        $filtered = decision_report::filter_resubmitted($confprogramid, [$accepted->id => $accepted]);

        $this->assertSame([], $filtered);
    }

    /**
     * A valid batch of submissionids all belonging to this instance, none
     * unvetted, all get a decision recorded -- and the count reflects that.
     */
    public function test_apply_bulk_decision_valid_batch(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission1 = $this->create_submission($confsubmissionsid);
        $submission2 = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        $count = decision_report::apply_bulk_decision(
            $confprogramid,
            $confsubmissionsid,
            [$submission1->id, $submission2->id],
            'accept',
            [],
            (int) $decider->id
        );

        $this->assertSame(2, $count);
        $this->assertSame('accept', rounds::get_latest_decision($confprogramid, (int) $submission1->id)->decision);
        $this->assertSame('accept', rounds::get_latest_decision($confprogramid, (int) $submission2->id)->decision);
    }

    /**
     * A submissionid belonging to a DIFFERENT confsubmissions instance is
     * silently skipped, not acted on -- the same IDOR-prevention check every
     * other entry point in this plugin already applies.
     */
    public function test_apply_bulk_decision_rejects_cross_instance_submission(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        [, $othersubmissionsid] = $this->create_confprogram();
        $ownsubmission = $this->create_submission($confsubmissionsid);
        $othersubmission = $this->create_submission($othersubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        $count = decision_report::apply_bulk_decision(
            $confprogramid,
            $confsubmissionsid,
            [$ownsubmission->id, $othersubmission->id],
            'accept',
            [],
            (int) $decider->id
        );

        $this->assertSame(1, $count);
        $this->assertNull(rounds::get_latest_decision($confprogramid, (int) $othersubmission->id));
    }

    /**
     * A submissionid present in $unvettedids is silently skipped.
     */
    public function test_apply_bulk_decision_skips_unvetted(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $unvetted = $this->create_submission($confsubmissionsid);
        $vetted = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        $count = decision_report::apply_bulk_decision(
            $confprogramid,
            $confsubmissionsid,
            [$unvetted->id, $vetted->id],
            'accept',
            [$unvetted->id],
            (int) $decider->id
        );

        $this->assertSame(1, $count);
        $this->assertNull(rounds::get_latest_decision($confprogramid, (int) $unvetted->id));
    }

    /**
     * An invalid decision string is rejected outright -- zero recorded, no
     * partial processing.
     */
    public function test_apply_bulk_decision_rejects_invalid_decision(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        $count = decision_report::apply_bulk_decision(
            $confprogramid,
            $confsubmissionsid,
            [$submission->id],
            'not-a-real-decision',
            [],
            (int) $decider->id
        );

        $this->assertSame(0, $count);
        $this->assertNull(rounds::get_latest_decision($confprogramid, (int) $submission->id));
    }

    /**
     * An unvetted submission takes no decision (MoodleMoot Japan 2027 spec: unvetted
     * submissions are accepted automatically and never appear in the decision report): the
     * single-row handler refuses it and writes nothing, yet it reads as accepted.
     */
    public function test_apply_single_decision_refuses_unvetted(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $unvetted = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();
        api::set_unvetted($confprogramid, (int) $unvetted->id, (int) $decider->id);

        $saved = decision_report::apply_single_decision(
            $confprogramid,
            $confsubmissionsid,
            (int) $unvetted->id,
            'reject',
            [$unvetted->id],
            (int) $decider->id
        );

        $this->assertFalse($saved);
        $this->assertNull(rounds::get_latest_decision($confprogramid, (int) $unvetted->id));
        $this->assertTrue(api::is_accepted($confprogramid, (int) $unvetted->id));
        $this->assertSame('accept', api::get_decision((int) $unvetted->id)->decision);
    }

    /**
     * Resubmit is refused for an unvetted submission (it would ask for a review round the
     * submission is exempt from), but still allowed for a vetted one.
     */
    public function test_apply_single_decision_refuses_resubmit_for_unvetted(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $unvetted = $this->create_submission($confsubmissionsid);
        $vetted = $this->create_submission($confsubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        $this->assertFalse(decision_report::apply_single_decision(
            $confprogramid,
            $confsubmissionsid,
            (int) $unvetted->id,
            'resubmit',
            [$unvetted->id],
            (int) $decider->id
        ));
        $this->assertNull(rounds::get_latest_decision($confprogramid, (int) $unvetted->id));

        $this->assertTrue(decision_report::apply_single_decision(
            $confprogramid,
            $confsubmissionsid,
            (int) $vetted->id,
            'resubmit',
            [$unvetted->id],
            (int) $decider->id
        ));
        $this->assertSame('resubmit', rounds::get_latest_decision($confprogramid, (int) $vetted->id)->decision);
    }

    /**
     * The single-row handler refuses a submission from another confsubmissions instance
     * and an invalid decision string.
     */
    public function test_apply_single_decision_rejects_cross_instance_and_invalid_decision(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        [, $othersubmissionsid] = $this->create_confprogram();
        $own = $this->create_submission($confsubmissionsid);
        $other = $this->create_submission($othersubmissionsid);
        $decider = $this->getDataGenerator()->create_user();

        $this->assertFalse(decision_report::apply_single_decision(
            $confprogramid,
            $confsubmissionsid,
            (int) $other->id,
            'accept',
            [],
            (int) $decider->id
        ));
        $this->assertNull(rounds::get_latest_decision($confprogramid, (int) $other->id));

        $this->assertFalse(decision_report::apply_single_decision(
            $confprogramid,
            $confsubmissionsid,
            (int) $own->id,
            'not-a-real-decision',
            [],
            (int) $decider->id
        ));
        $this->assertNull(rounds::get_latest_decision($confprogramid, (int) $own->id));
    }

    /**
     * The decision status filter: 'all' and '' show everything, 'none' only undecided rows.
     */
    public function test_filter_by_decision_status_all_and_none(): void {
        $this->resetAfterTest();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $undecided = $this->create_submission($confsubmissionsid);
        $decided = $this->create_submission($confsubmissionsid);
        api::record_decision($confprogramid, (int) $decided->id, 'reject', 1, (int) $this->getDataGenerator()->create_user()->id);
        $decorated = decision_report::decorate_submissions($confprogramid, [
            $undecided->id => $undecided,
            $decided->id   => $decided,
        ]);

        $this->assertCount(2, decision_report::filter_by_decision_status($decorated, 'all'));
        $this->assertCount(2, decision_report::filter_by_decision_status($decorated, ''));
        $this->assertSame([(int) $undecided->id], array_map(
            'intval',
            array_keys(decision_report::filter_by_decision_status($decorated, 'none'))
        ));
    }

    /**
     * "Over <grade>" uses the average of the reviewers' scores: 50 and 70 average 60, which
     * a passing grade of 60 selects and 60.01 does not; a single 90 is selected; a row with
     * no graded review never is.
     */
    public function test_select_over_grade_uses_the_average(): void {
        $review = static fn(?float $grade): \stdClass => (object) ['grade' => $grade];
        $decorated = [
            11 => (object) ['reviews' => [$review(50.0), $review(70.0)]],
            12 => (object) ['reviews' => [$review(90.0), $review(null)]],
            13 => (object) ['reviews' => [$review(59.0), $review(60.0)]],
            14 => (object) ['reviews' => []],
        ];

        $this->assertSame(60.0, decision_report::average_grade($decorated[11]->reviews));
        $this->assertSame(90.0, decision_report::average_grade($decorated[12]->reviews));
        $this->assertNull(decision_report::average_grade($decorated[14]->reviews));

        $this->assertSame([11, 12], decision_report::ids_at_or_over($decorated, 60.0));
        $this->assertSame([12], decision_report::ids_at_or_over($decorated, 60.01));
        $this->assertSame([11, 12, 13], decision_report::ids_at_or_over($decorated, 0.0));
    }

    /**
     * A criterion scored zero by a reviewer is reported against that reviewer's review, by
     * name; a review with no zero is not flagged.
     */
    public function test_zero_score_flag(): void {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $this->resetAfterTest();
        // The rubric generator must run as a user.
        $this->setAdminUser();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $submission = $this->create_submission($confsubmissionsid);
        $cm = get_coursemodule_from_instance('confprogram', $confprogramid);
        $context = \context_module::instance($cm->id);

        /** @var \gradingform_rubric_generator $rubricgenerator */
        $rubricgenerator = $this->getDataGenerator()->get_plugin_generator('gradingform_rubric');
        $controller = $rubricgenerator->get_test_rubric($context, 'mod_confprogram', 'review');

        $reviews = [];
        foreach ([[0.0, 2.0], [2.0, 1.0]] as [$spelling, $pictures]) {
            $reviewer = $this->getDataGenerator()->create_user();
            $reviewid = api::upsert_review($confprogramid, (int) $submission->id, (int) $reviewer->id, 1, 0, null);
            $instance = $controller->get_or_create_instance(0, (int) $reviewer->id, $reviewid);
            $data = $rubricgenerator->get_test_form_data($controller, $reviewid, $spelling, '', $pictures, '');
            $grade = $instance->submit_and_get_grade($data, $reviewid);
            api::upsert_review(
                $confprogramid,
                (int) $submission->id,
                (int) $reviewer->id,
                1,
                (int) $instance->get_id(),
                (float) $grade
            );
            $reviews[] = $reviewid;
        }

        $completed = api::get_reviews_for_round($confprogramid, (int) $submission->id, 1);
        $this->assertCount(2, $completed);
        $zeros = decision_report::get_zero_scores($context, $completed);

        $this->assertSame([$reviews[0] => ['Spelling is important']], $zeros);
    }

    /**
     * The bulk confirmation (follow-up 1) lists exactly what apply_bulk_decision() would
     * change: each title once, with its current status and the new decision; unvetted and
     * other-instance ids are left out; one submission reads in the singular; nothing is
     * recorded by showing it; and Continue carries bulkconfirmed=1 and the ids.
     */
    public function test_bulk_confirmation_lists_every_submission(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$confprogramid, $confsubmissionsid] = $this->create_confprogram();
        $first = $this->create_submission($confsubmissionsid);
        $second = $this->create_submission($confsubmissionsid);
        $unvetted = $this->create_submission($confsubmissionsid);
        [, $othersubmissionsid] = $this->create_confprogram();
        $foreign = $this->create_submission($othersubmissionsid);
        $DB->set_field('confsubmissions_submission', 'title', 'First <b>talk</b>', ['id' => $first->id]);
        $DB->set_field('confsubmissions_submission', 'title', 'Second talk', ['id' => $second->id]);
        api::record_decision($confprogramid, (int) $second->id, 'waitlist', 1, 2);
        api::set_unvetted($confprogramid, (int) $unvetted->id, 2);
        $decisionsbefore = $DB->count_records('confprogram_decision');

        $targets = decision_report::get_bulk_targets(
            $confprogramid,
            $confsubmissionsid,
            [$first->id, $second->id, $first->id, $unvetted->id, $foreign->id],
            [(int) $unvetted->id]
        );
        $this->assertSame(
            [(int) $first->id, (int) $second->id],
            array_map(static fn($t): int => (int) $t->submission->id, $targets)
        );
        $this->assertNull($targets[0]->latestdecision);
        $this->assertSame('waitlist', $targets[1]->latestdecision->decision);

        $cm = get_coursemodule_from_instance('confprogram', $confprogramid);
        $PAGE->set_url(new \moodle_url('/mod/confprogram/decisions.php', ['id' => $cm->id]));
        $action = new \moodle_url('/mod/confprogram/decisions.php');
        $html = decision_report::render_bulk_confirmation($targets, 'accept', $action, ['id' => $cm->id], $action);

        $this->assertStringContainsString('Apply Accept to these 2 submissions?', $html);
        // Titles go through format_string(): never raw markup.
        $this->assertStringContainsString('First', $html);
        $this->assertStringNotContainsString('<b>talk</b>', $html);
        $this->assertStringContainsString('Second talk', $html);
        $this->assertStringContainsString(get_string('nodecisionyet', 'mod_confprogram'), $html);
        $this->assertStringContainsString('Last decision: Waitlist (round 1)', $html);
        $this->assertStringContainsString('Do you wish to continue?', $html);
        $this->assertStringContainsString('mod_confprogram-bulk-list', $html);
        $this->assertMatchesRegularExpression('/name="bulkconfirmed" value="1"/', $html);
        $this->assertSame(2, substr_count($html, 'name="submissionids[]"'));
        $this->assertStringNotContainsString('value="' . $unvetted->id . '"', $html);
        $this->assertSame($decisionsbefore, $DB->count_records('confprogram_decision'));

        $one = decision_report::render_bulk_confirmation([$targets[0]], 'accept', $action, [], $action);
        $this->assertStringContainsString('Apply Accept to this submission?', $one);
        $resubmit = decision_report::render_bulk_confirmation([$targets[0]], 'resubmit', $action, [], $action);
        $this->assertStringContainsString('emailed immediately', $resubmit);
        $this->assertStringNotContainsString('submissions?', $one . $resubmit);
    }

    /**
     * Three rows with a value in every sortable column, for the sort tests.
     *
     * @return \stdClass[] Rows keyed 0..2, each with ->name and ->sortkeys
     */
    private function sortable_rows(): array {
        $rows = [
            ['b', 'Beta', 'Chie Mori', 'Workshop', 'Development', 2, 50.0, 'accept'],
            ['a', 'alpha', 'Aki Ito', 'Lightning talk', 'Teaching practice', 1, null, ''],
            ['g', 'Gamma', 'Bo Sato', 'Presentation', 'Analytics', 3, 80.0, 'reject'],
        ];
        return array_map(static fn(array $row): \stdClass => (object) [
            'name'     => $row[0],
            'sortkeys' => [
                'title'    => $row[1],
                'speakers' => $row[2],
                'type'     => $row[3],
                'track'    => $row[4],
                'round'    => $row[5],
                'average'  => $row[6],
                'decision' => decision_report::DECISION_SORT_ORDER[$row[7]],
            ],
        ], $rows);
    }

    /**
     * Each sortable column sorts both ways (owner, 2026-12-05: "the columns should be
     * sortable"): text alphabetically regardless of case, Round and Average by number with
     * a row that has no average last both ways, Latest decision by status (not yet decided
     * first). No sort keeps the incoming order.
     */
    public function test_sort_rows_orders_each_sortable_column(): void {
        $expected = [
            'title'    => ['a', 'b', 'g'],
            'speakers' => ['a', 'g', 'b'],
            'type'     => ['a', 'g', 'b'],
            'track'    => ['g', 'b', 'a'],
            'round'    => ['a', 'b', 'g'],
            'decision' => ['a', 'b', 'g'],
        ];
        foreach ($expected as $column => $ascending) {
            $names = array_column(decision_report::sort_rows($this->sortable_rows(), [$column => SORT_ASC]), 'name');
            $this->assertSame($ascending, $names, "$column ascending");
            $names = array_column(decision_report::sort_rows($this->sortable_rows(), [$column => SORT_DESC]), 'name');
            $this->assertSame(array_reverse($ascending), $names, "$column descending");
        }

        // Average: the row with no review is last in both directions.
        $names = array_column(decision_report::sort_rows($this->sortable_rows(), ['average' => SORT_ASC]), 'name');
        $this->assertSame(['b', 'g', 'a'], $names);
        $names = array_column(decision_report::sort_rows($this->sortable_rows(), ['average' => SORT_DESC]), 'name');
        $this->assertSame(['g', 'b', 'a'], $names);

        // No sort: unchanged. A tie on the primary column goes to the secondary one.
        $this->assertSame(['b', 'a', 'g'], array_column(decision_report::sort_rows($this->sortable_rows(), []), 'name'));
        $rows = $this->sortable_rows();
        $rows[2]->sortkeys['round'] = 2;
        $names = array_column(decision_report::sort_rows($rows, ['round' => SORT_DESC, 'title' => SORT_DESC]), 'name');
        $this->assertSame(['g', 'b', 'a'], $names);
    }

    /**
     * sort_keys() reads each column's value from a decorated row: the first speaker, the
     * type and track names, the round, the average (null with no review) and the status.
     */
    public function test_sort_keys_read_the_row(): void {
        $row = (object) [
            'submission'     => (object) ['id' => 7, 'title' => 'My talk', 'submissiontypeid' => 3, 'trackid' => 5],
            'round'          => 2,
            'latestdecision' => (object) ['decision' => 'waitlist'],
            'reviews'        => [],
        ];
        $keys = decision_report::sort_keys($row, [7 => ['Aki Ito', 'Bo Sato']], [3 => 'Workshop'], [5 => 'Development']);
        $this->assertSame([
            'title'    => 'My talk',
            'speakers' => 'Aki Ito',
            'type'     => 'Workshop',
            'track'    => 'Development',
            'round'    => 2,
            'average'  => null,
            'reviews'  => 0,
            'decision' => decision_report::DECISION_SORT_ORDER['waitlist'],
        ], $keys);
    }

    /**
     * A column a filter pins to one value is left out: Track when one track is filtered,
     * Latest decision on "Not yet decided". Speakers and type follow their flags.
     */
    public function test_report_columns_leave_out_pinned_columns(): void {
        $all = ['select', 'title', 'speakers', 'type', 'track', 'round', 'decision', 'average', 'reviews', 'action'];
        $this->assertSame($all, decision_report::report_columns(true, true, false, 'all'));
        $this->assertNotContains('track', decision_report::report_columns(true, true, true, 'all'));
        $this->assertNotContains('decision', decision_report::report_columns(true, true, false, 'none'));
        $this->assertContains('decision', decision_report::report_columns(true, true, false, 'accept'));
        $this->assertSame(
            ['select', 'title', 'track', 'round', 'decision', 'average', 'reviews', 'action'],
            decision_report::report_columns(false, false, false, 'all')
        );
    }
}
