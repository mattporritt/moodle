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

namespace core_ltix\local\backup;

use core\context\module;
use core_courseformat\formatactions;
use mod_lti\local\activity_resource_link;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests that tools and resource links survive backup and restore.
 *
 * The data is backed up and restored by mod_lti's steps, which call {@see tool_backup} and {@see tool_restore}. The tests
 * use core's backup and restore APIs only.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(tool_backup::class)]
#[CoversClass(tool_restore::class)]
final class tool_backup_restore_test extends \advanced_testcase {
    /** @var \mod_lti_generator The LTI generator. */
    private \mod_lti_generator $generator;

    /**
     * Log in as an admin and load what the tests use.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_lti');
    }

    /**
     * Create a course tool with a key and secret.
     *
     * @param int $courseid The course.
     * @param string $name The tool name.
     * @return int The tool id.
     */
    private function create_course_tool(int $courseid, string $name): int {
        return $this->generator->create_course_tool_types([
            'name' => $name,
            'baseurl' => 'https://tool.example.com/' . strtolower(str_replace(' ', '', $name)),
            'course' => $courseid,
            'lti_ltiversion' => 'LTI-1p0',
            'lti_resourcekey' => 'coursekey',
            'lti_password' => 'coursesecret',
            'lti_customparameters' => 'tool=1',
        ]);
    }

    /**
     * Create a site tool with a key and secret.
     *
     * @return int The tool id.
     */
    private function create_site_tool(): int {
        return $this->generator->create_tool_types([
            'name' => 'Site tool',
            'baseurl' => 'https://tool.example.com/site',
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            'lti_ltiversion' => 'LTI-1p0',
            'lti_resourcekey' => 'sitekey',
            'lti_password' => 'sitesecret',
        ]);
    }

    /**
     * Create an LTI activity.
     *
     * @param int $courseid The course.
     * @param string $name The activity name.
     * @param int $typeid The tool id, or 0 for none.
     * @param array $record More activity fields.
     * @return \stdClass The lti record with ->cmid set.
     */
    private function create_activity(int $courseid, string $name, int $typeid, array $record = []): \stdClass {
        global $DB;
        $instance = $this->getDataGenerator()->create_module('lti', $record + [
            'course' => $courseid,
            'name' => $name,
            'typeid' => $typeid,
            'toolurl' => 'https://tool.example.com/manual',
            'instructorcustomparameters' => 'a=1',
        ]);
        $lti = $DB->get_record('lti', ['id' => $instance->id], '*', MUST_EXIST);
        $lti->cmid = $instance->cmid;
        return $lti;
    }

