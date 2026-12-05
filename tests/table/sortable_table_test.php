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

namespace mod_confprogram\table;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for sortable_table, as the review queue uses it: three tables on one page, each
 * sorted from its own header parameters (Pending, Completed with Grade highest first, and
 * the self-select list by Track).
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(sortable_table::class)]
final class sortable_table_test extends advanced_testcase {
    /**
     * The review queue's rows: title, track, grade (null: not graded).
     *
     * @return \stdClass[]
     */
    private function rows(): array {
        $rows = [];
        $specs = [
            ['Beta', 'Teaching practice', 40.0],
            ['Alpha', 'Development', 70.0],
            ['Gamma', 'Development', null],
            ['Delta', 'Teaching practice', 70.0],
        ];
        foreach ($specs as [$title, $track, $grade]) {
            $rows[] = (object) [
                'cells'    => ['title' => $title, 'track' => $track, 'grade' => $grade ?? '-', 'action' => ''],
                'sortkeys' => ['title' => $title, 'track' => $track, 'grade' => $grade],
            ];
        }
        return $rows;
    }

    /**
     * Builds a table like the review queue's, with the given parameter suffix.
     *
     * @param string $suffix The URL parameter suffix
     * @return sortable_table
     */
    private function table(string $suffix): sortable_table {
        return new sortable_table(
            'mod_confprogram-test' . $suffix,
            ['title' => 'Title', 'track' => 'Track', 'grade' => 'Grade', 'action' => ''],
            new \moodle_url('/mod/confprogram/review.php', ['id' => 1]),
            ['action'],
            ['title', 'track'],
            ['grade'],
            $suffix
        );
    }

    /**
     * Prints a table and returns its HTML and its rows' titles in order.
     *
     * @param sortable_table $table
     * @return array{0: string, 1: string[]} [HTML, titles]
     */
    private function print_table(sortable_table $table): array {
        ob_start();
        $table->output_rows($this->rows());
        $html = ob_get_clean();
        preg_match_all('~_r\d+_c0"[^>]*>([^<]*)</td>~', $html, $matches);
        return [$html, $matches[1]];
    }

    /**
     * Each table reads only its own parameters, and keeps its sort in the user's
     * preferences; a grade sorts highest first with an ungraded row last, ties by title.
     */
    public function test_tables_on_one_page_sort_independently(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $_GET = ['tsortc' => 'grade', 'tdirc' => SORT_DESC, 'tsorts' => 'track', 'tdirs' => SORT_ASC];
        [, $completed] = $this->print_table($this->table('c'));
        [, $selfselect] = $this->print_table($this->table('s'));
        [, $pending] = $this->print_table($this->table('p'));
        $_GET = [];

        $this->assertSame(['Alpha', 'Delta', 'Beta', 'Gamma'], $completed);
        $this->assertSame(['Alpha', 'Gamma', 'Beta', 'Delta'], $selfselect);
        $this->assertSame(['Beta', 'Alpha', 'Gamma', 'Delta'], $pending);

        // A later visit with no parameters keeps each table's own sort.
        [, $completed] = $this->print_table($this->table('c'));
        [, $selfselect] = $this->print_table($this->table('s'));
        $this->assertSame(['Alpha', 'Delta', 'Beta', 'Gamma'], $completed);
        $this->assertSame(['Alpha', 'Gamma', 'Beta', 'Delta'], $selfselect);
    }

    /**
     * Header links: Grade (descending-first) starts highest first, other unsorted columns
     * ascending, the sorted column flips; the action column has no link.
     */
    public function test_header_links_start_in_the_right_direction(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $_GET = ['tsortc' => 'title', 'tdirc' => SORT_ASC];
        [$html] = $this->print_table($this->table('c'));
        $_GET = [];

        $this->assertMatchesRegularExpression('~data-sortby="grade"[^>]*data-sortorder="' . SORT_DESC . '"~', $html);
        $this->assertMatchesRegularExpression('~data-sortby="track"[^>]*data-sortorder="' . SORT_ASC . '"~', $html);
        $this->assertMatchesRegularExpression('~data-sortby="title"[^>]*data-sortorder="' . SORT_DESC . '"~', $html);
        $this->assertStringContainsString('tsortc=grade&amp;tdirc=' . SORT_DESC, $html);
        $this->assertStringNotContainsString('data-sortby="action"', $html);
    }

    /**
     * Every table the pages build is listed in TABLE_IDS, so its saved preference is
     * exported by the privacy provider and removed on uninstall.
     */
    public function test_every_table_id_is_listed(): void {
        $root = dirname(__DIR__, 2);
        $ids = [];
        foreach (glob($root . '/*.php') as $file) {
            preg_match_all("~(?:sortable_table|decision_table)\(\s*'([^']+)'~", file_get_contents($file), $matches);
            $ids = array_merge($ids, $matches[1]);
        }
        $this->assertCount(8, $ids);
        $this->assertEqualsCanonicalizing(sortable_table::TABLE_IDS, $ids);
    }
}
