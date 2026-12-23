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

use core\tests\fake_plugins_test_trait;
use mod_lti\lti\placement\activityplacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Placements manager tests.
 *
 * @package    core_ltix
 * @copyright  2025 Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(placements_manager::class)]
final class placements_manager_test extends \advanced_testcase {
    use fake_plugins_test_trait;

    /**
     * Test registration of component placement types during install/upgrade, via the update_placement_types() method.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    public function test_update_placement_types(): void {
        $this->resetAfterTest();
        global $CFG, $DB;

        // Using a fake plugin mock, verify the lti placement types are registered.
        // See: lib/tests/fixtures/fakeplugins/fake/fullfeatured/db/lti.php, where placementtypes + handlers are defined.
        $this->add_mocked_plugintype('fake', "{$CFG->dirroot}/lib/tests/fixtures/fakeplugins/fake");
        $this->add_mocked_plugin('fake', 'fullfeatured', "{$CFG->dirroot}/lib/tests/fixtures/fakeplugins/fake/fullfeatured");

        placements_manager::update_placement_types('fake_fullfeatured');

        // See: lib/tests/fixtures/fakeplugins/fake/fullfeatured/db/lti.php, which provides two invalid placement registrations.
        // 1. incorrectly formatted string. Must match "component:name".
        // 2. correctly formatted string, but with invalid (mismatched) component.
        $this->assertdebuggingcalledcount(2, [
            "Invalid placement type name 'fake/fullfeatured_invalidplacementtypestring'. Should be of the format: " .
            "'frankenstyle_component:placementname'. Loading of this placement type has been skipped.",
            "Invalid placement type name 'core_ltix:placementtypestring' for component 'fake_fullfeatured'. The component prefix " .
            "must match the component providing the placement. Loading of this placement type has been skipped.",
        ]);

        $this->assertEquals(3, $DB->count_records('lti_placement_type', ['component' => 'fake_fullfeatured']));

        // Next, mock the situation where a placement type has already been registered, and is now removed from lti.php config.
        $placementtypeid = $DB->insert_record('lti_placement_type', [
            'component' => 'fake_fullfeatured',
            'type' => 'fake_fullfeatured:thisonetobedeleted',
        ]);
        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        $placement = $ltigenerator->create_tool_placements(['toolid' => 101, 'placementtypeid' => $placementtypeid]);
        $ltigenerator->create_placement_status_in_context($placement->id, placement_status::ENABLED, SYSCONTEXTID);

        // A placement of a type which is being kept, to verify only the removed type's data is deleted.
        $keptplacementtypeid = $DB->get_field('lti_placement_type', 'id', ['type' => 'fake_fullfeatured:myfirstplacementtype']);
        $keptplacement = $ltigenerator->create_tool_placements(['toolid' => 102, 'placementtypeid' => $keptplacementtypeid]);
        $ltigenerator->create_placement_status_in_context($keptplacement->id, placement_status::ENABLED, SYSCONTEXTID);

        $this->assertEquals(1, $DB->count_records(
            'lti_placement_type',
            ['component' => 'fake_fullfeatured', 'type' => 'fake_fullfeatured:thisonetobedeleted']
        ));
        $this->assertEquals(1, $DB->count_records('lti_placement', ['toolid' => 101]));

        // The placement type and any placements using it should have been deleted.
        placements_manager::update_placement_types('fake_fullfeatured');
        $this->assertdebuggingcalledcount(2, [
            "Invalid placement type name 'fake/fullfeatured_invalidplacementtypestring'. Should be of the format: " .
            "'frankenstyle_component:placementname'. Loading of this placement type has been skipped.",
            "Invalid placement type name 'core_ltix:placementtypestring' for component 'fake_fullfeatured'. The component prefix " .
            "must match the component providing the placement. Loading of this placement type has been skipped.",
        ]);
        $placementtypes = $DB->get_records_menu('lti_placement_type', ['component' => 'fake_fullfeatured']);
        $this->assertCount(3, $placementtypes);
        $this->assertContains('fake_fullfeatured:myfirstplacementtype', $placementtypes);
        $this->assertContains('fake_fullfeatured:anotherplacementtype', $placementtypes);
        $this->assertContains('fake_fullfeatured:thirdplacementtype', $placementtypes);
        $this->assertEquals(0, $DB->count_records(
            'lti_placement_type',
            ['component' => 'fake_fullfeatured', 'type' => 'fake_fullfeatured:thisonetobedeleted']
        ));
        $this->assertEquals(0, $DB->count_records('lti_placement', ['toolid' => 101]));
        $this->assertEquals(0, $DB->count_records('lti_placement_config', ['placementid' => $placement->id]));
        $this->assertEquals(0, $DB->count_records('lti_placement_status', ['placementid' => $placement->id]));
        $this->assertEquals(1, $DB->count_records('lti_placement', ['id' => $keptplacement->id]));
        $this->assertEquals(1, $DB->count_records('lti_placement_config', ['placementid' => $keptplacement->id]));
        $this->assertEquals(1, $DB->count_records('lti_placement_status', ['placementid' => $keptplacement->id]));
    }

    /**
     * Test that 'moodle', as passed by core install and upgrade, is treated as 'core'.
     *
     * Core declares no placement types, so a stale type registered against 'core' is removed.
     *
     * @return void
     */
    public function test_update_placement_types_moodle_is_core(): void {
        global $DB;
        $this->resetAfterTest();

        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        $ltigenerator->create_placement_type(['component' => 'core', 'placementtype' => 'core:removedplacement']);

        placements_manager::update_placement_types('moodle');

        $this->assertFalse($DB->record_exists('lti_placement_type', ['type' => 'core:removedplacement']));
    }