    /**
     * Back up a course or an activity and extract the backup.
     *
     * @param string $type A backup::TYPE_* constant.
     * @param int $id The course id, or the course module id.
     * @return string The backup id.
     */
    private function backup(string $type, int $id): string {
        global $CFG, $USER;
        $bc = new \backup_controller($type, $id, \backup::FORMAT_MOODLE, \backup::INTERACTIVE_NO, \backup::MODE_GENERAL, $USER->id);
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), "{$CFG->tempdir}/backup/{$backupid}");
        $bc->destroy();
        return $backupid;
    }

    /**
     * Restore a backup into a new course.
     *
     * @param string $backupid The backup id.
     * @param int $categoryid The category for the new course.
     * @return int The new course id.
     */
    private function restore_into_new_course(string $backupid, int $categoryid): int {
        global $USER;
        $courseid = \restore_dbops::create_new_course('Restored', 'restored' . random_int(1, 999999), $categoryid);
        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $courseid;
    }

    /**
     * Get the restored activities of a course, by name.
     *
     * @param int $courseid The course.
     * @return \stdClass[] The lti records, with ->cmid set, indexed by name.
     */
    private function get_activities(int $courseid): array {
        global $DB;
        $activities = [];
        foreach ($DB->get_records('lti', ['course' => $courseid]) as $lti) {
            $lti->cmid = get_coursemodule_from_instance('lti', $lti->id)->id;
            $activities[$lti->name] = $lti;
        }
        return $activities;
    }

    /**
     * Get the config of a tool, without the services salt that is different for each tool.
     *
     * @param int $typeid The tool id.
     * @return array The config values, by name.
     */
    private function get_tool_config(int $typeid): array {
        global $DB;
        $config = $DB->get_records_menu('lti_types_config', ['typeid' => $typeid], 'name', 'name, value');
        unset($config['servicesalt']);
        return $config;
    }

    /**
     * Test that a course tool and its config are restored once for all the activities using it.
     */
    public function test_course_tool_is_restored_once(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $this->create_activity($course->id, 'Course A', $typeid);
        $this->create_activity($course->id, 'Course B', $typeid);

        $newcourseid = $this->restore_into_new_course($this->backup(\backup::TYPE_1COURSE, $course->id), $course->category);

        $tools = $DB->get_records('lti_types', ['course' => $newcourseid]);
        $this->assertCount(1, $tools, 'The tool is restored once, although two activities use it');
        $newtool = reset($tools);
        $this->assertNotEquals($typeid, $newtool->id);
        $this->assertSame('Course tool', $newtool->name);
        $this->assertSame($DB->get_field('lti_types', 'baseurl', ['id' => $typeid]), $newtool->baseurl);
        $this->assertSame($this->get_tool_config($typeid), $this->get_tool_config($newtool->id));
        $this->assertSame('coursekey', $this->get_tool_config($newtool->id)['resourcekey']);
        $this->assertSame('coursesecret', $this->get_tool_config($newtool->id)['password']);

        $activities = $this->get_activities($newcourseid);
        $this->assertCount(2, $activities);
        foreach ($activities as $lti) {
            $this->assertEquals($newtool->id, $lti->typeid);
        }
    }

    /**
     * Test that a site tool is matched, not copied, with its course visibility, and that its config is not in the backup.
     */
    public function test_site_tool_is_matched_not_copied(): void {
        global $CFG, $DB;
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_site_tool();
        $this->create_activity($course->id, 'Site A', $typeid);
        $DB->insert_record('lti_coursevisible', [
            'typeid' => $typeid,
            'courseid' => $course->id,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
        ]);
        $typecount = $DB->count_records('lti_types');

        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id);
        $xml = file_get_contents($this->get_activity_xml_path($backupid, 'lti'));
        $newcourseid = $this->restore_into_new_course($backupid, $course->category);

        $this->assertSame($typecount, $DB->count_records('lti_types'), 'No tool is created for a site tool');
        $this->assertEquals($typeid, $this->get_activities($newcourseid)['Site A']->typeid);
        $this->assertEquals(
            \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
            $DB->get_field('lti_coursevisible', 'coursevisible', ['typeid' => $typeid, 'courseid' => $newcourseid])
        );

        $this->assertStringContainsString('Site tool', $xml);
        $this->assertStringNotContainsString('sitekey', $xml);
        $this->assertStringNotContainsString('sitesecret', $xml);

        // Only the fields needed to match a site tool are kept in the tool element.
        $document = new \DOMDocument();
        $document->loadXML($xml);
        $type = $document->getElementsByTagName('ltitype')->item(0);
        $this->assertSame('Site tool', $type->getElementsByTagName('name')->item(0)->textContent);
        $this->assertSame('$@NULL@$', $type->getElementsByTagName('baseurl')->item(0)->textContent);
        $this->assertSame(0, $type->getElementsByTagName('ltitypesconfig')->length);
    }

    /**
     * Test that an activity that uses no tool has no tool in the backup and none after restore.
     */
    public function test_activity_without_tool(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $this->create_activity($course->id, 'Manual', 0);
        $typecount = $DB->count_records('lti_types');

        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id);
        $this->assertStringNotContainsString('<ltitype', file_get_contents($this->get_activity_xml_path($backupid, 'lti')));
        $newcourseid = $this->restore_into_new_course($backupid, $course->category);

        $manual = $this->get_activities($newcourseid)['Manual'];
        $this->assertEmpty($manual->typeid);
        $this->assertSame($typecount, $DB->count_records('lti_types'));
        $link = activity_resource_link::get($manual->cmid);
        $this->assertNotNull($link);
        $this->assertEquals(0, $link->get('typeid'));
    }

    /**
     * Test that an activity backup, on its own, restores into another course with its tool.
     */
    public function test_activity_backup_restores_into_another_course(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $lti = $this->create_activity($course->id, 'Course A', $typeid);

        $newcourseid = $this->restore_into_new_course($this->backup(\backup::TYPE_1ACTIVITY, $lti->cmid), $course->category);

        $tools = $DB->get_records('lti_types', ['course' => $newcourseid]);
        $this->assertCount(1, $tools);
        $newtool = reset($tools);
        $this->assertSame($this->get_tool_config($typeid), $this->get_tool_config($newtool->id));
        $activities = $this->get_activities($newcourseid);
        $this->assertCount(1, $activities);
        $this->assertEquals($newtool->id, $activities['Course A']->typeid);
        $this->assertNotNull(activity_resource_link::get($activities['Course A']->cmid));
    }

    /**
     * Test that a restored resource link has the values of the original, apart from what follows the restored activity.
     */
    public function test_resource_link_is_restored(): void {
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $lti = $this->create_activity($course->id, 'Course A', $typeid, [
            'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW,
            'instructorcustomparameters' => "a=1\nb=2",
            'intro' => 'Intro text',
        ]);
        $original = activity_resource_link::get($lti->cmid);

        $newcourseid = $this->restore_into_new_course($this->backup(\backup::TYPE_1COURSE, $course->id), $course->category);

        $restored = $this->get_activities($newcourseid)['Course A'];
        $link = activity_resource_link::get($restored->cmid);
        $this->assertNotNull($link);
        $this->assertNotEquals($original->get('id'), $link->get('id'));
        $this->assertEquals($restored->cmid, $link->get('itemid'));
        $this->assertEquals(module::instance($restored->cmid)->id, $link->get('contextid'));
        $this->assertEquals($restored->typeid, $link->get('typeid'));
        $this->assertNotEquals($typeid, $link->get('typeid'));
        $this->assertSame($restored->servicesalt, $link->get('servicesalt'));
        $this->assertNotSame($lti->servicesalt, $link->get('servicesalt'));
        $fields = [
            'component', 'itemtype', 'url', 'title', 'text', 'textformat', 'gradable', 'launchcontainer', 'customparams', 'icon',
        ];
        foreach ($fields as $field) {
            $this->assertEquals($original->get($field), $link->get($field), "The $field of the link is restored");
        }
        $this->assertEquals(\core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW, $link->get('launchcontainer'));
        $this->assertSame("a=1\nb=2", $link->get('customparams'));
    }

    /**
     * Test that the content links in the link text are decoded on restore, as they are in the activity intro.
     */
    public function test_resource_link_text_links_are_decoded(): void {
        global $CFG, $DB;
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $other = $this->create_activity($course->id, 'Other', $typeid);
        $intro = '<p><a href="' . $CFG->wwwroot . '/course/view.php?id=' . $course->id . '">Course</a> '
            . '<a href="' . $CFG->wwwroot . '/mod/lti/view.php?id=' . $other->cmid . '">Other</a></p>';
        $lti = $this->create_activity($course->id, 'Course A', $typeid, ['intro' => $intro]);
        $this->assertSame($intro, activity_resource_link::get($lti->cmid)->get('text'));

        $newcourseid = $this->restore_into_new_course($this->backup(\backup::TYPE_1COURSE, $course->id), $course->category);

        $activities = $this->get_activities($newcourseid);
        $restored = $activities['Course A'];
        $text = activity_resource_link::get($restored->cmid)->get('text');
        $this->assertStringNotContainsString('$@', $text);
        $this->assertStringContainsString('/course/view.php?id=' . $newcourseid, $text);
        $this->assertStringContainsString('/mod/lti/view.php?id=' . $activities['Other']->cmid, $text);
        $this->assertSame($DB->get_field('lti', 'intro', ['id' => $restored->id]), $text);
    }

    /**
     * Test that duplicating an activity keeps the content links in the link text.
     */
    public function test_duplicate_resource_link_text_links_are_decoded(): void {
        global $CFG, $DB;
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $other = $this->create_activity($course->id, 'Other', $typeid);
        $intro = '<p><a href="' . $CFG->wwwroot . '/course/view.php?id=' . $course->id . '">Course</a> '
            . '<a href="' . $CFG->wwwroot . '/mod/lti/view.php?id=' . $other->cmid . '">Other</a></p>';
        $lti = $this->create_activity($course->id, 'Course A', $typeid, ['intro' => $intro]);

        $newcm = formatactions::cm($course->id)->duplicate(cmid: $lti->cmid);

        $text = activity_resource_link::get($newcm->id)->get('text');
        $this->assertStringNotContainsString('$@', $text);
        $this->assertSame($intro, $text);
        $this->assertSame($DB->get_field('lti', 'intro', ['id' => $newcm->instance]), $text);
    }

    /**
     * Test that duplicating an activity keeps its tool and gives the copy its own link.
     */
    public function test_duplicate_keeps_tool(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $lti = $this->create_activity($course->id, 'Course A', $typeid);

        $newcm = formatactions::cm($course->id)->duplicate(cmid: $lti->cmid);

        $this->assertCount(1, $DB->get_records('lti_types', ['course' => $course->id]), 'The copy uses the same tool');
        $this->assertEquals($typeid, $DB->get_field('lti', 'typeid', ['id' => $newcm->instance]));
        $link = activity_resource_link::get($newcm->id);
        $this->assertNotNull($link);
        $this->assertEquals($typeid, $link->get('typeid'));
        $this->assertNotEquals(activity_resource_link::get($lti->cmid)->get('id'), $link->get('id'));
    }

    /**
     * Test that a backup with no resource link still restores, and the activity gets a link.
     */
    public function test_backup_without_resource_link(): void {
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $this->create_activity($course->id, 'Course A', $typeid);

        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id);
        $path = $this->get_activity_xml_path($backupid, 'lti');
        $document = new \DOMDocument();
        $document->load($path);
        $links = $document->getElementsByTagName('ltiresourcelink');
        $this->assertSame(1, $links->length);
        $links->item(0)->parentNode->removeChild($links->item(0));
        $document->save($path);

        $newcourseid = $this->restore_into_new_course($backupid, $course->category);

        $restored = $this->get_activities($newcourseid)['Course A'];
        $link = activity_resource_link::get($restored->cmid);
        $this->assertNotNull($link);
        $this->assertEquals($restored->typeid, $link->get('typeid'));
        $this->assertSame($restored->servicesalt, $link->get('servicesalt'));
    }

    /**
     * Test that a site tool that is not on the site restoring the backup leaves the activity and its link with no tool.
     */
    public function test_site_tool_missing_on_restore(): void {
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_site_tool();
        $this->create_activity($course->id, 'Site A', $typeid);

        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id);
        // The restoring site has no such tool.
        \core_ltix\helper::delete_type($typeid);
        $newcourseid = $this->restore_into_new_course($backupid, $course->category);

        $restored = $this->get_activities($newcourseid)['Site A'];
        $this->assertEmpty($restored->typeid);
        $link = activity_resource_link::get($restored->cmid);
        $this->assertNotNull($link);
        $this->assertEquals(0, $link->get('typeid'));
    }

    /**
     * Test that the lti element of a backup has the elements it always had, in the same order, plus the resource link.
     */
    public function test_backup_structure(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_course_tool($course->id, 'Course tool');
        $this->create_activity($course->id, 'Course A', $typeid);
        $DB->insert_record('lti_coursevisible', [
            'typeid' => $typeid,
            'courseid' => $course->id,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
        ]);

        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id);

        $document = new \DOMDocument();
        $document->load($this->get_activity_xml_path($backupid, 'lti'));
        $known = ['ltitype', 'ltisubmissions', 'lticoursevisible', 'ltiresourcelink'];
        $children = [];
        foreach ($document->getElementsByTagName('lti')->item(0)->childNodes as $node) {
            if (in_array($node->nodeName, $known)) {
                $children[] = $node->nodeName;
            }
        }
        $this->assertSame(['ltitype', 'ltisubmissions', 'lticoursevisible', 'ltiresourcelink'], $children);

        $type = $document->getElementsByTagName('ltitype')->item(0);
        $typechildren = [];
        foreach ($type->childNodes as $node) {
            if (in_array($node->nodeName, ['ltitypesconfigs', 'ltitoolproxy'])) {
                $typechildren[] = $node->nodeName;
            }
        }
        $this->assertSame(['ltitypesconfigs'], $typechildren);
        $this->assertGreaterThan(0, $document->getElementsByTagName('ltitypesconfigencrypted')->length);
    }

    /**
     * Test that a course backup keeps what the activity chooser of the course shows.
     */
    public function test_course_backup_keeps_activity_chooser(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $shownid = $this->create_course_tool($course->id, 'Shown');
        $hiddenid = $this->create_course_tool($course->id, 'Switched off');
        $siteid = $this->create_site_tool();
        $unusedid = $this->generator->create_tool_types([
            'name' => 'Unused site tool',
            'baseurl' => 'https://tool.example.com/unused',
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
        ]);
        // The site tools are preconfigured, so only the course's choice shows them.
        foreach ([$siteid, $unusedid] as $typeid) {
            \core_ltix\helper::update_type(
                (object) ['id' => $typeid],
                (object) ['lti_coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED]
            );
        }
        $this->create_activity($course->id, 'Shown activity', $shownid);
        $this->create_activity($course->id, 'Hidden activity', $hiddenid);
        // Two activities use the site tool, which used to add an override row each.
        $this->create_activity($course->id, 'Site A', $siteid);
        $this->create_activity($course->id, 'Site B', $siteid);
        \core_ltix\helper::override_type_showinactivitychooser($hiddenid, $course->id, $context, false);
        \core_ltix\helper::override_type_showinactivitychooser($siteid, $course->id, $context, true);
        \core_ltix\helper::override_type_showinactivitychooser($unusedid, $course->id, $context, true);

        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id);
        $newcourseid = $this->restore_into_new_course($backupid, $course->category);

        $activities = $this->get_activities($newcourseid);
        $shown = fn(int $id): bool => \core_ltix\helper::is_shown_in_activity_chooser($id, $newcourseid);
        $this->assertTrue($shown($activities['Shown activity']->typeid));
        $this->assertFalse($shown($activities['Hidden activity']->typeid));
        $this->assertTrue($shown($siteid));
        // The override of a site tool which no activity uses is only held by the placement status.
        $this->assertTrue($shown($unusedid));
        $this->assertSame(1, $DB->count_records('lti_coursevisible', ['typeid' => $siteid, 'courseid' => $newcourseid]));

        // A restored course tool is stored as preconfigured, and shows again when switched on.
        $newtoolid = $activities['Hidden activity']->typeid;
        $this->assertNotEquals($hiddenid, $newtoolid);
        $this->assertEquals(
            \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            $DB->get_field('lti_types', 'coursevisible', ['id' => $newtoolid])
        );
        $newcontext = \core\context\course::instance($newcourseid);
        \core_ltix\helper::override_type_showinactivitychooser($newtoolid, $newcourseid, $newcontext, true);
        $this->assertTrue($shown($newtoolid));
    }

    /**
     * Test that overwriting the course configuration restores the switch of a site tool, and that a later import agrees with it.
     *
     * @param bool $shown Whether the tool is shown in the course when it is backed up.
     */
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    public function test_overwrite_course_config_then_import(bool $shown): void {
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_site_tool();
        $this->create_activity($course->id, 'Site activity', $typeid);
        $backupid = $this->backup_with_switch($course->id, $typeid, $shown);

        // Merging without the course configuration keeps what the course has chosen since.
        $this->restore_into_existing_course($backupid, $course->id, false);
        $this->assertSame(!$shown, \core_ltix\helper::is_shown_in_activity_chooser($typeid, $course->id));
        $this->assert_override_matches_status($typeid, $course->id);

        $backupid = $this->backup_with_switch($course->id, $typeid, $shown);
        // Overwriting the course configuration restores the choice in the backup.
        $this->restore_into_existing_course($backupid, $course->id, true);
        $this->assertSame($shown, \core_ltix\helper::is_shown_in_activity_chooser($typeid, $course->id));
        $this->assert_override_matches_status($typeid, $course->id);

        // An import only has the override of the activity to go by.
        $target = $this->getDataGenerator()->create_course();
        $this->import($course->id, $target->id);
        $this->assertSame($shown, \core_ltix\helper::is_shown_in_activity_chooser($typeid, $target->id));
        $this->assert_override_matches_status($typeid, $target->id);
    }

    /**
     * Back up a course with a site tool switched on or off, leaving the tool switched the other way.
     *
     * @param int $courseid The course.
     * @param int $typeid The site tool.
     * @param bool $shown Whether the tool is shown in the backup.
     * @return string The backup id.
     */
    private function backup_with_switch(int $courseid, int $typeid, bool $shown): string {
        $context = \core\context\course::instance($courseid);
        \core_ltix\helper::override_type_showinactivitychooser($typeid, $courseid, $context, $shown);
        $backupid = $this->backup(\backup::TYPE_1COURSE, $courseid);
        \core_ltix\helper::override_type_showinactivitychooser($typeid, $courseid, $context, !$shown);
        return $backupid;
    }

    /**
     * Merge a backup into an existing course.
     *
     * @param string $backupid The backup id.
     * @param int $courseid The course to restore into.
     * @param bool $overwriteconfig Whether to overwrite the course configuration.
     */
    private function restore_into_existing_course(string $backupid, int $courseid, bool $overwriteconfig): void {
        global $USER;
        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $rc->get_plan()->get_setting('overwrite_conf')->set_value($overwriteconfig);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Import a course into another.
     *
     * @param int $fromid The course to import from.
     * @param int $toid The course to import into.
     */
    private function import(int $fromid, int $toid): void {
        global $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $fromid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        $rc = new \restore_controller(
            $backupid,
            $toid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Assert that the course override of a site tool says the same as its placement status.
     *
     * @param int $typeid The site tool.
     * @param int $courseid The course.
     */
    private function assert_override_matches_status(int $typeid, int $courseid): void {
        global $DB;
        $overrides = $DB->get_fieldset('lti_coursevisible', 'coursevisible', ['typeid' => $typeid, 'courseid' => $courseid]);
        $expected = \core_ltix\helper::is_shown_in_activity_chooser($typeid, $courseid)
            ? \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER
            : \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED;
        $this->assertEquals([$expected], $overrides);
    }

    /**
     * Test that restoring a course tool gives its placement the deep linking config of the tool.
     */
    public function test_restored_course_tool_placement_config(): void {
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->generator->create_course_tool_types([
            'name' => 'Deep linking tool',
            'baseurl' => 'https://tool.example.com/deeplink',
            'course' => $course->id,
            'lti_contentitem' => 1,
            'lti_toolurl_ContentItemSelectionRequest' => 'https://tool.example.com/select',
        ]);
        $this->create_activity($course->id, 'Deep linking', $typeid);

        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id);
        $newcourseid = $this->restore_into_new_course($backupid, $course->category);

        $config = \core_ltix\local\placement\placement_repository::get_placement_config_by_placement_type(
            $this->get_activities($newcourseid)['Deep linking']->typeid,
            'mod_lti:activityplacement'
        );
        $this->assertSame('enabled', $config->default_usage);
        $this->assertEquals(1, $config->supports_deep_linking);
        $this->assertSame('https://tool.example.com/select', $config->deep_linking_url);
    }

    /**
     * Get the path of the XML file of the first activity of a module in an extracted backup.
     *
     * @param string $backupid The backup id.
     * @param string $modname The module name.
     * @return string The path.
     */
    private function get_activity_xml_path(string $backupid, string $modname): string {
        global $CFG;
        $paths = glob("{$CFG->tempdir}/backup/{$backupid}/activities/{$modname}_*/{$modname}.xml");
        $this->assertNotEmpty($paths);
        return $paths[0];
    }
}
