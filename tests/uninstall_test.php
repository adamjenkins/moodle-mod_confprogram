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
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Uninstalling the plugin removes the user preferences its tables saved (preflight
 * 2026-12-06, 4c): core's uninstall_plugin() leaves a plugin's user preferences behind.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('xmldb_confprogram_uninstall')]
final class uninstall_test extends advanced_testcase {
    /**
     * Every user's saved table preferences go; another component's table preference stays.
     */
    public function test_uninstall_removes_table_preferences(): void {
        global $CFG, $DB;
        $this->resetAfterTest();

        $one = $this->getDataGenerator()->create_user();
        $two = $this->getDataGenerator()->create_user();
        set_user_preference('flextable_mod_confprogram-decisions', '{"sortby":{"average":3}}', $one);
        set_user_preference('flextable_mod_confprogram-selfselect', '{"sortby":{"track":4}}', $two);
        set_user_preference('flextable_mod_confprogram-index', '{"sortby":{"title":4}}', $two);
        set_user_preference('flextable_grading-table', '{"sortby":{"fullname":4}}', $one);

        if (file_exists($CFG->dirroot . '/mod/confprogram/db/uninstall.php')) {
            require_once($CFG->dirroot . '/mod/confprogram/db/uninstall.php');
        }
        if (function_exists('xmldb_confprogram_uninstall')) {
            $this->assertTrue(xmldb_confprogram_uninstall());
        }

        $left = $DB->get_fieldset_select('user_preferences', 'name', 'userid IN (?, ?)', [$one->id, $two->id]);
        $this->assertSame(['flextable_grading-table'], array_values(array_filter(
            $left,
            static fn(string $name): bool => str_starts_with($name, 'flextable_')
        )));
    }
}
