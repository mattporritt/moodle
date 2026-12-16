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
 * Remove the LTI data when mod_lti is uninstalled.
 *
 * The LTI tables are owned by core_ltix, so uninstalling the plugin does not drop them. mod_lti is still the only user of
 * the tables and declares their privacy data, so the rows are deleted with the plugin, as they were before the tables
 * moved to core. The tables themselves stay in place.
 *
 * The resource links that mod_lti keeps for its activities are removed as well. Links owned by other components are kept.
 *
 * This is temporary. It must be revisited once other components use these tables, as their rows will then no longer
 * belong to mod_lti alone. MDL-90981 replaces it with a hook that only removes the activity data.
 *
 * @return bool
 */
function xmldb_lti_uninstall(): bool {
    global $DB;

    foreach (\core_ltix\local\upgrade_helper::TABLES as $table) {
        $DB->delete_records($table);
    }

    $DB->delete_records('lti_resource_link', ['component' => 'mod_lti']);

    return true;
}
