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
 * Decision report for mod_confprogram: a filterable table of non-unvetted
 * submissions with their current round's completed reviews, letting an
 * editing role record an Accept/Reject/Resubmit/Waitlist call individually
 * or in bulk across a checked selection. Unvetted submissions (exempt from
 * review) never appear: they are accepted automatically (MoodleMoot Japan 2027
 * spec, owner 2026-12-05; see \mod_confprogram\api::is_accepted()).
 *
 * The report opens filtered to "Not yet decided" (the organiser can pick "All").
 * Each row shows the average of its reviewer scores, which the bulk toolbar's
 * "Select all over" uses with the passing grade typed beside it; any criterion a
 * reviewer scored zero is flagged on that reviewer's line, which links to the
 * completed rubric (reviewview.php).
 *
 * See \mod_confprogram\local\rounds for the round-derivation rules this page
 * relies on. In short: a submission whose most recent decision is 'resubmit'
 * is already logically in the next round (round+1) the moment that decision
 * is saved. This page's "Start a new round" link is purely navigational (to
 * assign.php, filtered to every resubmit-decided submission via
 * ?resubmitted=1) and does not itself change any state -- see the docblock
 * on \mod_confprogram\local\rounds for the full reasoning.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confprogram/lib.php');

use mod_confprogram\api;
use mod_confprogram\local\decision_report;
use mod_confprogram\local\field_formatter;
use mod_confprogram\local\identity;
use mod_confsubmissions\api as submissions_api;

$id = required_param('id', PARAM_INT);
$filtertrack = optional_param('trackid', '', PARAM_INT);
// Opens on "Not yet decided"; "all" lifts the filter.
$filterstatus = optional_param('decisionstatus', 'none', PARAM_ALPHA);
// Only submissions with at least this many completed reviews; 0 or empty lifts the filter.
$filterreviews = max(0, optional_param('minreviews', 0, PARAM_INT));

