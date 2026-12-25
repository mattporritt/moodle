<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Code that is executed before the tables and data are dropped during the plugin uninstallation.
 *
 * @package     mod_lti
 * @category    upgrade
 * @copyright   2026 Matt Porritt <matt.porritt@moodle.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove the data that belongs to the mod_lti activities when mod_lti is uninstalled.
 *
 * The LTI tables are owned by core_ltix, so uninstalling the plugin does not drop them. Each component deletes the data it
 * owns, so this deletes only the rows that belong to mod_lti activities:
 *
 * - the lti_submission rows of the resource links owned by mod_lti. Submissions of links owned by other components stay,
 * - the lti_tool_settings rows of the resource links owned by mod_lti, and
 * - the ltixservice_gradebookservices line items linked to an LTI activity (those with an lti link id), and
 * - the lti_resource_link rows owned by mod_lti. Links owned by other components stay.
 *
 * The site and course level data stays, such as tool types and their configuration, tool proxies, access tokens, course
 * visibility, categories and the course level tool settings and line items.
 *
 * @return bool
 */
function xmldb_lti_uninstall(): bool {
    global $DB;

    // The submissions and tool settings go before the links they belong to.
    foreach (['lti_submission' => 'ltiresourcelinkid', 'lti_tool_settings' => 'resourcelinkid'] as $table => $field) {
        $DB->delete_records_select(
            $table,
            "{$field} IN (SELECT id FROM {lti_resource_link} WHERE component = :component)",
            ['component' => 'mod_lti']
        );
    }
    if ($DB->get_manager()->table_exists('ltixservice_gradebookservices')) {
        $DB->delete_records_select('ltixservice_gradebookservices', 'ltilinkid > 0');
    }
    $DB->delete_records('lti_resource_link', ['component' => 'mod_lti']);

    return true;
}
