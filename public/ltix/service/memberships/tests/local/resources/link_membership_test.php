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
            'ltiversion' => 'LTI-1p3',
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
     * @return response
     */
    private function execute_resource(
        string $resource,
        int $courseid,
        int $typeid,
        string|int|null $linkid,
        array $query = []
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
        $response->set_accept('application/vnd.ims.lti-nrps.v2.membershipcontainer+json');
        (new $resource(new memberships()))->execute($response);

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
                $member->message = $membership->message ?? null;
                $members[$member->userId] = $member;
            }
        }

        return $members;
    }

    /**
     * Data provider of the two resources which serve memberships for a link.
     *
     * @return array
     */
    public static function resource_provider(): array {
        return [
            'context memberships with rlid' => [contextmemberships::class],
            'link memberships' => [linkmemberships::class],
        ];
    }

    /**
     * The sourcedid given to tools holds the activity id and is accepted against the resource link.
     *
     * @param string $resource The resource class.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resource_provider')]
    public function test_sourcedid_holds_activity_id(string $resource): void {
        $this->resetAfterTest();
        [$course, $typeid, $student] = $this->create_course_with_tool();
        $lti = $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);

        $member = $this->get_members($this->execute_resource($resource, $course->id, $typeid, $lti->id))[$student->id];

        if (isset($member->resultSourcedId)) {
            $sourcedid = json_decode($member->resultSourcedId);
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
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resource_provider')]
    public function test_next_page_keeps_link_id(string $resource): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $lti = $this->create_activity(['course' => $course->id, 'typeid' => $typeid]);

        $response = $this->execute_resource($resource, $course->id, $typeid, $lti->id, ['limit' => 1]);

        $this->assertCount(1, $this->get_members($response));
        $headers = (new \ReflectionProperty($response, 'additionalheaders'))->getValue($response);
        $this->assertStringContainsString("&rlid={$lti->id}>", implode("\n", $headers));
    }

    /**
     * Only users who can see the activity are members of its link.
     *
     * @param string $resource The resource class.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('resource_provider')]
    public function test_members_limited_by_activity_availability(string $resource): void {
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

        $members = $this->get_members($this->execute_resource($resource, $course->id, $typeid, $lti->id));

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
        foreach (self::resource_provider() as $name => [$resource]) {
            $cases["{$name}, activity shares"] = [$resource, constants::LTI_SETTING_ALWAYS];
            $cases["{$name}, activity does not share"] = [$resource, constants::LTI_SETTING_NEVER];
        }
        return $cases;
    }

    /**
     * A tool with the legacy "Delegate to teacher" setting shares the name and email only if the activity does.
     *
     * @param string $resource The resource class.
     * @param int $choice The activity setting.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('delegate_provider')]
    public function test_name_and_email_delegated_to_activity(string $resource, int $choice): void {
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

        $member = $this->get_members($this->execute_resource($resource, $course->id, $typeid, $lti->id))[$student->id];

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
     * @return array User id to member.
     */
    private function get_service_members(\stdClass $course, int $typeid, object $link, $info): array {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = "/CourseSection/{$course->id}/bindings/{$typeid}/memberships";

        $service = new memberships();
        $service->set_type(\core_ltix\helper::get_type($typeid));
        $service->set_typeconfig(\core_ltix\helper::get_type_config($typeid));
        $response = new response();
        $response->set_accept('application/vnd.ims.lti-nrps.v2.membershipcontainer+json');
        $response->set_body($service->get_members_json(
            new contextmemberships($service),
            \context_course::instance($course->id),
            $course,
            '',
            0,
            0,
            $link,
            $info,
            $response
        ));

        return $this->get_members($response);
    }

    /**
     * A link in a course, not owned by any activity, returns the course roster with a message and no sourcedid.
     */
    public function test_link_in_course_context(): void {
        $this->resetAfterTest();
        [$course, $typeid] = $this->create_course_with_tool();
        $link = \core_ltix\local\placement\service\resource_link_manager::create_resource_link(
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
        $members = $this->get_service_members($course, $typeid, $link, null);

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
        $link = \core_ltix\local\placement\service\resource_link_manager::create_resource_link(
            component: 'mod_page',
            itemtype: 'mod_page:link',
            context: \core\context\module::instance($page->cmid),
            toolid: $typeid,
            itemid: $page->cmid,
            url: 'https://example.com/tool',
            title: 'Page link'
        );

        $members = $this->get_service_members($course, $typeid, $link, memberships::get_link_availability($link));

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

        $members = $this->get_service_members($course, $typeid, $lti, null);

        $this->assertDebuggingCalled();
        $this->assertCount(3, $members);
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
