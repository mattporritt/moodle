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

namespace core_ltix;

use core_ltix\local\upgrade_helper;

/**
 * Tests for the upgrade code of the LTI tables that moved to core_ltix.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(upgrade_helper::class)]
final class table_upgrade_test extends \advanced_testcase {
    /** @var int Id of a tool type that exists. */
    private int $typeid;

    /** @var int Id of a tool type that does not exist. */
    private int $missingtypeid;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $this->resetAfterTest();
        // The tests change the table structure, which a transaction cannot roll back.
        $this->preventResetByRollback();

        $this->typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Upgrade test tool',
            'baseurl' => 'https://example.com/tool',
        ]);
        $this->missingtypeid = $this->typeid + 1000;
    }

    #[\Override]
    protected function tearDown(): void {
        // Leave the tables as the install file defines them.
        upgrade_helper::create_missing_tables();
        upgrade_helper::make_toolproxyid_nullable();
        parent::tearDown();
    }

    /**
     * Give lti_tool_settings.toolproxyid the 5.3 shape: NOT NULL, with its foreign key.
     */
    private function make_toolproxyid_not_null(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_tool_settings');
        $key = new \xmldb_key('toolproxy', XMLDB_KEY_FOREIGN, ['toolproxyid'], 'lti_tool_proxies', ['id']);
        $field = new \xmldb_field('toolproxyid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'id');

        $dbman->drop_key($table, $key);
        $dbman->change_field_notnull($table, $field);
        $dbman->add_key($table, $key);
    }

    /**
     * Insert one row into each table that holds rows for a tool type.
     *
     * @param int $typeid The tool type id the rows point at.
     * @param int|null $toolproxyid The value for lti_tool_settings.toolproxyid.
     */
    private function insert_rows(int $typeid, ?int $toolproxyid): void {
        global $DB;

        $DB->insert_record('lti_coursevisible', ['typeid' => $typeid, 'courseid' => 1, 'coursevisible' => 1]);
        $DB->insert_record('lti_access_tokens', [
            'typeid' => $typeid, 'scope' => '[]', 'token' => 'token' . $typeid, 'validuntil' => 1, 'timecreated' => 1,
        ]);
        $DB->insert_record('lti_tool_settings', [
            'toolproxyid' => $toolproxyid, 'typeid' => $typeid, 'settings' => '[]', 'timecreated' => 1, 'timemodified' => 1,
        ]);
    }

    /**
     * Whether lti_tool_settings.toolproxyid is NOT NULL.
     *
     * @return bool
     */
    private function toolproxyid_is_not_null(): bool {
        global $DB;
        return (bool) $DB->get_columns('lti_tool_settings')['toolproxyid']->not_null;
    }

    /**
     * Whether the foreign key index on lti_tool_settings.toolproxyid exists.
     *
     * @return bool
     */
    private function toolproxy_index_exists(): bool {
        global $DB;
        return $DB->get_manager()->index_exists(
            new \xmldb_table('lti_tool_settings'),
            new \xmldb_index('toolproxy', XMLDB_INDEX_NOTUNIQUE, ['toolproxyid']),
        );
    }

    /**
     * Count the rows pointing at a tool type, across the three tables.
     *
     * @param int $typeid
     * @return int
     */
    private function count_rows(int $typeid): int {
        global $DB;
        return $DB->count_records('lti_coursevisible', ['typeid' => $typeid])
            + $DB->count_records('lti_access_tokens', ['typeid' => $typeid])
            + $DB->count_records('lti_tool_settings', ['typeid' => $typeid]);
    }

    public function test_delete_orphan_tool_rows(): void {
        global $DB;

        $this->insert_rows($this->typeid, 0);
        $this->insert_rows($this->missingtypeid, 0);
        // Rows with no tool type (typeid 0 or null) are not orphans.
        $DB->insert_record('lti_coursevisible', ['typeid' => 0, 'courseid' => 1, 'coursevisible' => 1]);
        $DB->insert_record('lti_tool_settings', [
            'toolproxyid' => 0, 'typeid' => null, 'settings' => '[]', 'timecreated' => 1, 'timemodified' => 1,
        ]);

        upgrade_helper::delete_orphan_tool_rows();

        $this->assertEquals(0, $this->count_rows($this->missingtypeid));
        $this->assertEquals(3, $this->count_rows($this->typeid));
        $this->assertEquals(1, $DB->count_records('lti_coursevisible', ['typeid' => 0]));
        $this->assertEquals(1, $DB->count_records_select('lti_tool_settings', 'typeid IS NULL'));
    }

    public function test_make_toolproxyid_nullable_from_53_shape(): void {
        global $DB;

        $this->make_toolproxyid_not_null();
        $this->assertTrue($this->toolproxyid_is_not_null());
        $DB->insert_record('lti_tool_settings', [
            'toolproxyid' => 0, 'typeid' => $this->typeid, 'settings' => '[]', 'timecreated' => 1, 'timemodified' => 1,
        ]);

        upgrade_helper::make_toolproxyid_nullable();

        $this->assertFalse($this->toolproxyid_is_not_null());
        $this->assertTrue($this->toolproxy_index_exists());
        $this->assertEquals(1, $DB->count_records('lti_tool_settings', ['typeid' => $this->typeid]));
        // A setting for an LTI 1 tool can now be stored without a tool proxy.
        $DB->insert_record('lti_tool_settings', [
            'toolproxyid' => null, 'typeid' => $this->typeid, 'settings' => '[]', 'timecreated' => 1, 'timemodified' => 1,
        ]);
        $this->assertEquals(2, $DB->count_records('lti_tool_settings', ['typeid' => $this->typeid]));
    }

    public function test_upgrade_helper_is_safe_on_a_site_that_already_has_the_changes(): void {
        $this->insert_rows($this->typeid, null);
        $this->assertFalse($this->toolproxyid_is_not_null());

        // Run twice: the second run is a site that has already been through the first.
        for ($i = 0; $i < 2; $i++) {
            upgrade_helper::delete_orphan_tool_rows();
            upgrade_helper::make_toolproxyid_nullable();
        }

        $this->assertFalse($this->toolproxyid_is_not_null());
        $this->assertTrue($this->toolproxy_index_exists());
        $this->assertEquals(3, $this->count_rows($this->typeid));
    }

    public function test_full_upgrade_from_53_shape(): void {
        $this->make_toolproxyid_not_null();
        $this->insert_rows($this->typeid, 0);
        $this->insert_rows($this->missingtypeid, 0);

        upgrade_helper::delete_orphan_tool_rows();
        upgrade_helper::make_toolproxyid_nullable();

        $this->assertEquals(0, $this->count_rows($this->missingtypeid));
        $this->assertEquals(3, $this->count_rows($this->typeid));
        $this->assertFalse($this->toolproxyid_is_not_null());
        $this->assertTrue($this->toolproxy_index_exists());
    }

    /**
     * Drop every table owned by core_ltix, as on a site where mod_lti was uninstalled before the tables moved.
     */
    private function drop_all_tables(): void {
        global $DB;

        $dbman = $DB->get_manager();
        foreach (array_reverse(upgrade_helper::TABLES) as $name) {
            $dbman->drop_table(new \xmldb_table($name));
        }
    }

    public function test_create_missing_tables(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $this->drop_all_tables();
        foreach (upgrade_helper::TABLES as $name) {
            $this->assertFalse($dbman->table_exists($name));
        }

        // The other steps must not fail when the tables are missing.
        upgrade_helper::delete_orphan_tool_rows();
        upgrade_helper::make_toolproxyid_nullable();

        upgrade_helper::create_missing_tables();

        foreach (upgrade_helper::TABLES as $name) {
            $this->assertTrue($dbman->table_exists($name), $name);
        }
        $this->assertFalse($this->toolproxyid_is_not_null());
        $this->assertTrue($this->toolproxy_index_exists());
    }

    public function test_create_missing_tables_keeps_existing_rows(): void {
        global $DB;

        $this->insert_rows($this->typeid, null);
        $typecount = $DB->count_records('lti_types');

        upgrade_helper::create_missing_tables();

        $this->assertEquals(3, $this->count_rows($this->typeid));
        $this->assertEquals($typecount, $DB->count_records('lti_types'));
    }

    public function test_mod_lti_steps_run_after_core_step(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/lti/db/upgrade.php');

        $this->make_toolproxyid_not_null();
        $this->insert_rows($this->typeid, 0);
        $this->insert_rows($this->missingtypeid, 0);

        // The core step runs first, then the mod_lti steps repeat the same changes.
        upgrade_helper::create_missing_tables();
        upgrade_helper::delete_orphan_tool_rows();
        upgrade_helper::make_toolproxyid_nullable();
        // The savepoints refuse to move a plugin version backwards, so start the plugin from before the steps.
        set_config('version', 2026110499, 'mod_lti');
        $this->assertTrue(xmldb_lti_upgrade(2026110499));

        $this->assertEquals(0, $this->count_rows($this->missingtypeid));
        $this->assertEquals(3, $this->count_rows($this->typeid));
        $this->assertFalse($this->toolproxyid_is_not_null());
        $this->assertTrue($this->toolproxy_index_exists());
    }

    public function test_core_upgrade_step_is_wired_to_the_helper(): void {
        global $CFG;

        $upgrade = file_get_contents($CFG->dirroot . '/lib/db/upgrade.php');
        $version = '2026120300.01';
        $this->assertMatchesRegularExpression(
            '/if \(\$oldversion < ' . preg_quote($version, '/') . '\) \{.*?upgrade_helper::create_missing_tables\(\);'
                . '.*?upgrade_helper::delete_orphan_tool_rows\(\);.*?upgrade_helper::make_toolproxyid_nullable\(\);'
                . '.*?upgrade_main_savepoint\(true, ' . preg_quote($version, '/') . '\);/s',
            $upgrade,
        );
    }

    public function test_uninstalling_mod_lti_removes_the_data_but_keeps_the_tables(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/uninstall.php');

        $this->insert_rows($this->typeid, null);
        $this->assertGreaterThan(0, $DB->count_records('lti_types'));

        $this->assertTrue(xmldb_lti_uninstall());

        $dbman = $DB->get_manager();
        foreach (upgrade_helper::TABLES as $name) {
            $this->assertTrue($dbman->table_exists($name), $name);
            $this->assertEquals(0, $DB->count_records($name), $name);
        }
    }
}
