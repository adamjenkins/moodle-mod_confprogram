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

/**
 * Test data generator for mod_confprogram.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Test data generator for mod_confprogram.
 *
 * confsubmissionscmid is a required field on confprogram. PHPUnit tests pass an existing
 * mod_confsubmissions course-module id explicitly; when none is given (Behat's "the following
 * "activities" exist" step cannot know a cm id in advance), the course's first
 * mod_confsubmissions activity is used.
 */
class mod_confprogram_generator extends testing_module_generator {
    /**
     * Creates a confprogram instance, linking it to the course's Conference Submissions
     * activity when no confsubmissionscmid is given.
     *
     * @param array|stdClass|null $record
     * @param array|null $options
     * @return stdClass The created instance
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array) $record;
        if (empty($record['confsubmissionscmid']) && !empty($record['course'])) {
            $cms = get_coursemodules_in_course('confsubmissions', (int) $record['course']);
            if ($cms) {
                $record['confsubmissionscmid'] = (int) reset($cms)->id;
            }
        }
        return parent::create_instance($record, $options);
    }
}
