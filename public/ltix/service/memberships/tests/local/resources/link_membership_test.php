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

namespace ltixservice_memberships\local\resources;

use core_ltix\constants;
use core_ltix\local\ltiservice\response;
use core_ltix\local\ltiservice\service_helper;
use core_ltix\local\placement\service\resource_link_manager;
use ltixservice_memberships\local\service\memberships;

/**
 * Tests for memberships requested for a resource link, through both resources.
 *
 * @package    ltixservice_memberships
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(contextmemberships::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(linkmemberships::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(memberships::class)]
final class link_membership_test extends \advanced_testcase {
    /** @var string The media type of the Names and Role Provisioning Services container. */
    private const NRPS = 'application/vnd.ims.lti-nrps.v2.membershipcontainer+json';

    /** @var string The media type of the older container, the only one link memberships offers. */
    private const LIS = 'application/vnd.ims.lis.v2.membershipcontainer+json';

    #[\Override]
    protected function tearDown(): void {
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['PATH_INFO'], $_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    /**
     * Create a course with a tool, a teacher, two students and a group holding the first student.
     *
     * @param array $toolconfig Extra tool type settings.
     * @return array The course, type id, students and group.
     */
    private function create_course_with_tool(array $toolconfig = []): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $otherstudent = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);

        $typeid = $generator->get_plugin_generator('mod_lti')->create_tool_types($toolconfig + [
            'name' => 'Test tool',
            'baseurl' => 'https://example.com/tool',
            'ltiversion' => constants::LTI_VERSION_1P3,
            'ltixservice_memberships' => memberships::SERVICE_ENABLED,
            'lti_sendname' => constants::LTI_SETTING_ALWAYS,
            'lti_sendemailaddr' => constants::LTI_SETTING_ALWAYS,
            'lti_acceptgrades' => constants::LTI_SETTING_ALWAYS,
        ]);

        return [$course, $typeid, $student, $otherstudent, $group];
    }

    /**
     * Create an activity whose id differs from the id of its resource link.
     *
     * @param array $record The activity settings.
     * @return \stdClass The activity record, with its cmid.
     */
    private function create_activity(array $record): \stdClass {
        global $DB;

        // Ids of activities and links come from separate sequences. Move the activity sequence out of the way.
        $DB->get_manager()->reset_sequence('lti');
        $DB->delete_records('lti', ['id' => $DB->insert_record('lti', [
            'course' => $record['course'],
            'name' => 'Placeholder',
            'toolurl' => '',
            'timecreated' => 0,
            'timemodified' => 0,
        ])]);

        $module = $this->getDataGenerator()->create_module('lti', $record + [
            'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
        ]);
        $lti = $DB->get_record('lti', ['id' => $module->id], '*', MUST_EXIST);
        $lti->cmid = $module->cmid;
        $this->assertNotEquals($lti->id, service_helper::get_resource_link_by_activity($lti->id)->get('id'));

        return $lti;
    }

    /**
     * Run a memberships resource with a valid token.
     *
     * @param string $resource The resource class, either contextmemberships or linkmemberships.
     * @param int $courseid The course id.
     * @param int $typeid The tool type id.
     * @param string|int|null $linkid The link id requested by the tool.
     * @param array $query Extra query parameters.
     * @param string|null $accept The media type to request, or null for the one the resource is normally sent.
     * @return response
     */
    private function execute_resource(
        string $resource,
        int $courseid,
        int $typeid,
        string|int|null $linkid,
        array $query = [],
        ?string $accept = null
    ): response {
        $_GET = $query;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        if ($resource === contextmemberships::class) {
            $_SERVER['PATH_INFO'] = "/CourseSection/{$courseid}/bindings/{$typeid}/memberships";
            if ($linkid !== null) {
                $_GET['rlid'] = (string) $linkid;
            }
        } else {
            $_SERVER['PATH_INFO'] = "/links/{$linkid}/memberships";
        }
        $token = \core_ltix\helper::new_access_token($typeid, [memberships::SCOPE_MEMBERSHIPS_READ]);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token->token;

        $response = new response();
        $instance = new $resource(new memberships());
        $accept ??= $resource === linkmemberships::class ? self::LIS : self::NRPS;
        // The services endpoint only routes a request to a resource which offers the media type.
        $this->assertContains($accept, $instance->get_formats());
        $response->set_accept($accept);
        $instance->execute($response);

        return $response;
    }

    /**
     * Get the members of a response, keyed by user id, in either of the two formats.
     *
     * @param response $response The response.
     * @return array User id to an object with the member data and the message.
     */
    private function get_members(response $response): array {
        $this->assertSame(200, $response->get_code());
        $json = json_decode($response->get_body());

        $members = [];
        if (isset($json->members)) {
            foreach ($json->members as $member) {
                $members[$member->user_id] = $member;
            }
        } else {
            foreach ($json->pageOf->membershipSubject->membership as $membership) {
                $member = $membership->member;
                if (isset($membership->message)) {
                    $member->message = $membership->message;
                }
                $members[$member->userId] = $member;
            }
        }

        return $members;
    }

    /**
     * Data provider of the requests which get memberships for a link.
     *
     * @return array
     */
    public static function resource_provider(): array {
        return [
            'context memberships with rlid' => [contextmemberships::class, self::NRPS],
            'context memberships with rlid, older container' => [contextmemberships::class, self::LIS],
            'link memberships' => [linkmemberships::class, self::LIS],
        ];
    }

    /**
     * The sourcedid given to tools holds the activity id and is accepted against the resource link.
     *
     * @param string $resource The resource class.
     * @param string $accept The media type requested.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resource_provider')]
    public function test_sourcedid_holds_activity_id(string $resource, string $accept): void {
        $this->resetAfterTest();
        [$course, $typeid, $student] = $this->create_course_with_tool();
        $lti = $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);

        $member = $this->get_members($this->execute_resource($resource, $course->id, $typeid, $lti->id, [], $accept))[$student->id];

        if ($accept === self::LIS) {
            $sourcedid = json_decode($member->message[0]->lis_result_sourcedid);
            $this->assertSame($member->message[0]->lis_result_sourcedid, $member->resultSourcedId);
        } else {
            $claim = 'https://purl.imsglobal.org/spec/lti-bo/claim/basicoutcome';
            $sourcedid = json_decode($member->message[0]->{$claim}->lis_result_sourcedid);
        }
        $this->assertEquals($lti->id, $sourcedid->data->instanceid);
        $this->assertEquals($typeid, $sourcedid->data->typeid);

        // Basic Outcomes accepts it.
        service_helper::verify_sourcedid(service_helper::get_resource_link_by_activity($lti->id), (object) [
            'instanceid' => $sourcedid->data->instanceid,
            'userid' => $sourcedid->data->userid,
            'typeid' => $sourcedid->data->typeid,
            'launchid' => $sourcedid->data->launchid,
            'sourcedidhash' => $sourcedid->hash,
        ]);
    }

    /**
     * The next page keeps the link id that the tool asked for.
     *
     * @param string $resource The resource class.
     * @param string $accept The media type requested.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resource_provider')]
    public function test_next_page_keeps_link_id(string $resource, string $accept): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $lti = $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);

        $response = $this->execute_resource($resource, $course->id, $typeid, $lti->id, ['limit' => 1], $accept);

        $this->assertCount(1, $this->get_members($response));
        if ($accept === self::LIS) {
            $this->assertStringEndsWith("&rlid={$lti->id}", json_decode($response->get_body())->nextPage);
        } else {
            $headers = (new \ReflectionProperty($response, 'additionalheaders'))->getValue($response);
            $this->assertStringContainsString("&rlid={$lti->id}>", implode("\n", $headers));
        }
    }

    /**
     * Only users who can see the activity are members of its link.
     *
     * @param string $resource The resource class.
     * @param string $accept The media type requested.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resource_provider')]
    public function test_members_limited_by_activity_availability(string $resource, string $accept): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->enableavailability = true;
        [$course, $typeid, $student, $otherstudent, $group] = $this->create_course_with_tool();
        $lti = $this->create_activity([
            'course' => $course->id,
            'typeid' => $typeid,
            'availability' => json_encode(\core_availability\tree::get_root_json(
                [\availability_group\condition::get_json($group->id)]
            )),
        ]);

        $members = $this->get_members($this->execute_resource($resource, $course->id, $typeid, $lti->id, [], $accept));

        $this->assertArrayHasKey($student->id, $members);
        $this->assertArrayNotHasKey($otherstudent->id, $members);
    }

    /**
     * Without a link the whole course roster is returned, with no messages.
     */
    public function test_context_memberships_without_link(): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);

        $members = $this->get_members($this->execute_resource(contextmemberships::class, $course->id, $typeid, null));

        $this->assertCount(3, $members);
        foreach ($members as $member) {
            $this->assertObjectNotHasProperty('message', $member);
        }
    }

    /**
     * Data provider for tools which leave sharing of personal data to each activity.
     *
     * @return array
     */
    public static function delegate_provider(): array {
        $cases = [];
        foreach (self::resource_provider() as $name => [$resource, $accept]) {
            $cases["{$name}, activity shares"] = [$resource, $accept, constants::LTI_SETTING_ALWAYS];
            $cases["{$name}, activity does not share"] = [$resource, $accept, constants::LTI_SETTING_NEVER];
        }
        return $cases;
    }

    /**
     * A tool with the legacy "Delegate to teacher" setting shares the name and email only if the activity does.
     *
     * @param string $resource The resource class.
     * @param string $accept The media type requested.
     * @param int $choice The activity setting.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('delegate_provider')]
    public function test_name_and_email_delegated_to_activity(string $resource, string $accept, int $choice): void {
        $this->resetAfterTest();
        [$course, $typeid, $student] = $this->create_course_with_tool([
            'lti_sendname' => constants::LTI_SETTING_DELEGATE,
            'lti_sendemailaddr' => constants::LTI_SETTING_DELEGATE,
        ]);
        $lti = $this->create_activity([
            'course' => $course->id,
            'typeid' => $typeid,
            'instructorchoicesendname' => $choice,
            'instructorchoicesendemailaddr' => $choice,
        ]);

        $response = $this->execute_resource($resource, $course->id, $typeid, $lti->id, [], $accept);
        $member = $this->get_members($response)[$student->id];

        $shared = $choice === constants::LTI_SETTING_ALWAYS;
        $this->assertSame($shared, isset($member->name));
        $this->assertSame($shared, isset($member->email));
    }

    /**
     * A manually configured activity, matched to a tool by its URL, shares the name and email if the activity does.
     */
    public function test_manually_configured_activity(): void {
        $this->resetAfterTest();
        [$course, $typeid, $student] = $this->create_course_with_tool([
            'lti_sendname' => constants::LTI_SETTING_DELEGATE,
            'lti_sendemailaddr' => constants::LTI_SETTING_DELEGATE,
        ]);
        $lti = $this->create_activity([
            'course' => $course->id,
            'typeid' => 0,
            'toolurl' => 'https://example.com/tool',
            'instructorchoicesendname' => constants::LTI_SETTING_ALWAYS,
            'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
        ]);

        $member = $this->get_members($this->execute_resource(
            contextmemberships::class,
            $course->id,
            $typeid,
            $lti->id
        ))[$student->id];

        $this->assertObjectHasProperty('name', $member);
        $this->assertObjectNotHasProperty('email', $member);
    }

    /**
     * Get the members of a link straight from the service.
     *
     * @param \stdClass $course The course.
     * @param int $typeid The tool type id.
     * @param object $link The resource link, or a deprecated activity record.
     * @param \core_availability\info_module|null $info The availability restrictions.
     * @param int $limitfrom Position of the first member to return.
     * @param int $limitnum Maximum number of members to return.
     * @param string $accept The media type requested.
     * @return response
     */
    private function get_service_response(
        \stdClass $course,
        int $typeid,
        object $link,
        $info,
        int $limitfrom = 0,
        int $limitnum = 0,
        string $accept = self::NRPS
    ): response {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = "/CourseSection/{$course->id}/bindings/{$typeid}/memberships";

        $service = new memberships();
        $service->set_type(\core_ltix\helper::get_type($typeid));
        $service->set_typeconfig(\core_ltix\helper::get_type_config($typeid));
        $response = new response();
        $response->set_accept($accept);
        // Callers may name the arguments, so the name of the link parameter must not change.
        $response->set_body($service->get_members_json(
            resource: new contextmemberships($service),
            context: \core\context\course::instance($course->id),
            course: $course,
            role: '',
            limitfrom: $limitfrom,
            limitnum: $limitnum,
            lti: $link,
            info: $info,
            response: $response
        ));

        return $response;
    }

    /**
     * Register a placement type, so that a resource link can be created for it.
     *
     * @param string $component The component of the placement type.
     * @param string $placementtype The placement type.
     */
    private function register_placement_type(string $component, string $placementtype): void {
        $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_placement_type([
            'component' => $component,
            'placementtype' => $placementtype,
        ]);
    }

    /**
     * A link in a course, not owned by any activity, returns the course roster with a message and no sourcedid.
     */
    public function test_link_in_course_context(): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $this->register_placement_type('core_course', 'core_course:coursenavigation');
        $link = resource_link_manager::create_resource_link(
            component: 'core_course',
            itemtype: 'core_course:coursenavigation',
            context: \core\context\course::instance($course->id),
            toolid: $typeid,
            itemid: $course->id,
            url: 'https://example.com/tool',
            title: 'Course link',
            servicesalt: 'salt'
        );

        $this->assertNull(memberships::get_link_availability($link));
        $members = $this->get_members($this->get_service_response($course, $typeid, $link, null));

        $this->assertCount(3, $members);
        foreach ($members as $member) {
            $this->assertObjectHasProperty('message', $member);
            $this->assertObjectNotHasProperty(
                'https://purl.imsglobal.org/spec/lti-bo/claim/basicoutcome',
                $member->message[0]
            );
        }
    }

    /**
     * Data provider of the two member containers.
     *
     * @return array
     */
    public static function container_provider(): array {
        return [
            'Names and Role Provisioning Services' => [self::NRPS],
            'older container' => [self::LIS],
        ];
    }

    /**
     * A link which no activity owns cannot be named in a next page URL, so all of its members are returned at once.
     *
     * @param string $accept The media type requested.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('container_provider')]
    public function test_link_without_activity_is_not_paged(string $accept): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $this->register_placement_type('core_course', 'core_course:coursenavigation');
        $link = resource_link_manager::create_resource_link(
            component: 'core_course',
            itemtype: 'core_course:coursenavigation',
            context: \core\context\course::instance($course->id),
            toolid: $typeid,
            itemid: $course->id,
            url: 'https://example.com/tool',
            title: 'Course link'
        );

        $response = $this->get_service_response($course, $typeid, $link, null, 1, 1, $accept);

        $this->assertCount(3, $this->get_members($response));
        $this->assertObjectNotHasProperty('nextPage', json_decode($response->get_body()));
        $this->assertEmpty((new \ReflectionProperty($response, 'additionalheaders'))->getValue($response));
    }

    /**
     * The availability of any kind of activity limits the members of a link in it.
     */
    public function test_link_in_another_activity_type(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->enableavailability = true;
        [$course, $typeid, $student, , $group] = $this->create_course_with_tool();
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $course->id,
            'availability' => json_encode(\core_availability\tree::get_root_json(
                [\availability_group\condition::get_json($group->id)]
            )),
        ]);
        $this->register_placement_type('mod_page', 'mod_page:link');
        $link = resource_link_manager::create_resource_link(
            component: 'mod_page',
            itemtype: 'mod_page:link',
            context: \core\context\module::instance($page->cmid),
            toolid: $typeid,
            itemid: $page->cmid,
            url: 'https://example.com/tool',
            title: 'Page link'
        );

        $info = memberships::get_link_availability($link);

        $members = $this->get_members($this->get_service_response($course, $typeid, $link, $info));

        // The teacher and admin can see hidden activities, the other student cannot.
        $this->assertArrayHasKey($student->id, $members);
        $this->assertCount(2, $members);
    }

    /**
     * Passing an activity record instead of its link still works, with a deprecation notice.
     */
    public function test_get_members_json_with_activity_record(): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $lti = $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);

        $members = $this->get_members($this->get_service_response($course, $typeid, $lti, null));

        $this->assertDebuggingCalled('Passing an lti activity record to get_members_json() is deprecated since Moodle 6.0 ' .
            '(MDL-88673), please pass the resource link instead.');
        $this->assertCount(3, $members);
    }

    /**
     * Data provider of ids which do not identify any link.
     *
     * @return array
     */
    public static function missing_link_provider(): array {
        return [
            'no such activity' => ['999999'],
            'not a number' => ['abc'],
        ];
    }

    /**
     * Link memberships of a link which does not exist is not found.
     *
     * @param string $linkid The link id.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missing_link_provider')]
    public function test_link_memberships_unknown_link(string $linkid): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();

        $response = $this->execute_resource(linkmemberships::class, $course->id, $typeid, $linkid);

        $this->assertNull(memberships::get_link_by_rlid($linkid));
        $this->assertEmpty($response->get_body());
        $this->assertSame(404, $response->get_code());
    }

    /**
     * An activity which has lost its resource link is not found by either resource.
     *
     * @param string $resource The resource class.
     * @param string $accept The media type requested.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resource_provider')]
    public function test_activity_without_link(string $resource, string $accept): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $lti = $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);
        resource_link_manager::delete_resource_link(service_helper::get_resource_link_by_activity($lti->id));

        $response = $this->execute_resource($resource, $course->id, $typeid, $lti->id, [], $accept);

        $this->assertEmpty($response->get_body());
        $this->assertSame(404, $response->get_code());
    }

    /**
     * A tool cannot get the members of another tool's link.
     */
    public function test_link_memberships_of_another_tool(): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $lti = $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);
        $othertypeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Other tool',
            'baseurl' => 'https://other.example.com/tool',
            'ltiversion' => constants::LTI_VERSION_1P3,
            'ltixservice_memberships' => memberships::SERVICE_ENABLED,
        ]);

        $response = $this->execute_resource(linkmemberships::class, $course->id, $othertypeid, $lti->id);

        $this->assertEmpty($response->get_body());
        $this->assertSame(403, $response->get_code());
    }

    /**
     * Data provider of link ids which do not identify a link of the course.
     *
     * @return array
     */
    public static function unknown_link_provider(): array {
        return [
            'no such activity' => ['999999'],
            'not a number' => ['abc'],
            'activity of another course' => [null],
        ];
    }

    /**
     * A link which does not exist in the course is not found.
     *
     * @param string|null $linkid The link id, or null to use an activity of another course.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unknown_link_provider')]
    public function test_context_memberships_unknown_link(?string $linkid): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        if ($linkid === null) {
            $othercourse = $this->getDataGenerator()->create_course();
            $linkid = $this->create_activity(['course' => $othercourse->id, 'typeid' => $typeid])->id;
        }

        $response = $this->execute_resource(contextmemberships::class, $course->id, $typeid, $linkid);

        $this->assertEmpty($response->get_body());
        $this->assertSame(404, $response->get_code());
    }
}
