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

namespace mod_confprogram\table;

use mod_confprogram\local\table_sort;

/**
 * A table with click-to-sort headers, for every list this plugin shows (owner, 2026-12-05:
 * "Sortable columns are almost always going to be wanted").
 *
 * Core's flexible_table draws the headers and keeps each user's sort in their preferences.
 * The rows are built and sorted in PHP (table_sort), because each one draws on several
 * plugins' records rather than one SQL query. A tie on the sort column goes to the title,
 * when the table has one; a column listed as descending-first (such as an average score,
 * where the highest is wanted first) sorts highest first on its first click.
 *
 * Use: construct, optionally set attributes or collapsible(), then output_rows() with rows
 * whose ->cells and ->sortkeys are keyed by column name.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sortable_table extends \core_table\flexible_table {
    /**
     * @var string[] The id of every table the plugin shows. Core keeps each user's sort and
     *     hidden columns in the preference flextable_<id>, which the privacy provider exports
     *     and the uninstall removes (preference_names()).
     */
    public const TABLE_IDS = [
        'mod_confprogram-decisions',
        'mod_confprogram-pendingreviews',
        'mod_confprogram-completedreviews',
        'mod_confprogram-selfselect',
        'mod_confprogram-assign',
        'mod_confprogram-unvetted',
        'mod_confprogram-pendingnotifications',
        'mod_confprogram-index',
    ];

    /** @var string[] Columns compared as text. */
    protected array $textcolumns;

    /** @var string[] Columns whose first click sorts descending. */
    protected array $descfirst;

    /**
     * Sets up the columns, headers and sorting.
     *
     * @param string $uniqueid The table's id, also the key of its saved preferences
     * @param array $columns Column name => header HTML, in display order
     * @param \moodle_url $baseurl The page URL the header links go to (with its filters)
     * @param string[] $nosort Columns that cannot be sorted (checkboxes, actions)
     * @param string[] $textcolumns Columns compared as text; the rest by value
     * @param string[] $descfirst Columns whose first click sorts highest first
     * @param string $paramsuffix Suffix for the URL parameters (tsort, tdir, thide, tshow,
     *     treset), so several tables on one page sort independently; '' for the core names
     */
    public function __construct(
        string $uniqueid,
        array $columns,
        \moodle_url $baseurl,
        array $nosort = [],
        array $textcolumns = [],
        array $descfirst = [],
        string $paramsuffix = ''
    ) {
        parent::__construct($uniqueid);
        if ($paramsuffix !== '') {
            $this->set_control_variables([
                TABLE_VAR_SORT  => 'tsort' . $paramsuffix,
                TABLE_VAR_DIR   => 'tdir' . $paramsuffix,
                TABLE_VAR_HIDE  => 'thide' . $paramsuffix,
                TABLE_VAR_SHOW  => 'tshow' . $paramsuffix,
                TABLE_VAR_RESET => 'treset' . $paramsuffix,
            ]);
        }
        $this->textcolumns = $textcolumns;
        $this->descfirst = $descfirst;
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->define_baseurl($baseurl);
        $this->sortable(true);
        foreach ($nosort as $column) {
            $this->no_sorting($column);
        }
        // One sort column at a time; ties go to the title (output_rows()).
        $this->maxsortkeys = 1;
        $this->is_persistent(true);
        $this->set_attribute('class', 'generaltable');
        $this->set_attribute('id', $uniqueid);
    }

    /**
     * The user preference names in which core keeps these tables' sort and hidden columns.
     *
     * @return string[]
     */
    public static function preference_names(): array {
        return array_map(static fn(string $id): string => 'flextable_' . $id, self::TABLE_IDS);
    }

    /**
     * Sorts the rows by the user's choice and prints the table.
     *
     * @param \stdClass[] $rows Each with ->cells (column => HTML), ->sortkeys (column =>
     *     value; null sorts last) and optionally ->class (the row's CSS class)
     * @return void
     */
    public function output_rows(array $rows): void {
        // All rows on one page: core pads a table with hidden empty rows up to its page size,
        // and points the hide icons' aria-controls at that many rows.
        $this->pagesize = max(1, count($rows));
        if (!$this->setup) {
            $this->setup();
        }
        $sortby = $this->get_sort_columns();
        if ($sortby && isset($this->columns['title']) && !isset($sortby['title'])) {
            $sortby['title'] = SORT_ASC;
        }
        $columns = array_keys($this->columns);
        foreach (table_sort::sort_rows($rows, $sortby, $this->textcolumns) as $row) {
            $this->add_data(
                array_map(static fn(string $column) => $row->cells[$column] ?? '', $columns),
                $row->class ?? ''
            );
        }
        $this->finish_output();
    }

    /**
     * Core's header sort link, except that a column not yet sorted starts ascending, or
     * descending when it is listed as descending-first, rather than taking the direction of
     * whatever column was sorted before.
     *
     * @param string $text The header text
     * @param string $column The column name
     * @param bool $isprimary Whether the table is sorted by this column now
     * @param int $order The current primary order, SORT_ASC or SORT_DESC
     * @return string The link HTML, with the sort icon on the sorted column
     */
    protected function sort_link($text, $column, $isprimary, $order) {
        $current = $this->get_sort_columns();
        if (array_key_exists($column, $current)) {
            $sortorder = (int) $current[$column] === SORT_ASC ? SORT_DESC : SORT_ASC;
        } else {
            $sortorder = in_array($column, $this->descfirst, true) ? SORT_DESC : SORT_ASC;
        }
        $label = get_string((int) $sortorder === SORT_DESC ? 'sortbyxreverse' : 'sortbyx', 'moodle', $text);
        return \html_writer::link(
            $this->baseurl->out(false, [
                $this->request[TABLE_VAR_SORT] => $column,
                $this->request[TABLE_VAR_DIR]  => $sortorder,
            ]),
            $text,
            [
                'data-sortable'  => $this->is_sortable($column),
                'data-sortby'    => $column,
                'data-sortorder' => $sortorder,
                'role'           => 'button',
                'aria-label'     => $label,
            ]
        ) . ' ' . $this->sort_icon($isprimary, $order);
    }
}
