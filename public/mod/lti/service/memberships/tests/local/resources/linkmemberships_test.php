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

namespace ltiservice_memberships\local\resources;

use ltiservice_memberships\local\service\memberships;
use mod_lti\local\ltiservice\response;

/**
 * Tests for the resource link memberships resource.
 *
 * @package    ltiservice_memberships
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(linkmemberships::class)]
final class linkmemberships_test extends \advanced_testcase {
    /**
     * Data provider of the media types a tool can ask for.
     *
     * @return array
     */
    public static function accept_provider(): array {
        $nrps = 'application/vnd.ims.lti-nrps.v2.membershipcontainer+json';
        $lis = 'application/vnd.ims.lis.v2.membershipcontainer+json';

        return [
            'LTI 1.3, NRPS' => ['1.3.0', $nrps, $nrps, 'members'],
            'LTI 1.3, LIS' => ['1.3.0', $lis, $lis, 'pageOf'],
            'LTI 1.3, any' => ['1.3.0', '', $nrps, 'members'],
            'LTI 1.1, NRPS' => ['LTI-1p0', $nrps, $nrps, 'members'],
            'LTI 1.1, any' => ['LTI-1p0', '', $lis, 'pageOf'],
        ];
    }

    /**
     * The resource accepts both membership media types and labels the response with the one it sends.
     *
     * @param string $ltiversion The LTI version of the tool.
     * @param string $accept The media type asked for.
     * @param string $contenttype The expected media type of the response.
     * @param string $key A property only found in the expected response format.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('accept_provider')]
    public function test_media_types(string $ltiversion, string $accept, string $contenttype, string $key): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->create_and_enrol($course, 'student');
        $typeid = $generator->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Tool',
            'baseurl' => 'http://example.com/tool',
            'ltiversion' => $ltiversion,
            'clientid' => 'client',
            'state' => LTI_TOOL_STATE_CONFIGURED,
            'ltiservice_memberships' => 1,
        ]);
        $instance = $generator->create_module('lti', ['course' => $course->id, 'typeid' => $typeid]);

        $service = new memberships();
        $service->set_type(lti_get_type($typeid));
        $service->set_typeconfig(lti_get_type_config($typeid));
        // The request signature is not what is being tested.
        $resource = $this->getMockBuilder(linkmemberships::class)
            ->setConstructorArgs([$service])
            ->onlyMethods(['check_tool'])
            ->getMock();
        $resource->method('check_tool')->willReturn(true);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = "/links/{$instance->id}/memberships";
        $response = new response();
        $response->set_accept($accept);

        $resource->execute($response);

        if ($accept !== '') {
            $this->assertContains($accept, $resource->get_formats());
        }
        $this->assertEquals(200, $response->get_code());
        $this->assertEquals($contenttype, $response->get_content_type());
        $body = json_decode($response->get_body(), true);
        $this->assertArrayHasKey($key, $body);
        if ($key === 'members') {
            $this->assertEquals($course->shortname, $body['context']['label']);
            $this->assertEquals($course->fullname, $body['context']['title']);
        }
    }
}
