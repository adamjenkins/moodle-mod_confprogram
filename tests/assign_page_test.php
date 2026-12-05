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

namespace mod_confprogram;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Rendering tests for assign.php, the organiser's Assign reviewers page.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class assign_page_test extends advanced_testcase {
    /**
     * Renders assign.php for the given cm as the current user and returns the HTML.
     *
     * @param \stdClass $cm
     * @return string
     */
    private function render_assign_page(\stdClass $cm): string {
        // The page's require_once('../../config.php') is a no-op under PHPUnit, so the globals
        // config.php would declare are declared here for the included script.
        global $CFG, $DB, $USER, $COURSE, $SITE, $PAGE, $OUTPUT;

        $_GET['id'] = $cm->id;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $PAGE = new \moodle_page();
        $OUTPUT = new \core_renderer($PAGE, RENDERER_TARGET_GENERAL);

        $previouscwd = getcwd();
        chdir($CFG->dirroot . '/mod/confprogram');
        ob_start();
        require($CFG->dirroot . '/mod/confprogram/assign.php');
        $html = ob_get_clean();
        chdir($previouscwd);
        unset($_GET['id']);

        return $html;
    }

    /**
     * A reviewer's name is escaped in the "Assign reviewer" select (preflight 2a, 2026-12-05):
     * html_writer::select() does not escape option labels, so a name holding an entity must
     * reach the option as text. An entity payload, because names are tag-stripped.
     */
    public function test_reviewer_names_are_escaped_in_the_reviewer_select(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $cm = get_coursemodule_from_instance('confprogram', $confprogram->id);

        $reviewer = $this->getDataGenerator()->create_user(['firstname' => 'Theo &amp;', 'lastname' => 'Reviewer']);
        $this->getDataGenerator()->enrol_user((int) $reviewer->id, (int) $course->id, 'teacher');
        $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $this->getDataGenerator()->create_user()->id,
            'title'           => 'A talk',
            'abstract'        => 'Abstract.',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        $html = $this->render_assign_page($cm);

        $this->assertStringContainsString('>Theo &amp;amp; Reviewer</option>', $html);
        $this->assertStringNotContainsString('>Theo &amp; Reviewer</option>', $html);
    }
}
