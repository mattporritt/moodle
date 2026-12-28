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

namespace ltixservice_gradebookservices;

use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\course_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\resource_link_context;
use core_ltix\local\lticore\message\type\message_type_factory;
use mod_lti\local\activity_resource_link;
use ltixservice_gradebookservices\local\service\gradebookservices;

/**
 * Unit tests for lti gradebookservices.
 *
 * @package    ltixservice_gradebookservices
 * @category   test
 * @copyright  2020 Claude Vervoort <claude.vervoort@cengage.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(gradebookservices::class)]
final class gradebookservices_test extends \advanced_testcase {
    /**
     * Load the necessary libs for the tests.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Test that saving an LTI activity whose tool has been deleted does not recreate a gradebookservices row
     * that points at the deleted tool.
     */
    public function test_update_coupled_gradebookservices_after_tool_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $typeid = $this->create_type();
        $course = $this->getDataGenerator()->create_course();
        $ltiinstance = $this->create_graded_lti($typeid, $course, 'resource', 'tag');
        $this->assertEquals(1, $DB->count_records('ltixservice_gradebookservices', ['typeid' => $typeid]));

        \core_ltix\helper::delete_type($typeid);
        $this->assertEquals(0, $DB->count_records('ltixservice_gradebookservices', ['typeid' => $typeid]));

        gradebookservices::update_coupled_lineitem($this->get_service_link($ltiinstance, 'resource2', 'tag2'));

        $this->assertEquals(0, $DB->count_records('ltixservice_gradebookservices', ['typeid' => $typeid]));
    }

    /**
     * Test saving a graded LTI with resource and tag info (as a result of
     * content item selection) creates a gradebookservices record
     * that can be retrieved using the gradebook service API.
     */
    public function test_lti_add_coupled_lineitem(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a tool type, associated with that proxy.

        $typeid = $this->create_type();
        $course = $this->getDataGenerator()->create_course();
        $resourceid = 'test-resource-id';
        $tag = 'tag';
        $subreviewurl = 'https://subreview.example.com';
        $subreviewparams = 'a=2';

        $ltiinstance = $this->create_graded_lti($typeid, $course, $resourceid, $tag, $subreviewurl, $subreviewparams);

        $this->assertNotNull($ltiinstance);

        $gbs = gradebookservices::find_ltiservice_gradebookservice_for_lti(activity_resource_link::get($ltiinstance->cmid));

        $this->assertNotNull($gbs);
        $this->assertEquals($resourceid, $gbs->resourceid);
        $this->assertEquals($tag, $gbs->tag);
        $this->assertEquals($subreviewurl, $gbs->subreviewurl);
        $this->assertEquals($subreviewparams, $gbs->subreviewparams);
        $this->assert_lineitems(
            $course,
            $typeid,
            $ltiinstance->name,
            $ltiinstance,
            $resourceid,
            $tag,
            $subreviewurl,
            $subreviewparams
        );
    }

    /**
     * Test saving a graded LTI with resource and tag info (as a result of
     * content item selection) creates a gradebookservices record
     * that can be retrieved using the gradebook service API.
     */
    public function test_lti_add_coupled_lineitem_default_subreview(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a tool type, associated with that proxy.

        $typeid = $this->create_type();
        $course = $this->getDataGenerator()->create_course();
        $resourceid = 'test-resource-id';
        $tag = 'tag';

        $ltiinstance = $this->create_graded_lti($typeid, $course, $resourceid, $tag, 'DEFAULT');

        $this->assertNotNull($ltiinstance);

        $gbs = gradebookservices::find_ltiservice_gradebookservice_for_lti(activity_resource_link::get($ltiinstance->cmid));

        $this->assertNotNull($gbs);
        $this->assertEquals('DEFAULT', $gbs->subreviewurl);
        $this->assert_lineitems($course, $typeid, $ltiinstance->name, $ltiinstance, $resourceid, $tag, 'DEFAULT');
    }

    /**
     * Test saving a standalone LTI lineitem with resource and tag info
     * that can be retrieved using the gradebook service API.
     */
    public function test_lti_add_standalone_lineitem(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $resourceid = "test-resource-standalone";
        $tag = "test-tag-standalone";
        $typeid = $this->create_type();

        $this->create_standalone_lineitem($course->id, $typeid, $resourceid, $tag);

        $this->assert_lineitems($course, $typeid, "manualtest", null, $resourceid, $tag);
    }

    /**
     * Test line item URL is populated for coupled line item only
     * if there is not another line item bound to the lti instance,
     * since in that case there would be no rule to define which of
     * the line items should be actually passed.
     */
    public function test_get_launch_parameters_coupled(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a tool type, associated with that proxy.

        $typeid = $this->create_type();
        $course = $this->getDataGenerator()->create_course();

        $ltiinstance = $this->create_graded_lti($typeid, $course, 'resource-id', 'tag', 'https://subreview.url', 'sub=review');

        $this->assertNotNull($ltiinstance);

        $gbservice = new gradebookservices();
        $params = $gbservice->get_launch_parameters('basic-lti-launch-request', $course->id, 111, $typeid, $ltiinstance->id);
        $this->assertEquals('$LineItem.url', $params['lineitem_url']);
        $this->assertEquals('$LineItem.url', $params['lineitem_url']);

        $this->create_standalone_lineitem($course->id, $typeid, 'resource-id', 'tag', $ltiinstance->id);
        $params = $gbservice->get_launch_parameters('basic-lti-launch-request', $course->id, 111, $typeid, $ltiinstance->id);
        $this->assertEquals('$LineItems.url', $params['lineitems_url']);
        // 2 line items for a single link, we cannot return a single line item url.
        $this->assertFalse(array_key_exists('$LineItem.url', $params));
    }

    /**
     * Test Submission Review URL and custom parameter is applied when the
     * launch is submission review.
     */
    public function test_get_launch_parameters_coupled_subreview_override(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a tool type, associated with that proxy.

        $typeid = $this->create_type();
        $course = $this->getDataGenerator()->create_course();

        $ltiinstance = $this->create_graded_lti(
            $typeid,
            $course,
            'resource-id',
            'tag',
            'https://example.com/subreview',
            'action=review'
        );

        $this->assertNotNull($ltiinstance);

        $gbservice = new gradebookservices();
        $overrides = $gbservice->override_endpoint(
            'LtiSubmissionReviewRequest',
            'https://example.com/lti',
            "color=blue",
            $course->id,
            $ltiinstance
        );

        $this->assertEquals('https://example.com/subreview', $overrides[0]);
        $this->assertEquals("color=blue\naction=review", $overrides[1]);
    }

    /**
     * Test Submission Review URL and custom parameter is applied when the
     * launch is submission review.
     */
    public function test_get_launch_parameters_coupled_subreview_override_default(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a tool type, associated with that proxy.

        $typeid = $this->create_type();
        $course = $this->getDataGenerator()->create_course();

        $ltiinstance = $this->create_graded_lti(
            $typeid,
            $course,
            'resource-id',
            'tag',
            'DEFAULT',
            ''
        );

        $this->assertNotNull($ltiinstance);

        $gbservice = new gradebookservices();
        $overrides = $gbservice->override_endpoint(
            'LtiSubmissionReviewRequest',
            'https://example.com/lti',
            "color=blue",
            $course->id,
            $ltiinstance
        );

        $this->assertEquals('https://example.com/lti', $overrides[0]);
        $this->assertEquals("color=blue", $overrides[1]);
    }

    /**
     * A submission review launch of a launch context goes to the line item's review URL.
     */
    public function test_override_target_endpoint(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $typeid = \core_ltix\helper::add_type(
            (object) ['state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED, 'baseurl' => 'https://example.com/tool'],
            (object) ['ltixservice_gradesynchronization' => 2],
        );
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->create_graded_lti($typeid, $course, 'resource-id', 'tag', 'https://subreview.url', 'sub=review');
        $factory = \core\di::get(message_type_factory::class);
        $context = fn (string $messagetype) => launch_context::instance(
            new message_context($factory->from_string($messagetype)),
            new course_context($course),
            new resource_link_context(activity_resource_link::get($lti->cmid)),
        );
        $service = new gradebookservices();

        $this->assertSame(
            'https://subreview.url',
            $service->override_target_endpoint('https://example.com/tool', $context('LtiSubmissionReviewRequest'))
        );
        $this->assertSame(
            'https://example.com/tool',
            $service->override_target_endpoint('https://example.com/tool', $context('LtiResourceLinkRequest'))
        );
    }

    /**
     * Test line item URL is populated for not coupled line item only
     * if there is a single line item attached to that lti instance.
     */
    public function test_get_launch_parameters_decoupled(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a tool type, associated with that proxy.

        $typeid = $this->create_type();

        $course = $this->getDataGenerator()->create_course();

        $ltiinstance = $this->create_notgraded_lti($typeid, $course);

        $this->assertNotNull($ltiinstance);

        $gbservice = new gradebookservices();
        $params = $gbservice->get_launch_parameters('basic-lti-launch-request', $course->id, 111, $typeid, $ltiinstance->id);
        $this->assertEquals('$LineItems.url', $params['lineitems_url']);
        $this->assertFalse(array_key_exists('$LineItem.url', $params));

        $this->create_standalone_lineitem($course->id, $typeid, 'resource-id', 'tag', $ltiinstance->id);
        $params = $gbservice->get_launch_parameters('basic-lti-launch-request', $course->id, 111, $typeid, $ltiinstance->id);
        $this->assertEquals('$LineItems.url', $params['lineitems_url']);
        $this->assertEquals('$LineItem.url', $params['lineitem_url']);

        // 2 line items for a single link, we cannot return a single line item url.
        $this->create_standalone_lineitem($course->id, $typeid, 'resource-id', 'tag-2', $ltiinstance->id);
        $this->assertFalse(array_key_exists('$LineItem.url', $params));
    }

    /**
     * Test if a user can be graded in a course.
     */
    public function test_is_user_gradable_in_course(): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'editingteacher');

        $this->assertTrue(gradebookservices::is_user_gradable_in_course($course->id, $user1->id));
        $this->assertFalse(gradebookservices::is_user_gradable_in_course($course->id, $user2->id));
    }

    /**
     * Asserts a matching gradebookservices record exist with the matching tag and resourceid.
     *
     * @param object $course current course
     * @param int $typeid Type id of the tool
     * @param string $label Label of the line item
     * @param object|null $ltiinstance lti instance related to that line item
     * @param string|null $resourceid resourceid the line item should have
     * @param string|null $tag tag the line item should have
     * @param string|null $subreviewurl submission review url
     * @param string|null $subreviewparams submission review custom params
     */
    private function assert_lineitems(
        object $course,
        int $typeid,
        string $label,
        ?object $ltiinstance,
        ?string $resourceid,
        ?string $tag,
        ?string $subreviewurl = null,
        ?string $subreviewparams = null
    ): void {
        $gbservice = new gradebookservices();
        $gradeitems = $gbservice->get_lineitems($course->id, null, null, null, null, null, $typeid);

        // The 1st item in the array is the items count.
        $this->assertEquals(1, $gradeitems[0]);
        $lineitem = gradebookservices::item_for_json($gradeitems[1][0], '', $typeid);
        $this->assertEquals(10, $lineitem->scoreMaximum);
        $this->assertEquals($resourceid, $lineitem->resourceId);
        $this->assertEquals($tag, $lineitem->tag);
        $this->assertEquals($label, $lineitem->label);
        $this->assertEquals(!empty($subreviewurl), isset($lineitem->submissionReview));
        if ($subreviewurl) {
            if ($subreviewurl == 'DEFAULT') {
                $this->assertFalse(isset($lineitem->submissionReview->url));
            } else {
                $this->assertEquals($subreviewurl, $lineitem->submissionReview->url);
            }
            if ($subreviewparams) {
                $custom = $lineitem->submissionReview->custom;
                $this->assertEquals($subreviewparams, join("\n", array_map(fn($k) => $k . '=' . $custom[$k], array_keys($custom))));
            } else {
                $this->assertFalse(isset($lineitem->submissionReview->custom));
            }
        }

        $gradeitems = $gbservice->get_lineitems($course->id, $resourceid, null, null, null, null, $typeid);
        $this->assertEquals(1, $gradeitems[0]);

        if (isset($ltiinstance)) {
            $gradeitems = $gbservice->get_lineitems($course->id, null, $ltiinstance->id, null, null, null, $typeid);
            $this->assertEquals(1, $gradeitems[0]);
            $gradeitems = $gbservice->get_lineitems($course->id, null, $ltiinstance->id + 1, null, null, null, $typeid);
            $this->assertEquals(0, $gradeitems[0]);
        }

        $gradeitems = $gbservice->get_lineitems($course->id, null, null, $tag, null, null, $typeid);
        $this->assertEquals(1, $gradeitems[0]);

        $gradeitems = $gbservice->get_lineitems($course->id, 'an unknown resource id', null, null, null, null, $typeid);
        $this->assertEquals(0, $gradeitems[0]);

        $gradeitems = $gbservice->get_lineitems($course->id, null, null, 'an unknown tag', null, null, $typeid);
        $this->assertEquals(0, $gradeitems[0]);
    }

    /**
     * Test the link checks handle an LTI link that does not exist.
     */
    public function test_check_lti_id_unknown_link(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->create_type();
        $lti = $this->create_graded_lti($typeid, $course, null, null);

        $this->assertEquals($lti->cmid, gradebookservices::get_lti_link($lti->id, $course->id)->get('itemid'));
        $this->assertNull(gradebookservices::get_lti_link(999999, $course->id));
        $this->assertNull(gradebookservices::get_lti_link($lti->id, $course->id + 1));

        $this->assertTrue(gradebookservices::check_lti_1x_id($lti->id, $course->id, $typeid));
        $this->assertFalse(gradebookservices::check_lti_1x_id(999999, $course->id, $typeid));

        // Tool proxy (LTI 2) check: a missing link and a link without a tool proxy are both refused.
        $this->assertFalse(gradebookservices::check_lti_id(999999, $course->id, 1));
        $this->assertFalse(gradebookservices::check_lti_id($lti->id, $course->id, 1));
    }

    /**
     * Build the link object services receive when an activity's resource link is added or updated.
     *
     * @param object $lti The lti activity, as created by the generator.
     * @param string|null $resourceid The line item resource id.
     * @param string|null $tag The line item tag.
     * @return \stdClass
     */
    private function get_service_link(object $lti, ?string $resourceid, ?string $tag): \stdClass {
        global $DB;
        $link = (object) [
            'resourcelink' => activity_resource_link::get($lti->cmid),
            'lineitem' => (object) ['resourceid' => $resourceid, 'tag' => $tag],
        ];
        $gradeitem = $DB->get_record('grade_items', ['itemmodule' => 'lti', 'iteminstance' => $lti->id]);
        if ($gradeitem) {
            $link->lineitem->gradeitem = $gradeitem;
        }
        return $link;
    }

    /**
     * Test updating an activity changes its line item data, and saving it never loses the grade item (MDL-88067).
     */
    public function test_update_activity_keeps_grade_item_and_updates_lineitem(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $typeid = $this->create_type();
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->create_graded_lti($typeid, $course, 'res1', 'tag1');
        $this->assertTrue(activity_resource_link::get($lti->cmid)->get('gradable'));

        // Save the activity again, as the edit form does, with a point grade of 100.
        $update = $DB->get_record('lti', ['id' => $lti->id]);
        $update->instance = $lti->id;
        $update->coursemodule = $lti->cmid;
        $update->cmidnumber = '';
        $update->grade = 100;
        $update->instructorchoiceacceptgrades = \core_ltix\constants::LTI_SETTING_ALWAYS;
        $update->lineitemresourceid = 'res2';
        $update->lineitemtag = 'tag2';
        lti_update_instance($update, null);

        $this->assertEquals(1, $DB->count_records('grade_items', ['itemmodule' => 'lti', 'iteminstance' => $lti->id]));
        $this->assertTrue(activity_resource_link::get($lti->cmid)->get('gradable'));
        $gbs = gradebookservices::find_ltiservice_gradebookservice_for_lti(activity_resource_link::get($lti->cmid));
        $this->assertEquals('res2', $gbs->resourceid);
        $this->assertEquals('tag2', $gbs->tag);
        // The link identifier tools use is still the activity id.
        $this->assertEquals($lti->id, $gbs->ltilinkid);
    }

    /**
     * Test the tool's "accept grades" setting decides the grade item when an activity is saved, whatever is sent (MDL-88067).
     *
     * @param int $toolsetting The tool's "accept grades" setting at the time of saving.
     * @param int $sent The "accept grades" value the activity sends.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('forced_accept_grades_provider')]
    public function test_update_activity_applies_tool_accept_grades(int $toolsetting, int $sent): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        // The tool accepts grades at first, so the activity starts with a grade item.
        $typeid = $this->create_type(\core_ltix\constants::LTI_SETTING_ALWAYS);
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->create_graded_lti($typeid, $course, null, null);
        $params = ['itemtype' => 'mod', 'itemmodule' => 'lti', 'iteminstance' => $lti->id];
        $gradeitemid = $DB->get_field('grade_items', 'id', $params, MUST_EXIST);
        $DB->set_field('lti_types_config', 'value', $toolsetting, ['typeid' => $typeid, 'name' => 'acceptgrades']);

        $update = $DB->get_record('lti', ['id' => $lti->id]);
        $update->instance = $lti->id;
        $update->coursemodule = $lti->cmid;
        $update->cmidnumber = '';
        $update->grade = 100;
        $update->instructorchoiceacceptgrades = $sent;
        lti_update_instance($update, null);

        $gradable = $toolsetting === \core_ltix\constants::LTI_SETTING_ALWAYS;
        $items = $DB->get_records('grade_items', $params);
        $this->assertSame($gradable ? [(int) $gradeitemid] : [], array_keys($items));
        if ($gradable) {
            $this->assertEquals(100, $items[$gradeitemid]->grademax);
        }
        $this->assertSame($gradable, (bool) activity_resource_link::get($lti->cmid)->get('gradable'));
    }

    /**
     * Data provider for test_update_activity_applies_tool_accept_grades.
     *
     * @return array
     */
    public static function forced_accept_grades_provider(): array {
        return [
            'Tool always accepts grades, activity sends no' => [
                \core_ltix\constants::LTI_SETTING_ALWAYS,
                \core_ltix\constants::LTI_SETTING_NEVER,
            ],
            'Tool never accepts grades, activity sends yes' => [
                \core_ltix\constants::LTI_SETTING_NEVER,
                \core_ltix\constants::LTI_SETTING_ALWAYS,
            ],
        ];
    }

    /**
     * Inserts a graded lti instance, which should create a grade_item and gradebookservices record.
     *
     * @param int $typeid Type ID of the LTI Tool.
     * @param object $course course where to add the lti instance.
     * @param string|null $resourceid resource id
     * @param string|null $tag tag
     * @param string|null $subreviewurl submission review url
     * @param string|null $subreviewparams submission review custom params
     *
     * @return object lti instance created
     */
    private function create_graded_lti(
        int $typeid,
        object $course,
        ?string $resourceid,
        ?string $tag,
        ?string $subreviewurl = null,
        ?string $subreviewparams = null
    ): object {

        $lti = ['course' => $course->id,
            'typeid' => $typeid,
            'instructorchoiceacceptgrades' => \core_ltix\constants::LTI_SETTING_ALWAYS,
            'grade' => 10,
            'lineitemresourceid' => $resourceid,
            'lineitemtag' => $tag,
            'lineitemsubreviewurl' => $subreviewurl,
            'lineitemsubreviewparams' => $subreviewparams];

        return $this->getDataGenerator()->create_module('lti', $lti, []);
    }

     /**
      * Inserts an lti instance that is not graded.
      *
      * @param int $typeid Type Id of the LTI Tool.
      * @param object $course course where to add the lti instance.
      *
      * @return object lti instance created
      */
    private function create_notgraded_lti(int $typeid, object $course): object {

        $lti = ['course' => $course->id,
            'typeid' => $typeid,
            'instructorchoiceacceptgrades' => \core_ltix\constants::LTI_SETTING_NEVER];

        return $this->getDataGenerator()->create_module('lti', $lti, []);
    }

    /**
     * Inserts a standalone lineitem (gradeitem, gradebookservices entries).
     *
     * @param int $courseid Id of the course where the standalone line item will be added.
     * @param int $typeid of the LTI Tool
     * @param string|null $resourceid resource id
     * @param string|null $tag tag
     * @param int|null $ltiinstanceid Id of the LTI instance the standalone line item will be related to.
     *
     */
    private function create_standalone_lineitem(
        int $courseid,
        int $typeid,
        ?string $resourceid,
        ?string $tag,
        ?int $ltiinstanceid = null
    ): void {
        $gbservice = new gradebookservices();
        $gbservice->add_standalone_lineitem(
            $courseid,
            "manualtest",
            10,
            "https://test.phpunit",
            $ltiinstanceid,
            $resourceid,
            $tag,
            $typeid,
            null /*toolproxyid*/
        );
    }

    /**
     * Creates a new LTI Tool Type.
     *
     * @param int|null $acceptgrades The tool's "accept grades" setting, or null to leave it unset.
     */
    private function create_type(?int $acceptgrades = null) {
        $type = new \stdClass();
        $type->state = \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED;
        $type->name = "Test tool";
        $type->description = "Example description";
        $type->clientid = "Test client ID";
        $type->baseurl = $this->getExternalTestFileUrl('/test.html');

        $config = new \stdClass();
        $config->ltixservice_gradesynchronization = 2;
        if ($acceptgrades !== null) {
            $config->lti_acceptgrades = $acceptgrades;
        }
        return \core_ltix\helper::add_type($type, $config);
    }

    /**
     * Test that the deprecated service methods still run and report that they are deprecated.
     */
    public function test_deprecated_instance_methods(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        // The base methods, as inherited by a service which does not override them.
        $service = new \ltixservice_memberships\local\service\memberships();
        $service->instance_added(new \stdClass());
        $this->assertDebuggingCalled();
        $service->instance_updated(new \stdClass());
        $this->assertDebuggingCalled();

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->create_graded_lti($this->create_type(), $course, 'res1', 'tag1');
        $record = $DB->get_record('lti', ['id' => $lti->id]);
        $record->lineitemresourceid = 'res2';
        $record->lineitemtag = 'tag2';
        $gradebookservices = new gradebookservices();
        foreach (['instance_added', 'instance_updated'] as $method) {
            $gradebookservices->$method($record);
            $this->assertDebuggingCalled();
        }
        gradebookservices::update_coupled_gradebookservices($record, 'res3', 'tag3', null, null);
        $this->assertDebuggingCalled();

        $gbs = gradebookservices::find_ltiservice_gradebookservice_for_lti(activity_resource_link::get($lti->cmid));
        $this->assertEquals('res3', $gbs->resourceid);
        $this->assertEquals('tag3', $gbs->tag);
    }
}
