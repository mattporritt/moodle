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

namespace core_ltix\local\placement\service;

use core_ltix\constants;
use core_ltix\local\lticore\models\resource_link;
use core_ltix\local\placement\placement_repository;
use core_ltix\local\placement\placement_status;

/**
 * Resource link manager service tests.
 *
 * @package    core_ltix
 * @copyright  2025 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(resource_link_manager::class)]
final class resource_link_manager_test extends \advanced_testcase {
    /**
     * Register the placement type which the test links are created for.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_placement_type([
            'component' => 'core_ltix',
            'placementtype' => 'core_ltix:validplacement',
        ]);
    }

    /**
     * Test the method create_resource_link().
     *
     * @param array|null $toolsettings The array containing tool related configuration settings, or null there is no
     *                                 requirement for tool creation in the test.
     * @param array $args The array containing the arguments used when calling the method.
     * @param array $expectedpropertyvalues The array containing the expected values for the properties of the created
     *                                      resource link.
     * @param string|null $expectedexception The expected exception message, if applicable.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('create_resource_link_provider')]
    public function test_create_resource_link(
        ?array $toolsettings,
        array $args,
        array $expectedpropertyvalues,
        ?string $expectedexception = null
    ): void {
        global $SITE;

        $this->resetAfterTest();

        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');

        // Set the tool ID. If tool configuration settings are provided in the data provider, a new tool is created and
        // its ID is used. Otherwise, the tool ID is set to 0 (simulating a legacy tool, for example).
        $toolid = $toolsettings ? $ltigenerator->create_tool_types([
            'name' => 'Example tool',
            'baseurl' => 'http://example.com/tool/1',
            'lti_coursevisible' => $toolsettings['coursevisible'],
            'state' => $toolsettings['state'],
        ]) : 0;

        // Verify that no resource link exists for the given itemid and placement type.
        $resourcelink = resource_link_manager::get_resource_link_by_item(
            $args['component'],
            $args['itemtype'],
            $args['itemid']
        );
        $this->assertNull($resourcelink);

        // If an exception is expected, verify the exception.
        if ($expectedexception) {
            $this->expectException(\coding_exception::class);
            $this->expectExceptionMessage($expectedexception);
        }

        // Create a new resource link for the given placement type.
        $resourcelink = resource_link_manager::create_resource_link(... array_merge(['toolid' => $toolid], $args));

        // Now, verify the return.
        $this->assertInstanceOf(resource_link::class, $resourcelink);
        $expectedpropertyvalues += [
            'typeid' => $toolid,
            'contextid' => \core\context\course::instance($SITE->id)->id,
        ];

        foreach ($expectedpropertyvalues as $name => $value) {
            $this->assertEquals($value, $resourcelink->get($name));
        }
    }

    /**
     * Test that a link can be created for a tool whose placement is not enabled in the course.
     *
     * @param array|null $tool The tool settings, or null for a link with no tool.
     * @param bool $placement Whether the tool keeps its placement.
     * @param bool $switchedoff Whether the placement is switched off in the course.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unchecked_tool_provider')]
    public function test_create_resource_link_does_not_check_the_tool(
        ?array $tool,
        bool $placement = true,
        bool $switchedoff = false
    ): void {
        $this->setAdminUser();
        $itemtype = 'mod_lti:activityplacement';
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);

        $toolid = 0;
        if ($tool) {
            $toolid = $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_types([
                'name' => 'Example tool',
                'baseurl' => 'http://example.com/tool/1',
                'lti_coursevisible' => $tool['coursevisible'],
                'state' => $tool['state'],
            ]);
            if (!$placement) {
                placement_repository::delete_tool_placements($toolid);
            }
            if ($switchedoff) {
                $placementid = placement_repository::get_placement_id($toolid, $itemtype, true);
                placement_repository::set_placement_status($placementid, $context->id, placement_status::DISABLED);
            }
            $this->assertFalse(placement_repository::is_placement_enabled_for_tool_in_course($itemtype, $toolid, $course->id));
        }

        $link = resource_link_manager::create_resource_link(
            component: 'mod_lti',
            itemtype: $itemtype,
            context: $context,
            toolid: $toolid,
            itemid: 1,
            url: 'http://example.com/tool/1/resource/1',
            title: 'Resource title',
        );

        $this->assertEquals($toolid, $link->get('typeid'));
    }

    /**
     * Data provider for test_create_resource_link_does_not_check_the_tool().
     *
     * @return array[] The test cases.
     */
    public static function unchecked_tool_provider(): array {
        $configured = constants::LTI_TOOL_STATE_CONFIGURED;
        $chooser = ['coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER, 'state' => $configured];
        $preconfigured = ['coursevisible' => constants::LTI_COURSEVISIBLE_PRECONFIGURED, 'state' => $configured];

        return [
            'Preconfigured tool not in the activity chooser' => [$preconfigured],
            'Do not show tool' => [['coursevisible' => constants::LTI_COURSEVISIBLE_NO, 'state' => $configured]],
            'Pending tool' => [
                ['coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER, 'state' => constants::LTI_TOOL_STATE_PENDING],
            ],
            'Tool with no placement' => [$chooser, false],
            'Tool switched off in the course' => [$chooser, true, true],
            'No tool' => [null],
        ];
    }

    /**
     * Data provider for test_create_resource_link().
     *
     * @return array
     */
    public static function create_resource_link_provider(): array {
        global $SITE;

        return [
            'Invalid argument provided: unknown item type' => [
                null,
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:invalidplacement',
                    'context' => \core\context\course::instance($SITE->id),
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                ],
                [],
                "Invalid placement type: 'core_ltix:invalidplacement'.",
            ],
            'Invalid argument provided: item type of another component' => [
                null,
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'mod_lti:activityplacement',
                    'context' => \core\context\course::instance($SITE->id),
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                ],
                [],
                "Invalid component: 'core_ltix'. The item type 'mod_lti:activityplacement' belongs to 'mod_lti'.",
            ],
            'Invalid argument provided: context' => [
                [
                    'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
                    'state' => \core_ltix\constants::LTI_TOOL_STATE_PENDING,
                ],
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'context' => \core\context\system::instance(),
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                ],
                [],
                'Invalid context.',
            ],
            'Legacy tool (manually configured), only required arguments provided' => [
                null,
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'context' => \core\context\course::instance($SITE->id),
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                ],
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                    'text' => null,
                    'textformat' => FORMAT_MOODLE,
                    'gradable' => false,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'customparams' => null,
                    'icon' => null,
                    'servicesalt' => null,
                ],
            ],
            'Valid tool, only required arguments provided' => [
                [
                    'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
                    'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
                ],
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'context' => \core\context\course::instance($SITE->id),
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                ],
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                    'text' => null,
                    'textformat' => FORMAT_MOODLE,
                    'gradable' => false,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'customparams' => null,
                    'icon' => null,
                    'servicesalt' => null,
                ],
            ],
            'Valid tool, all arguments provided' => [
                [
                    'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
                    'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
                ],
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'context' => \core\context\course::instance($SITE->id),
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                    'text' => '<p>Resource description</p>',
                    'textformat' => FORMAT_HTML,
                    'gradable' => true,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW,
                    'customparams' => 'id=1',
                    'icon' => 'http://example.com/tool/1/resource/1/icon/image.png',
                    'servicesalt' => 'abcdef',
                ],
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                    'text' => '<p>Resource description</p>',
                    'textformat' => FORMAT_HTML,
                    'gradable' => true,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW,
                    'customparams' => 'id=1',
                    'icon' => 'http://example.com/tool/1/resource/1/icon/image.png',
                    'servicesalt' => 'abcdef',
                ],
            ],
        ];
    }

    /**
     * Test the method get_resource_link_by_id().
     *
     * @return void
     */
    public function test_get_resource_link_by_id(): void {
        global $SITE;

        $this->resetAfterTest();

        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');

        // Create a tool.
        $toolid = $ltigenerator->create_tool_types([
            'name' => 'Example tool',
            'baseurl' => 'http://example.com/tool/1',
            'lti_coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
        ]);

        // Create 2 resource links.
        $resourcelink1 = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            \core\context\course::instance($SITE->id),
            $toolid,
            1,
            'http://example.com/tool/1/resource/1',
            'Resource title 1'
        );
        $resourcelink1id = $resourcelink1->get('id');

        $resourcelink2 = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            \core\context\course::instance($SITE->id),
            $toolid,
            2,
            'http://example.com/tool/1/resource/2',
            'Resource title 2'
        );
        $resourcelink2id = $resourcelink2->get('id');

        // Get resource link 1 by its ID.
        $returnedresourcelink = resource_link_manager::get_resource_link_by_id($resourcelink1id);
        // Verify that the returned link is resource link 1.
        $this->assertEquals($resourcelink1id, $returnedresourcelink->get('id'));
        $this->assertEquals('http://example.com/tool/1/resource/1', $returnedresourcelink->get('url'));
        $this->assertEquals('Resource title 1', $returnedresourcelink->get('title'));

        // Get resource link 2 by its ID.
        $returnedresourcelink = resource_link_manager::get_resource_link_by_id($resourcelink2id);
        // Verify that the returned link is resource link 2.
        $this->assertEquals($resourcelink2id, $returnedresourcelink->get('id'));
        $this->assertEquals('http://example.com/tool/1/resource/2', $returnedresourcelink->get('url'));
        $this->assertEquals('Resource title 2', $returnedresourcelink->get('title'));

        // Attempt to get a resource link using the non-existent ID.
        $returnedresourcelink = resource_link_manager::get_resource_link_by_id(0);
        // Verify that no resource link is returned.
        $this->assertNull($returnedresourcelink);
    }

    /**
     * Test the method get_resource_link_by_item().
     *
     * @param string $component The component of the resource link to retrieve.
     * @param string $itemtype The type of the resource link to retrieve.
     * @param int $itemid The item ID of the resource link to retrieve.
     * @param bool $expectsresourcelink Whether the method call is expected to return a resource link.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_resource_link_by_item_provider')]
    public function test_get_resource_link_by_item(
        string $component,
        string $itemtype,
        int $itemid,
        bool $expectsresourcelink
    ): void {
        global $SITE;

        $this->resetAfterTest();

        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');

        // Create a tool.
        $toolid = $ltigenerator->create_tool_types([
            'name' => 'Example tool',
            'baseurl' => 'http://example.com/tool/1',
            'lti_coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
        ]);

        // Create a resource link.
        resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            \core\context\course::instance($SITE->id),
            $toolid,
            1,
            'http://example.com/tool/1/resource/1',
            'Resource title'
        );

        // Get the resource link.
        $resourcelink = resource_link_manager::get_resource_link_by_item($component, $itemtype, $itemid);

        if ($expectsresourcelink) { // If a resource link is expected to be returned.
            // Ensure the correctness of the returned data.
            $this->assertInstanceOf(resource_link::class, $resourcelink);
            $this->assertEquals(1, $resourcelink->get('itemid'));
            $this->assertEquals('core_ltix:validplacement', $resourcelink->get('itemtype'));
            $this->assertEquals('http://example.com/tool/1/resource/1', $resourcelink->get('url'));
            $this->assertEquals('Resource title', $resourcelink->get('title'));
        } else { // Otherwise, ensure that no resource link is returned.
            $this->assertNull($resourcelink);
        }
    }

    /**
     * Data provider for test_get_resource_link_by_item().
     *
     * @return array
     */
    public static function get_resource_link_by_item_provider(): array {
        return [
            'Existing resource link' => [
                'core_ltix',
                'core_ltix:validplacement',
                1,
                true,
            ],
            'Non-existing resource link: invalid itemid' => [
                'core_ltix',
                'core_ltix:validplacement',
                2,
                false,
            ],
            'Non-existing resource link: invalid itemtype' => [
                'core_ltix',
                'core_ltix:invalidplacement',
                1,
                false,
            ],
            'Non-existing resource link: other component' => [
                'mod_lti',
                'core_ltix:validplacement',
                1,
                false,
            ],
        ];
    }

    /**
     * Test the method update_resource_link().
     *
     * @param array $updatedata The array containing data to update.
     * @param bool $expectedreturn The expected return value from the method call.
     * @param array $expectedpropertyvalues The array containing the expected values for the properties of the resource link
     *                                      after the update.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('update_resource_link_provider')]
    public function test_update_resource_link(array $updatedata, bool $expectedreturn, array $expectedpropertyvalues): void {
        global $SITE;

        $this->resetAfterTest();

        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');

        // Create a tool.
        $toolid = $ltigenerator->create_tool_types([
            'name' => 'Example tool',
            'baseurl' => 'http://example.com/tool/1',
            'lti_coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
        ]);

        // Create a new resource link for the given placement type.
        $resourcelink = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            \core\context\course::instance($SITE->id),
            $toolid,
            1,
            'http://example.com/tool/1/resource/1',
            'Resource title'
        );

        // Update the resource link.
        $result = resource_link_manager::update_resource_link($resourcelink, $updatedata);

        // Verify the return value.
        $this->assertEquals($expectedreturn, $result);

        // Now, verify the changes.
        $resourcelink = resource_link_manager::get_resource_link_by_id($resourcelink->get('id'));

        $this->assertInstanceOf(resource_link::class, $resourcelink);
        $expectedpropertyvalues += [
            'typeid' => $toolid,
            'contextid' => \core\context\course::instance($SITE->id)->id,
        ];

        foreach ($expectedpropertyvalues as $name => $value) {
            $this->assertEquals($value, $resourcelink->get($name));
        }
    }

    /**
     * Data provider for update_resource_link().
     *
     * @return array
     */
    public static function update_resource_link_provider(): array {
        return [
            'No update data provided' => [
                [],
                false,
                [
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/1',
                    'title' => 'Resource title',
                    'text' => null,
                    'textformat' => FORMAT_MOODLE,
                    'gradable' => false,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'customparams' => null,
                    'icon' => null,
                    'servicesalt' => null,
                ],
            ],
            'Attempting to update allowed resource link properties' => [
                [
                    'typeid' => 0,
                    'url' => 'http://example.com/tool/1/resource/10',
                    'title' => 'Resource title (updated)',
                    'text' => '<p>Resource description (updated)</p>',
                    'textformat' => FORMAT_HTML,
                    'gradable' => true,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW,
                    'customparams' => 'id=1',
                    'icon' => 'http://example.com/tool/1/resource/1/icon/image.png',
                ],
                true,
                [
                    'typeid' => 0,
                    'component' => 'core_ltix',
                    'itemtype' => 'core_ltix:validplacement',
                    'itemid' => 1,
                    'url' => 'http://example.com/tool/1/resource/10',
                    'title' => 'Resource title (updated)',
                    'text' => '<p>Resource description (updated)</p>',
                    'textformat' => FORMAT_HTML,
                    'gradable' => true,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW,
                    'customparams' => 'id=1',
                    'icon' => 'http://example.com/tool/1/resource/1/icon/image.png',
                    'servicesalt' => null,
                ],
            ],
        ];
    }

    /**
     * Test that update_resource_link() throws for properties that cannot be updated, and updates nothing.
     *
     * @param array $updatedata The array containing data to update.
     * @param string $expectedkeys The disallowed keys expected in the exception message.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('update_resource_link_disallowed_provider')]
    public function test_update_resource_link_disallowed_properties(array $updatedata, string $expectedkeys): void {
        global $SITE;

        $this->resetAfterTest();

        $resourcelink = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            \core\context\course::instance($SITE->id),
            0,
            1,
            'http://example.com/tool/1/resource/1',
            'Resource title'
        );

        try {
            resource_link_manager::update_resource_link($resourcelink, $updatedata);
            $this->fail('A coding_exception was expected.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString($expectedkeys, $e->getMessage());
        }

        // Nothing is updated, including the allowed properties passed with the disallowed ones.
        $resourcelink = resource_link_manager::get_resource_link_by_id($resourcelink->get('id'));
        $this->assertEquals('core_ltix', $resourcelink->get('component'));
        $this->assertEquals('core_ltix:validplacement', $resourcelink->get('itemtype'));
        $this->assertEquals(1, $resourcelink->get('itemid'));
        $this->assertNull($resourcelink->get('servicesalt'));
        $this->assertEquals('Resource title', $resourcelink->get('title'));
        $this->assertEquals('http://example.com/tool/1/resource/1', $resourcelink->get('url'));
    }

    /**
     * Data provider for test_update_resource_link_disallowed_properties().
     *
     * @return array
     */
    public static function update_resource_link_disallowed_provider(): array {
        return [
            'Only disallowed properties' => [
                [
                    'component' => 'core_navigation',
                    'itemtype' => 'core_navigation:invalidplacement',
                    'itemid' => 30,
                    'contextid' => 5,
                    'servicesalt' => 'abcdef',
                ],
                'component, itemtype, itemid, contextid, servicesalt',
            ],
            'Allowed and disallowed properties' => [
                [
                    'title' => 'Resource title (updated)',
                    'url' => 'http://example.com/tool/1/resource/10',
                    'itemid' => 30,
                ],
                'itemid',
            ],
            'Unknown property' => [
                ['notaproperty' => 'value'],
                'notaproperty',
            ],
        ];
    }

    /**
     * Test the method delete_resource_link().
     *
     * @return void
     */
    public function test_delete_resource_link(): void {
        global $SITE;

        $this->resetAfterTest();

        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');

        // Create a tool.
        $toolid = $ltigenerator->create_tool_types([
            'name' => 'Example tool',
            'baseurl' => 'http://example.com/tool/1',
            'lti_coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
        ]);

        // Create a resource link.
        $resourcelink = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            \core\context\course::instance($SITE->id),
            $toolid,
            1,
            'http://example.com/tool/1/resource/1',
            'Resource title'
        );

        // Delete the resource link.
        $result = resource_link_manager::delete_resource_link($resourcelink);

        // Verify the return value.
        $this->assertEquals(true, $result);
        // Try to get the resource link.
        $resourcelink = resource_link_manager::get_resource_link_by_id($resourcelink->get('id'));
        // Ensure that resource link no longer exists.
        $this->assertNull($resourcelink);
    }

    /**
     * Test that deleting a resource link deletes its submissions and tool settings, and only its own.
     */
    public function test_delete_resource_link_deletes_its_submissions_and_settings(): void {
        global $DB, $SITE;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $context = \core\context\course::instance($SITE->id);

        $first = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            $context,
            0,
            1,
            'http://example.com/1',
            'One'
        );
        $second = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            $context,
            0,
            2,
            'http://example.com/2',
            'Two'
        );
        $record = [
            'userid' => $user->id, 'datesubmitted' => 1, 'dateupdated' => 1, 'gradepercent' => 50, 'originalgrade' => 50,
            'launchid' => 1, 'state' => 1,
        ];
        $DB->insert_record('lti_submission', ['ltiresourcelinkid' => $first->get('id')] + $record);
        $DB->insert_record('lti_submission', ['ltiresourcelinkid' => $second->get('id')] + $record);
        \core_ltix\helper::set_tool_settings(['key' => 'course'], -1, $SITE->id);
        \core_ltix\helper::set_tool_settings(['key' => 'first'], -1, $SITE->id, $first->get('id'));
        \core_ltix\helper::set_tool_settings(['key' => 'second'], -1, $SITE->id, $second->get('id'));

        $this->assertTrue(resource_link_manager::delete_resource_link($first));

        $this->assertEquals([$second->get('id')], array_column($DB->get_records('lti_submission'), 'ltiresourcelinkid'));
        $this->assertSame([], \core_ltix\helper::get_tool_settings(-1, $SITE->id, $first->get('id')));
        $this->assertSame(['key' => 'second'], \core_ltix\helper::get_tool_settings(-1, $SITE->id, $second->get('id')));
        $this->assertSame(['key' => 'course'], \core_ltix\helper::get_tool_settings(-1, $SITE->id));
    }

    /**
     * Test that a created resource link has its timestamps and the user who modified it set.
     *
     * @return void
     */
    public function test_create_resource_link_sets_timestamps_and_user(): void {
        global $SITE;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $resourcelink = resource_link_manager::create_resource_link(
            'core_ltix',
            'core_ltix:validplacement',
            \core\context\course::instance($SITE->id),
            0,
            1,
            'http://example.com/tool/1/resource/1',
            'Resource title'
        );

        $this->assertNotEmpty($resourcelink->get('timecreated'));
        $this->assertNotEmpty($resourcelink->get('timemodified'));
        $this->assertEquals($user->id, $resourcelink->get('usermodified'));
    }
}
