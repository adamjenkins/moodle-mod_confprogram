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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every list the plugin shows sorts from its headers (owner, 2026-12-05: "Sortable columns,
 * man. It's the way"): Assign reviewers, Unvetted submissions, Pending notifications and the
 * course index, rendered with a header's sort. The review queue's tables are covered by
 * table\sortable_table_test and Behat: review.php ends its queue with exit, which would end
 * the PHPUnit run if it were rendered here.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_confprogram\table\sortable_table::class)]
final class table_pages_test extends advanced_testcase {
    /** @var \stdClass The course */
    private \stdClass $course;

    /** @var \stdClass The confprogram course module */
    private \stdClass $cm;

    /** @var int The confprogram instance id */
    private int $confprogramid;

    /** @var int[] Submission ids keyed by title */
    private array $ids = [];

    /**
     * Tracks Development and Teaching practice. The admin (the current user) is assigned to
     * Alpha, Beta, Zeta and Eta; Gamma and Delta have no reviewer.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        global $USER;

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['summary' => '']);
        $confsubmissions = $generator->create_module('confsubmissions', ['course' => $this->course->id]);
        $confprogram = $generator->create_module('confprogram', ['course' => $this->course->id]);
        $this->confprogramid = (int) $confprogram->id;
        $this->cm = get_coursemodule_from_instance('confprogram', $confprogram->id);
        /** @var \mod_confprogram_generator $plugingenerator */
        $plugingenerator = $generator->get_plugin_generator('mod_confprogram');

        $tracks = ['Alpha' => 'Development', 'Beta' => 'Teaching practice', 'Zeta' => 'Development',
            'Eta' => 'Development', 'Gamma' => 'Teaching practice', 'Delta' => 'Development'];
        foreach ($tracks as $title => $track) {
            $this->ids[$title] = (int) $plugingenerator->create_submission([
                'confsubmissionsid' => $confsubmissions->id,
                'title'             => $title,
                'track'             => $track,
            ])->id;
        }
        foreach (['Alpha', 'Beta', 'Zeta', 'Eta'] as $title) {
            api::assign_reviewer($this->confprogramid, $this->ids[$title], (int) $USER->id);
        }
    }

    /**
     * Renders a plugin page as the current user.
     *
     * @param string $script The page, e.g. 'review.php'
     * @param array $params GET parameters
     * @return string The page HTML
     */
    private function render(string $script, array $params): string {
        // The page's require_once('../../config.php') is a no-op under PHPUnit, so the globals
        // config.php would declare are declared here for the included script.
        global $CFG, $DB, $USER, $COURSE, $SITE, $PAGE, $OUTPUT;

        $_GET = $params;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $PAGE = new \moodle_page();
        // Lazy, as in lib/setup.php: the theme's renderer is made once the page has its course.
        $OUTPUT = new \bootstrap_renderer();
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
     * The first cell's text of each row of one sortable table, in page order.
     *
     * @param string $html The page HTML
     * @param string $uniqueid The table's unique id (its rows are <uniqueid>_r<n>)
     * @return string[]
     */
    private function first_cells(string $html, string $uniqueid): array {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $cells = [];
        foreach ($xpath->query("//tr[starts-with(@id, '{$uniqueid}_r')]") as $tr) {
            $cells[] = trim($xpath->query('./td[1]', $tr)->item(0)->textContent);
        }
        return $cells;
    }

    /**
     * Assign reviewers sorts by the number of reviewers assigned (ties by title) and by
     * track; Unvetted submissions by status.
     */
    public function test_assign_and_unvetted_pages_sort(): void {
        $html = $this->render('assign.php', ['id' => $this->cm->id, 'tsort' => 'reviewers', 'tdir' => SORT_DESC]);
        $this->assertSame(
            ['Alpha', 'Beta', 'Eta', 'Zeta', 'Delta', 'Gamma'],
            $this->first_cells($html, 'mod_confprogram-assign')
        );
        $html = $this->render('assign.php', ['id' => $this->cm->id, 'tsort' => 'track', 'tdir' => SORT_DESC]);
        $this->assertSame(
            ['Beta', 'Gamma', 'Alpha', 'Delta', 'Eta', 'Zeta'],
            $this->first_cells($html, 'mod_confprogram-assign')
        );

        $DB = $GLOBALS['DB'];
        $DB->insert_record('confprogram_unvetted', (object) [
            'confprogram'  => $this->confprogramid,
            'submissionid' => $this->ids['Zeta'],
            'setby'        => $GLOBALS['USER']->id,
            'timecreated'  => time(),
        ]);
        $html = $this->render('unvetted.php', ['id' => $this->cm->id, 'tsort' => 'status', 'tdir' => SORT_DESC]);
        $this->assertSame('Zeta', $this->first_cells($html, 'mod_confprogram-unvetted')[0]);
        $html = $this->render('unvetted.php', ['id' => $this->cm->id, 'tsort' => 'status', 'tdir' => SORT_ASC]);
        $this->assertSame('Zeta', array_reverse($this->first_cells($html, 'mod_confprogram-unvetted'))[0]);
    }

    /**
     * Pending notifications sorts by day (the decision's time) and by title; the course
     * index by name.
     */
    public function test_pending_notifications_and_index_sort(): void {
        global $USER;
        $DB = $GLOBALS['DB'];
        foreach (['Alpha' => 100, 'Beta' => 300, 'Gamma' => 200] as $title => $time) {
            $id = api::record_decision($this->confprogramid, $this->ids[$title], 'accept', 1, (int) $USER->id);
            $DB->set_field('confprogram_decision', 'timecreated', $time, ['id' => $id]);
        }
        $html = $this->render('pending_notifications.php', ['id' => $this->cm->id, 'tsort' => 'day', 'tdir' => SORT_DESC]);
        $this->assertSame(['Beta', 'Gamma', 'Alpha'], $this->first_cells($html, 'mod_confprogram-pendingnotifications'));
        $html = $this->render('pending_notifications.php', ['id' => $this->cm->id, 'tsort' => 'title', 'tdir' => SORT_DESC]);
        $this->assertSame(['Gamma', 'Beta', 'Alpha'], $this->first_cells($html, 'mod_confprogram-pendingnotifications'));

        $this->getDataGenerator()->create_module('confprogram', ['course' => $this->course->id, 'name' => 'Another review']);
        $html = $this->render('index.php', ['id' => $this->course->id, 'tsort' => 'title', 'tdir' => SORT_ASC]);
        $names = $this->first_cells($html, 'mod_confprogram-index');
        $this->assertCount(2, $names);
        $this->assertSame('Another review', $names[0]);
        $html = $this->render('index.php', ['id' => $this->course->id, 'tsort' => 'title', 'tdir' => SORT_DESC]);
        $this->assertSame('Another review', $this->first_cells($html, 'mod_confprogram-index')[1]);
    }

    /**
     * Assign reviewers: the per-row reviewer select names its submission with the title
     * escaped once (preflight 2026-12-06, 7e).
     */
    public function test_assign_aria_label_carries_the_title_escaped_once(): void {
        $GLOBALS['DB']->set_field('confsubmissions_submission', 'title', 'Q&A', ['id' => $this->ids['Gamma']]);
        $html = $this->render('assign.php', ['id' => $this->cm->id]);
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $labels = [];
        foreach ((new \DOMXPath($dom))->query('//*[@aria-label]') as $element) {
            if (str_contains($element->getAttribute('aria-label'), 'Q&')) {
                $labels[] = $element->getAttribute('aria-label');
            }
        }
        $this->assertSame([get_string('assignreviewer', 'mod_confprogram') . ': Q&A'], $labels);
    }
}
