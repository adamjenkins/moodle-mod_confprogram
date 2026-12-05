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

/**
 * The decision report's table (decisions.php): a sortable_table whose columns can also be
 * hidden and shown from their headers, kept in the user's preferences like the sort.
 *
 * Core has no per-column "not collapsible" switch, so this class keeps the selection
 * checkbox and the title, the columns the bulk tools and the reader rely on, from ever
 * being collapsed.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class decision_table extends sortable_table {
    /** @var string[] Columns that never get a hide icon and cannot be collapsed by URL either. */
    public const NOT_COLLAPSIBLE = ['select', 'title'];

    /**
     * No hide/show icon on the columns that must stay.
     *
     * @param string $column The column name
     * @param int $index The column index
     * @return string The link HTML, or '' for a column that cannot be collapsed
     */
    protected function show_hide_link($column, $index) {
        if (in_array($column, self::NOT_COLLAPSIBLE, true)) {
            return '';
        }
        return parent::show_hide_link($column, $index);
    }

    /**
     * Core's preference handling, except that a request to hide a fixed column (only a
     * hand-made thide link can ask) is ignored: core keeps its preferences private, so
     * the request is hidden from it for this one call instead.
     *
     * @return void
     */
    protected function initialise_table_preferences(): void {
        $hideparam = $this->request[TABLE_VAR_HIDE];
        $hide = optional_param($hideparam, '', PARAM_ALPHANUMEXT);
        if (!in_array($hide, self::NOT_COLLAPSIBLE, true)) {
            parent::initialise_table_preferences();
            return;
        }
        $this->request[TABLE_VAR_HIDE] = $hideparam . '_ignored';
        try {
            parent::initialise_table_preferences();
        } finally {
            $this->request[TABLE_VAR_HIDE] = $hideparam;
        }
    }
}
