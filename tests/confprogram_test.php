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
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Smoke tests for mod_confprogram: confirms the plugin installs cleanly and
 * that a course-module instance can be created via the standard data
 * generator, pointed at a mod_confsubmissions instance.
 *
 * @package    mod_confprogram
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class confprogram_test extends advanced_testcase {
    /**
     * An activity instance can be added to a course via the data generator,
     * pointed at an existing mod_confsubmissions instance, and the resulting
     * row exists in the confprogram table with its schema defaults applied.
     */
    public function test_instance_can_be_added_via_generator(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();

        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
        ]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);

        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'name'                => 'Test program',
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);

        $this->assertNotEmpty($confprogram->id);

        global $DB;
        $record = $DB->get_record('confprogram', ['id' => $confprogram->id]);
        $this->assertNotFalse($record);
        $this->assertSame('Test program', $record->name);
        $this->assertSame('review', $record->phase);
        $this->assertEquals($confsubmissionscm->id, $record->confsubmissionscmid);
    }

    /**
     * The privacy provider class exists and implements the expected interfaces.
     */
    public function test_privacy_provider_exists(): void {
        $this->assertTrue(class_exists(\mod_confprogram\privacy\provider::class));
        $this->assertInstanceOf(
            \core_privacy\local\metadata\provider::class,
            new \mod_confprogram\privacy\provider()
        );
        $this->assertInstanceOf(
            \core_privacy\local\request\plugin\provider::class,
            new \mod_confprogram\privacy\provider()
        );
        $this->assertInstanceOf(
            \core_privacy\local\request\core_userlist_provider::class,
            new \mod_confprogram\privacy\provider()
        );
    }

    /**
     * confprogram_supports() answers sensibly for the core feature constants used.
     */
    public function test_supports_returns_expected_values(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/confprogram/lib.php');

        $this->assertTrue(confprogram_supports(FEATURE_MOD_INTRO));
        $this->assertTrue(confprogram_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertTrue(confprogram_supports(FEATURE_ADVANCED_GRADING));
        $this->assertSame(MOD_PURPOSE_COLLABORATION, confprogram_supports(FEATURE_MOD_PURPOSE));
        $this->assertNull(confprogram_supports('some_unknown_feature'));
    }

    /**
     * api::get_phase() reads the phase field via the course-module id.
     */
    public function test_api_get_phase(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
        ]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);

        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $cm = get_coursemodule_from_instance('confprogram', $confprogram->id);

        $this->assertSame('review', api::get_phase((int) $cm->id));
    }

    /**
     * confprogram_reset_userdata() deletes reviewer assignments, reviews, decisions,
     * favourites and unvetted flags, and switches the instance back to Review phase --
     * but leaves instance configuration (fieldsettings) untouched.
     */
    public function test_reset_userdata_removes_workflow_data_and_resets_phase(): void {
        $this->resetAfterTest();
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/confprogram/lib.php');

        $course = $this->getDataGenerator()->create_course();
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);

        $reviewer = $this->getDataGenerator()->create_user();
        $decider = $this->getDataGenerator()->create_user();
        $now = time();
        // The submitter is someone else: a presenter can never be assigned to review their own
        // submission (MoodleMoot Japan 2027 spec).
        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $decider->id,
            'title'           => 'A Test Talk',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => $now,
            'timemodified'    => $now,
        ]);

        api::assign_reviewer((int) $confprogram->id, $submissionid, (int) $reviewer->id);
        api::record_decision((int) $confprogram->id, $submissionid, 'accept', 1, (int) $decider->id);
        $DB->set_field('confprogram', 'phase', 'display', ['id' => $confprogram->id]);

        $DB->insert_record('confprogram_fieldsetting', (object) [
            'confprogram' => $confprogram->id,
            'fieldname'   => 'abstract',
            'showinlist'  => 1,
            'showinmodal' => 1,
        ]);

        $status = confprogram_reset_userdata((object) [
            'courseid' => $course->id,
            'reset_confprogram_reviews' => 1,
        ]);

        $this->assertNotEmpty($status);
        $this->assertFalse($DB->record_exists('confprogram_assignment', ['confprogram' => $confprogram->id]));
        $this->assertFalse($DB->record_exists('confprogram_decision', ['confprogram' => $confprogram->id]));
        $this->assertTrue($DB->record_exists('confprogram_fieldsetting', ['confprogram' => $confprogram->id]));
        $this->assertSame('review', $DB->get_field('confprogram', 'phase', ['id' => $confprogram->id]));
    }

    /**
     * Course reset removes the reviewers' rubric fillings (levels and remarks) with the grading
     * instances, instead of leaving the fillings orphaned (preflight 7j, 2026-12-05). The
     * rubric itself, the definition, survives the reset.
     */
    public function test_reset_userdata_removes_rubric_fillings(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/confprogram/lib.php');
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        // The rubric generator must run as a user.
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $confsubmissionscm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $confprogram = $this->getDataGenerator()->create_module('confprogram', [
            'course'              => $course->id,
            'confsubmissionscmid' => $confsubmissionscm->id,
        ]);
        $context = \context_module::instance(get_coursemodule_from_instance('confprogram', $confprogram->id)->id);
        $reviewer = $this->getDataGenerator()->create_user();
        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $this->getDataGenerator()->create_user()->id,
            'title'           => 'A Test Talk',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        /** @var \gradingform_rubric_generator $rubricgenerator */
        $rubricgenerator = $this->getDataGenerator()->get_plugin_generator('gradingform_rubric');
        $controller = $rubricgenerator->get_test_rubric($context, 'mod_confprogram', 'review');
        $reviewid = api::upsert_review((int) $confprogram->id, $submissionid, (int) $reviewer->id, 1, 0, null);
        $instance = $controller->get_or_create_instance(0, (int) $reviewer->id, $reviewid);
        $instance->update($rubricgenerator->get_test_form_data($controller, $reviewid, 1.0, 'A remark', 0.0, ''));
        $instanceid = (int) $instance->get_id();
        $this->assertTrue($DB->record_exists('gradingform_rubric_fillings', ['instanceid' => $instanceid]));

        confprogram_reset_userdata((object) ['courseid' => $course->id, 'reset_confprogram_reviews' => 1]);

        $this->assertFalse($DB->record_exists('grading_instances', ['id' => $instanceid]));
        $this->assertFalse($DB->record_exists('gradingform_rubric_fillings', ['instanceid' => $instanceid]));
        $this->assertTrue($DB->record_exists('grading_definitions', ['id' => $controller->get_definition()->id]));
    }

    /**
     * Managing notifications lets a user compose emails sent to every decided speaker, so the
     * capability carries RISK_SPAM as well as RISK_XSS (preflight 7j, 2026-12-05).
     */
    public function test_managenotifications_carries_spam_and_xss_risk(): void {
        $info = get_capability_info('mod/confprogram:managenotifications');
        $this->assertSame(RISK_SPAM, (int) $info->riskbitmask & RISK_SPAM);
        $this->assertSame(RISK_XSS, (int) $info->riskbitmask & RISK_XSS);
    }
}
