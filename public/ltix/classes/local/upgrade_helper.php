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

namespace core_ltix\local;

/**
 * Upgrade code for the LTI tables that moved from mod_lti to core_ltix.
 *
 * Sites where mod_lti was uninstalled before upgrading do not have the tables, so they are created first.
 *
 * The same changes exist as mod_lti upgrade steps (2026110500 and 2026110700). Core upgrades run before plugin upgrades, so
 * the core step calls this first and every site ends in the same state whichever steps it has already run. Each method checks
 * the current state, so it is safe to run more than once.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upgrade_helper {
    /** @var string[] The tables owned by core_ltix, defined in lib/db/install.xml. */
    public const TABLES = [
        'lti_tool_proxies',
        'lti_types',
        'lti_types_config',
        'lti_tool_settings',
        'lti_submission',
        'lti_access_tokens',
        'lti_types_categories',
        'lti_coursevisible',
    ];

    /** @var string[] Tables that hold rows for a tool type (lti_types). */
    private const TOOL_TYPE_TABLES = ['lti_coursevisible', 'lti_access_tokens', 'lti_tool_settings'];

    /**
     * Create any of the core_ltix tables that do not exist.
     *
     * The tables used to belong to mod_lti, so a site where mod_lti was uninstalled before upgrading does not have them.
     * They are created from lib/db/install.xml, so the subsystem works whether or not mod_lti is installed.
     */
    public static function create_missing_tables(): void {
        global $CFG, $DB;

        $dbman = $DB->get_manager();
        $xmldbfile = new \xmldb_file($CFG->libdir . '/db/install.xml');
        $xmldbfile->loadXMLStructure();

        foreach (self::TABLES as $name) {
            $table = $xmldbfile->getStructure()->getTable($name);
            if ($table && !$dbman->table_exists($table)) {
                $dbman->create_table($table);
            }
        }
    }

    /**
     * Delete rows whose tool type no longer exists.
     *
     * Deleting a tool used to leave its rows behind in these tables.
     */
    public static function delete_orphan_tool_rows(): void {
        global $DB;

        $dbman = $DB->get_manager();
        foreach (self::TOOL_TYPE_TABLES as $table) {
            if (!$dbman->table_exists($table)) {
                continue;
            }
            $DB->execute("DELETE FROM {{$table}}
                                WHERE typeid > 0
                                  AND NOT EXISTS (SELECT 1 FROM {lti_types} t WHERE t.id = {{$table}}.typeid)");
        }
    }

    /**
     * Allow lti_tool_settings.toolproxyid to be null, as settings for LTI 1 tools have no tool proxy.
     */
    public static function make_toolproxyid_nullable(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $columns = $dbman->table_exists('lti_tool_settings') ? $DB->get_columns('lti_tool_settings') : [];
        if (!isset($columns['toolproxyid']) || !$columns['toolproxyid']->not_null) {
            return;
        }

        $table = new \xmldb_table('lti_tool_settings');
        $key = new \xmldb_key('toolproxy', XMLDB_KEY_FOREIGN, ['toolproxyid'], 'lti_tool_proxies', ['id']);
        $field = new \xmldb_field('toolproxyid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'id');

        // The foreign key index must be dropped before the field can be changed, then restored.
        $index = new \xmldb_index('toolproxy', XMLDB_INDEX_NOTUNIQUE, ['toolproxyid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_key($table, $key);
        }
        $dbman->change_field_notnull($table, $field);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_key($table, $key);
        }
    }

    /**
     * Move the platform private key from the mod_lti config to the core_ltix config.
     *
     * An existing key is moved, not regenerated, so the key id and the key set published at certs.php do not change. A key
     * that core_ltix already holds is kept. If the site has no key at all, one is created.
     *
     * @return string A warning if there is no key and one cannot be generated, an empty string otherwise.
     */
    public static function move_private_key(): string {
        $kid = get_config('mod_lti', 'kid');
        $privatekey = get_config('mod_lti', 'privatekey');

        if (empty(get_config('core_ltix', 'privatekey')) && !empty($kid) && !empty($privatekey)) {
            set_config('kid', $kid, 'core_ltix');
            set_config('privatekey', $privatekey, 'core_ltix');
        }

        if (!empty(get_config('core_ltix', 'privatekey'))) {
            unset_config('kid', 'mod_lti');
            unset_config('privatekey', 'mod_lti');
        }

        return (string) \core_ltix\oauth_helper::verify_private_key();
    }

    /**
     * Carry the schedule of the old mod_lti access token cleanup task over to the core_ltix task.
     *
     * The task moved to a new class name, so the scheduled task manager would create it with a default random schedule and
     * drop the old one. This copies the old schedule, disabled state and customised flag first, so a site that disabled or
     * rescheduled the task keeps its settings. Does nothing if the old task is not scheduled or the new one already is.
     */
    public static function move_clean_access_tokens_schedule(): void {
        global $DB;

        $old = $DB->get_record('task_scheduled', ['classname' => '\\mod_lti\\task\\clean_access_tokens']);
        $newclassname = '\\core_ltix\\task\\clean_access_tokens';
        if (!$old || $DB->record_exists('task_scheduled', ['classname' => $newclassname])) {
            return;
        }

        $new = clone $old;
        unset($new->id);
        $new->classname = $newclassname;
        // The task is registered in lib/db/tasks.php, so it belongs to core.
        $new->component = 'moodle';
        $DB->insert_record('task_scheduled', $new);
    }

    /**
     * Rename the table of the old ltiservice_gradebookservices plugin so that removing the plugin keeps its rows.
     *
     * Uninstalling a plugin drops its tables. The renamed table is read by the install of ltixservice_gradebookservices, which
     * copies the rows across and drops it. Does nothing if the old table does not exist or has already been renamed.
     */
    public static function rename_gradebookservices_table(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('ltiservice_gradebookservices');
        if ($dbman->table_exists($table) && !$dbman->table_exists('tmp_ltiservice_gradebookservices')) {
            $dbman->rename_table($table, 'tmp_ltiservice_gradebookservices');
        }
    }

    /**
     * Keep the grade synchronisation setting saved on tool types.
     *
     * The setting is stored under the plugin name, which changed from ltiservice_gradesynchronization to
     * ltixservice_gradesynchronization.
     */
    public static function rename_gradesynchronization_setting(): void {
        global $DB;

        $DB->execute(
            "UPDATE {lti_types_config}
                SET name = :newname
              WHERE name = :oldname",
            ['newname' => 'ltixservice_gradesynchronization', 'oldname' => 'ltiservice_gradesynchronization']
        );
    }

    /**
     * Whether the mod_lti plugin is installed, as opposed to its code being present on disk.
     *
     * An installed mod_lti has an upgrade step that moves the submissions, once it has created the links. A plugin that is not
     * installed has no upgrade step, even when its code is on disk, as it installs from its install.xml instead.
     *
     * @return bool
     */
    public static function mod_lti_is_installed(): bool {
        return get_config('mod_lti', 'version') !== false;
    }

    /**
     * Add the lti_submission.ltiresourcelinkid field and its index, if they do not exist.
     *
     * The field holds the id of the resource link the submission belongs to. It replaces ltiid, which holds the id of the mod_lti
     * activity. Both fields exist until {@see self::move_submissions_to_resource_links()} drops ltiid. The field has a default
     * of 0 until then, as a field that cannot be null needs one to be added to a table with rows.
     */
    public static function add_submission_resource_link_field(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_submission');
        $field = new \xmldb_field('ltiresourcelinkid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'id');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new \xmldb_index('ltiresourcelinkid', XMLDB_INDEX_NOTUNIQUE, ['ltiresourcelinkid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
    }

    /**
     * Point each submission at the resource link of its activity, then drop lti_submission.ltiid.
     *
     * The link of an activity is found through its course module, as the link id is only equal to the activity id for links
     * created by the upgrade that backfilled them. A submission with no link is deleted, as its activity no longer exists.
     * The activity links must exist before this runs. Safe to run more than once: nothing changes once ltiid is dropped.
     */
    public static function move_submissions_to_resource_links(): void {
        global $DB;

        self::add_submission_resource_link_field();

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_submission');
        $field = new \xmldb_field('ltiid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'id');
        if (!$dbman->field_exists($table, $field)) {
            self::remove_resource_link_field_default();
            return;
        }

        if ($dbman->table_exists('lti')) {
            $DB->execute(
                "UPDATE {lti_submission}
                    SET ltiresourcelinkid = COALESCE((SELECT rl.id
                                                        FROM {lti} lti
                                                        JOIN {course_modules} cm ON cm.instance = lti.id
                                                        JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                                                        JOIN {lti_resource_link} rl ON rl.component = :component
                                                                                   AND rl.itemtype = :itemtype
                                                                                   AND rl.itemid = cm.id
                                                       WHERE lti.id = {lti_submission}.ltiid), 0)
                  WHERE ltiresourcelinkid = 0",
                ['modulename' => 'lti', 'component' => 'mod_lti', 'itemtype' => 'mod_lti:activityplacement']
            );
        }
        $DB->delete_records('lti_submission', ['ltiresourcelinkid' => 0]);

        $index = new \xmldb_index('ltiid', XMLDB_INDEX_NOTUNIQUE, ['ltiid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $dbman->drop_field($table, $field);
        self::remove_resource_link_field_default();
    }

    /**
     * Add the lti_tool_settings.resourcelinkid field and its foreign key, if they do not exist.
     *
     * The field holds the id of the resource link the settings belong to, or null for site and course settings. It replaces
     * coursemoduleid. Both fields exist until {@see self::move_tool_settings_to_resource_links()} drops coursemoduleid.
     */
    public static function add_tool_settings_resource_link_field(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_tool_settings');
        $field = new \xmldb_field('resourcelinkid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'course');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new \xmldb_index('resourcelinkid', XMLDB_INDEX_NOTUNIQUE, ['resourcelinkid']);
        if (!$dbman->index_exists($table, $index)) {
            $key = new \xmldb_key('resourcelinkid', XMLDB_KEY_FOREIGN, ['resourcelinkid'], 'lti_resource_link', ['id']);
            $dbman->add_key($table, $key);
        }
    }

    /**
     * Point the settings of each link at the resource link of its activity, then drop lti_tool_settings.coursemoduleid.
     *
     * Despite its name, coursemoduleid holds the id of the activity. The link is found through the course module, as its id is
     * not always equal to the activity id. Settings with no link are deleted, as a null link would turn them into course
     * settings. They belong to deleted activities, or were restored with a course module id, so no tool could read them.
     * The activity links must exist before this runs. Safe to run more than once: nothing changes once coursemoduleid is dropped.
     */
    public static function move_tool_settings_to_resource_links(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');

        self::add_tool_settings_resource_link_field();

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('lti_tool_settings');
        $field = new \xmldb_field('coursemoduleid');
        if (!$dbman->field_exists($table, $field)) {
            return;
        }

        if ($dbman->table_exists('lti')) {
            // Settings are read by activity and course, so both must match.
            $DB->execute(
                "UPDATE {lti_tool_settings}
                    SET resourcelinkid = (SELECT rl.id
                                            FROM {lti} lti
                                            JOIN {course_modules} cm ON cm.instance = lti.id
                                            JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                                            JOIN {lti_resource_link} rl ON rl.component = :component
                                                                       AND rl.itemtype = :itemtype
                                                                       AND rl.itemid = cm.id
                                           WHERE lti.id = {lti_tool_settings}.coursemoduleid
                                             AND lti.course = {lti_tool_settings}.course)
                  WHERE coursemoduleid IS NOT NULL",
                ['modulename' => 'lti', 'component' => 'mod_lti', 'itemtype' => 'mod_lti:activityplacement']
            );
        }

        $orphans = 'coursemoduleid IS NOT NULL AND resourcelinkid IS NULL';
        $count = $DB->count_records_select('lti_tool_settings', $orphans);
        if ($count) {
            $DB->delete_records_select('lti_tool_settings', $orphans);
            upgrade_log(UPGRADE_LOG_NOTICE, null, "Deleted {$count} LTI tool settings that belong to no resource link.");
        }

        $index = new \xmldb_index('coursemodule', XMLDB_INDEX_NOTUNIQUE, ['coursemoduleid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_key($table, new \xmldb_key('coursemodule', XMLDB_KEY_FOREIGN, ['coursemoduleid'], 'lti', ['id']));
        }
        $dbman->drop_field($table, $field);
    }

    /**
     * Remove the temporary default of lti_submission.ltiresourcelinkid, so the field matches the install file.
     */
    private static function remove_resource_link_field_default(): void {
        global $DB;

        $columns = $DB->get_columns('lti_submission');
        if (isset($columns['ltiresourcelinkid']) && $columns['ltiresourcelinkid']->has_default) {
            $table = new \xmldb_table('lti_submission');
            $field = new \xmldb_field('ltiresourcelinkid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'id');
            $index = new \xmldb_index('ltiresourcelinkid', XMLDB_INDEX_NOTUNIQUE, ['ltiresourcelinkid']);
            $dbman = $DB->get_manager();

            // The index must be dropped before the field can be changed, then restored.
            if ($dbman->index_exists($table, $index)) {
                $dbman->drop_index($table, $index);
            }
            $dbman->change_field_default($table, $field);
            $dbman->add_index($table, $index);
        }
    }
}
