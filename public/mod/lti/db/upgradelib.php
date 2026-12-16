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
 * Upgrade helpers for mod_lti.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Create a resource link for every lti activity that does not have one.
 *
 * Each link takes the id of its lti record as its own id. Activities with a null or 0 typeid get a link with typeid 0.
 * Running this again creates nothing.
 */
function mod_lti_create_resource_links(): void {
    global $DB;

    $now = time();
    $sql = "INSERT INTO {lti_resource_link} (id, typeid, component, itemtype, itemid, contextid, url, title, text,
                        textformat, gradable, launchcontainer, customparams, icon, servicesalt,
                        timecreated, timemodified, usermodified)
                 SELECT lti.id,
                        (CASE WHEN lti.typeid IS NULL THEN 0 ELSE lti.typeid END),
                        :component, :itemtype, cm.id, ctx.id, lti.toolurl, " . $DB->sql_substr('lti.name', 1, 255) . ", lti.intro,
                        lti.introformat, 1, lti.launchcontainer, lti.instructorcustomparameters, lti.icon, lti.servicesalt,
                        :timecreated, :timemodified, 0
                   FROM {lti} lti
                   JOIN {course_modules} cm ON cm.instance = lti.id
                   JOIN {modules} m ON m.id = cm.module
                   JOIN {context} ctx ON ctx.instanceid = cm.id
                  WHERE m.name = :modulename
                    AND ctx.contextlevel = :contextlevel
                    AND NOT EXISTS (SELECT 1 FROM {lti_resource_link} rl WHERE rl.id = lti.id)";
    $DB->execute($sql, [
        'component' => 'mod_lti',
        'itemtype' => 'mod_lti:activityplacement',
        'timecreated' => $now,
        'timemodified' => $now,
        'modulename' => 'lti',
        'contextlevel' => CONTEXT_MODULE,
    ]);

    // The ids were inserted explicitly, so reset the sequence.
    $DB->get_manager()->reset_sequence(new xmldb_table('lti_resource_link'));
}