    /**
     * Test that placement types are registered when a component is installed or upgraded.
     *
     * @return void
     */
    public function test_upgrade_component_updated_registers_placement_types(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        $this->resetAfterTest();

        $DB->delete_records('lti_placement_type', ['component' => 'mod_lti']);

        upgrade_component_updated('mod_lti');
        upgrade_component_updated('mod_lti');

        $this->assertEquals(
            ['mod_lti:activityplacement'],
            array_values($DB->get_records_menu('lti_placement_type', ['component' => 'mod_lti'], '', 'id, type'))
        );
    }

    /**
     * Test that uninstalling a plugin removes its placement types and all of the data hanging off them.
     *
     * @return void
     */
    public function test_uninstall_plugin_deletes_placement_data(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();

        // The plugin has no files on disk, which also covers the removal of a plugin that is missing.
        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        $type = $ltigenerator->create_placement_type(['component' => 'local_gone', 'placementtype' => 'local_gone:placement']);
        $placement = $ltigenerator->create_tool_placements(['toolid' => 101, 'placementtypeid' => $type->id]);
        $ltigenerator->create_placement_status_in_context($placement->id, placement_status::ENABLED, SYSCONTEXTID);

        ob_start();
        uninstall_plugin('local', 'gone');
        ob_end_clean();

        $this->assertFalse($DB->record_exists('lti_placement_type', ['component' => 'local_gone']));
        $this->assertFalse($DB->record_exists('lti_placement', ['id' => $placement->id]));
        $this->assertFalse($DB->record_exists('lti_placement_config', ['placementid' => $placement->id]));
        $this->assertFalse($DB->record_exists('lti_placement_status', ['placementid' => $placement->id]));
        // Other components are unaffected.
        $this->assertTrue($DB->record_exists('lti_placement_type', ['type' => 'mod_lti:activityplacement']));
    }

    /**
     * Test that the handlers are cached, that the cache is used and that updating placement types discards them.
     *
     * @return void
     */
    public function test_placement_type_handlers_cache(): void {
        $this->resetAfterTest();
        $cache = \cache::make('core', 'ltix_placementtype_handlers');

        // Start from a clean state, as other tests may have loaded the handlers already.
        placements_manager::update_placement_types('mod_lti');
        $this->assertFalse($cache->get('handlers'));

        $instance = placements_manager::get_instance();
        $this->assertSame($instance, placements_manager::get_instance());
        $this->assertEquals(
            ['handler' => activityplacement::class, 'component' => 'mod_lti'],
            $cache->get('handlers')['mod_lti:activityplacement']
        );

        // Updating discards both the instance and the cache entry.
        placements_manager::update_placement_types('mod_lti');
        $this->assertFalse($cache->get('handlers'));

        // A new instance reads from the cache, rather than from disk.
        $cache->set('handlers', [
            'mod_lti:cachedonly' => ['handler' => activityplacement::class, 'component' => 'mod_lti'],
        ]);
        $this->assertNotSame($instance, placements_manager::get_instance());
        $this->assertInstanceOf(
            activityplacement::class,
            placements_manager::get_instance()->get_deeplinking_placement_instance('mod_lti:cachedonly')
        );

        // Leave no trace of the fake entry for later tests.
        placements_manager::update_placement_types('mod_lti');
    }

