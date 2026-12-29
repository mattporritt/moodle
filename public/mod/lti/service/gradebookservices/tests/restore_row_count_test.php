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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * Tests that a course restore does not add gradebookservices rows.
 *
 * @package    ltiservice_gradebookservices
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_ltiservice_gradebookservices_subplugin::class)]
final class restore_row_count_test extends \advanced_testcase {
    /**
     * Create a course with three graded activities on a course tool and one graded activity with a manual URL.
     *
     * The manual URL is the same as the course tool launch URL.
     *
     * @return \stdClass the course.
     */
    private function create_course(): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lti');
        $typeid = $generator->create_course_tool_types([
            'course' => $course->id,
            'name' => 'Course tool',
            'baseurl' => 'https://tool.example.com/launch',
            'lti_ltiversion' => 'LTI-1p0',
            'lti_resourcekey' => 'key',
            'lti_password' => 'secret',
            'ltiservice_gradesynchronization' => 2,
        ]);
        foreach (['Tool activity 1', 'Tool activity 2', 'Tool activity 3'] as $name) {
            $this->getDataGenerator()->create_module('lti', [
                'course' => $course->id, 'name' => $name, 'typeid' => $typeid,
                'instructorchoiceacceptgrades' => 1, 'grade' => 80, 'resourcekey' => '', 'password' => '',
            ]);
        }
        $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id, 'name' => 'Manual URL activity', 'typeid' => 0,
            'toolurl' => 'https://tool.example.com/launch', 'instructorchoiceacceptgrades' => 1, 'grade' => 80,
        ]);
        return $course;
    }

    /**
     * The gradebookservices rows of each LTI activity of a course, counted by activity name.
     *
     * @param int $courseid the course.
     * @return int[] the row count, indexed by activity name; activities with no row count 0.
     */
    private function rows_per_activity(int $courseid): array {
        global $DB;
        $sql = "SELECT l.name, COUNT(gbs.id) AS total
                  FROM {lti} l
             LEFT JOIN {grade_items} gi ON gi.courseid = l.course AND gi.itemtype = 'mod'
                       AND gi.itemmodule = 'lti' AND gi.iteminstance = l.id
             LEFT JOIN {ltiservice_gradebookservices} gbs ON gbs.gradeitemid = gi.id
                 WHERE l.course = :courseid
              GROUP BY l.name
              ORDER BY l.name";
        return array_map('intval', $DB->get_records_sql_menu($sql, ['courseid' => $courseid]));
    }

    /**
     * Back up a whole course and restore it into a new course.
     *
     * @param \stdClass $course the course to back up.
     * @param string|null $release the release to record in the backup, or null to keep the real one.
     * @param int $build the build number to record in the backup, used with a release.
     * @param bool $stripdata remove the gradebookservices data from the backup, as backups before 3.9 had none.
     * @return int the new course id.
     */
    private function backup_and_restore(\stdClass $course, ?string $release = null, int $build = 0, bool $stripdata = false): int {
        global $CFG, $USER;
        $controller = new \backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $backupid = $controller->get_backupid();
        $controller->execute_plan();
        $file = $controller->get_results()['backup_destination'];
        $backuppath = "{$CFG->tempdir}/backup/{$backupid}";
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $backuppath);
        $controller->destroy();

        if ($release !== null) {
            $infofile = "{$backuppath}/moodle_backup.xml";
            $infocontent = file_get_contents($infofile);
            $infocontent = preg_replace(
                '|<backup_release>.*?</backup_release>|',
                "<backup_release>{$release}</backup_release>",
                $infocontent,
                -1,
                $count
            );
            $this->assertSame(1, $count, 'The backup release was not rewritten');
            $infocontent = preg_replace(
                '|<moodle_version>\d+|',
                "<moodle_version>{$build}",
                $infocontent,
                -1,
                $count
            );
            $this->assertSame(1, $count, 'The backup build was not rewritten');
            file_put_contents($infofile, $infocontent);

            if ($stripdata) {
                $ltifiles = glob("{$backuppath}/activities/lti_*/lti.xml");
                $this->assertCount(4, $ltifiles);
                foreach ($ltifiles as $ltifile) {
                    $content = file_get_contents($ltifile);
                    $this->assertStringContainsString('<subplugin_ltiservice_gradebookservices_lti>', $content);
                    $content = preg_replace(
                        '|<subplugin_ltiservice_gradebookservices_lti>.*?</subplugin_ltiservice_gradebookservices_lti>|s',
                        '',
                        $content,
                        -1,
                        $count
                    );
                    $this->assertSame(1, $count, 'The gradebookservices data was not removed');
                    $this->assertStringNotContainsString('gradebookservices', $content);
                    file_put_contents($ltifile, $content);
                }
            }
        }

        $newcourseid = \restore_dbops::create_new_course('Restored', 'RESTORED', $course->category);
        $restore = new \restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return $newcourseid;
    }

    /**
     * A restore gives each activity the rows it had in the source course, including none for the manual URL activity.
     */
    public function test_restore_keeps_the_row_count_of_each_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->create_course();

        $before = $this->rows_per_activity($course->id);
        $this->assertSame(
            ['Manual URL activity' => 0, 'Tool activity 1' => 1, 'Tool activity 2' => 1, 'Tool activity 3' => 1],
            $before,
            'The source course should have one row for each course tool activity'
        );

        $newcourseid = $this->backup_and_restore($course);

        $this->assertSame($before, $this->rows_per_activity($newcourseid), 'The restore added or removed rows');
        $this->assertSame($before, $this->rows_per_activity($course->id), 'The source course changed');
    }

    /**
     * A backup made before Moodle 3.9 has no gradebookservices data, so the restore still adds a row for each
     * graded activity that matches a course tool.
     */
    public function test_restore_of_a_pre_39_backup_adds_the_missing_rows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->create_course();

        $newcourseid = $this->backup_and_restore($course, '3.8', 2019111800, true);

        $this->assertSame(
            ['Manual URL activity' => 1, 'Tool activity 1' => 1, 'Tool activity 2' => 1, 'Tool activity 3' => 1],
            $this->rows_per_activity($newcourseid)
        );
    }

    /**
     * A backup from a Moodle 3.9 development site is not older than 3.9, although version_compare() sorts "3.9dev"
     * before "3.9". The build number must also be checked, so the rows come from the backup data only.
     */
    public function test_restore_of_a_39_dev_backup_adds_no_rows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->create_course();
        $before = $this->rows_per_activity($course->id);

        $newcourseid = $this->backup_and_restore($course, '3.9dev', 2020010100);

        $this->assertSame($before, $this->rows_per_activity($newcourseid));
    }

    /**
     * An LTI 2 activity keeps its row, although the backup does not export it.
     */
    public function test_restore_keeps_the_row_of_a_tool_proxy_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_lti');
        $generator->create_tool_proxies([
            'lti_registrationname' => 'Proxy',
            'lti_registrationurl' => 'https://proxy.example.com/reg',
        ]);
        $proxyid = $DB->get_field('lti_tool_proxies', 'id', ['name' => 'Proxy'], MUST_EXIST);
        $typeid = $generator->create_tool_types([
            'name' => 'Proxy tool',
            'baseurl' => 'https://proxy.example.com/launch',
            'state' => LTI_TOOL_STATE_CONFIGURED,
            'toolproxyid' => $proxyid,
            'ltiversion' => 'LTI-2p0',
            'enabledcapability' => 'Result.autocreate',
            'ltiservice_gradesynchronization' => 2,
        ]);
        $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id, 'name' => 'Proxy activity', 'typeid' => $typeid,
            'instructorchoiceacceptgrades' => 1, 'grade' => 80,
        ]);
        $this->assertSame(['Proxy activity' => 1], $this->rows_per_activity($course->id));

        $newcourseid = $this->backup_and_restore($course);

        $this->assertSame(['Proxy activity' => 1], $this->rows_per_activity($newcourseid));
        $row = $DB->get_record('ltiservice_gradebookservices', ['courseid' => $newcourseid], '*', MUST_EXIST);
        $this->assertEquals($typeid, $row->typeid);
        $this->assertEquals($proxyid, $row->toolproxyid);
    }

    /**
     * An activity moved to another tool keeps a row, although the backup only looks for rows of its current tool.
     * An activity with a manual URL still gets none.
     */
    public function test_restore_keeps_the_row_of_an_activity_moved_to_another_tool(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->create_course();
        $typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_course_tool_types([
            'course' => $course->id, 'name' => 'Other tool', 'baseurl' => 'https://other.example.com/launch',
            'lti_ltiversion' => 'LTI-1p0', 'lti_resourcekey' => 'key', 'lti_password' => 'secret',
            'ltiservice_gradesynchronization' => 2,
        ]);
        $DB->set_field('lti', 'typeid', $typeid, ['course' => $course->id, 'name' => 'Tool activity 3']);
        $before = $this->rows_per_activity($course->id);

        $newcourseid = $this->backup_and_restore($course);

        $this->assertSame($before, $this->rows_per_activity($newcourseid));
    }

    /**
     * Restores made before MDL-74310 could link a row to another activity. Duplicating the activity still adds a row.
     */
    public function test_duplicate_adds_a_row_when_the_row_is_linked_to_another_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->create_course();
        $first = $DB->get_field('lti', 'id', ['course' => $course->id, 'name' => 'Tool activity 1'], MUST_EXIST);
        $second = $DB->get_field('lti', 'id', ['course' => $course->id, 'name' => 'Tool activity 2'], MUST_EXIST);
        $DB->set_field('ltiservice_gradebookservices', 'ltilinkid', $first, ['ltilinkid' => $second]);
        $cm = get_coursemodule_from_instance('lti', $second, $course->id, false, MUST_EXIST);

        \core_courseformat\formatactions::cm($course->id)->duplicate(cmid: $cm->id);

        $rows = $this->rows_per_activity($course->id);
        $originals = ['Manual URL activity', 'Tool activity 1', 'Tool activity 2', 'Tool activity 3'];
        $copies = array_diff_key($rows, array_flip($originals));
        $this->assertSame([1], array_values($copies));
    }
}
