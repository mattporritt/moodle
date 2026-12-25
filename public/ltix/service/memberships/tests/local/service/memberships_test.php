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

namespace ltixservice_memberships\local\service;

/**
 * Tests for the names and roles memberships service.
 *
 * @package    ltixservice_memberships
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(memberships::class)]
final class memberships_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        unset($_SERVER['PATH_INFO'], $_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    /**
     * Get the basic outcome service URL given to a learner in the memberships JSON.
     *
     * @return string|null The outcome service URL, or null if none was returned.
     */
    private function get_outcome_service_url(): ?string {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        // Use an http site so a forced https URL can be told apart from the default.
        $CFG->wwwroot = 'http://www.example.com/moodle';

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $typeid = $generator->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Test tool',
            'baseurl' => 'https://example.com/tool',
            'ltiversion' => 'LTI-1p3',
            'ltixservice_memberships' => memberships::SERVICE_ENABLED,
        ]);
        $module = $generator->create_module('lti', ['course' => $course->id, 'typeid' => $typeid]);
        $link = \core_ltix\local\ltiservice\service_helper::get_resource_link_by_activity($module->id);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = "/CourseSection/{$course->id}/bindings/{$typeid}/memberships";

        $service = new memberships();
        $service->set_type(\core_ltix\helper::get_type($typeid));
        $service->set_typeconfig(\core_ltix\helper::get_type_config($typeid));
        $resource = new \ltixservice_memberships\local\resources\contextmemberships($service);

        $response = new \core_ltix\local\ltiservice\response();
        $response->set_accept('application/vnd.ims.lti-nrps.v2.membershipcontainer+json');
        $json = json_decode($service->get_members_json(
            $resource,
            \context_course::instance($course->id),
            $course,
            '',
            0,
            0,
            $link,
            null,
            $response
        ));

        $claim = 'https://purl.imsglobal.org/spec/lti-bo/claim/basicoutcome';
        foreach ($json->members as $member) {
            if ($member->user_id == $student->id) {
                return $member->message[0]->{$claim}->lis_outcome_service_url ?? null;
            }
        }
        return null;
    }

    /**
     * Without any force SSL setting the outcome service URL keeps the site scheme.
     */
    public function test_outcome_service_url_without_forcessl(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertStringStartsWith('http://', $this->get_outcome_service_url());
        $this->assertDebuggingNotCalled();
    }

    /**
     * The ltix_forcessl setting makes the outcome service URL use https without a deprecation notice.
     */
    public function test_outcome_service_url_with_ltix_forcessl(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ltix_forcessl', 1);

        $this->assertStringStartsWith('https://', $this->get_outcome_service_url());
        $this->assertDebuggingNotCalled();
    }

    /**
     * The old mod_lti_forcessl setting still works, but raises a deprecation notice.
     */
    public function test_outcome_service_url_with_deprecated_forcessl(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('mod_lti_forcessl', 1);

        $this->assertStringStartsWith('https://', $this->get_outcome_service_url());
        $this->assertDebuggingCalled('mod_lti_forcessl is deprecated. Please use ltix_forcessl instead.');
    }

    /**
     * When both settings are present the new name wins and no deprecation notice is raised.
     */
    public function test_outcome_service_url_ltix_forcessl_takes_precedence(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ltix_forcessl', 1);
        set_config('mod_lti_forcessl', 1);

        $this->assertStringStartsWith('https://', $this->get_outcome_service_url());
        $this->assertDebuggingNotCalled();
    }
}
