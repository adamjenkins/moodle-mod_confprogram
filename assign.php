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
 * Reviewer/reviewer-group assignment screen for mod_confprogram.
 *
 * Lists non-unvetted submissions from the linked mod_confsubmissions
 * instance, optionally filtered by track, or by one of two mutually
 * exclusive modes: a single-submission "focus" (from an old direct link,
 * still supported), or every resubmit-decided submission at once (from
 * decisions.php's "Start a new round" bulk link, via ?resubmitted=1).
 * Supports assigning an individual reviewer per submission, and, when
 * groupreviewmode is on, bulk-assigning a reviewer group to a checked set
 * of submissions -- which is exactly what makes the ?resubmitted=1 mode
 * useful: it lands the organiser directly on that existing bulk-assign UI,
 * pre-filtered to the whole batch that needs a new round's reviewer.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confprogram/lib.php');
require_once($CFG->libdir . '/grouplib.php');

use mod_confprogram\api;
use mod_confprogram\local\conflict;
use mod_confprogram\local\decision_report;
use mod_confprogram\local\field_formatter;
use mod_confprogram\local\reviewer_workload;
use mod_confprogram\local\rounds;
use mod_confsubmissions\api as submissions_api;

$id = required_param('id', PARAM_INT);
$filtertrack = optional_param('trackid', '', PARAM_INT);
$focus = optional_param('focus', 0, PARAM_INT);
$resubmitted = optional_param('resubmitted', 0, PARAM_BOOL);

// Whichever of the two mutually-exclusive non-default filter modes is active
// (if any), so every POST-handling redirect below can preserve it -- otherwise
// bulk-assigning reviewers while viewing a filtered set would silently kick
// the organiser back to the unfiltered view after every single action.
$backurlsuffix = $focus ? ('&focus=' . $focus) : ($resubmitted ? '&resubmitted=1' : '');

