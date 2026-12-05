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
 * Unvetted submissions are accepted automatically (MoodleMoot Japan 2027 spec, owner
 * 2026-12-05), with no decision row, everywhere acceptance is read: the Display list
 * (which mod_confscheduler's pool and mod_confcheckin's presenter-ticket eligibility also
 * read), api::get_decision() (mod_confscheduler's chain-of-custody check), api::is_accepted()
 * (the Display-phase external functions) and the status sync into mod_confsubmissions.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(display_list::class)]
#[CoversClass(api::class)]
final class unvetted_accepted_test extends advanced_testcase {
    /**
     * An unvetted submission with no decision is accepted on every read path; an ordinary
     * undecided submission is not; and no decision row is written.
     */
    public function test_unvetted_counts_as_accepted_without_a_decision_row(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $confprogramid = (int) $confprogram->id;

        $ids = [];
        foreach (['Invited keynote', 'Ordinary talk'] as $title) {
            $ids[] = (int) $DB->insert_record('confsubmissions_submission', (object) [
                'confsubmissions' => $confsubmissions->id,
                'userid'          => $this->getDataGenerator()->create_user()->id,
                'title'           => $title,
                'abstract'        => 'Abstract.',
                'status'          => 'submitted',
                'timecreated'     => time(),
                'timemodified'    => time(),
            ]);
        }
        [$keynote, $talk] = $ids;
        $organiser = $this->getDataGenerator()->create_user();
        api::set_unvetted($confprogramid, $keynote, (int) $organiser->id);

        $accepted = display_list::get_accepted_submissions($confprogramid, (int) $confsubmissions->id);
        $this->assertSame([$keynote], array_map(static fn($s): int => (int) $s->id, $accepted));

        $this->assertTrue(api::is_accepted($confprogramid, $keynote));
        $this->assertFalse(api::is_accepted($confprogramid, $talk));

        $decision = api::get_decision($keynote);
        $this->assertSame('accept', $decision->decision);
        $this->assertSame($confprogramid, $decision->confprogram);
        $this->assertNull(api::get_decision($talk));

        $this->assertSame(0, $DB->count_records('confprogram_decision', ['confprogram' => $confprogramid]));

        // The switch to Display marks it accepted in mod_confsubmissions too.
        api::sync_submission_statuses_to_confsubmissions($confprogramid);
        $this->assertSame('accepted', $DB->get_field('confsubmissions_submission', 'status', ['id' => $keynote]));
        $this->assertSame('submitted', $DB->get_field('confsubmissions_submission', 'status', ['id' => $talk]));
    }
}
