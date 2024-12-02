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

namespace ltixservice_toolproxy;

use ltixservice_toolproxy\local\resources\toolproxy;
use ltixservice_toolproxy\local\service\toolproxy as toolproxy_service;
use core_ltix\local\ltiservice\response;

/**
 * Unit tests for the tool proxy registration resource.
 *
 * @package    ltixservice_toolproxy
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(toolproxy::class)]
final class toolproxy_test extends \advanced_testcase {
    /** @var string|null The original REQUEST_METHOD value, restored after each test. */
    private ?string $originalrequestmethod = null;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->originalrequestmethod = $_SERVER['REQUEST_METHOD'] ?? null;
    }

    #[\Override]
    protected function tearDown(): void {
        if ($this->originalrequestmethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->originalrequestmethod;
        }
        parent::tearDown();
    }

    /**
     * Test the tool proxy registration request for the requested services.
     *
     * @param array $services The service ids requested by the tool proxy.
     * @param string $serviceoffered The services offered by the platform.
     * @param int $expectedcode The expected response code, 201 if accepted or 400 if rejected.
     * @param string|null $expecteddebugging The expected debugging message, or null if none.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('service_provider')]
    public function test_execute_services(
        array $services,
        string $serviceoffered,
        int $expectedcode,
        ?string $expecteddebugging,
    ): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();

        $_SERVER['REQUEST_METHOD'] = 'POST';

        $toolproxyid = $DB->insert_record('lti_tool_proxies', (object) [
            'name' => 'Test tool proxy',
            'regurl' => 'https://example.com/register',
            'state' => \core_ltix\constants::LTI_TOOL_PROXY_STATE_PENDING,
            'guid' => 'testguid',
            'secret' => 'testsecret',
            'vendorcode' => 'testvendor',
            'capabilityoffered' => 'basic-lti-launch-request',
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
        $profile = \core_ltix\helper::get_service_by_name('profile');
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
                'base_url_choice' => [['default_base_url' => 'https://example.com']],
                'resource_handler' => [[
                    'resource_name' => ['default_value' => 'Test tool'],
                    'icon_info' => ['default_location' => ['path' => '/icon.png']],
                    'message' => [[
                        'message_type' => 'basic-lti-launch-request',
                        'path' => '/launch',
                        'enabled_capability' => [],
                        'parameter' => [],
                    ]],
                ]],
            ],
            'security_contract' => [
                'shared_secret' => 'newsecret',
                'tool_service' => array_map(
                    fn(string $service): array => ['@type' => 'RestServiceProfile', 'service' => $service],
                    $services,
                ),
            ],
        ]);
        $response = new response();
        $response->set_request_data($request);

        $resource->execute($response);

        if ($expecteddebugging !== null) {
            $this->assertdebuggingcalled($expecteddebugging);
        }
        $this->assertEquals($expectedcode, $response->get_code());
        $expectedstate = $expectedcode === 201
            ? \core_ltix\constants::LTI_TOOL_PROXY_STATE_ACCEPTED
            : \core_ltix\constants::LTI_TOOL_PROXY_STATE_REJECTED;
        $this->assertEquals($expectedstate, $DB->get_field('lti_tool_proxies', 'state', ['id' => $toolproxyid]));
    }

    /**
     * Data provider for test_execute_services.
     *
     * @return array
     */
    public static function service_provider(): array {
        return [
            'Unknown service' => [
                ['tcp:NoSuchService'],
                'toolproxy',
                400,
                'Tool proxy contains services which were not offered: tcp:NoSuchService',
            ],
            'Known service not offered' => [
                ['tcp:ToolProxy.collection'],
                '',
                400,
                'Tool proxy contains services which were not offered: tcp:ToolProxy.collection',
            ],
            'Known service offered' => [
                ['tcp:ToolProxy.collection'],
                'toolproxy',
                201,
                null,
            ],
            'Offered and unknown services' => [
                ['tcp:ToolProxy.collection', 'tcp:NoSuchService'],
                'toolproxy',
                400,
                'Tool proxy contains services which were not offered: tcp:NoSuchService',
            ],
        ];
    }
}
