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

namespace mod_confprogram\local;

/**
 * Sorts table rows built in PHP by a flexible_table's sort columns: the plugin's tables
 * draw on several plugins' records, so they are sorted after loading rather than in SQL.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_sort {
    /**
     * Sorts rows by sort columns (flexible_table::get_sort_columns(): column => SORT_ASC or
     * SORT_DESC, the first one primary). Text columns compare by the user's language
     * (\core_collator); other columns by value, with a row that has none (null) last in
     * either direction. Rows that tie keep their incoming order, so with no sort at all the
     * table keeps its default order.
     *
     * @param \stdClass[] $rows Rows, each with ->sortkeys: column => value
     * @param array $sortby Column => SORT_ASC|SORT_DESC
     * @param string[] $textcolumns The columns compared as text
     * @return \stdClass[] The rows, sorted, re-indexed from 0
     */
    public static function sort_rows(array $rows, array $sortby, array $textcolumns): array {
        $rows = array_values($rows);
        if (!$sortby || count($rows) < 2) {
            return $rows;
        }

        // Text is ranked once per column with the collator, then compared as numbers.
        $ranks = [];
        foreach (array_keys($sortby) as $column) {
            if (!in_array($column, $textcolumns, true)) {
                continue;
            }
            $values = [];
            foreach ($rows as $index => $row) {
                $values[$index] = (string) ($row->sortkeys[$column] ?? '');
            }
            \core_collator::asort($values);
            $rank = 0;
            $previous = null;
            foreach ($values as $index => $value) {
                if ($previous !== null && $value !== $previous) {
                    $rank++;
                }
                $ranks[$column][$index] = $rank;
                $previous = $value;
            }
        }

        $order = array_keys($rows);
        usort($order, static function (int $a, int $b) use ($rows, $sortby, $ranks): int {
            foreach ($sortby as $column => $direction) {
                if (isset($ranks[$column])) {
                    $first = $ranks[$column][$a];
                    $second = $ranks[$column][$b];
                } else {
                    $first = $rows[$a]->sortkeys[$column] ?? null;
                    $second = $rows[$b]->sortkeys[$column] ?? null;
                    if ($first === null || $second === null) {
                        if ($first === $second) {
                            continue;
                        }
                        // No value: last, whichever way the column is sorted.
                        return $first === null ? 1 : -1;
                    }
                }
                $compare = $first <=> $second;
                if ($compare !== 0) {
                    return (int) $direction === SORT_DESC ? -$compare : $compare;
                }
            }
            return $a <=> $b;
        });

        return array_map(static fn(int $index): \stdClass => $rows[$index], $order);
    }
}
