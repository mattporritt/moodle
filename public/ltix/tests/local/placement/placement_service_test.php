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

namespace core_ltix\local\placement;

use core\context\course;
use core_ltix\constants;
use core_ltix\local\placement\service\resource_link_manager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for \core_ltix\local\placement\placement_service.
 *
 * @package    core_ltix
 * @copyright  2025 Muhammad Arnaldo <muhammad.arnaldo@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(placement_service::class)]
final class placement_service_test extends \advanced_testcase {
    /**
     * Test getting the launch container for a link.
     *
     * @param int|null $toolcontainer The launch container of the tool, or null if the link has no tool.
     * @param int|null $linkcontainer The launch container of the link.
     * @param int $expected The expected launch container.
     * @param bool $mobile Whether to use a mobile device.
     */
    #[DataProvider('get_launch_container_provider')]
    public function test_get_launch_container_for_link(
        ?int $toolcontainer,
        ?int $linkcontainer,
        int $expected,
        bool $mobile = false
    ): void {
        $this->resetAfterTest();

        if ($mobile) {
            \core_useragent::instance(true, 'Mozilla/5.0 (iPhone; CPU iPhone OS 14_0 like Mac OS X)');
        }

        $typeid = 0;
        if ($toolcontainer !== null) {
            $typeid = $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_types([
                'name' => 'Test tool',
                'baseurl' => 'http://example.com/lti',
                'lti_launchcontainer' => $toolcontainer,
            ]);
        }

        $link = resource_link_manager::create_resource_link(
            component: 'mod_lti',
            itemtype: 'mod_lti:activityplacement',
            context: course::instance($this->getDataGenerator()->create_course()->id),
            toolid: $typeid,
            itemid: 123456,
            url: 'http://example.com/link',
            title: 'Link title',
            launchcontainer: $linkcontainer,
        );

        $this->assertSame($expected, placement_service::get_launch_container_for_link($link));
    }

    /**
     * Data provider for test_get_launch_container_for_link.
     *
     * @return array[] The test cases.
     */
    public static function get_launch_container_provider(): array {
        $default = constants::LTI_LAUNCH_CONTAINER_DEFAULT;
        $window = constants::LTI_LAUNCH_CONTAINER_WINDOW;
        $noblocks = constants::LTI_LAUNCH_CONTAINER_EMBED_NO_BLOCKS;

        return [
            'Link default uses the tool' => [$window, $default, $window],
            'Link value beats the tool' => [constants::LTI_LAUNCH_CONTAINER_EMBED, $window, $window],
            'Both default' => [$default, $default, $noblocks],
            'Link empty uses the tool' => [$window, null, $window],
            'No tool, link value' => [null, $window, $window],
            'No tool, link default' => [null, $default, $noblocks],
            'Mobile replaces the Moodle window' => [
                $default,
                $noblocks,
                constants::LTI_LAUNCH_CONTAINER_REPLACE_MOODLE_WINDOW,
                true,
            ],
        ];
    }
}
