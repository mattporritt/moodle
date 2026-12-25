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

namespace mod_lti;

use core\context;
use core\context\module;
use core_courseformat\formatactions;
use core_ltix\constants;
use core_ltix\local\placement\placement_repository;
use core_ltix\local\placement\placement_status;
use mod_lti\local\activity_resource_link;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests that restored and duplicated activities get a resource link.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\restore_lti_activity_task::class)]
final class restore_resource_link_test extends \advanced_testcase {
    /**
     * Test that duplicating an activity gives the copy its own link.
     */
    public function test_duplicate_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'Original']);
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        $newcm = formatactions::cm($course->id)->duplicate(cmid: $cm->id);

        $this->assertSame(2, $DB->count_records('lti_resource_link'));
        $link = activity_resource_link::get($newcm->id);
        $this->assertNotNull($link);
        $this->assertEquals(module::instance($newcm->id)->id, $link->get('contextid'));
        $this->assertEquals($newcm->instance, $DB->get_field('lti', 'id', ['id' => $newcm->instance]));
        $this->assertNotEquals(activity_resource_link::get($cm->id)->get('id'), $link->get('id'));

        // Duplicate renames the copy after the restore, so the link title must follow the new name.
        $this->assertSame(format_string($newcm->name, true, ['context' => module::instance($newcm->id)]), $link->get('title'));
        $this->assertSame($DB->get_field('lti', 'name', ['id' => $newcm->instance]), $link->get('title'));
        $this->assertNotSame('Original', $link->get('title'));
    }

    /**
     * Test that activities whose tool is no longer offered can be duplicated, and restored from a backup without links.
     *
     * A backup made before resource links were backed up has no link, so restoring it creates one.
     */
    public function test_activities_of_tools_not_offered(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        $configured = constants::LTI_TOOL_STATE_CONFIGURED;
        $chooser = constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER;
        $tools = [
            'preconfigured' => [constants::LTI_COURSEVISIBLE_PRECONFIGURED, $configured],
            'donotshow' => [constants::LTI_COURSEVISIBLE_NO, $configured],
            'pending' => [$chooser, constants::LTI_TOOL_STATE_PENDING],
            'switchedoff' => [$chooser, $configured],
        ];
        $typeids = ['notool' => 0];
        foreach ($tools as $name => [$coursevisible, $state]) {
            $typeids[$name] = $generator->create_tool_types([
                'name' => $name,
                'baseurl' => "https://{$name}.example.com/launch",
                'lti_coursevisible' => $coursevisible,
                'state' => $state,
            ]);
        }
        $placementid = placement_repository::get_placement_id($typeids['switchedoff'], activity_resource_link::ITEMTYPE);
        placement_repository::set_placement_status(
            $placementid,
            context\course::instance($course->id)->id,
            placement_status::DISABLED
        );

        foreach ($typeids as $name => $typeid) {
            $lti = $this->getDataGenerator()->create_module('lti', [
                'course' => $course->id, 'name' => $name, 'typeid' => $typeid,
                'toolurl' => "https://{$name}.example.com/launch",
            ]);
            $copy = formatactions::cm($course->id)->duplicate(cmid: $lti->cmid);
            $this->assertEquals($typeid, activity_resource_link::get($copy->id)->get('typeid'), $name);
        }

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), "{$CFG->tempdir}/backup/{$backupid}");
        $bc->destroy();
        foreach (glob("{$CFG->tempdir}/backup/{$backupid}/activities/lti_*/lti.xml") as $xmlfile) {
            $xml = preg_replace('~<ltiresourcelink .*?</ltiresourcelink>~s', '', file_get_contents($xmlfile), -1, $count);
            $this->assertSame(1, $count);
            file_put_contents($xmlfile, $xml);
        }

        $newcourseid = \restore_dbops::create_new_course('Restored', 'restored', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_records('lti', ['course' => $newcourseid]);
        $this->assertCount(2 * count($typeids), $restored);
        foreach ($restored as $lti) {
            $cm = get_coursemodule_from_instance('lti', $lti->id);
            $this->assertNotNull(activity_resource_link::get($cm->id), $lti->name);
        }
    }

    /**
     * Test that Course copy gives each copied activity a link.
     */
    public function test_course_copy(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'One']);
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'Two']);

        $copydata = (object) [
            'courseid' => $course->id,
            'fullname' => 'Copy',
            'shortname' => 'copy',
            'category' => $course->category,
            'visible' => 1,
            'startdate' => time(),
            'enddate' => 0,
            'idnumber' => '',
            'userdata' => false,
        ];
        \copy_helper::create_copy(\copy_helper::process_formdata($copydata));

        ob_start();
        $task = \core\task\manager::get_next_adhoc_task(time());
        $this->assertInstanceOf(\core\task\asynchronous_copy_task::class, $task);
        $task->execute();
        \core\task\manager::adhoc_task_complete($task);
        ob_end_clean();

        $copy = $DB->get_record('course', ['shortname' => 'copy'], '*', MUST_EXIST);
        $this->assertSame(4, $DB->count_records('lti_resource_link'));
        $copied = $DB->get_records('lti', ['course' => $copy->id]);
        $this->assertCount(2, $copied);
        foreach ($copied as $lti) {
            $cm = get_coursemodule_from_instance('lti', $lti->id);
            $link = activity_resource_link::get($cm->id);
            $this->assertNotNull($link);
            $this->assertSame($lti->name, $link->get('title'));
            $this->assertEquals(module::instance($cm->id)->id, $link->get('contextid'));
        }
    }

    /**
     * Test that restoring a course into a new course gives each activity a link.
     */
    public function test_restore_course(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'One']);
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'Two']);

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), "{$CFG->tempdir}/backup/{$backupid}");
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'restored', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $this->assertSame(4, $DB->count_records('lti_resource_link'));
        foreach ($DB->get_records('lti', ['course' => $newcourseid]) as $restored) {
            $cm = get_coursemodule_from_instance('lti', $restored->id);
            $link = activity_resource_link::get($cm->id);
            $this->assertNotNull($link);
            $this->assertSame($restored->name, $link->get('title'));
            $this->assertEquals(module::instance($cm->id)->id, $link->get('contextid'));
        }
    }

    /**
     * Test that the submissions of an activity are backed up and restored onto the link of the restored activity.
     */
    public function test_restore_course_with_submissions(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $one = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'One']);
        $two = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'Two']);
        $onelinkid = activity_resource_link::get($one->cmid)->get('id');
        $twolinkid = activity_resource_link::get($two->cmid)->get('id');
        foreach ([$onelinkid => 70, $twolinkid => 40] as $linkid => $grade) {
            $DB->insert_record('lti_submission', [
                'ltiresourcelinkid' => $linkid, 'userid' => $user->id, 'datesubmitted' => 1000, 'dateupdated' => 2000,
                'gradepercent' => $grade, 'originalgrade' => $grade, 'launchid' => 7, 'state' => 1,
            ]);
        }

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), "{$CFG->tempdir}/backup/{$backupid}");
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'restored', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // The original submissions are untouched, and each restored one is on the link of its restored activity.
        $this->assertEquals(70, $DB->get_field('lti_submission', 'gradepercent', ['ltiresourcelinkid' => $onelinkid]));
        $this->assertEquals(40, $DB->get_field('lti_submission', 'gradepercent', ['ltiresourcelinkid' => $twolinkid]));
        $this->assertSame(4, $DB->count_records('lti_submission'));
        $restored = $DB->get_records('lti', ['course' => $newcourseid], '', 'id, name');
        $this->assertCount(2, $restored);
        foreach ($restored as $lti) {
            $cm = get_coursemodule_from_instance('lti', $lti->id);
            $link = activity_resource_link::get($cm->id);
            $submissions = $DB->get_records('lti_submission', ['ltiresourcelinkid' => $link->get('id')]);
            $this->assertCount(1, $submissions);
            $submission = reset($submissions);
            $this->assertEquals($user->id, $submission->userid);
            $this->assertEquals($lti->name === 'One' ? 70 : 40, $submission->gradepercent);
        }
    }

    /**
     * Create an activity of an LTI 2 tool, with link and course tool settings.
     *
     * @return array The activity and the id of the tool proxy.
     */
    private function create_activity_with_tool_settings(): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Proxy tool',
            'baseurl' => 'https://example.com/tool',
        ]);
        $proxyid = 7;
        $DB->update_record('lti_types', ['id' => $typeid, 'toolproxyid' => $proxyid, 'enabledcapability' => '']);
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $typeid]);
        $linkid = activity_resource_link::get($lti->cmid)->get('id');
        \core_ltix\helper::set_tool_settings(['key' => 'link'], $proxyid, $course->id, $linkid);
        \core_ltix\helper::set_tool_settings(['key' => 'course'], $proxyid, $course->id);

        return [$lti, $proxyid];
    }

    /**
     * Test that the copy of an activity gets the tool settings of the link on its own link.
     */
    public function test_duplicate_activity_with_tool_settings(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$lti, $proxyid] = $this->create_activity_with_tool_settings();

        $newcm = formatactions::cm($lti->course)->duplicate(cmid: $lti->cmid);

        $newlinkid = activity_resource_link::get($newcm->id)->get('id');
        $this->assertSame(['key' => 'link'], \core_ltix\helper::get_tool_settings($proxyid, $lti->course, $newlinkid));
        $this->assertSame(['key' => 'course'], \core_ltix\helper::get_tool_settings($proxyid, $lti->course));
        $this->assertSame(3, $DB->count_records('lti_tool_settings'));
    }

    /**
     * Test that every activity of one LTI 2 tool keeps its own link settings, not only the first one restored.
     */
    public function test_restore_course_with_two_activities_of_a_proxy_tool(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$one, $proxyid] = $this->create_activity_with_tool_settings();
        $typeid = $DB->get_field('lti', 'typeid', ['id' => $one->id]);
        $two = $this->getDataGenerator()->create_module('lti', ['course' => $one->course, 'typeid' => $typeid]);
        $twolinkid = activity_resource_link::get($two->cmid)->get('id');
        \core_ltix\helper::set_tool_settings(['key' => 'two'], $proxyid, $one->course, $twolinkid);

        $newcourseid = $this->restore_into_new_course($one->course);

        $settings = [];
        foreach ($DB->get_records('lti', ['course' => $newcourseid]) as $restored) {
            $link = activity_resource_link::get(get_coursemodule_from_instance('lti', $restored->id)->id);
            $settings[] = \core_ltix\helper::get_tool_settings($proxyid, $newcourseid, $link->get('id'));
        }
        $this->assertEqualsCanonicalizing([['key' => 'link'], ['key' => 'two']], $settings);
    }

    /**
     * Test that tool settings are not restored from a backup made before 6.0, which has no resource link.
     */
    public function test_restore_without_a_link_ignores_tool_settings(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$lti] = $this->create_activity_with_tool_settings();

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $lti->cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();
        $file = "{$CFG->tempdir}/backup/{$backupid}/activities/lti_{$lti->cmid}/lti.xml";
        $xml = file_get_contents($file);
        $this->assertStringContainsString('<ltitoolsetting ', $xml);
        file_put_contents($file, preg_replace('~<ltiresourcelink .*?</ltiresourcelink>~s', '', $xml, -1, $removed));
        $this->assertSame(1, $removed);

        $rc = new \restore_controller(
            $backupid,
            $lti->course,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // The restored activity has a link, and only the original settings exist.
        $this->assertSame(2, $DB->count_records('lti_resource_link'));
        $this->assertSame(2, $DB->count_records('lti_tool_settings'));
    }

    /**
     * Create an activity of an LTI 1.3 tool, with link and course tool settings.
     *
     * The activity also has settings left by another tool it used before, which are not those of its link any more.
     *
     * @param bool $sitetool Whether the tool is a site tool rather than a tool of the course.
     * @return array The activity and the id of the tool.
     */
    private function create_lti13_activity_with_tool_settings(bool $sitetool): array {
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'LTI 1.3 tool',
            'baseurl' => 'https://example.com/tool',
            'ltiversion' => \core_ltix\constants::LTI_VERSION_1P3,
            'course' => $sitetool ? SITEID : $course->id,
        ]);
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $typeid]);
        $linkid = activity_resource_link::get($lti->cmid)->get('id');
        \core_ltix\helper::set_tool_settings(['colour' => 'green'], -$typeid, $course->id, $linkid);
        \core_ltix\helper::set_tool_settings(['colour' => 'old'], -($typeid + 1000), $course->id, $linkid);
        \core_ltix\helper::set_tool_settings(['size' => 'big'], -$typeid, $course->id);

        return [$lti, $typeid];
    }

    /**
     * Back up a course and restore it into a new course.
     *
     * @param int $courseid The id of the course to back up.
     * @param callable|null $beforerestore Called between the backup and the restore.
     * @return int The id of the new course.
     */
    private function restore_into_new_course(int $courseid, ?callable $beforerestore = null): int {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), "{$CFG->tempdir}/backup/{$backupid}");
        $bc->destroy();

        if ($beforerestore) {
            $beforerestore();
        }

        $newcourseid = \restore_dbops::create_new_course('Restored', 'restored', get_course($courseid)->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * Data provider for the kinds of LTI 1.3 tool.
     *
     * @return array
     */
    public static function lti13_tool_provider(): array {
        return [
            'Course tool' => [false],
            'Site tool' => [true],
        ];
    }

    /**
     * Test that the copy of an LTI 1.3 activity gets the tool settings of the link on its own link.
     *
     * @param bool $sitetool Whether the tool is a site tool.
     */
    #[DataProvider('lti13_tool_provider')]
    public function test_duplicate_lti13_activity_with_tool_settings(bool $sitetool): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$lti, $typeid] = $this->create_lti13_activity_with_tool_settings($sitetool);

        $newcm = formatactions::cm($lti->course)->duplicate(cmid: $lti->cmid);

        $newlink = activity_resource_link::get($newcm->id);
        $this->assertEquals($typeid, $newlink->get('typeid'));
        $this->assertSame(
            ['colour' => 'green'],
            \core_ltix\helper::get_tool_settings(-$typeid, $lti->course, $newlink->get('id'))
        );
        // Only the setting of the current tool is copied, and the course setting is not duplicated.
        $this->assertSame(1, $DB->count_records('lti_tool_settings', ['resourcelinkid' => $newlink->get('id')]));
        $this->assertSame(4, $DB->count_records('lti_tool_settings'));
    }

    /**
     * Test that restoring into a new course keeps the link settings of an LTI 1.3 activity, on the restored tool.
     *
     * @param bool $sitetool Whether the tool is a site tool.
     */
    #[DataProvider('lti13_tool_provider')]
    public function test_restore_lti13_activity_with_tool_settings(bool $sitetool): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$lti, $typeid] = $this->create_lti13_activity_with_tool_settings($sitetool);

        $newcourseid = $this->restore_into_new_course($lti->course);

        $restored = $DB->get_record('lti', ['course' => $newcourseid], '*', MUST_EXIST);
        $link = activity_resource_link::get(get_coursemodule_from_instance('lti', $restored->id)->id);
        $newtypeid = (int) $link->get('typeid');
        // A site tool is matched, and a course tool is created again in the new course.
        $this->assertSame($sitetool, $newtypeid === $typeid);
        $settings = $DB->get_records('lti_tool_settings', ['resourcelinkid' => $link->get('id')]);
        $this->assertCount(1, $settings);
        $setting = reset($settings);
        $this->assertEquals($newtypeid, $setting->typeid);
        $this->assertNull($setting->toolproxyid);
        $this->assertEquals($newcourseid, $setting->course);
        $this->assertSame(['colour' => 'green'], \core_ltix\helper::get_tool_settings(-$newtypeid, $newcourseid, $link->get('id')));
    }

    /**
     * Test that link settings are not restored when the tool of the link is not restored.
     */
    public function test_restore_without_the_tool_ignores_link_settings(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$lti, $typeid] = $this->create_lti13_activity_with_tool_settings(true);

        $newcourseid = $this->restore_into_new_course($lti->course, fn() => \core_ltix\helper::delete_type($typeid));

        $restored = $DB->get_record('lti', ['course' => $newcourseid], '*', MUST_EXIST);
        $link = activity_resource_link::get(get_coursemodule_from_instance('lti', $restored->id)->id);
        $this->assertEquals(0, $link->get('typeid'));
        $this->assertFalse($DB->record_exists('lti_tool_settings', ['resourcelinkid' => $link->get('id')]));
    }
}
