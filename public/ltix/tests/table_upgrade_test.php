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
        global $DB;

        // Leave the tables as the install file defines them.
        $dbman = $DB->get_manager();
        foreach (['ltiservice_gradebookservices', 'tmp_ltiservice_gradebookservices'] as $name) {
            if ($dbman->table_exists($name)) {
                $dbman->drop_table(new \xmldb_table($name));
            }
        }
        upgrade_helper::create_missing_tables();
        upgrade_helper::make_toolproxyid_nullable();
        upgrade_helper::move_submissions_to_resource_links();
        upgrade_helper::move_tool_settings_to_resource_links();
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
     * Give lti_submission the 5.3 shape: ltiid and its index, with no ltiresourcelinkid.
     */
    private function make_submission_table_5_3_shape(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_submission');
        $DB->delete_records('lti_submission');

        $dbman->drop_index($table, new \xmldb_index('ltiresourcelinkid', XMLDB_INDEX_NOTUNIQUE, ['ltiresourcelinkid']));
        $linkfield = new \xmldb_field('ltiresourcelinkid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        $dbman->drop_field($table, $linkfield);
        $dbman->add_field($table, new \xmldb_field('ltiid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'id'));
        $dbman->add_index($table, new \xmldb_index('ltiid', XMLDB_INDEX_NOTUNIQUE, ['ltiid']));
    }

    /**
     * Insert a submission of the old shape.
     *
     * @param int $ltiid The id of the activity.
     * @param int $userid The user.
     * @return int The id of the submission.
     */
    private function insert_old_submission(int $ltiid, int $userid): int {
        global $DB;

        return $DB->insert_record('lti_submission', [
            'ltiid' => $ltiid, 'userid' => $userid, 'datesubmitted' => 1, 'dateupdated' => 1, 'gradepercent' => 50,
            'originalgrade' => 50, 'launchid' => 1, 'state' => 1,
        ]);
    }

    /**
     * Submissions move to the link of their activity, found through the course module, not through the activity id.
     */
    public function test_submissions_move_to_the_link_of_their_activity(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $first = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $this->typeid]);
        $second = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $this->typeid]);
        // Make each link id differ from its activity id, as links created after the backfill do.
        $links = [];
        foreach ([$first, $second] as $lti) {
            $linkid = $DB->get_field('lti_resource_link', 'id', ['itemid' => $lti->cmid, 'component' => 'mod_lti']);
            $newid = $lti->id + 5000;
            $DB->set_field('lti_resource_link', 'id', $newid, ['id' => $linkid]);
            $links[$lti->id] = $newid;
        }

        $this->make_submission_table_5_3_shape();
        $firstsubmission = $this->insert_old_submission($first->id, $user->id);
        $secondsubmission = $this->insert_old_submission($second->id, $user->id);
        // A submission of an activity that no longer exists.
        $orphan = $this->insert_old_submission($second->id + 777, $user->id);

        upgrade_helper::move_submissions_to_resource_links();

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_submission');
        $this->assertFalse($dbman->field_exists($table, new \xmldb_field('ltiid')));
        $this->assertTrue($dbman->field_exists($table, new \xmldb_field('ltiresourcelinkid')));
        $index = new \xmldb_index('ltiresourcelinkid', XMLDB_INDEX_NOTUNIQUE, ['ltiresourcelinkid']);
        $this->assertTrue($dbman->index_exists($table, $index));
        $firstlinkid = $DB->get_field('lti_submission', 'ltiresourcelinkid', ['id' => $firstsubmission]);
        $secondlinkid = $DB->get_field('lti_submission', 'ltiresourcelinkid', ['id' => $secondsubmission]);
        $this->assertEquals($links[$first->id], $firstlinkid);
        $this->assertEquals($links[$second->id], $secondlinkid);
        $this->assertFalse($DB->record_exists('lti_submission', ['id' => $orphan]));
        // The temporary default of the new field is gone, as in the install file.
        $this->assertFalse($DB->get_columns('lti_submission')['ltiresourcelinkid']->has_default);

        // Running the step again changes nothing.
        $before = $DB->get_records('lti_submission', null, 'id');
        upgrade_helper::move_submissions_to_resource_links();
        $this->assertEquals($before, $DB->get_records('lti_submission', null, 'id'));
    }

    /**
     * On an upgrade from 5.3 the links do not exist when the core step runs, so mod_lti creates them and then moves the
     * submissions.
     */
    public function test_submissions_move_after_the_links_are_created(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $this->typeid]);
        $DB->delete_records('lti_resource_link');

        $this->make_submission_table_5_3_shape();
        $submissionid = $this->insert_old_submission($lti->id, $user->id);
        // The core step only adds the field, and leaves the submission alone.
        upgrade_helper::add_submission_resource_link_field();
        $this->assertTrue($DB->record_exists('lti_submission', ['id' => $submissionid]));

        mod_lti_create_resource_links();
        upgrade_helper::move_submissions_to_resource_links();

        $link = $DB->get_record('lti_resource_link', ['component' => 'mod_lti', 'itemid' => $lti->cmid], '*', MUST_EXIST);
        $this->assertEquals($link->id, $DB->get_field('lti_submission', 'ltiresourcelinkid', ['id' => $submissionid]));
    }

    /**
     * The core step only adds the field, as the links are created by the later mod_lti step.
     */
    public function test_add_the_field_alone_keeps_the_old_field_and_its_rows(): void {
        global $DB;

        $this->make_submission_table_5_3_shape();
        $this->insert_old_submission(5, 2);

        upgrade_helper::add_submission_resource_link_field();
        // Adding it twice is safe.
        upgrade_helper::add_submission_resource_link_field();

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_submission');
        $this->assertTrue($dbman->field_exists($table, new \xmldb_field('ltiid')));
        $this->assertTrue($dbman->field_exists($table, new \xmldb_field('ltiresourcelinkid')));
        $record = $DB->get_record('lti_submission', [], '*', MUST_EXIST);
        $this->assertEquals(5, $record->ltiid);
        $this->assertEquals(0, $record->ltiresourcelinkid);
    }

    /**
     * The core step leaves the move to mod_lti only when mod_lti is installed, not when its code is on disk.
     */
    public function test_mod_lti_is_installed_follows_the_installed_version(): void {
        $this->resetAfterTest();

        set_config('version', 2026121600, 'mod_lti');
        $this->assertTrue(upgrade_helper::mod_lti_is_installed());

        unset_config('version', 'mod_lti');
        $this->assertFalse(upgrade_helper::mod_lti_is_installed());
    }

    /**
     * When mod_lti is not installed no later step moves the submissions, so the core step must finish the move and leave no
     * ltiid for the next insert to fail on.
     */
    public function test_core_step_finishes_the_move_when_mod_lti_is_not_installed(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->make_submission_table_5_3_shape();
        $this->insert_old_submission(5, $user->id);

        unset_config('version', 'mod_lti');
        // The same calls as the core upgrade step.
        upgrade_helper::add_submission_resource_link_field();
        if (!upgrade_helper::mod_lti_is_installed()) {
            upgrade_helper::move_submissions_to_resource_links();
        }

        $this->assertFalse($DB->get_manager()->field_exists('lti_submission', new \xmldb_field('ltiid')));
        $this->assertSame(0, $DB->count_records('lti_submission'));
        $this->assertFalse($DB->get_columns('lti_submission')['ltiresourcelinkid']->has_default);
        // A new submission can be inserted.
        $DB->insert_record('lti_submission', [
            'ltiresourcelinkid' => 9, 'userid' => $user->id, 'datesubmitted' => 1, 'dateupdated' => 1, 'gradepercent' => 0,
            'originalgrade' => 0, 'launchid' => 1, 'state' => 1,
        ]);
    }

    public function test_submission_core_upgrade_step_is_wired_to_the_helper(): void {
        global $CFG;

        $upgrade = file_get_contents($CFG->dirroot . '/lib/db/upgrade.php');
        $version = '2026121600.01';
        $this->assertMatchesRegularExpression(
            '/if \(\$oldversion < ' . preg_quote($version, '/') . '\) \{.*?upgrade_helper::add_submission_resource_link_field\(\);'
                . '.*?upgrade_main_savepoint\(true, ' . preg_quote($version, '/') . '\);/s',
            $upgrade,
        );
    }

    /**
     * Give lti_tool_settings the 5.3 shape: coursemoduleid and its foreign key, with no resourcelinkid.
     */
    private function make_tool_settings_table_5_3_shape(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_tool_settings');
        $dbman->drop_key($table, new \xmldb_key(
            'resourcelinkid',
            XMLDB_KEY_FOREIGN,
            ['resourcelinkid'],
            'lti_resource_link',
            ['id']
        ));
        $dbman->drop_field($table, new \xmldb_field('resourcelinkid'));
        $dbman->add_field($table, new \xmldb_field('coursemoduleid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'course'));
        $dbman->add_key($table, new \xmldb_key('coursemodule', XMLDB_KEY_FOREIGN, ['coursemoduleid'], 'lti', ['id']));
    }

    /**
     * Insert tool settings of the old shape.
     *
     * @param int|null $courseid The course, or null for site settings.
     * @param int|null $activityid The id of the activity, or null for site and course settings.
     * @return int The id of the settings.
     */
    private function insert_old_tool_settings(?int $courseid, ?int $activityid): int {
        global $DB;

        return $DB->insert_record('lti_tool_settings', [
            'typeid' => $this->typeid, 'course' => $courseid, 'coursemoduleid' => $activityid, 'settings' => '[]',
            'timecreated' => 1, 'timemodified' => 1,
        ]);
    }

    /**
     * Link settings move to the link of their activity, and those with no link do not become course settings.
     */
    public function test_tool_settings_move_to_the_link_of_their_activity(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $first = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $this->typeid]);
        $second = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $this->typeid]);
        // Swap the link ids, so that copying the activity id would point each setting at the other link.
        $links = [];
        foreach ([[$first, $second->id + 5000], [$second, $first->id + 5000]] as [$lti, $newid]) {
            $DB->set_field('lti_resource_link', 'id', $newid, ['itemid' => $lti->cmid, 'component' => 'mod_lti']);
            $links[$lti->id] = $newid;
        }

        $this->make_tool_settings_table_5_3_shape();
        $site = $this->insert_old_tool_settings(null, null);
        $coursesetting = $this->insert_old_tool_settings($course->id, null);
        $firstsetting = $this->insert_old_tool_settings($course->id, $first->id);
        $secondsetting = $this->insert_old_tool_settings($course->id, $second->id);
        // Settings of an activity that no longer exists, and settings whose activity is in another course.
        $this->insert_old_tool_settings($course->id, $second->id + 777);
        $this->insert_old_tool_settings($othercourse->id, $first->id);

        upgrade_helper::move_tool_settings_to_resource_links();

        $expected = [
            $site => null,
            $coursesetting => null,
            $firstsetting => $links[$first->id],
            $secondsetting => $links[$second->id],
        ];
        $this->assertEquals($expected, $DB->get_records_menu('lti_tool_settings', null, 'id', 'id, resourcelinkid'));
        $this->assertTrue($DB->record_exists_select(
            'upgrade_log',
            $DB->sql_like('info', ':info'),
            ['info' => 'Deleted 2 LTI tool settings%']
        ));

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_tool_settings');
        $this->assertFalse($dbman->field_exists($table, new \xmldb_field('coursemoduleid')));
        $index = new \xmldb_index('resourcelinkid', XMLDB_INDEX_NOTUNIQUE, ['resourcelinkid']);
        $this->assertTrue($dbman->index_exists($table, $index));

        // Running the step again changes nothing.
        upgrade_helper::move_tool_settings_to_resource_links();
        $this->assertEquals($expected, $DB->get_records_menu('lti_tool_settings', null, 'id', 'id, resourcelinkid'));
    }

    /**
     * On an upgrade from 5.3 the core step only adds the field, then mod_lti creates the links and moves the settings.
     */
    public function test_tool_settings_move_after_the_links_are_created(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/lti/db/upgrade.php');

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $this->typeid]);
        $DB->delete_records('lti_resource_link');
        $this->make_tool_settings_table_5_3_shape();
        $settingid = $this->insert_old_tool_settings($course->id, $lti->id);

        // Adding the field twice is safe.
        upgrade_helper::add_tool_settings_resource_link_field();
        upgrade_helper::add_tool_settings_resource_link_field();
        $record = $DB->get_record('lti_tool_settings', ['id' => $settingid], '*', MUST_EXIST);
        $this->assertEquals($lti->id, $record->coursemoduleid);
        $this->assertNull($record->resourcelinkid);

        set_config('version', 2026121601, 'mod_lti');
        $this->assertTrue(xmldb_lti_upgrade(2026121601));

        $linkid = $DB->get_field('lti_resource_link', 'id', ['component' => 'mod_lti', 'itemid' => $lti->cmid], MUST_EXIST);
        $this->assertEquals($linkid, $DB->get_field('lti_tool_settings', 'resourcelinkid', ['id' => $settingid]));
    }

    public function test_tool_settings_core_upgrade_step_is_wired_to_the_helper(): void {
        global $CFG;

        $upgrade = file_get_contents($CFG->dirroot . '/lib/db/upgrade.php');
        $version = '2026121600.02';
        $this->assertMatchesRegularExpression(
            '/if \(\$oldversion < ' . preg_quote($version, '/') . '\) \{'
                . '.*?upgrade_helper::add_tool_settings_resource_link_field\(\);'
                . '.*?mod_lti_is_installed\(\).*?upgrade_helper::move_tool_settings_to_resource_links\(\);'
                . '.*?upgrade_main_savepoint\(true, ' . preg_quote($version, '/') . '\);/s',
            $upgrade,
        );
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

    /**
     * Create a table with the structure of ltiservice_gradebookservices, as the old plugin defined it.
     *
     * @param string $name The table name.
     */
    private function create_gradebookservices_table(string $name): void {
        global $DB;

        $table = new \xmldb_table($name);
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('gradeitemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('toolproxyid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('typeid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('baseurl', XMLDB_TYPE_TEXT);
        $table->add_field('ltilinkid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('resourceid', XMLDB_TYPE_CHAR, '512');
        $table->add_field('tag', XMLDB_TYPE_CHAR, '255');
        $table->add_field('subreviewurl', XMLDB_TYPE_TEXT);
        $table->add_field('subreviewparams', XMLDB_TYPE_TEXT);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $DB->get_manager()->create_table($table);
    }

    /**
     * Insert a line item row with the given id into a gradebookservices table.
     *
     * @param string $table The table name.
     * @param int $id The row id.
     * @param int $typeid The tool type id.
     */
    private function insert_line_item(string $table, int $id, int $typeid): void {
        global $DB;

        $DB->import_record($table, (object) [
            'id' => $id,
            'gradeitemid' => 100 + $id,
            'courseid' => 1,
            'toolproxyid' => null,
            'typeid' => $typeid,
            'baseurl' => 'https://tool.example.com/lineitem/' . $id,
            'ltilinkid' => 5,
            'resourceid' => 'res' . $id,
            'tag' => 'tag' . $id,
            'subreviewurl' => null,
            'subreviewparams' => null,
        ]);
    }

    public function test_rename_gradebookservices_table(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $this->create_gradebookservices_table('ltiservice_gradebookservices');
        $this->insert_line_item('ltiservice_gradebookservices', 7, $this->typeid);

        upgrade_helper::rename_gradebookservices_table();

        $this->assertFalse($dbman->table_exists('ltiservice_gradebookservices'));
        $this->assertTrue($dbman->table_exists('tmp_ltiservice_gradebookservices'));
        $this->assertEquals([7], array_keys($DB->get_records('tmp_ltiservice_gradebookservices')));

        // A second run, or a site that never had the old table, changes nothing.
        upgrade_helper::rename_gradebookservices_table();
        $this->assertEquals([7], array_keys($DB->get_records('tmp_ltiservice_gradebookservices')));
    }

    public function test_rename_gradebookservices_table_without_the_old_table(): void {
        global $DB;

        upgrade_helper::rename_gradebookservices_table();

        $this->assertFalse($DB->get_manager()->table_exists('tmp_ltiservice_gradebookservices'));
    }

    public function test_renamed_gradebookservices_table_is_copied_by_the_install(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/ltix/service/gradebookservices/db/install.php');

        $this->create_gradebookservices_table('ltiservice_gradebookservices');
        $this->insert_line_item('ltiservice_gradebookservices', 7, $this->typeid);
        $this->insert_line_item('ltiservice_gradebookservices', 9, $this->missingtypeid);

        // The core upgrade renames the table, then the install of the new plugin copies the rows.
        upgrade_helper::rename_gradebookservices_table();
        $this->assertTrue(xmldb_ltixservice_gradebookservices_install());

        $this->assertEquals([7], array_keys($DB->get_records('ltixservice_gradebookservices')));
        $this->assertFalse($DB->get_manager()->table_exists('tmp_ltiservice_gradebookservices'));
    }

    public function test_rename_gradesynchronization_setting(): void {
        global $DB;

        $config = fn(string $name, string $value) => $DB->insert_record('lti_types_config', [
            'typeid' => $this->typeid, 'name' => $name, 'value' => $value,
        ]);
        $config('ltiservice_gradesynchronization', '2');
        $config('ltixservice_memberships', '1');
        $config('ltiservice_other', '5');

        upgrade_helper::rename_gradesynchronization_setting();

        $names = $DB->get_records_menu('lti_types_config', ['typeid' => $this->typeid], '', 'name, value');
        $this->assertSame('2', $names['ltixservice_gradesynchronization']);
        $this->assertArrayNotHasKey('ltiservice_gradesynchronization', $names);
        // Other settings are not touched.
        $this->assertSame('1', $names['ltixservice_memberships']);
        $this->assertSame('5', $names['ltiservice_other']);
    }

    public function test_gradebookservices_core_upgrade_step_is_wired_to_the_helper(): void {
        global $CFG;

        $upgrade = file_get_contents($CFG->dirroot . '/lib/db/upgrade.php');
        $version = '2026120300.06';
        $this->assertMatchesRegularExpression(
            '/if \(\$oldversion < ' . preg_quote($version, '/') . '\) \{.*?upgrade_helper::rename_gradebookservices_table\(\);'
                . '.*?uninstall_plugin\(\'ltiservice\', \'gradebookservices\'\);'
                . '.*?upgrade_helper::rename_gradesynchronization_setting\(\);'
                . '.*?upgrade_main_savepoint\(true, ' . preg_quote($version, '/') . '\);/s',
            $upgrade,
        );
    }

    public function test_uninstalling_mod_lti_deletes_the_activity_data_and_keeps_the_site_data(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/uninstall.php');

        $this->assertFileExists($CFG->dirroot . '/mod/lti/db/uninstall.php');

        $course = $this->getDataGenerator()->create_course();
        $now = time();

        // Site and course level rows that must stay.
        $proxyid = $DB->insert_record('lti_tool_proxies', [
            'name' => 'Proxy', 'state' => 1, 'capabilityoffered' => '', 'serviceoffered' => '', 'createdby' => 2,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $this->insert_rows($this->typeid, $proxyid);
        $courselevelsettingid = $DB->insert_record('lti_tool_settings', [
            'typeid' => $this->typeid, 'course' => $course->id, 'settings' => '[]', 'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $courselineitemid = $DB->insert_record('ltixservice_gradebookservices', [
            'gradeitemid' => 1, 'courseid' => $course->id, 'typeid' => $this->typeid, 'tag' => 'course',
        ]);
        $DB->insert_record('lti_types_categories', ['typeid' => $this->typeid, 'categoryid' => $course->category]);
        $typesconfigcount = $DB->count_records('lti_types_config');
        $this->assertGreaterThan(0, $typesconfigcount);

        // Activity owned rows that must go.
        $link = \core_ltix\local\placement\service\resource_link_manager::create_resource_link(
            'mod_lti',
            'mod_lti:activityplacement',
            \core\context\course::instance($course->id),
            $this->typeid,
            5,
            'https://example.com/launch',
            'Activity'
        );
        $DB->insert_record('lti_submission', [
            'ltiresourcelinkid' => $link->get('id'), 'userid' => 2, 'datesubmitted' => $now, 'dateupdated' => $now,
            'gradepercent' => 0, 'originalgrade' => 0, 'launchid' => 1, 'state' => 1,
        ]);
        $DB->insert_record('lti_tool_settings', [
            'typeid' => $this->typeid, 'course' => $course->id, 'resourcelinkid' => $link->get('id'), 'settings' => '[]',
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $DB->insert_record('ltixservice_gradebookservices', [
            'gradeitemid' => 2, 'courseid' => $course->id, 'typeid' => $this->typeid, 'ltilinkid' => 5, 'tag' => 'activity',
        ]);

        $this->assertTrue(xmldb_lti_uninstall());

        // The activity owned rows are gone.
        $this->assertEquals(0, $DB->count_records('lti_submission'));
        $this->assertEquals(0, $DB->count_records_select('lti_tool_settings', 'resourcelinkid > 0'));
        $this->assertEquals(0, $DB->count_records_select('ltixservice_gradebookservices', 'ltilinkid > 0'));

        // The site and course level rows stay, and so do the tables.
        $dbman = $DB->get_manager();
        foreach (upgrade_helper::TABLES as $name) {
            $this->assertTrue($dbman->table_exists($name), $name);
        }
        $this->assertEquals(1, $DB->count_records('lti_types', ['id' => $this->typeid]));
        $this->assertEquals($typesconfigcount, $DB->count_records('lti_types_config'));
        $this->assertEquals(1, $DB->count_records('lti_tool_proxies', ['id' => $proxyid]));
        $this->assertEquals(1, $DB->count_records('lti_access_tokens', ['typeid' => $this->typeid]));
        $this->assertEquals(1, $DB->count_records('lti_coursevisible', ['typeid' => $this->typeid]));
        $this->assertEquals(1, $DB->count_records('lti_types_categories', ['typeid' => $this->typeid]));
        $this->assertEquals(1, $DB->count_records('lti_tool_settings', ['typeid' => $this->typeid, 'resourcelinkid' => null,
            'course' => null]));
        $this->assertTrue($DB->record_exists('lti_tool_settings', ['id' => $courselevelsettingid]));
        $this->assertTrue($DB->record_exists('ltixservice_gradebookservices', ['id' => $courselineitemid]));
    }
}
