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

namespace ltiservice_toolproxy;

use ltiservice_toolproxy\local\resources\toolproxy;
use ltiservice_toolproxy\local\service\toolproxy as toolproxy_service;
use mod_lti\local\ltiservice\response;

/**
 * Unit tests for the tool proxy registration resource.
 *
 * @package    ltiservice_toolproxy
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(toolproxy::class)]
final class toolproxy_test extends \advanced_testcase {
    /**
     * A requested service which is unknown or not offered rejects the tool proxy.
     *
     * @param string $service The service id requested by the tool proxy.
     * @param string $serviceoffered The services offered by the platform.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rejected_service_provider')]
    public function test_execute_rejects_unavailable_service(string $service, string $serviceoffered): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();

        $_SERVER['REQUEST_METHOD'] = 'POST';

        $toolproxyid = $DB->insert_record('lti_tool_proxies', (object) [
            'name' => 'Test tool proxy',
            'regurl' => 'https://example.com/register',
            'state' => LTI_TOOL_PROXY_STATE_PENDING,
            'guid' => 'testguid',
            'secret' => 'testsecret',
            'vendorcode' => 'testvendor',
            'capabilityoffered' => '',
            'serviceoffered' => $serviceoffered,
            'toolproxy' => null,
            'createdby' => get_admin()->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $toolproxy = $DB->get_record('lti_tool_proxies', ['id' => $toolproxyid]);
        $ltiservice = new toolproxy_service();
        $ltiservice->set_tool_proxy($toolproxy);

        // The service ids in the request must be prefixed with the profile service path, as execute() expects.
        $profile = lti_get_service_by_name('profile');
        $profile->set_tool_proxy($toolproxy);
        $context = $profile->get_service_path() . $profile->get_resources()[0]->get_path() . '#';

        // Skip the OAuth signature check, as it is not what is being tested.
        $resource = $this->getMockBuilder(toolproxy::class)
            ->setConstructorArgs([$ltiservice])
            ->onlyMethods(['check_tool'])
            ->getMock();
        $resource->method('check_tool')->willReturn(true);

        $request = json_encode([
            '@context' => ['http://purl.imsglobal.org/ctx/lti/v2/ToolProxy', ['tcp' => $context]],
            'tool_profile' => [
                'product_instance' => ['product_info' => ['product_family' => ['vendor' => ['code' => 'testvendor']]]],
                'resource_handler' => [],
            ],
            'security_contract' => [
                'shared_secret' => 'newsecret',
                'tool_service' => [['@type' => 'RestServiceProfile', 'service' => $service]],
            ],
        ]);
        $response = new response();
        $response->set_request_data($request);

        $resource->execute($response);

        $this->assertdebuggingcalled('Tool proxy contains services which were not offered: ' . $service);
        $this->assertEquals(400, $response->get_code());
        $this->assertEquals(
            LTI_TOOL_PROXY_STATE_REJECTED,
            $DB->get_field('lti_tool_proxies', 'state', ['id' => $toolproxyid])
        );
    }

    /**
     * Data provider for test_execute_rejects_unavailable_service.
     *
     * @return array
     */
    public static function rejected_service_provider(): array {
        return [
            'Unknown service' => ['tcp:NoSuchService', 'toolproxy'],
            'Known service not offered' => ['tcp:ToolProxy.collection', ''],
        ];
    }
}
