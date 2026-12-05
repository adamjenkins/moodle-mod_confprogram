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
 * Behat data generator for mod_confprogram.
 *
 * @package    mod_confprogram
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_confprogram_generator extends behat_generator_base {
    /**
     * Entities this generator creates: submissions for a confprogram to vet.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'submissions' => [
                'singular'      => 'submission',
                'datagenerator' => 'submission',
                'required'      => ['confsubmissions', 'title'],
                'switchids'     => ['confsubmissions' => 'confsubmissionsid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * The Conference Submissions instance id for an activity idnumber.
     *
     * @param string $idnumber The activity's idnumber
     * @return int The confsubmissions instance id
     */
    protected function get_confsubmissions_id(string $idnumber): int {
        $cm = get_coursemodule_from_id('confsubmissions', $this->get_activity_id($idnumber), 0, false, MUST_EXIST);
        return (int) $cm->instance;
    }
}
