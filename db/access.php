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
 * Capability definitions for mod_confprogram.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [

    // Required for teachers/managers to be able to add this activity to a course at all
    // (course_allowed_module() checks mod/<name>:addinstance). Same pattern as
    // mod_confsubmissions.
    'mod/confprogram:addinstance' => [
        'riskbitmask'  => RISK_XSS,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
        'clonepermissionsfrom' => 'moodle/course:manageactivities',
    ],

    // Assign reviewers/reviewer groups to submissions; configure blind review,
    // group-review mode, and default/per-reviewer max-reviews caps.
    'mod/confprogram:managereviewers' => [
        'riskbitmask'  => RISK_CONFIG,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Submit a rubric review for an assigned submission. Deliberately not granted to
    // student: reviewers are staff-like roles in this workflow, not participants.
    'mod/confprogram:review' => [
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'teacher'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // See real submitter/reviewer identities even when blind review is switched on,
    // i.e. bypasses the blinding.
    // Bypasses blind review's identity-hiding entirely -- deliberately restricted to
    // 'manager' only (not 'editingteacher'), so a reviewer given the editingteacher
    // role (common for a site's "co-organiser who also reviews" setup) is blinded
    // like any other reviewer rather than silently bypassing the instance's
    // blindreview setting via role defaults (2026-07-10, real report: an
    // editingteacher-role reviewer seeing identities was mistaken for the Speakers
    // block itself not being gated, when the actual cause was this capability's
    // previous default).
    'mod/confprogram:viewidentity' => [
        'riskbitmask'  => RISK_PERSONAL,
        'captype'      => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Make the Accept/Reject/Resubmit/Waitlist call. Also implicitly the capability
    // for viewing the decision report.
    'mod/confprogram:decide' => [
        'riskbitmask'  => RISK_CONFIG,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Flag/unflag submissions as unvetted (exempt from review, e.g. panels/keynotes).
    'mod/confprogram:manageunvetted' => [
        'riskbitmask'  => RISK_CONFIG,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // View the Display-phase accepted-submissions list. The public-facing capability;
    // granted to everyone, including guest and student.
    'mod/confprogram:viewprogram' => [
        'captype'      => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'guest'          => CAP_ALLOW,
            'student'        => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Favourite/star a submission in the Display phase.
    'mod/confprogram:favourite' => [
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'student'        => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Edit the decision-notification email template.
    'mod/confprogram:managenotifications' => [
        // Composes the decision emails sent to every decided speaker.
        'riskbitmask'  => RISK_XSS | RISK_SPAM,
        'captype'      => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes'   => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],
];