    /**
     * Test updating the placementtype strings for a deprecated component, in which case type loading is prevented.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    public function test_update_placement_types_deprecated_component(): void {
        $this->resetAfterTest();
        global $CFG, $DB;

        // Using a DEPRECATED fake plugin mock, verify the lti placement types are NOT registered.
        // See: lib/tests/fixtures/fakeplugins/fake/fullfeatured/db/lti.php, where placementtypes + handlers are defined.
        $this->add_mocked_plugintype('fake', "{$CFG->dirroot}/lib/tests/fixtures/fakeplugins/fake", true);
        $this->add_mocked_plugin('fake', 'fullfeatured', "{$CFG->dirroot}/lib/tests/fixtures/fakeplugins/fake/fullfeatured");

        placements_manager::update_placement_types('fake_fullfeatured');
        $this->assertDebuggingCalled("Skipping LTI placement type loading for component 'fake_fullfeatured'. " .
            "This component is in deprecation.");
        $this->assertEquals(0, $DB->count_records('lti_placement_type', ['component' => 'fake_fullfeatured']));
    }

    /**
     * Test fetching a deep linking placements component implementation.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    public function test_get_deeplinking_placement_handler(): void {
        $this->resetAfterTest();
        global $CFG;

        // Deep mock a fake plugin with lti placement stubs.
        $this->add_full_mocked_plugintype('fake', 'public/lib/tests/fixtures/fakeplugins/fake');
        $this->add_mocked_plugin('fake', 'fullfeatured', "{$CFG->dirroot}/lib/tests/fixtures/fakeplugins/fake/fullfeatured");
        placements_manager::update_placement_types('fake_fullfeatured');

        // See: lib/tests/fixtures/fakeplugins/fake/fullfeatured/db/lti.php, which provides two invalid placement registrations.
        // 1. incorrectly formatted string. Must match "component:name".
        // 2. correctly formatted string, but with invalid (mismatched) component.
        $this->assertdebuggingcalledcount(2, [
            "Invalid placement type name 'fake/fullfeatured_invalidplacementtypestring'. Should be of the format: " .
            "'frankenstyle_component:placementname'. Loading of this placement type has been skipped.",
            "Invalid placement type name 'core_ltix:placementtypestring' for component 'fake_fullfeatured'. The component prefix " .
            "must match the component providing the placement. Loading of this placement type has been skipped.",
        ]);

        // Expect an instance of deeplinking_placement_handler.
        $placementinstance = placements_manager::get_instance()
            ->get_deeplinking_placement_instance('fake_fullfeatured:myfirstplacementtype');
        $this->assertdebuggingcalledcount(2, [
            "Invalid placement type name 'fake/fullfeatured_invalidplacementtypestring'. Should be of the format: " .
            "'frankenstyle_component:placementname'. Loading of this placement type has been skipped.",
            "Invalid placement type name 'core_ltix:placementtypestring' for component 'fake_fullfeatured'. The component prefix " .
            "must match the component providing the placement. Loading of this placement type has been skipped.",
        ]);
        $this->assertInstanceOf(\core_ltix\local\placement\deeplinking_placement_handler::class, $placementinstance);
        $this->assertEquals('fake_fullfeatured\lti\placement\myfirstplacementtype', get_class($placementinstance));

        // Verify an exception is thrown when an invalid placement type string is used.
        try {
            placements_manager::get_instance()->get_deeplinking_placement_instance('fake_fullfeatured:THIS:ISINVALID');
            $this->fail('Exception expected for invalid placement type string.');
        } catch (\coding_exception $e) {
            $this->assertMatchesRegularExpression('/.*Invalid placement type.*/', $e->getMessage());
        }

        // Verify an exception is thrown when an implementation of deeplinking_placement cannot be found.
        try {
            placements_manager::get_instance()->get_deeplinking_placement_instance('fake_fullfeatured:not_a_class_name');
            $this->fail('Exception expected when placement is not implemented.');
        } catch (\Exception $e) {
            $this->assertEquals('codingerror', $e->errorcode);
        }

        // Verify a type error is seen, if the implementor returns the wrong type for the implementation.
        try {
            placements_manager::get_instance()->get_deeplinking_placement_instance('fake_fullfeatured:thirdplacementtype');
            $this->fail('Exception expected when placement is the wrong type.');
        } catch (\Exception $e) {
            $this->assertEquals('codingerror', $e->errorcode);
        }
    }

    /**
     * Test is_valid_placement_type().
     *
     * @param string $placementtype The placement type to check.
     * @param string $component The name of the component.
     * @param bool $isinsystem Whether the placement type is supported by the system.
     * @param bool $expected The expected result.
     * @return void
     */
    #[DataProvider('is_valid_placement_type_provider')]
    public function test_is_valid_placement_type(
        string $placementtype,
        string $component,
        bool $isinsystem,
        bool $expected
    ): void {

        if ($isinsystem) {
            $this->resetAfterTest();
            $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
            $ltigenerator->create_placement_type(['component' => $component, 'placementtype' => $placementtype]);
        }

        $this->assertEquals($expected, placements_manager::is_valid_placement_type($placementtype));
    }

    /**
     * Data provider for test_is_valid_placement_type().
     *
     * @return array
     */
    public static function is_valid_placement_type_provider(): array {
        return [
            'Valid placement type string format (frankenstyle component), supported by the system' => [
                'placementtype' => 'core_ltix:cat',
                'component' => 'core_ltix',
                'isinsystem' => true,
                'expected' => true,
            ],
            'Valid placement type string format (core component), supported by the system' => [
                'placementtype' => 'core:cat',
                'component' => 'core',
                'isinsystem' => true,
                'expected' => true,
            ],
            'Valid placement type string format (underscore and numbers), supported by the system' => [
                'placementtype' => 'core:cat_dog09',
                'component' => 'core',
                'isinsystem' => true,
                'expected' => true,
            ],
            'Valid placement type string format (underscore and numbers), not supported by the system' => [
                'placementtype' => 'core_ltix:unsupported',
                'component' => 'core_ltix',
                'isinsystem' => false,
                'expected' => false,
            ],
            'Invalid placement type string format (missing delimiter and placement string), not supported by the system ' => [
                'placementtype' => 'core_ltix',
                'component' => 'core_ltix',
                'isinsystem' => false,
                'expected' => false,
            ],
            // NOTE: The following test scenarios are not real-world cases, but are used solely for testing purposes.
            // An invalid placement type string format would never be supported by the system in practice.
            'Invalid placement type string format (missing delimiter and placement string), supported by the system' => [
                'placementtype' => 'core_ltix',
                'component' => 'core_ltix',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (invalid component name), supported by the system' => [
                'placementtype' => 'x_z:y',
                'component' => 'x_z',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (empty placement string), supported by the system' => [
                'placementtype' => 'core_ltix:',
                'component' => 'core_ltix',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (invalid delimiter), supported by the system' => [
                'placementtype' => 'core_ltix/cat',
                'component' => 'core_ltix',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (too many colons), supported by the system' => [
                'placementtype' => 'core::cat',
                'component' => 'core',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (too many colons and components), supported by the system' => [
                'placementtype' => 'core:ltix:cat',
                'component' => 'core',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (leading colon), supported by the system' => [
                'placementtype' => ':cat',
                'component' => '',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (slash in placement string), supported by the system' => [
                'placementtype' => 'core:cat/dog',
                'component' => 'core',
                'isinsystem' => true,
                'expected' => false,
            ],
            'Invalid placement type string format (uppercase in placement string), supported by the system' => [
                'placementtype' => 'core:Cat',
                'component' => 'core',
                'isinsystem' => true,
                'expected' => false,
            ],
        ];
    }
}
