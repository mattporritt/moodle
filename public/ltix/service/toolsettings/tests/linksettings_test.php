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

namespace ltixservice_toolsettings;

use ltixservice_toolsettings\local\resources\linksettings;
use ltixservice_toolsettings\local\service\toolsettings;

/**
 * Unit tests for the tool settings link settings resource.
 *
 * @package    ltixservice_toolsettings
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(linksettings::class)]
final class linksettings_test extends \advanced_testcase {
    /**
     * Test requests for an unknown link, and for a real link, without an access token get a 401.
     *
     * The response must not reveal whether the link exists to an unauthenticated caller.
     *
     * @param string $method The HTTP request method.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('method_provider')]
    public function test_execute_unauthenticated(string $method): void {
        $this->resetAfterTest();
        [$typeid, $lti] = $this->create_link();

        foreach ([999999, $lti->id] as $linkid) {
            $this->set_server($method, $linkid);
            unset($_SERVER['HTTP_Authorization']);

            $response = new \core_ltix\local\ltiservice\response();
            (new linksettings(new toolsettings()))->execute($response);

            $this->assertEquals(401, $response->get_code());
        }
    }

    /**
     * Test that an authenticated request for a link id that does not exist returns a 404.
     *
     * @param string $method The HTTP request method.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('method_provider')]
    public function test_execute_unknown_link(string $method): void {
        $this->resetAfterTest();
        [$typeid] = $this->create_link();

        $this->set_server($method, 999999);
        $token = \core_ltix\helper::new_access_token($typeid, [toolsettings::SCOPE_TOOL_SETTINGS]);
        $_SERVER['HTTP_Authorization'] = 'Bearer ' . $token->token;

        $response = new \core_ltix\local\ltiservice\response();
        (new linksettings(new toolsettings()))->execute($response);

        $this->assertEquals(404, $response->get_code());
    }

    /**
     * Test that an authenticated GET for an existing link still returns 200.
     */
    public function test_execute_valid_link(): void {
        $this->resetAfterTest();
        [$typeid, $lti] = $this->create_link();

        $this->set_server('GET', $lti->id);
        $token = \core_ltix\helper::new_access_token($typeid, [toolsettings::SCOPE_TOOL_SETTINGS]);
        $_SERVER['HTTP_Authorization'] = 'Bearer ' . $token->token;

        $response = new \core_ltix\local\ltiservice\response();
        $response->set_accept('application/vnd.ims.lti.v2.toolsettings+json');
        (new linksettings(new toolsettings()))->execute($response);

        $this->assertEquals(200, $response->get_code());
    }

    /**
     * Test that the link id in the URL is the activity id, and that the settings are stored on the link of that activity.
     */
    public function test_execute_uses_the_link_of_the_activity(): void {
        global $DB;
        $this->resetAfterTest();
        [$typeid, $lti] = $this->create_link();
        $other = $this->getDataGenerator()->create_module('lti', ['course' => $lti->course, 'typeid' => $typeid]);
        // The other activity's link has the id of this activity, so mixing up the ids would use the wrong link.
        $DB->set_field('lti_resource_link', 'id', $lti->id + 5000, ['itemid' => $lti->cmid]);
        $DB->set_field('lti_resource_link', 'id', $lti->id, ['itemid' => $other->cmid]);
        $token = \core_ltix\helper::new_access_token($typeid, [toolsettings::SCOPE_TOOL_SETTINGS]);
        $_SERVER['HTTP_Authorization'] = 'Bearer ' . $token->token;
        $simple = 'application/vnd.ims.lti.v2.toolsettings.simple+json';

        $this->set_server('PUT', $lti->id);
        $response = new \core_ltix\local\ltiservice\response();
        $response->set_content_type($simple);
        $response->set_request_data(json_encode(['colour' => 'blue']));
        (new linksettings(new toolsettings()))->execute($response);
        $this->assertEquals(200, $response->get_code());

        $this->assertSame(
            [['course' => $lti->course, 'resourcelinkid' => (string) ($lti->id + 5000)]],
            array_map('get_object_vars', array_values($DB->get_records('lti_tool_settings', null, '', 'course, resourcelinkid')))
        );
        foreach ([[$lti->id, ['colour' => 'blue']], [$other->id, []]] as [$linkid, $expected]) {
            $this->set_server('GET', $linkid);
            $response = new \core_ltix\local\ltiservice\response();
            $response->set_accept($simple);
            (new linksettings(new toolsettings()))->execute($response);
            $this->assertSame($expected, json_decode($response->get_body(), true));
        }
    }

    /**
     * Data provider for the method based tests.
     *
     * @return array
     */
    public static function method_provider(): array {
        return [
            'GET' => ['GET'],
            'PUT' => ['PUT'],
        ];
    }

    /**
     * Set the server variables for a request to the link settings endpoint.
     *
     * @param string $method The HTTP request method.
     * @param int $linkid The link id in the request path.
     */
    private function set_server(string $method, int $linkid): void {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['PATH_INFO'] = "/links/{$linkid}/custom";
    }

    /**
     * Create a configured tool type and an LTI link that uses it.
     *
     * @return array The type id and the lti record.
     */
    private function create_link(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        $course = $this->getDataGenerator()->create_course();
        $type = new \stdClass();
        $type->state = \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED;
        $type->name = 'Test tool';
        $type->description = 'Example description';
        $type->clientid = 'Test client ID';
        $type->baseurl = 'https://example.com/tool';
        $config = new \stdClass();
        $config->ltixservice_toolsettings = \core_ltix\local\ltiservice\service_base::SERVICE_ENABLED;
        $typeid = \core_ltix\helper::add_type($type, $config);
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $typeid]);

        return [$typeid, $lti];
    }
}