[$course, $cm] = get_course_and_cm_from_cmid($id, 'confprogram');
$confprogram = $DB->get_record('confprogram', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/confprogram:decide', $context);

$pageurl = new moodle_url('/mod/confprogram/decisions.php', ['id' => $cm->id]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confprogram->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->requires->js_call_amd('mod_confprogram/decisions', 'init');

$confsubmissionscm = get_coursemodule_from_id('confsubmissions', $confprogram->confsubmissionscmid, 0, false, MUST_EXIST);
$confsubmissionscontext = context_module::instance($confsubmissionscm->id);
$caneditsubmissions = has_capability('mod/confsubmissions:editany', $confsubmissionscontext);

$returnurlparams = ['id' => $cm->id];
if ($filtertrack !== '') {
    $returnurlparams['trackid'] = $filtertrack;
}
$returnurlparams['decisionstatus'] = $filterstatus;
if ($filterreviews) {
    $returnurlparams['minreviews'] = $filterreviews;
}
$decisionsreturnurl = new moodle_url('/mod/confprogram/decisions.php', $returnurlparams);

// Review-phase-only screen: block state-changing actions here too, not just rendering.
if ($confprogram->phase !== 'review') {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('notinreviewphase', 'mod_confprogram'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$unvettedids = array_map('intval', array_column(
    $DB->get_records('confprogram_unvetted', ['confprogram' => $confprogram->id], '', 'id, submissionid'),
    'submissionid'
));

$validdecisions = ['accept', 'reject', 'resubmit', 'waitlist'];

if (data_submitted()) {
    require_sesskey();

    if (optional_param('applybulkdecision', 0, PARAM_INT)) {
        $bulkdecision = optional_param('bulkdecision', '', PARAM_ALPHA);
        $submissionids = optional_param_array('submissionids', [], PARAM_INT);

        // Nothing is applied until confirmed. decisions.js confirms in a dialog and sends
        // bulkconfirmed=1; without JavaScript the server shows the same list on a confirm
        // page first, whose Continue button sends it.
        if (!optional_param('bulkconfirmed', 0, PARAM_INT)) {
            $targets = in_array($bulkdecision, $validdecisions, true)
                ? decision_report::get_bulk_targets(
                    (int) $confprogram->id,
                    (int) $confsubmissionscm->instance,
                    $submissionids,
                    $unvettedids
                )
                : [];
            if (!$targets) {
                redirect(
                    $decisionsreturnurl,
                    get_string('bulknothingselected', 'mod_confprogram'),
                    null,
                    \core\output\notification::NOTIFY_WARNING
                );
            }
            echo $OUTPUT->header();
            echo $OUTPUT->heading(get_string('applybulkdecision', 'mod_confprogram'), $PAGE->activityheader->get_heading_level());
            echo decision_report::render_bulk_confirmation(
                $targets,
                $bulkdecision,
                $pageurl,
                $returnurlparams,
                $decisionsreturnurl
            );
            echo $OUTPUT->footer();
            exit;
        }

        $count = decision_report::apply_bulk_decision(
            (int) $confprogram->id,
            (int) $confsubmissionscm->instance,
            $submissionids,
            $bulkdecision,
            $unvettedids,
            (int) $USER->id
        );

        // Uses $decisionsreturnurl, not $pageurl: keeps the active track/status filters
        // through the redirect, matching assign.php's behaviour.
        redirect(
            $decisionsreturnurl,
            get_string($count === 1 ? 'bulkdecisionsavedone' : 'bulkdecisionsaved', 'mod_confprogram', $count),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    $decidesubmissionid = optional_param('decidesubmissionid', 0, PARAM_INT);

    // Unvetted submissions are refused here: they are accepted automatically.
    if ($decidesubmissionid) {
        $decision = optional_param('decision_' . $decidesubmissionid, '', PARAM_ALPHA);
        $saved = decision_report::apply_single_decision(
            (int) $confprogram->id,
            (int) $confsubmissionscm->instance,
            $decidesubmissionid,
            $decision,
            $unvettedids,
            (int) $USER->id
        );
        if ($saved) {
            redirect(
                $decisionsreturnurl,
                get_string('decisionsaved', 'mod_confprogram'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
    }
    redirect($decisionsreturnurl);
}

// The activity name is already shown by core's page/activity header (see view.php).
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('decisionreport', 'mod_confprogram'), $PAGE->activityheader->get_heading_level());

// Independent of any track/status filter below -- this is a call to action
// to go do a DIFFERENT task on assign.php, so it must reflect the true,
// unfiltered set, not whatever the table below currently happens to show.
// Withdrawn submissions are out of circulation: never listed, counted or decided here
// (owner, 2026-12-14); decision_report refuses them on the server as well.
$allsubmissions = api::without_withdrawn(submissions_api::get_submissions_for_instance($confsubmissionscm->instance));
foreach ($unvettedids as $uid) {
    unset($allsubmissions[$uid]);
}
$resubmitted = decision_report::filter_resubmitted((int) $confprogram->id, $allsubmissions);
if ($resubmitted) {
    $assignurl = new moodle_url('/mod/confprogram/assign.php', ['id' => $cm->id, 'resubmitted' => 1]);
    echo html_writer::tag('p', html_writer::link(
        $assignurl,
        get_string('startnewroundforresubmits', 'mod_confprogram', count($resubmitted)),
        ['class' => 'btn btn-outline-secondary btn-sm']
    ));
}

// Plain GET filter form: track + decision status + number of reviews. No JS required, matches
// assign.php's existing track-filter pattern.
echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => $pageurl->out_omit_querystring(),
    'class'  => 'd-flex flex-wrap align-items-center mb-3',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id]);

$tracknames = [];
foreach (submissions_api::get_tracks($confsubmissionscm->id) as $track) {
    $tracknames[$track->id] = format_string($track->name);
}
$trackfilteroptions = ['' => get_string('alltracks', 'mod_confsubmissions')] + $tracknames;
echo html_writer::label(get_string('track', 'mod_confsubmissions'), 'menutrackid', false, ['class' => 'me-1']);
echo html_writer::select($trackfilteroptions, 'trackid', $filtertrack, null, ['class' => 'me-3']);

$statusfilteroptions = [
    'all'      => get_string('alldecisionstatuses', 'mod_confprogram'),
    'none'     => get_string('nodecisionyet', 'mod_confprogram'),
    'accept'   => get_string('decision_accept', 'mod_confprogram'),
    'reject'   => get_string('decision_reject', 'mod_confprogram'),
    'resubmit' => get_string('decision_resubmit', 'mod_confprogram'),
    'waitlist' => get_string('decision_waitlist', 'mod_confprogram'),
];
echo html_writer::label(get_string('decisionstatus', 'mod_confprogram'), 'menudecisionstatus', false, ['class' => 'me-1']);
echo html_writer::select($statusfilteroptions, 'decisionstatus', $filterstatus, null, ['class' => 'me-3']);

// With the passing grade below, this keeps a submission with one high score from passing on
// that score alone (owner, 2026-12-27).
echo html_writer::label(get_string('minreviews', 'mod_confprogram'), 'mod_confprogram-minreviews', false, ['class' => 'me-1']);
echo html_writer::empty_tag('input', [
    'type'  => 'number',
    'id'    => 'mod_confprogram-minreviews',
    'name'  => 'minreviews',
    'value' => $filterreviews ?: '',
    'min'   => 0,
    'step'  => 1,
    'class' => 'form-control',
    'style' => 'width: 5em',
]);
echo html_writer::span($OUTPUT->help_icon('minreviews', 'mod_confprogram'), 'me-3');

echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');

$filters = [];
if ($filtertrack) {
    $filters['trackid'] = $filtertrack;
}
$submissions = api::without_withdrawn(submissions_api::get_submissions_for_instance($confsubmissionscm->instance, $filters));
foreach ($unvettedids as $uid) {
    unset($submissions[$uid]);
}

$decorated = decision_report::decorate_submissions((int) $confprogram->id, $submissions);
$decorated = decision_report::filter_by_decision_status($decorated, $filterstatus);
$decorated = decision_report::filter_by_min_reviews($decorated, $filterreviews);

if (!$decorated) {
    echo $OUTPUT->notification(get_string('nosubmissionsfound', 'mod_confsubmissions'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Independently check both capabilities: a :decide holder is not guaranteed to also hold
// :viewidentity (e.g. a coordinator role that decides but should still see reviews blind).
$canviewidentity = identity::can_view_identity($context);

// Who speaks and which presentation type, shown after the title. Names are not even loaded
// for a user who may not see them.
$listedids = array_map(
    static fn(\stdClass $row): int => (int) $row->submission->id,
    array_values($decorated)
);
$showauthors = identity::can_view_decision_authors($confprogram, $context);
$speakernames = $showauthors ? submissions_api::get_speaker_display_names($listedids) : [];
$typenames = array_map(
    static fn(\stdClass $type): string => format_string($type->name),
    submissions_api::get_submission_types($confsubmissionscm->id)
);
$extracellsfor = static function (\stdClass $submission) use ($showauthors, $speakernames, $typenames): array {
    $cells = [];
    if ($showauthors) {
        $cells[] = s(implode(', ', $speakernames[(int) $submission->id] ?? [])) ?: '-';
    }
    if ($typenames) {
        $cells[] = $typenames[(int) ($submission->submissiontypeid ?? 0)]
            ?? get_string('nosubmissiontype', 'mod_confprogram');
    }
    return $cells;
};

$decisionoptions = [];
foreach ($validdecisions as $decision) {
    $decisionoptions[$decision] = get_string('decision_' . $decision, 'mod_confprogram');
}

$decisioncellfor = static function (?\stdClass $latestdecision): string {
    return $latestdecision
        ? get_string('lastdecision', 'mod_confprogram', [
            'decision' => get_string('decision_' . $latestdecision->decision, 'mod_confprogram'),
            'round'    => $latestdecision->round,
        ])
        : get_string('nodecisionyet', 'mod_confprogram');
};
$decisioncontrolfor = static function (\stdClass $submission, array $options): string {
    return html_writer::div(html_writer::select(
        $options,
        'decision_' . $submission->id,
        '',
        ['' => get_string('makedecision', 'mod_confprogram')],
        [
            'class' => 'mod_confprogram-row-decision',
            // Names WHICH submission this per-row select decides -- the bulk select
            // at the top of the page already has a visually-hidden label (WCAG 4.1.2).
            'aria-label' => get_string('makedecision', 'mod_confprogram') . ': ' . field_formatter::plain_title($submission),
        ]
    ) . html_writer::tag('button', get_string('savedecision', 'mod_confprogram'), [
        'type'  => 'submit',
        'name'  => 'decidesubmissionid',
        'value' => $submission->id,
        'class' => 'btn btn-primary btn-sm',
    ]), 'mod_confprogram-decision-control');
};
// The submission's own page names its speakers, so no link where they are hidden here.
$canviewsubmissions = $showauthors && has_capability('mod/confsubmissions:viewall', $confsubmissionscontext);
$titlecellfor = static function (\stdClass $submission) use (
    $canviewsubmissions,
    $caneditsubmissions,
    $confsubmissionscm,
    $decisionsreturnurl
): string {
    $titlecell = format_string($submission->title);
    if ($canviewsubmissions) {
        $titlecell = html_writer::link(new moodle_url('/mod/confsubmissions/submission.php', [
            'id'           => $confsubmissionscm->id,
            'submissionid' => $submission->id,
        ]), $titlecell);
    }
    if ($caneditsubmissions) {
        $editurl = new moodle_url('/mod/confsubmissions/edit.php', [
            'id'           => $confsubmissionscm->id,
            'submissionid' => $submission->id,
            'returnurl'    => $decisionsreturnurl->out(false),
        ]);
        $titlecell .= ' ' . html_writer::link($editurl, get_string('edit'), [
            'class'      => 'ms-2',
            'aria-label' => get_string('editsubmissionlink', 'mod_confprogram', field_formatter::plain_title($submission)),
        ]);
    }
    return $titlecell;
};

if ($decorated) {
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $pageurl->out_omit_querystring(),
        'id'     => 'mod_confprogram-decisions-form',
    ]);
    // The filters go along, so that the report comes back filtered as it was.
    foreach ($returnurlparams + ['sesskey' => sesskey()] as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }

    echo html_writer::start_tag('div', ['class' => 'mod_confprogram-bulk-toolbar d-flex flex-wrap align-items-center gap-2 mb-3']);
    // Passing grade + "Select all over": ticks every row whose average reviewer score
    // reaches the grade (decision_report::ids_at_or_over() is the rule; decisions.js
    // applies it to each row checkbox's data-average).
    echo html_writer::label(get_string('passinggrade', 'mod_confprogram'), 'mod_confprogram-passinggrade', false);
    echo html_writer::empty_tag('input', [
        'type'  => 'number',
        'id'    => 'mod_confprogram-passinggrade',
        'class' => 'form-control mod_confprogram-passinggrade',
        'style' => 'width: 6em',
        'min'   => 0,
        'step'  => 'any',
    ]);
    echo html_writer::tag('button', get_string('selectallover', 'mod_confprogram'), [
        'type'  => 'button',
        'class' => 'btn btn-outline-secondary mod_confprogram-select-over me-3',
    ]);
    echo html_writer::label(
        get_string('makedecision', 'mod_confprogram'),
        'menubulkdecision',
        false,
        ['class' => 'visually-hidden']
    );
    echo html_writer::select(
        $decisionoptions,
        'bulkdecision',
        '',
        ['' => get_string('makedecision', 'mod_confprogram')],
        ['class' => 'me-2']
    );
    // Set to 1 by decisions.js once its dialog is confirmed; left at 0 (no JavaScript),
    // the server shows its own confirm page first.
    echo html_writer::empty_tag('input', [
        'type'  => 'hidden',
        'name'  => 'bulkconfirmed',
        'value' => 0,
        'class' => 'mod_confprogram-bulk-confirmed',
    ]);
    echo html_writer::tag('button', get_string('applybulkdecision', 'mod_confprogram'), [
        'type'  => 'submit',
        'name'  => 'applybulkdecision',
        'value' => 1,
        'class' => 'btn btn-primary mod_confprogram-apply-bulk-decision',
    ]);
    echo html_writer::end_tag('div');

    // Core's flexible_table: click a header to sort, hide or show a column; both choices
    // are kept in the user's preferences. A column a filter pins to one value is not
    // defined at all (decision_report::report_columns()).
    $columns = decision_report::report_columns($showauthors, (bool) $typenames, (bool) $filtertrack, $filterstatus);
    $headers = [
        'select'   => html_writer::empty_tag('input', [
            'type'       => 'checkbox',
            'class'      => 'mod_confprogram-select-all',
            'aria-label' => get_string('selectall', 'mod_confprogram'),
        ]),
        'title'    => get_string('title', 'mod_confsubmissions'),
        'speakers' => get_string('speakers', 'mod_confsubmissions'),
        'type'     => get_string('submissiontype', 'mod_confsubmissions'),
        'track'    => get_string('track', 'mod_confsubmissions'),
        'round'    => get_string('round', 'mod_confprogram'),
        'decision' => get_string('lastdecisioncolumn', 'mod_confprogram'),
        'average'  => get_string('averagegrade', 'mod_confprogram'),
        'reviews'  => get_string('reviews', 'mod_confprogram'),
        'action'   => get_string('makedecision', 'mod_confprogram'),
    ];
    $table = new \mod_confprogram\table\decision_table(
        'mod_confprogram-decisions',
        array_combine($columns, array_map(static fn(string $column): string => $headers[$column], $columns)),
        $decisionsreturnurl,
        ['select', 'action'],
        decision_report::TEXT_SORT_COLUMNS,
        // Highest score, or most reviews, first: the organiser decides from the top down to the borderline.
        ['average', 'reviews']
    );
    $table->collapsible(true);
    $table->set_attribute('id', 'mod_confprogram-decisions-table');
    $table->set_attribute('class', 'generaltable mod_confprogram-decision-table');

    $rows = [];
    foreach ($decorated as $decoratedrow) {
        $submission = $decoratedrow->submission;
        $average = decision_report::average_grade($decoratedrow->reviews);
        $zeroscores = decision_report::get_zero_scores($context, $decoratedrow->reviews);

        if ($decoratedrow->reviews) {
            $lines = [];
            $anonymousindex = 1;
            foreach ($decoratedrow->reviews as $review) {
                if ($canviewidentity) {
                    $reviewer = \core_user::get_user($review->reviewerid);
                    $reviewerlabel = $reviewer ? fullname($reviewer) : '-';
                } else {
                    $reviewerlabel = get_string('anonymousreviewer', 'mod_confprogram', $anonymousindex);
                    $anonymousindex++;
                }
                $line = s($reviewerlabel) . ': ' . ($review->grade !== null ? format_float($review->grade, 2) : '-');
                // The completed rubric, read-only, with every criterion score of this reviewer.
                $line .= ' ' . html_writer::link(
                    new moodle_url('/mod/confprogram/reviewview.php', ['id' => $cm->id, 'reviewid' => $review->id]),
                    get_string('viewrubric', 'mod_confprogram'),
                    ['aria-label' => get_string('viewrubricof', 'mod_confprogram', $reviewerlabel)]
                );
                if (!empty($zeroscores[(int) $review->id])) {
                    // One badge per criterion, each free to wrap, so a long list never
                    // widens the table.
                    $badges = array_map(
                        static fn(string $criterion): string => html_writer::span(
                            get_string('zeroscoreflag', 'mod_confprogram', s($criterion)),
                            'badge bg-danger mod_confprogram-zero-flag'
                        ),
                        $zeroscores[(int) $review->id]
                    );
                    $line .= html_writer::div(implode(' ', $badges), 'mod_confprogram-zero-flags');
                }
                $lines[] = html_writer::div($line, 'mod_confprogram-review-line');
            }
            $reviewscell = implode('', $lines);
        } else {
            $reviewscell = get_string('noreviewsyet', 'mod_confprogram');
        }

        $checkboxattributes = [
            'class'      => 'mod_confprogram-row-checkbox',
            'aria-label' => get_string('selectsubmission', 'mod_confprogram', field_formatter::plain_title($submission)),
            // Plain text for the bulk confirmation dialog, which lists each title and its
            // current status (decisions.js inserts them as text, never as HTML).
            'data-title'  => format_string($submission->title, true, ['escape' => false]),
            'data-status' => $decisioncellfor($decoratedrow->latestdecision),
        ];
        if ($average !== null) {
            $checkboxattributes['data-average'] = $average;
        }
        $extracells = $extracellsfor($submission);
        $cells = [
            'select'   => html_writer::checkbox('submissionids[]', $submission->id, false, '', $checkboxattributes),
            'title'    => $titlecellfor($submission),
            'speakers' => $showauthors ? array_shift($extracells) : '',
            'type'     => $typenames ? array_shift($extracells) : '',
            'track'    => field_formatter::get_track_pill_html($submission),
            'round'    => $decoratedrow->round,
            'decision' => $decisioncellfor($decoratedrow->latestdecision),
            'average'  => $average !== null ? format_float($average, 2) : '-',
            'reviews'  => $reviewscell,
            'action'   => $decisioncontrolfor($submission, $decisionoptions),
        ];
        $rows[] = (object) [
            'cells'    => $cells,
            'sortkeys' => decision_report::sort_keys($decoratedrow, $speakernames, $typenames, $tracknames),
            // The whole row is marked too, so a zero stands out when scanning the report.
            'class'    => $zeroscores ? 'table-warning mod_confprogram-zero-row' : '',
        ];
    }

    $table->output_rows($rows);
    echo html_writer::end_tag('form');
}

echo $OUTPUT->footer();