[$course, $cm] = get_course_and_cm_from_cmid($id, 'confprogram');
$confprogram = $DB->get_record('confprogram', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/confprogram:managereviewers', $context);

$pageurl = new moodle_url('/mod/confprogram/assign.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confprogram->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$confsubmissionscm = get_coursemodule_from_id('confsubmissions', $confprogram->confsubmissionscmid, 0, false, MUST_EXIST);

// Returns the submission only if it belongs to the mod_confsubmissions instance this
// confprogram vets, else null. mod_confsubmissions\api::get_submission() looks up by a
// bare global id with no instance scoping, so every caller here must re-check this
// before trusting or acting on a submissionid taken from a request param. A withdrawn
// submission is null too: it takes no reviewers (owner, 2026-12-14).
$getownsubmission = function (int $submissionid) use ($confsubmissionscm): ?\stdClass {
    $submission = submissions_api::get_submission($submissionid);
    if (!$submission || (int) $submission->confsubmissions !== (int) $confsubmissionscm->instance) {
        return null;
    }
    if (api::is_withdrawn($submission)) {
        return null;
    }
    return $submission;
};

// Review-phase-only screen: block state-changing actions here too, not just rendering,
// so assignments cannot still be mutated after the instance switches to Display phase.
if ($confprogram->phase !== 'review') {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('notinreviewphase', 'mod_confprogram'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Handle POST actions before rendering.
if (data_submitted()) {
    require_sesskey();

    if ($removeid = optional_param('removeassignment', 0, PARAM_INT)) {
        api::unassign((int) $confprogram->id, $removeid);
        redirect($pageurl->out(false) . $backurlsuffix);
    }

    if ($assignsubmissionid = optional_param('assignindividual', 0, PARAM_INT)) {
        if ($getownsubmission($assignsubmissionid)) {
            $reviewerid = optional_param('reviewerselect_' . $assignsubmissionid, 0, PARAM_INT);
            $eligible = get_users_by_capability($context, 'mod/confprogram:review', 'u.id');
            if ($reviewerid && array_key_exists($reviewerid, $eligible)) {
                // A presenter or co-author can never review their own submission: the API
                // refuses it whatever this page's reviewer list offered.
                if (conflict::is_presenter($reviewerid, $assignsubmissionid)) {
                    redirect(
                        $pageurl->out(false) . $backurlsuffix,
                        get_string('error:reviewerispresenter', 'mod_confprogram'),
                        null,
                        \core\output\notification::NOTIFY_ERROR
                    );
                }
                api::assign_reviewer((int) $confprogram->id, $assignsubmissionid, $reviewerid);

                $round = rounds::get_current_round((int) $confprogram->id, $assignsubmissionid);
                if (!reviewer_workload::has_capacity((int) $confprogram->id, $reviewerid, $round)) {
                    redirect(
                        $pageurl->out(false) . $backurlsuffix,
                        get_string('warningreviewercapreached', 'mod_confprogram'),
                        null,
                        \core\output\notification::NOTIFY_WARNING
                    );
                }
            }
        }
        redirect($pageurl->out(false) . $backurlsuffix);
    }

    if (optional_param('assigngroup', 0, PARAM_INT)) {
        $groupid = optional_param('groupselect', 0, PARAM_INT);
        $submissionids = optional_param_array('submissionids', [], PARAM_INT);
        $coursegroups = groups_get_all_groups($course->id);

        if ($groupid && array_key_exists($groupid, $coursegroups) && $submissionids) {
            foreach ($submissionids as $sid) {
                if ($getownsubmission((int) $sid)) {
                    api::assign_reviewer_group((int) $confprogram->id, (int) $sid, $groupid);
                }
            }
        }
        redirect($pageurl->out(false) . $backurlsuffix);
    }
}

// The activity name is already shown by core's page/activity header (see view.php).
$headinglevel = $PAGE->activityheader->get_heading_level();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('assignreviewers', 'mod_confprogram'), $headinglevel);

$unvettedids = array_map('intval', array_column(
    $DB->get_records('confprogram_unvetted', ['confprogram' => $confprogram->id], '', 'id, submissionid'),
    'submissionid'
));

$tracknames = [];
foreach (submissions_api::get_tracks($confsubmissionscm->id) as $track) {
    $tracknames[$track->id] = format_string($track->name);
}

if ($focus) {
    echo $OUTPUT->notification(get_string('focusedsubmission', 'mod_confprogram'), 'info');
    echo html_writer::tag('p', html_writer::link($pageurl, get_string('backtoall', 'mod_confprogram')));
    $submissions = [];
    $focussubmission = $getownsubmission($focus);
    if ($focussubmission && !in_array($focus, $unvettedids, true)) {
        $submissions[$focus] = $focussubmission;
    }
} else if ($resubmitted) {
    echo $OUTPUT->notification(get_string('resubmittedbanner', 'mod_confprogram'), 'info');
    echo html_writer::tag('p', html_writer::link($pageurl, get_string('backtoall', 'mod_confprogram')));
    $submissions = api::without_withdrawn(submissions_api::get_submissions_for_instance($confsubmissionscm->instance));
    foreach ($unvettedids as $uid) {
        unset($submissions[$uid]);
    }
    $submissions = decision_report::filter_resubmitted((int) $confprogram->id, $submissions);
} else {
    // Plain GET filter form: no JS required, matches mod_confsubmissions's view.php pattern.
    echo html_writer::start_tag('form', [
        'method' => 'get',
        'action' => $pageurl->out_omit_querystring(),
        'class'  => 'd-flex flex-wrap align-items-center mb-3',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id]);
    $trackfilteroptions = ['' => get_string('alltracks', 'mod_confsubmissions')] + $tracknames;
    echo html_writer::label(get_string('track', 'mod_confsubmissions'), 'menutrackid', false, ['class' => 'me-1']);
    echo html_writer::select($trackfilteroptions, 'trackid', $filtertrack, null, ['class' => 'me-3']);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');

    $filters = [];
    if ($filtertrack) {
        $filters['trackid'] = $filtertrack;
    }
    // TODO: consider pagination once submission volumes get large.
    $submissions = api::without_withdrawn(submissions_api::get_submissions_for_instance($confsubmissionscm->instance, $filters));
    foreach ($unvettedids as $uid) {
        unset($submissions[$uid]);
    }
}

if (!$submissions) {
    echo $OUTPUT->notification(get_string('nosubmissionsfound', 'mod_confsubmissions'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$eligiblereviewers = get_users_by_capability($context, 'mod/confprogram:review', 'u.*', 'u.lastname ASC, u.firstname ASC');
$presentingbyreviewer = [];
foreach ($eligiblereviewers as $reviewer) {
    $presentingbyreviewer[(int) $reviewer->id] = conflict::filter_presenter_submissions(
        (int) $reviewer->id,
        array_keys($submissions)
    );
}
$coursegroups = groups_get_all_groups($course->id);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out_omit_querystring()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id]);
if ($focus) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'focus', 'value' => $focus]);
} else if ($resubmitted) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'resubmitted', 'value' => 1]);
}
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);

