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
 * Unit tests for mod_lti lib
 *
 * @package    mod_lti
 * @category   external
 * @copyright  2015 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      Moodle 3.0
 */
namespace mod_lti;

use mod_lti\local\activity_resource_link;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/ltix/tests/fixtures/legacy_service_plugins_trait.php');

/**
 * Unit tests for mod_lti lib
 *
 * @package    mod_lti
 * @category   external
 * @copyright  2015 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      Moodle 3.0
 */
#[CoversClass(\mod_lti\local\activity_resource_link::class)]
#[CoversClass(\mod_lti\local\hook_callbacks::class)]
final class lib_test extends \advanced_testcase {
    use \core_ltix\tests\legacy_service_plugins_trait;

    #[\Override]
    protected function tearDown(): void {
        $this->restore_legacy_service_plugins();
        parent::tearDown();
    }

    /**
     * Prepares things before this test case is initialised
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/lib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Test that adding, updating and deleting an activity creates, updates and deletes its resource link.
     */
    public function test_resource_link_follows_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => 'LTI A']);
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        $link = \mod_lti\local\activity_resource_link::get($cm->id);
        $this->assertNotNull($link);
        $this->assertSame(1, $DB->count_records('lti_resource_link'));
        $this->assertEquals(\core\context\module::instance($cm->id)->id, $link->get('contextid'));
        $this->assertSame('LTI A', $link->get('title'));
        $this->assertSame($lti->servicesalt, $link->get('servicesalt'));
        $this->assertNotEmpty($link->get('timecreated'));

        // Update the activity.
        $lti->coursemodule = $cm->id;
        $lti->instance = $lti->id;
        $lti->cmidnumber = '';
        $lti->name = 'LTI B';
        $lti->launchcontainer = \core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW;
        $lti->instructorcustomparameters = 'a=1';
        lti_update_instance($lti, null);
        $link = \mod_lti\local\activity_resource_link::get($cm->id);
        $this->assertSame(1, $DB->count_records('lti_resource_link'));
        $this->assertSame('LTI B', $link->get('title'));
        $this->assertEquals(\core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW, $link->get('launchcontainer'));
        $this->assertSame('a=1', $link->get('customparams'));
        $this->assertSame($lti->servicesalt, $link->get('servicesalt'));

        \core_courseformat\formatactions::cm($course->id)->delete($cm->id);
        $this->assertSame(0, $DB->count_records('lti_resource_link'));
    }

    /**
     * Test that deleting a course deletes the resource links of its activities.
     */
    public function test_resource_link_deleted_with_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $other->id]);
        $this->assertSame(3, $DB->count_records('lti_resource_link'));

        delete_course($course, false);
        $this->assertSame(1, $DB->count_records('lti_resource_link'));
    }

    /**
     * Test that a missing resource link does not break update or delete, and that update recreates it.
     */
    public function test_resource_link_missing(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        $DB->delete_records('lti_resource_link');
        $lti->coursemodule = $cm->id;
        $lti->instance = $lti->id;
        $lti->cmidnumber = '';
        $this->assertTrue(lti_update_instance($lti, null));
        $this->assertSame(1, $DB->count_records('lti_resource_link'));

        $DB->delete_records('lti_resource_link');
        $this->assertTrue(lti_delete_instance($lti->id));
    }

    /**
     * Test that the link is gradable only when the activity accepts grades, and that renaming keeps the title in step.
     */
    public function test_resource_link_gradable_and_rename(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $nograde = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'instructorchoiceacceptgrades' => 0,
        ]);
        $graded = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'instructorchoiceacceptgrades' => \core_ltix\constants::LTI_SETTING_ALWAYS,
            'grade' => 100,
        ]);
        $nogradecm = get_coursemodule_from_instance('lti', $nograde->id);
        $gradedcm = get_coursemodule_from_instance('lti', $graded->id);
        $this->assertEquals(0, \mod_lti\local\activity_resource_link::get($nogradecm->id)->get('gradable'));
        $this->assertEquals(1, \mod_lti\local\activity_resource_link::get($gradedcm->id)->get('gradable'));

        // Inline renaming does not go through the activity update.
        \core_courseformat\formatactions::cm($course->id)->rename($nogradecm->id, 'Renamed inline');
        $this->assertSame('Renamed inline', \mod_lti\local\activity_resource_link::get($nogradecm->id)->get('title'));
    }

    /**
     * Test that the link takes the tool an activity is matched to by URL on update.
     *
     * The other link properties are kept in step with the activity and the link is still the same one.
     *
     * @return void
     */
    public function test_resource_link_url_matched_type(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_types([
            'name' => 'Example tool',
            'baseurl' => 'http://example.com/tool',
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
        ]);
        $lti = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'name' => 'Manual activity',
            'typeid' => 0,
        ]);
        $cm = get_coursemodule_from_instance('lti', $lti->id);
        $link = \mod_lti\local\activity_resource_link::get($cm->id);
        $this->assertEquals(0, $link->get('typeid'));
        $linkid = $link->get('id');
        $servicesalt = $link->get('servicesalt');

        // Make the link look old, so a change to its modified time can be seen.
        $DB->set_field('lti_resource_link', 'timemodified', 100, ['id' => $linkid]);

        $lti->coursemodule = $cm->id;
        $lti->instance = $lti->id;
        $lti->cmidnumber = '';
        $lti->urlmatchedtypeid = $typeid;
        lti_update_instance($lti, null);

        $link = \mod_lti\local\activity_resource_link::get($cm->id);
        $this->assertEquals($linkid, $link->get('id'));
        $this->assertEquals($typeid, $link->get('typeid'));
        $this->assertSame('Manual activity', $link->get('title'));
        $this->assertGreaterThan(100, $link->get('timemodified'));
        // The salt is only set when the link is created, and an update keeps it.
        $this->assertSame($servicesalt, $link->get('servicesalt'));
    }

    /**
     * Test that a null typeid is stored as 0 and a long name is shortened to fit the link title.
     */
    public function test_resource_link_typeid_and_title(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => str_repeat('n', 300)]);
        $cm = get_coursemodule_from_instance('lti', $lti->id);
        $DB->set_field('lti', 'typeid', null, ['id' => $lti->id]);

        $record = $DB->get_record('lti', ['id' => $lti->id]);
        $link = \mod_lti\local\activity_resource_link::save($record, $cm->id);
        $this->assertEquals(0, $link->get('typeid'));
        $this->assertSame(255, \core_text::strlen($link->get('title')));
    }

    /**
     * Test lti_view
     * @return void
     */
    public function test_lti_view(): void {
        global $CFG;

        $CFG->enablecompletion = 1;
        $this->resetAfterTest();

        $this->setAdminUser();
        // Setup test data.
        $course = $this->getDataGenerator()->create_course(array('enablecompletion' => 1));
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id),
                                                            array('completion' => 2, 'completionview' => 1));
        $context = \context_module::instance($lti->cmid);
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        // Trigger and capture the event.
        $sink = $this->redirectEvents();

        lti_view($lti, $course, $cm, $context);

        $events = $sink->get_events();
        // 2 additional events thanks to completion.
        $this->assertCount(3, $events);
        $event = array_shift($events);

        // Checking that the event contains the expected values.
        $this->assertInstanceOf('\mod_lti\event\course_module_viewed', $event);
        $this->assertEquals($context, $event->get_context());
        $moodleurl = new \moodle_url('/mod/lti/view.php', array('id' => $cm->id));
        $this->assertEquals($moodleurl, $event->get_url());
        $this->assertEventContextNotUsed($event);
        $this->assertNotEmpty($event->get_name());

        // Check completion status.
        $completion = new \completion_info($course);
        $completiondata = $completion->get_data($cm);
        $this->assertEquals(1, $completiondata->completionstate);

    }

    /**
     * Test deleting LTI instance.
     */
    public function test_lti_delete_instance(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(array());
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id));
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        // Must not throw notices.
        \core_courseformat\formatactions::cm($course->id)->delete($cm->id);
    }

    public function test_lti_core_calendar_provide_event_action(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create the activity.
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id));

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $lti->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event.
        $actionevent = mod_lti_core_calendar_provide_event_action($event, $factory);

        // Confirm the event was decorated.
        $this->assertInstanceOf('\core_calendar\local\event\value_objects\action', $actionevent);
        $this->assertEquals(get_string('view'), $actionevent->get_name());
        $this->assertInstanceOf('moodle_url', $actionevent->get_url());
        $this->assertEquals(1, $actionevent->get_item_count());
        $this->assertTrue($actionevent->is_actionable());
    }

    public function test_lti_core_calendar_provide_event_action_as_non_user(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Create the activity.
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id));

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $lti->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Now, log out.
        $CFG->forcelogin = true; // We don't want to be logged in as guest, as guest users might still have some capabilities.
        $this->setUser();

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event.
        $actionevent = mod_lti_core_calendar_provide_event_action($event, $factory);

        // Confirm the event is not shown at all.
        $this->assertNull($actionevent);
    }

    public function test_lti_core_calendar_provide_event_action_for_user(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        // Create the activity.
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id));

        // Enrol a student in the course.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $lti->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Now, log out.
        $CFG->forcelogin = true; // We don't want to be logged in as guest, as guest users might still have some capabilities.
        $this->setUser();

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event for the student.
        $actionevent = mod_lti_core_calendar_provide_event_action($event, $factory, $student->id);

        // Confirm the event was decorated.
        $this->assertInstanceOf('\core_calendar\local\event\value_objects\action', $actionevent);
        $this->assertEquals(get_string('view'), $actionevent->get_name());
        $this->assertInstanceOf('moodle_url', $actionevent->get_url());
        $this->assertEquals(1, $actionevent->get_item_count());
        $this->assertTrue($actionevent->is_actionable());
    }

    public function test_lti_core_calendar_provide_event_action_already_completed(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        $CFG->enablecompletion = 1;

        // Create the activity.
        $course = $this->getDataGenerator()->create_course(array('enablecompletion' => 1));
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id),
            array('completion' => 2, 'completionview' => 1, 'completionexpected' => time() + DAYSECS));

        // Get some additional data.
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $lti->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Mark the activity as completed.
        $completion = new \completion_info($course);
        $completion->set_module_viewed($cm);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event.
        $actionevent = mod_lti_core_calendar_provide_event_action($event, $factory);

        // Ensure result was null.
        $this->assertNull($actionevent);
    }

    public function test_lti_core_calendar_provide_event_action_already_completed_as_non_user(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        $CFG->enablecompletion = 1;

        // Create the activity.
        $course = $this->getDataGenerator()->create_course(array('enablecompletion' => 1));
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id),
            array('completion' => 2, 'completionview' => 1, 'completionexpected' => time() + DAYSECS));

        // Get some additional data.
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $lti->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Mark the activity as completed.
        $completion = new \completion_info($course);
        $completion->set_module_viewed($cm);

        // Now, log out.
        $CFG->forcelogin = true; // We don't want to be logged in as guest, as guest users might still have some capabilities.
        $this->setUser();

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event.
        $actionevent = mod_lti_core_calendar_provide_event_action($event, $factory);

        // Ensure result was null.
        $this->assertNull($actionevent);
    }

    public function test_lti_core_calendar_provide_event_action_already_completed_for_user(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        $CFG->enablecompletion = 1;

        // Create the activity.
        $course = $this->getDataGenerator()->create_course(array('enablecompletion' => 1));
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $course->id),
            array('completion' => 2, 'completionview' => 1, 'completionexpected' => time() + DAYSECS));

        // Enrol 2 students in the course.
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');

        // Get some additional data.
        $cm = get_coursemodule_from_instance('lti', $lti->id);

        // Create a calendar event.
        $event = $this->create_action_event($course->id, $lti->id,
            \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED);

        // Mark the activity as completed for $student1.
        $completion = new \completion_info($course);
        $completion->set_module_viewed($cm, $student1->id);

        // Now, log in as $student2.
        $this->setUser($student2);

        // Create an action factory.
        $factory = new \core_calendar\action_factory();

        // Decorate action event for $student1.
        $actionevent = mod_lti_core_calendar_provide_event_action($event, $factory, $student1->id);

        // Ensure result was null.
        $this->assertNull($actionevent);
    }

    /**
     * Creates an action event.
     *
     * @param int $courseid The course id.
     * @param int $instanceid The instance id.
     * @param string $eventtype The event type.
     * @return bool|calendar_event
     */
    private function create_action_event($courseid, $instanceid, $eventtype) {
        $event = new \stdClass();
        $event->name = 'Calendar event';
        $event->modulename  = 'lti';
        $event->courseid = $courseid;
        $event->instance = $instanceid;
        $event->type = CALENDAR_EVENT_TYPE_ACTION;
        $event->eventtype = $eventtype;
        $event->timestart = time();

        return \calendar_event::create($event);
    }

    /**
     * Test verifying the output of the lti_get_course_content_items and lti_get_all_content_items callbacks.
     */
    public function test_content_item_callbacks(): void {
        $this->resetAfterTest();
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        $admin = get_admin();
        $time = time();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $course2 = $this->getDataGenerator()->create_course();
        $teacher2 = $this->getDataGenerator()->create_and_enrol($course2, 'editingteacher');

        // Create some preconfigured tools.
        $sitetoolrecord = (object) [
            'name' => 'Site level tool which is available in the activity chooser',
            'baseurl' => 'http://example.com',
            'createdby' => $admin->id,
            'course' => SITEID,
            'ltiversion' => 'LTI-1p0',
            'timecreated' => $time,
            'timemodified' => $time,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
        ];
        $sitetoolrecordnonchooser = (object) [
            'name' => 'Site level tool which is NOT available in the course activity chooser',
            'baseurl' => 'http://example2.com',
            'createdby' => $admin->id,
            'course' => SITEID,
            'ltiversion' => 'LTI-1p0',
            'timecreated' => $time,
            'timemodified' => $time,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
        ];
        $course1toolrecord = (object) [
            'name' => 'Course created tool which is available in the activity chooser',
            'baseurl' => 'http://example3.com',
            'createdby' => $teacher->id,
            'course' => $course->id,
            'ltiversion' => 'LTI-1p0',
            'timecreated' => $time,
            'timemodified' => $time,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
        ];
        $course2toolrecord = (object) [
            'name' => 'Course created tool which is available in the activity chooser',
            'baseurl' => 'http://example4.com',
            'createdby' => $teacher2->id,
            'course' => $course2->id,
            'ltiversion' => 'LTI-1p0',
            'timecreated' => $time,
            'timemodified' => $time,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
        ];
        $tool1id = $DB->insert_record('lti_types', $sitetoolrecord);
        $tool2id = $DB->insert_record('lti_types', $sitetoolrecordnonchooser);
        $tool3id = $DB->insert_record('lti_types', $course1toolrecord);
        $tool4id = $DB->insert_record('lti_types', $course2toolrecord);
        $sitetoolrecord->id = $tool1id;
        $sitetoolrecordnonchooser->id = $tool2id;
        $course1toolrecord->id = $tool3id;
        $course2toolrecord->id = $tool4id;

        // Give the tools their placements, as the upgrade does.
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        mod_lti_create_default_placements();
        $DB->set_field(
            'lti_types',
            'coursevisible',
            \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            ['coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER]
        );

        $defaultmodulecontentitem = new \core_course\local\entity\content_item(
            '1',
            'default module content item',
            new \core_course\local\entity\string_title('Content item title'),
            new \moodle_url(''),
            'icon',
            'Description of the module',
            MOD_ARCHETYPE_OTHER,
            'mod_lti',
            MOD_PURPOSE_CONTENT
        );

        // The get_lti_types_by_course method (used by the callbacks) assumes the global user.
        $this->setUser($teacher);

        // Teacher in course1 should be able to see the site preconfigured tool and the tool created in course1.
        $courseitems = lti_get_course_content_items($defaultmodulecontentitem, $teacher, $course);
        $this->assertCount(2, $courseitems);
        $ids = [];
        foreach ($courseitems as $item) {
            $ids[] = $item->get_id();
        }
        $this->assertContains($sitetoolrecord->id + 1, $ids);
        $this->assertContains($course1toolrecord->id + 1, $ids);
        $this->assertNotContains($sitetoolrecordnonchooser->id + 1, $ids);

        // The content items for teacher2 in course2 include the site preconfigured tool and the tool created in course2.
        $this->setUser($teacher2);
        $course2items = lti_get_course_content_items($defaultmodulecontentitem, $teacher2, $course2);
        $this->assertCount(2, $course2items);
        $ids = [];
        foreach ($course2items as $item) {
            $ids[] = $item->get_id();
        }
        $this->assertContains($sitetoolrecord->id + 1, $ids);
        $this->assertContains($course2toolrecord->id + 1, $ids);
        $this->assertNotContains($sitetoolrecordnonchooser->id + 1, $ids);

        // Removing the capability to use preconfigured (site or course level) tools, should result in no content items.
        $teacherrole = $DB->get_record('role', array('shortname' => 'editingteacher'));
        assign_capability('mod/lti:addpreconfiguredinstance', CAP_PROHIBIT, $teacherrole->id,
            \core\context\course::instance($course2->id));
        $course2items = lti_get_course_content_items($defaultmodulecontentitem, $teacher2, $course2);
        $this->assertCount(0, $course2items);

        // When fetching all content items, we expect to see all items available in activity choosers (in any course).
        $this->setAdminUser();
        $allitems = mod_lti_get_all_content_items($defaultmodulecontentitem);
        $this->assertCount(3, $allitems);
        $ids = [];
        foreach ($allitems as $item) {
            $ids[] = $item->get_id();
        }
        $this->assertContains($sitetoolrecord->id + 1, $ids);
        $this->assertContains($course1toolrecord->id + 1, $ids);
        $this->assertContains($course2toolrecord->id + 1, $ids);
        $this->assertNotContains($sitetoolrecordnonchooser->id + 1, $ids);
    }

    /**
     * Test that all content items follow the switch of a course tool in its course, but not the switch of a site tool.
     */
    public function test_all_content_items_follow_course_tool_switch(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        $tools = [];
        foreach (['on' => 2, 'off' => 1] as $name => $coursevisible) {
            $tools["course$name"] = $generator->create_course_tool_types([
                'name' => "Course tool $name",
                'baseurl' => "https://example.com/course$name",
                'course' => $course->id,
                'coursevisible' => $coursevisible,
            ]);
            $tools["site$name"] = $generator->create_tool_types([
                'name' => "Site tool $name",
                'baseurl' => "https://example.com/site$name",
                'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
                'coursevisible' => $coursevisible,
            ]);
        }
        $listed = function () use ($tools): array {
            $items = mod_lti_get_all_content_items(new \core_course\local\entity\content_item(
                1,
                'lti',
                new \core_course\local\entity\string_title('External tool'),
                new \moodle_url(''),
                'icon',
                'help',
                MOD_ARCHETYPE_OTHER,
                'mod_lti',
                MOD_PURPOSE_CONTENT
            ));
            $ids = array_map(fn($item) => $item->get_id() - 1, $items);
            return array_keys(array_intersect($tools, $ids));
        };
        $this->assertEqualsCanonicalizing(['courseon', 'siteon'], $listed());

        foreach ($tools as $name => $id) {
            \core_ltix\helper::override_type_showinactivitychooser($id, $course->id, $context, str_ends_with($name, 'off'));
        }
        $this->assertEqualsCanonicalizing(['courseoff', 'siteon'], $listed());
    }

    /**
     * Test that the activity chooser lets the theme colour the default icon, but not the icon a tool brings.
     */
    public function test_course_content_items_icon_filter(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        foreach (['Default icon' => '', 'Own icon' => 'https://example.com/icon.png'] as $name => $icon) {
            $generator->create_course_tool_types([
                'name' => $name,
                'baseurl' => 'https://example.com',
                'course' => $course->id,
                'icon' => $icon,
            ]);
        }

        $icons = array_column(lti_get_configured_types($course->id), 'icon', 'title');

        $this->assertStringNotContainsString('nofilter', $icons['Default icon']);
        $this->assertStringContainsString('nofilter', $icons['Own icon']);
    }

    /**
     * Test that lti_check_updates_since() reports the submissions on the link of the activity.
     */
    public function test_lti_check_updates_since_submissions(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $unrelated = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $this->setUser($student);
        $cm = get_fast_modinfo($course, $student->id)->get_cm($lti->cmid);

        $record = [
            'datesubmitted' => time(), 'dateupdated' => time(), 'gradepercent' => 50, 'originalgrade' => 50, 'launchid' => 1,
            'state' => 1,
        ];
        $linkid = activity_resource_link::get($lti->cmid)->get('id');
        $mine = $DB->insert_record('lti_submission', ['ltiresourcelinkid' => $linkid, 'userid' => $student->id] + $record);
        $DB->insert_record('lti_submission', ['ltiresourcelinkid' => $linkid, 'userid' => $other->id] + $record);
        // A submission on another activity's link is not reported, whatever its id is.
        $DB->insert_record('lti_submission', [
            'ltiresourcelinkid' => activity_resource_link::get($unrelated->cmid)->get('id'), 'userid' => $student->id,
        ] + $record);

        $updates = lti_check_updates_since($cm, time() - 60);

        $this->assertTrue($updates->submissions->updated);
        $this->assertEquals([$mine], $updates->submissions->itemids);
        // A student does not see the submissions of other users.
        $this->assertFalse(isset($updates->usersubmissions));

        // Nothing is reported since a later time.
        $this->assertFalse(lti_check_updates_since($cm, time() + 60)->submissions->updated);

        // A teacher sees the submissions of all users on the link.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $cm = get_fast_modinfo($course, $teacher->id)->get_cm($lti->cmid);
        $updates = lti_check_updates_since($cm, time() - 60);
        $this->assertTrue($updates->usersubmissions->updated);
        $this->assertCount(2, $updates->usersubmissions->itemids);
    }

    /**
     * Test that deleting an activity deletes its submissions with its link, and only those.
     */
    public function test_lti_delete_instance_deletes_submissions(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $kept = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $record = [
            'userid' => $user->id, 'datesubmitted' => 1, 'dateupdated' => 1, 'gradepercent' => 50, 'originalgrade' => 50,
            'launchid' => 1, 'state' => 1,
        ];
        $DB->insert_record('lti_submission', ['ltiresourcelinkid' => activity_resource_link::get($lti->cmid)->get('id')] + $record);
        $keptlinkid = activity_resource_link::get($kept->cmid)->get('id');
        $DB->insert_record('lti_submission', ['ltiresourcelinkid' => $keptlinkid] + $record);

        lti_delete_instance($lti->id);

        $this->assertEquals(1, $DB->count_records('lti_submission'));
        $this->assertEquals($keptlinkid, $DB->get_field('lti_submission', 'ltiresourcelinkid', []));
    }

    /**
     * Test that a service which only overrides the deprecated instance methods is still told of adds and updates.
     */
    public function test_services_using_deprecated_instance_methods_are_still_called(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $record = $DB->get_record('lti', ['id' => $lti->id]);
        $link = activity_resource_link::get($lti->cmid);

        // Installed after the activity exists, as the fixture is not a full plugin.
        $this->install_legacy_service_plugins(['legacyinstance']);
        $class = \ltiservice_legacyinstance\local\service\legacyinstance::class;
        $class::$calls = [];

        foreach (['added' => 'Added', 'updated' => 'Updated'] as $event => $name) {
            $record->name = $name;
            lti_notify_services($record, $link, $event);
            $messages = array_column($this->getDebuggingMessages(), 'message');
            $this->resetDebugging();
            $this->assertContains("{$class}::instance_{$event}() is deprecated, override link_{$event}() instead.", $messages);
        }

        $this->assertSame(['instance_added:Added', 'instance_updated:Updated'], $class::$calls);
    }
}
