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

use ltixservice_toolsettings\local\resources\systemsettings;
use ltixservice_toolsettings\local\service\toolsettings;
use core_ltix\local\ltiservice\response;

/**
 * Tests for the tool settings service system settings resource.
 *
 * @package    ltixservice_toolsettings
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\ltixservice_toolsettings\local\resources\systemsettings::class)]
final class systemsettings_test extends \advanced_testcase {
    /** @var string|null Original request method, restored after each test. */
    private ?string $requestmethod = null;
    /** @var string|null Original path info, restored after each test. */
    private ?string $pathinfo = null;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->requestmethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $this->pathinfo = $_SERVER['PATH_INFO'] ?? null;
    }

    #[\Override]
    protected function tearDown(): void {
        foreach (['REQUEST_METHOD' => $this->requestmethod, 'PATH_INFO' => $this->pathinfo] as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $value;
            }
        }
        parent::tearDown();
    }

    /**
     * Execute the system settings resource for an LTI 1.x tool type, bypassing OAuth authentication.
     *
     * @param string $method HTTP method.
     * @param int $typeid Tool type id.
     * @param string $body Request body.
     * @return response
     */
    private function execute_request(string $method, int $typeid, string $body = ''): response {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['PATH_INFO'] = "/tool/{$typeid}/custom";

        $resource = $this->getMockBuilder(systemsettings::class)
            ->setConstructorArgs([new toolsettings()])
            ->onlyMethods(['check_tool'])
            ->getMock();
        $resource->method('check_tool')->willReturn(true);

        $response = new response();
        $response->set_accept('application/vnd.ims.lti.v2.toolsettings.simple+json');
        $response->set_content_type('application/vnd.ims.lti.v2.toolsettings.simple+json');
        $response->set_request_data($body);
        $resource->execute($response);
        return $response;
    }

    /**
     * Test that a PUT to the tool settings service saves settings for a tool with no tool proxy, and a GET reads them back.
     */
    public function test_put_and_get_settings_for_tool_without_tool_proxy(): void {
        global $DB;
        $this->resetAfterTest();

        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('mod_lti');
        $typeid = $ltigenerator->create_tool_types(['baseurl' => 'http://example.com/tool']);

        $response = $this->execute_request('PUT', $typeid, json_encode(['mykey' => 'one']));
        $this->assertEquals(200, $response->get_code());

        $record = $DB->get_record('lti_tool_settings', ['typeid' => $typeid], '*', MUST_EXIST);
        $this->assertNull($record->toolproxyid);
        $this->assertEquals(['mykey' => 'one'], \core_ltix\helper::get_tool_settings(-$typeid));

        $response = $this->execute_request('GET', $typeid);
        $this->assertEquals(200, $response->get_code());
        $this->assertEquals(['mykey' => 'one'], json_decode($response->get_body(), true));
    }
}
