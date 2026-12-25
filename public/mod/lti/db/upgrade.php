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
//
// This file is part of BasicLTI4Moodle
//
// BasicLTI4Moodle is an IMS BasicLTI (Basic Learning Tools for Interoperability)
// consumer for Moodle 1.9 and Moodle 2.0. BasicLTI is a IMS Standard that allows web
// based learning tools to be easily integrated in LMS as native ones. The IMS BasicLTI
// specification is part of the IMS standard Common Cartridge 1.1 Sakai and other main LMS
// are already supporting or going to support BasicLTI. This project Implements the consumer
// for Moodle. Moodle is a Free Open source Learning Management System by Martin Dougiamas.
// BasicLTI4Moodle is a project iniciated and leaded by Ludo(Marc Alier) and Jordi Piguillem
// at the GESSI research group at UPC.
// SimpleLTI consumer for Moodle is an implementation of the early specification of LTI
// by Charles Severance (Dr Chuck) htp://dr-chuck.com , developed by Jordi Piguillem in a
// Google Summer of Code 2008 project co-mentored by Charles Severance and Marc Alier.
//
// BasicLTI4Moodle is copyright 2009 by Marc Alier Forment, Jordi Piguillem and Nikolas Galanis
// of the Universitat Politecnica de Catalunya http://www.upc.edu
// Contact info: Marc Alier Forment granludo @ gmail.com or marc.alier @ upc.edu.

/**
 * This file keeps track of upgrades to the lti module
 *
 * @package mod_lti
 * @copyright  2009 Marc Alier, Jordi Piguillem, Nikolas Galanis
 *  marc.alier@upc.edu
 * @copyright  2009 Universitat Politecnica de Catalunya http://www.upc.edu
 * @author     Marc Alier
 * @author     Jordi Piguillem
 * @author     Nikolas Galanis
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * xmldb_lti_upgrade is the function that upgrades
 * the lti module database when is needed
 *
 * This function is automaticly called when version number in
 * version.php changes.
 *
 * @param int $oldversion New old version number.
 *
 * @return boolean
 */
function xmldb_lti_upgrade($oldversion) {
    global $CFG, $DB, $OUTPUT;

    $dbman = $DB->get_manager();

    // Automatically generated Moodle v4.4.0 release upgrade line.
    // Put any upgrade step following this.

    // Automatically generated Moodle v4.5.0 release upgrade line.
    // Put any upgrade step following this.

    // Automatically generated Moodle v5.0.0 release upgrade line.
    // Put any upgrade step following this.

    // Automatically generated Moodle v5.1.0 release upgrade line.
    // Put any upgrade step following this.

    if ($oldversion < 2026022300) {
        // Changing precision of field name on table lti to (1333).
        $table = new xmldb_table('lti');
        $field = new xmldb_field('name', XMLDB_TYPE_CHAR, '1333', null, XMLDB_NOTNULL, null, null, 'course');

        // Launch change of precision for field name.
        $dbman->change_field_precision($table, $field);

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026022300, 'lti');
    }

    // Automatically generated Moodle v5.2.0 release upgrade line.
    // Put any upgrade step following this.

    // Automatically generated Moodle v5.3.0 release upgrade line.
    // Put any upgrade step following this.

    if ($oldversion < 2026110500) {
        // Deleting a tool used to leave its rows behind in these tables. Remove the rows whose tool no longer exists.
        foreach (['lti_coursevisible', 'lti_access_tokens', 'lti_tool_settings'] as $table) {
            $DB->execute("DELETE FROM {{$table}}
                                WHERE typeid > 0
                                  AND NOT EXISTS (SELECT 1 FROM {lti_types} t WHERE t.id = {{$table}}.typeid)");
        }

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026110500, 'lti');
    }

    if ($oldversion < 2026110700) {
        // Allow lti_tool_settings.toolproxyid to be null, as settings for LTI 1 tools have no tool proxy.
        $table = new xmldb_table('lti_tool_settings');
        $key = new xmldb_key('toolproxy', XMLDB_KEY_FOREIGN, ['toolproxyid'], 'lti_tool_proxies', ['id']);
        $field = new xmldb_field('toolproxyid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'id');

        // The foreign key index must be dropped before the field can be changed, then restored.
        $dbman->drop_key($table, $key);
        $dbman->change_field_notnull($table, $field);
        $dbman->add_key($table, $key);

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026110700, 'lti');
    }

    if ($oldversion < 2026121600) {
        // Every existing lti activity needs a resource link.
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        mod_lti_create_resource_links();

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026121600, 'lti');
    }

    if ($oldversion < 2026121601) {
        // Submissions belong to the resource link of their activity. Create any missing links first, as the move needs them.
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        mod_lti_create_resource_links();
        \core_ltix\local\upgrade_helper::move_submissions_to_resource_links();

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026121601, 'lti');
    }

    if ($oldversion < 2026121602) {
        // Nothing to change here. The new version makes existing sites register the placement types in db/lti.php.

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026121602, 'lti');
    }

    if ($oldversion < 2026121603) {
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');

        // The placement type is not registered until after the plugin upgrade, but is needed here.
        \core_ltix\local\placement\placements_manager::update_placement_types('mod_lti');
        mod_lti_create_default_placements();

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026121603, 'lti');
    }

    if ($oldversion < 2026121604) {
        // The activity placement now decides what the activity chooser lists, so those tools become preconfigured.
        $DB->set_field(
            'lti_types',
            'coursevisible',
            \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            ['coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER]
        );
        // The tool config holds a copy of the value.
        $DB->set_field_select(
            'lti_types_config',
            'value',
            \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            'name = :name AND ' . $DB->sql_compare_text('value') . ' = ' . $DB->sql_compare_text(':value'),
            ['name' => 'coursevisible', 'value' => (string) \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER]
        );

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026121604, 'lti');
    }

    if ($oldversion < 2026121605) {
        // Link tool settings belong to the resource link of their activity. Create any missing links first.
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        mod_lti_create_resource_links();
        \core_ltix\local\upgrade_helper::move_tool_settings_to_resource_links();

        // Lti savepoint reached.
        upgrade_mod_savepoint(true, 2026121605, 'lti');
    }

    return true;
}
