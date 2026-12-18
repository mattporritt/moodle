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

namespace ltiservice_gradebookservices;

use backup;
use backup_controller;
use backup_setting;
use restore_controller;
use restore_dbops;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the gradebookservices rows created by restore and duplication.
 *
 * @package    ltiservice_gradebookservices
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_ltiservice_gradebookservices_subplugin::class)]
final class restore_test extends \advanced_testcase {
    /**
     * Load the necessary libs for the tests.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Creates a course with a course tool, two graded activities that each have a line item,
     * one standalone line item and one activity that uses the tool by manually entered URL.
     *
     * @return array [course, tool type id, [lti instances], manual URL lti instance]
     */
    private function create_course_with_lineitems(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        $type = new \stdClass();
        $type->state = LTI_TOOL_STATE_CONFIGURED;
        $type->name = 'Test tool';
        $type->description = 'Example description';
        $type->clientid = 'Test client ID';
        $type->baseurl = $this->getExternalTestFileUrl('/test.html');
        $type->course = $course->id;
        $config = new \stdClass();
        $config->ltiservice_gradesynchronization = 2;
        $config->lti_tooldomain = lti_get_domain_from_url($type->baseurl);
        $typeid = lti_add_type($type, $config);

        $instances = [];
        foreach (['one', 'two'] as $name) {
            $instances[] = $generator->create_module('lti', [
                'course' => $course->id,
                'name' => 'Activity ' . $name,
                'typeid' => $typeid,
                'instructorchoiceacceptgrades' => LTI_SETTING_ALWAYS,
                'grade' => 10,
                'lineitemresourceid' => 'resource-' . $name,
                'lineitemtag' => 'tag-' . $name,
            ]);
        }

        // A standalone line item: it has a grade item but is not tied to an activity.
        (new local\service\gradebookservices())->add_standalone_lineitem(
            $course->id,
            'Standalone',
            10,
            $type->baseurl,
            null,
            'standalone-resource',
            'standalone-tag',
            $typeid,
            null
        );

        $manual = $generator->create_module('lti', [
            'course' => $course->id,
            'name' => 'Manual URL',
            'typeid' => 0,
            'toolurl' => $type->baseurl,
            'instructorchoiceacceptgrades' => LTI_SETTING_ALWAYS,
            'grade' => 10,
        ]);

        return [$course, $typeid, $instances, $manual];
    }

    /**
     * Number of gradebookservices rows in a course.
     *
     * @param int $courseid
     * @return int
     */
    private function count_rows(int $courseid): int {
        global $DB;
        return $DB->count_records('ltiservice_gradebookservices', ['courseid' => $courseid]);
    }

    /**
     * Assert that no row in the course has gradeitemid 0 and that every row points at a grade item in that course.
     *
     * @param int $courseid
     */
    private function assert_rows_have_grade_items(int $courseid): void {
        global $DB;
        $rows = $DB->get_records('ltiservice_gradebookservices', ['courseid' => $courseid]);
        foreach ($rows as $row) {
            $this->assertNotEmpty($row->gradeitemid, 'Row ' . $row->id . ' has no grade item');
            $this->assertTrue(
                $DB->record_exists('grade_items', ['id' => $row->gradeitemid, 'courseid' => $courseid]),
                'Row ' . $row->id . ' points at a missing grade item'
            );
        }
    }

    /**
     * Backs up a single activity and restores it into the same course.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param bool $stripgradeitemids Remove the grade item id from the backed up line items, as in backups before 3.9
     */
    private function backup_and_restore_activity(\stdClass $course, int $cmid, bool $stripgradeitemids = false): void {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = backup::LOG_NONE;

        $bc = new backup_controller(
            backup::TYPE_1ACTIVITY,
            $cmid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        if ($stripgradeitemids) {
            $file = $CFG->tempdir . '/backup/' . $backupid . '/activities/lti_' . $cmid . '/lti.xml';
            $xml = file_get_contents($file);
            $stripped = preg_replace('~<gradeitemid>.*?</gradeitemid>~s', '', $xml, -1, $count);
            $this->assertGreaterThan(0, $count);
            file_put_contents($file, $stripped);
        }

        $rc = new restore_controller(
            $backupid,
            $course->id,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id,
            backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Backs up a whole course and restores it into a new course.
     *
     * @param \stdClass $course
     * @return int The new course id
     */
    private function backup_and_restore_course(\stdClass $course): int {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = backup::LOG_NONE;

        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value(false);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = restore_dbops::create_new_course($course->fullname, $course->shortname . '_2', $course->category);
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(false);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * Restoring a single activity adds only the row that belongs to that activity.
     */
    public function test_restore_single_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , $instances] = $this->create_course_with_lineitems();
        $before = $this->count_rows($course->id);

        $this->backup_and_restore_activity($course, $instances[0]->cmid);

        // The activity row is the only one that should be added.
        $this->assertEquals($before + 1, $this->count_rows($course->id));
        $this->assert_rows_have_grade_items($course->id);
    }

    /**
     * Duplicating an activity adds only the row that belongs to the new activity.
     */
    public function test_duplicate_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , $instances] = $this->create_course_with_lineitems();
        $before = $this->count_rows($course->id);

        \core_courseformat\formatactions::cm($course->id)->duplicate($instances[0]->cmid);

        $this->assertEquals($before + 1, $this->count_rows($course->id));
        $this->assert_rows_have_grade_items($course->id);
    }

    /**
     * Restoring a whole course gives the same number of rows as the source course.
     */
    public function test_restore_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->create_course_with_lineitems();
        $source = $this->count_rows($course->id);

        $newcourseid = $this->backup_and_restore_course($course);

        $this->assertEquals($source, $this->count_rows($newcourseid));
        $this->assert_rows_have_grade_items($newcourseid);
    }

    /**
     * Rows without a grade item that are already in the course, for example from earlier restores, are left alone.
     */
    public function test_restore_leaves_existing_rows(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $typeid, $instances] = $this->create_course_with_lineitems();
        $orphanid = $DB->insert_record('ltiservice_gradebookservices', (object) [
            'gradeitemid' => 0,
            'courseid' => $course->id,
            'typeid' => $typeid,
            'baseurl' => 'https://example.com/orphan',
            'resourceid' => 'orphan-resource',
            'tag' => 'orphan-tag',
        ]);
        $before = $this->count_rows($course->id);

        $this->backup_and_restore_activity($course, $instances[0]->cmid);

        $this->assertTrue($DB->record_exists('ltiservice_gradebookservices', ['id' => $orphanid, 'gradeitemid' => 0]));
        $this->assertEquals($before + 1, $this->count_rows($course->id));
    }

    /**
     * A backup made before 3.9 has no grade item id on its line items. The restored activity gets one row
     * of its own and nothing is left without a grade item.
     */
    public function test_restore_activity_from_backup_without_grade_item_ids(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , $instances] = $this->create_course_with_lineitems();
        $before = $this->count_rows($course->id);

        $this->backup_and_restore_activity($course, $instances[0]->cmid, true);

        $this->assertEquals($before + 1, $this->count_rows($course->id));
        $this->assert_rows_have_grade_items($course->id);
    }
}
