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

/**
 * Post-install for the ltixservice_gradebookservices plugin.
 *
 * @package    ltixservice_gradebookservices
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Copy the line items of the old ltiservice_gradebookservices plugin, if this plugin is installed during an upgrade.
 *
 * The core upgrade renames the old table to tmp_ltiservice_gradebookservices so that removing the old plugin keeps it.
 * Rows keep their id. Rows of tool types that no longer exist are left behind, as they can never be reached.
 *
 * @return bool
 */
function xmldb_ltixservice_gradebookservices_install(): bool {
    global $DB;

    $dbman = $DB->get_manager();
    if (!$dbman->table_exists('tmp_ltiservice_gradebookservices')) {
        return true;
    }

    $DB->execute("INSERT INTO {ltixservice_gradebookservices}
                              (id, gradeitemid, courseid, toolproxyid, typeid, baseurl, ltilinkid, resourceid, tag,
                               subreviewurl, subreviewparams)
                       SELECT t.id, t.gradeitemid, t.courseid, t.toolproxyid, t.typeid, t.baseurl, t.ltilinkid, t.resourceid,
                              t.tag, t.subreviewurl, t.subreviewparams
                         FROM {tmp_ltiservice_gradebookservices} t
                        WHERE t.typeid IS NULL
                           OR t.typeid <= 0
                           OR EXISTS (SELECT 1 FROM {lti_types} lt WHERE lt.id = t.typeid)");

    // The rows were inserted with their ids, so the sequence has to continue after them.
    $dbman->reset_sequence(new xmldb_table('ltixservice_gradebookservices'));
    $dbman->drop_table(new xmldb_table('tmp_ltiservice_gradebookservices'));

    return true;
}
