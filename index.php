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
 * List of all confprogram instances in a course.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confprogram/lib.php');

$courseid = required_param('id', PARAM_INT);

$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
require_login($course);

$coursecontext = context_course::instance($course->id);

$PAGE->set_url('/mod/confprogram/index.php', ['id' => $course->id]);
$PAGE->set_title(get_string('modulenameplural', 'mod_confprogram'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($coursecontext);
$PAGE->set_pagelayout('incourse');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_confprogram'));

$modinfo = get_fast_modinfo($course);
$instances = $modinfo->get_instances_of('confprogram');

if (!$instances) {
    echo $OUTPUT->notification(get_string('noinstances', 'mod_confprogram'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Sorts from its headers, by name or phase.
$table = new \mod_confprogram\table\sortable_table('mod_confprogram-index', [
    'title' => get_string('name'),
    'phase' => get_string('phase', 'mod_confprogram'),
], $PAGE->url, [], ['title', 'phase']);
$table->set_attribute('class', 'generaltable mod_index');
$rows = [];

foreach ($instances as $cm) {
    if (!$cm->uservisible) {
        continue;
    }

    $confprogram = $DB->get_record('confprogram', ['id' => $cm->instance], '*', MUST_EXIST);
    $link = html_writer::link(
        new moodle_url('/mod/confprogram/view.php', ['id' => $cm->id]),
        format_string($confprogram->name)
    );

    $phase = get_string('phase_' . $confprogram->phase, 'mod_confprogram');
    $rows[] = (object) [
        'cells'    => ['title' => $link, 'phase' => $phase],
        'sortkeys' => ['title' => format_string($confprogram->name, true, ['escape' => false]), 'phase' => $phase],
    ];
}

$table->output_rows($rows);

echo $OUTPUT->footer();
