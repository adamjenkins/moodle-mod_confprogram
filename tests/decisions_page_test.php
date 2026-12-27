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
 * Rendering tests for decisions.php, the decision report: sorting, collapsing and the
 * columns a filter pins to one value.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class decisions_page_test extends advanced_testcase {
    /** @var \stdClass The confprogram course module */
    private \stdClass $cm;

    /** @var int[] Submission ids keyed by title */
    private array $ids = [];

    /**
     * A confprogram over three submissions in two tracks: "Middle" averages 50, "Top" 90,
     * and "Unreviewed" has no review.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $confsubmissions = $generator->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $generator->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $this->cm = get_coursemodule_from_instance('confprogram', $confprogram->id);

        $development = \mod_confsubmissions\api::add_track((int) $confsubmissions->id, 'Development');
        $teaching = \mod_confsubmissions\api::add_track((int) $confsubmissions->id, 'Teaching practice');

        foreach ([['Middle', $development, 50.0], ['Unreviewed', $teaching, null], ['Top', $teaching, 90.0]] as $spec) {
            [$title, $trackid, $grade] = $spec;
            $id = (int) $GLOBALS['DB']->insert_record('confsubmissions_submission', (object) [
                'confsubmissions' => $confsubmissions->id,
                'userid'          => $generator->create_user()->id,
                'title'           => $title,
                'abstract'        => 'Abstract.',
                'trackid'         => $trackid,
                'status'          => 'submitted',
                'timecreated'     => time(),
                'timemodified'    => time(),
            ]);
            $this->ids[$title] = $id;
            if ($grade !== null) {
                // A completed review: any non-zero grading instance id marks it complete.
                api::upsert_review((int) $confprogram->id, $id, (int) $generator->create_user()->id, 1, 1, $grade);
            }
        }
    }

    /**
     * Renders decisions.php as the current user with the given GET parameters.
     *
     * @param array $params GET parameters besides the cm id
     * @return string The page HTML
     */
    private function render_page(array $params = []): string {
        // The page's require_once('../../config.php') is a no-op under PHPUnit, so the globals
        // config.php would declare are declared here for the included script.
        global $CFG, $DB, $USER, $COURSE, $SITE, $PAGE, $OUTPUT;

        $_GET = ['id' => $this->cm->id] + $params;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $PAGE = new \moodle_page();
        // Lazy, as in lib/setup.php: the theme's renderer is made once the page has its course.
        $OUTPUT = new \bootstrap_renderer();

        $previouscwd = getcwd();
        chdir($CFG->dirroot . '/mod/confprogram');
        ob_start();
        try {
            require($CFG->dirroot . '/mod/confprogram/decisions.php');
        } finally {
            $html = ob_get_clean();
            chdir($previouscwd);
            $_GET = [];
        }
        return $html;
    }

    /**
     * The report's rows, in page order: each row's title and the id its checkbox posts.
     *
     * @param string $html The page HTML
     * @return array<int, array{0: string, 1: int}> [title, checkbox value] per row
     */
    private function rows(string $html): array {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $rows = [];
        foreach ($xpath->query('//table[@id="mod_confprogram-decisions-table"]/tbody/tr') as $tr) {
            $checkbox = $xpath->query('.//input[@name="submissionids[]"]', $tr)->item(0);
            if (!$checkbox) {
                continue;
            }
            // The title is the cell's first node (a link, or text), before its Edit link.
            $title = trim($xpath->query('./td[2]', $tr)->item(0)->firstChild->textContent);
            $rows[] = [$title, (int) $checkbox->getAttribute('value')];
        }
        return $rows;
    }

    /**
     * The table's header row HTML.
     *
     * @param string $html The page HTML
     * @return string
     */
    private function thead(string $html): string {
        $this->assertSame(1, preg_match('~<table[^>]*id="mod_confprogram-decisions-table".*?<thead>(.*?)</thead>~s', $html, $m));
        return $m[1];
    }

    /**
     * Sorted by Average descending (a header click: tsort, tdir), the rows come highest
     * first with the unreviewed one last, the header shows the sort, and every row's
     * checkbox still posts that row's own submission id, so a bulk decision targets what
     * the organiser ticked.
     */
    public function test_sort_by_average_keeps_each_checkbox_on_its_own_submission(): void {
        $html = $this->render_page(['decisionstatus' => 'all', 'tsort' => 'average', 'tdir' => SORT_DESC]);

        $rows = $this->rows($html);
        $this->assertSame(['Top', 'Middle', 'Unreviewed'], array_column($rows, 0));
        foreach ($rows as [$title, $id]) {
            $this->assertSame($this->ids[$title], $id, $title);
        }
        $this->assertStringContainsString(get_string('desc'), $this->thead($html));

        // The sort is the user's preference now: the next visit, without parameters, keeps it.
        $again = $this->rows($this->render_page(['decisionstatus' => 'all']));
        $this->assertSame(['Top', 'Middle', 'Unreviewed'], array_column($again, 0));
        $html = $this->render_page(['decisionstatus' => 'all', 'tsort' => 'title', 'tdir' => SORT_ASC]);
        $this->assertSame(['Middle', 'Top', 'Unreviewed'], array_column($this->rows($html), 0));
    }

    /**
     * Track is shown for all tracks and left out when one track is filtered; Latest
     * decision is left out on "Not yet decided". Title and the checkbox have no hide icon,
     * and a hand-made request to hide the title is ignored.
     */
    public function test_pinned_and_fixed_columns(): void {
        $track = get_string('track', 'mod_confsubmissions');
        $decision = get_string('lastdecisioncolumn', 'mod_confprogram');

        $thead = $this->thead($this->render_page(['decisionstatus' => 'all']));
        $this->assertStringContainsString($track, $thead);
        $this->assertStringContainsString($decision, $thead);
        $this->assertStringContainsString('data-column="track"', $thead);
        $this->assertStringNotContainsString('data-column="title"', $thead);
        $this->assertStringNotContainsString('data-column="select"', $thead);

        $teaching = $GLOBALS['DB']->get_field('confsubmissions_track', 'id', ['name' => 'Teaching practice']);
        $html = $this->render_page(['decisionstatus' => 'all', 'trackid' => $teaching]);
        $this->assertStringNotContainsString($track, $this->thead($html));
        $this->assertEqualsCanonicalizing(['Unreviewed', 'Top'], array_column($this->rows($html), 0));

        $this->assertStringNotContainsString($decision, $this->thead($this->render_page(['decisionstatus' => 'none'])));

        $html = $this->render_page(['decisionstatus' => 'all', 'thide' => 'title']);
        $this->assertCount(3, $this->rows($html));
    }

    /**
     * The headline use (owner, 2026-12-05: "Sort by score, so that we can approve the higher
     * ones"): Average's first click sorts highest first; "Select all over" reads each row's
     * data-average, which sits on that row's own checkbox; and applying a decision to the
     * ids at or over the mark decides exactly those submissions.
     */
    public function test_sort_by_score_then_select_over_the_mark_decides_the_right_ones(): void {
        global $DB, $USER;

        $html = $this->render_page(['decisionstatus' => 'all']);
        $this->assertMatchesRegularExpression('~data-sortby="average"[^>]*data-sortorder="' . SORT_DESC . '"~', $html);

        $html = $this->render_page(['decisionstatus' => 'all', 'tsort' => 'average', 'tdir' => SORT_DESC]);
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $averages = [];
        foreach ((new \DOMXPath($dom))->query('//input[@name="submissionids[]"]') as $checkbox) {
            if ($checkbox->hasAttribute('data-average')) {
                $averages[(int) $checkbox->getAttribute('value')] = (float) $checkbox->getAttribute('data-average');
            }
        }
        $this->assertSame([$this->ids['Top'] => 90.0, $this->ids['Middle'] => 50.0], $averages);

        // What decisions.js ticks for a passing grade of 60, then Apply to selected.
        $selected = array_keys(array_filter($averages, static fn(float $average): bool => $average >= 60));
        $confprogram = $DB->get_record('confprogram', ['id' => $this->cm->instance]);
        $confsubmissionscm = get_coursemodule_from_id('confsubmissions', $confprogram->confsubmissionscmid);
        $count = local\decision_report::apply_bulk_decision(
            (int) $confprogram->id,
            (int) $confsubmissionscm->instance,
            $selected,
            'accept',
            [],
            (int) $USER->id
        );
        $this->assertSame(1, $count);
        $decided = $DB->get_fieldset_select('confprogram_decision', 'submissionid', 'confprogram = ?', [$confprogram->id]);
        $this->assertSame([$this->ids['Top']], array_map('intval', $decided));
    }

    /**
     * A title with an ampersand reaches the row's aria-labels once escaped: html_writer
     * escapes attributes itself, so an escaped format_string() there was read out as
     * "Q&amp;A" (preflight 2026-12-06, 7e).
     */
    public function test_aria_labels_carry_the_title_escaped_once(): void {
        global $DB;
        $DB->set_field('confsubmissions_submission', 'title', 'Q&A for teachers', ['id' => $this->ids['Top']]);
        $html = $this->render_page(['decisionstatus' => 'all']);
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
        $this->assertCount(3, $labels);
        foreach ($labels as $label) {
            $this->assertStringContainsString('Q&A for teachers', $label);
        }
    }

    /**
     * Filtered to a number of reviews, the report lists only the submissions with at least that many, so "Select all
     * over" the passing grade cannot tick one with a single high score (owner, 2026-12-27).
     */
    public function test_filter_by_number_of_reviews(): void {
        $confprogramid = (int) $this->cm->instance;
        $review = fn(string $title, float $grade) => api::upsert_review(
            $confprogramid,
            $this->ids[$title],
            (int) $this->getDataGenerator()->create_user()->id,
            1,
            1,
            $grade
        );
        $titles = fn(array $params): array => array_column($this->rows($this->render_page($params + ['tsort' => 'title'])), 0);
        $review('Middle', 80.0);

        $this->assertSame(['Middle'], $titles(['decisionstatus' => 'all', 'minreviews' => 2]));
        $this->assertSame(['Middle', 'Top'], $titles(['decisionstatus' => 'all', 'minreviews' => 1]));
        foreach (['0', '', '-3'] as $any) {
            $this->assertSame(['Middle', 'Top', 'Unreviewed'], $titles(['decisionstatus' => 'all', 'minreviews' => $any]));
        }
        // With the other filters.
        $teaching = $GLOBALS['DB']->get_field('confsubmissions_track', 'id', ['name' => 'Teaching practice']);
        $this->assertSame(['Top'], $titles(['decisionstatus' => 'none', 'minreviews' => 1, 'trackid' => $teaching]));
    }

    /**
     * The decision form posts the filters, so the report comes back as it was after a decision.
     */
    public function test_decision_form_keeps_the_filters(): void {
        $teaching = $GLOBALS['DB']->get_field('confsubmissions_track', 'id', ['name' => 'Teaching practice']);
        $html = $this->render_page(['decisionstatus' => 'all', 'trackid' => $teaching, 'minreviews' => 1]);
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $posted = [];
        foreach ((new \DOMXPath($dom))->query('//form[@id="mod_confprogram-decisions-form"]//input[@type="hidden"]') as $input) {
            $posted[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $this->assertSame('all', $posted['decisionstatus'] ?? null);
        $this->assertSame((string) $teaching, $posted['trackid'] ?? null);
        $this->assertSame('1', $posted['minreviews'] ?? null);
    }

    /**
     * Reviews sorts by how many there are, most first on the first click.
     */
    public function test_sort_by_number_of_reviews(): void {
        api::upsert_review(
            (int) $this->cm->instance,
            $this->ids['Middle'],
            (int) $this->getDataGenerator()->create_user()->id,
            1,
            1,
            10.0
        );
        $html = $this->render_page(['decisionstatus' => 'all', 'tsort' => 'reviews', 'tdir' => SORT_DESC]);
        $this->assertSame(['Middle', 'Top', 'Unreviewed'], array_column($this->rows($html), 0));
        $html = $this->render_page(['decisionstatus' => 'all', 'tsort' => 'title', 'tdir' => SORT_ASC]);
        $this->assertMatchesRegularExpression('~data-sortby="reviews"[^>]*data-sortorder="' . SORT_DESC . '"~', $html);
    }
}