// The select column only exists in group-review mode (it feeds the bulk group assignment
// below); without it there would be an empty column with a blank header. Track is left out
// when one track is filtered, where every row would show the same one.
$columns = $confprogram->groupreviewmode ? ['select' => get_string('select')] : [];
$columns['title'] = get_string('title', 'mod_confsubmissions');
if (!$filtertrack || $focus || $resubmitted) {
    $columns['track'] = get_string('track', 'mod_confsubmissions');
}
$columns['reviewers'] = get_string('currentreviewers', 'mod_confprogram');
$columns['assign'] = get_string('assignreviewer', 'mod_confprogram');
// Sorts from its headers (Reviewers: by how many are assigned); the URL keeps the view.
$tableurl = new moodle_url($pageurl, array_filter([
    'trackid'     => $focus || $resubmitted ? '' : $filtertrack,
    'focus'       => $focus,
    'resubmitted' => $resubmitted ? 1 : 0,
]));
$table = new \mod_confprogram\table\sortable_table(
    'mod_confprogram-assign',
    $columns,
    $tableurl,
    ['select', 'assign'],
    ['title', 'track']
);
$rows = [];

foreach ($submissions as $submission) {
    $assignments = api::get_assignments((int) $confprogram->id, (int) $submission->id);

    $assignmentlines = [];
    foreach ($assignments as $assignment) {
        if (!empty($assignment->reviewerid)) {
            $reviewer = \core_user::get_user($assignment->reviewerid);
            $label = $reviewer ? fullname($reviewer) : '-';
            if (!empty($assignment->selfselected)) {
                $label = get_string('selfselectedlabel', 'mod_confprogram', $label);
            }
        } else {
            $group = $coursegroups[$assignment->reviewergroupid] ?? null;
            $label = $group ? get_string('reviewergroup', 'mod_confprogram', format_string($group->name)) : '-';
        }
        $removebutton = html_writer::tag('button', get_string('remove'), [
            'type'  => 'submit',
            'name'  => 'removeassignment',
            'value' => $assignment->id,
            'class' => 'btn btn-link btn-sm p-0 ms-2',
        ]);
        $assignmentlines[] = html_writer::tag('span', s($label) . ' ' . $removebutton);
    }
    $currentcell = $assignmentlines
        ? implode(html_writer::empty_tag('br'), $assignmentlines)
        : get_string('noreviewersassigned', 'mod_confprogram');

    // Presenters and co-authors of this submission are left out of its list.
    $reviewerselect = [0 => get_string('selectreviewer', 'mod_confprogram')];
    foreach ($eligiblereviewers as $reviewer) {
        if (in_array((int) $submission->id, $presentingbyreviewer[(int) $reviewer->id] ?? [], true)) {
            continue;
        }
        // Escaped: html_writer::select() prints option labels as HTML.
        $reviewerselect[$reviewer->id] = s(fullname($reviewer));
    }
    $assigncell = html_writer::select($reviewerselect, 'reviewerselect_' . $submission->id, 0, null, [
        // Names WHICH submission this per-row select assigns a reviewer to (WCAG 4.1.2).
        'aria-label' => get_string('assignreviewer', 'mod_confprogram') . ': ' . field_formatter::plain_title($submission),
    ])
        . ' '
        . html_writer::tag('button', get_string('assignreviewer', 'mod_confprogram'), [
            'type'  => 'submit',
            'name'  => 'assignindividual',
            'value' => $submission->id,
            'class' => 'btn btn-secondary btn-sm',
        ]);

    $rows[] = (object) [
        'cells'    => [
            'select'    => html_writer::checkbox('submissionids[]', $submission->id, false, '', ['class' => 'me-1']),
            'title'     => format_string($submission->title),
            'track'     => field_formatter::get_track_pill_html($submission),
            'reviewers' => $currentcell,
            'assign'    => $assigncell,
        ],
        'sortkeys' => [
            'title'     => format_string($submission->title, true, ['escape' => false]),
            'track'     => $tracknames[(int) ($submission->trackid ?? 0)] ?? '',
            'reviewers' => count($assignments),
        ],
    ];
}

$table->output_rows($rows);

if ($confprogram->groupreviewmode) {
    echo $OUTPUT->heading(get_string('bulkassigngroup', 'mod_confprogram'), $headinglevel + 1);
    $groupoptions = [0 => get_string('selectgroup', 'mod_confprogram')];
    foreach ($coursegroups as $group) {
        $groupoptions[$group->id] = format_string($group->name);
    }
    echo html_writer::select($groupoptions, 'groupselect', 0, null, ['class' => 'me-2']);
    echo html_writer::tag('button', get_string('assigngroup', 'mod_confprogram'), [
        'type'  => 'submit',
        'name'  => 'assigngroup',
        'value' => 1,
        'class' => 'btn btn-primary',
    ]);
}

echo html_writer::end_tag('form');

echo $OUTPUT->footer();
