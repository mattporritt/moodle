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
 * A link takes the id of its lti record as its own id when that id is free, so the ids of links created here match
 * the ids of their activities. An activity whose id is already held by the link of another activity gets the next id
 * from the table sequence instead. Activities with a null or 0 typeid get a link with typeid 0. Activities that already
 * have a link, whatever its id, are left alone, so running this again creates nothing.
 */
function mod_lti_create_resource_links(): void {
    global $DB;

    $now = time();
    $params = [
        'component' => 'mod_lti',
        'itemtype' => 'mod_lti:activityplacement',
        'timecreated' => $now,
        'timemodified' => $now,
        'modulename' => 'lti',
        'contextlevel' => CONTEXT_MODULE,
        'existingcomponent' => 'mod_lti',
        'existingitemtype' => 'mod_lti:activityplacement',
    ];

    $selectsql = "SELECT %s
                    FROM {lti} lti
                    JOIN {course_modules} cm ON cm.instance = lti.id
                    JOIN {modules} m ON m.id = cm.module
                    JOIN {context} ctx ON ctx.instanceid = cm.id
                   WHERE m.name = :modulename
                     AND ctx.contextlevel = :contextlevel
                     AND NOT EXISTS (SELECT 1
                                       FROM {lti_resource_link} rl
                                      WHERE rl.component = :existingcomponent
                                        AND rl.itemtype = :existingitemtype
                                        AND rl.itemid = cm.id)";
    $columns = "(CASE WHEN lti.typeid IS NULL THEN 0 ELSE lti.typeid END),
                :component, :itemtype, cm.id, ctx.id, lti.toolurl, " . $DB->sql_substr('lti.name', 1, 255) . ", lti.intro,
                lti.introformat, (CASE WHEN lti.instructorchoiceacceptgrades = 1 THEN 1 ELSE 0 END), lti.launchcontainer,
                lti.instructorcustomparameters, lti.icon, lti.servicesalt, :timecreated, :timemodified, 0";
    $fields = "typeid, component, itemtype, itemid, contextid, url, title, text, textformat, gradable, launchcontainer,
               customparams, icon, servicesalt, timecreated, timemodified, usermodified";

    // Activities whose id is free keep it as the link id.
    $DB->execute(
        "INSERT INTO {lti_resource_link} (id, $fields)
         " . sprintf($selectsql, "lti.id, $columns") . "
           AND NOT EXISTS (SELECT 1 FROM {lti_resource_link} rl2 WHERE rl2.id = lti.id)",
        $params
    );

    // The ids were inserted explicitly, so reset the sequence before any link takes the next id.
    $DB->get_manager()->reset_sequence(new xmldb_table('lti_resource_link'));

    // Activities whose id is held by another activity's link take the next id from the sequence.
    $DB->execute(
        "INSERT INTO {lti_resource_link} ($fields)
         " . sprintf($selectsql, $columns),
        $params
    );
}

/**
 * Create the activity placement, its config and its course status for the existing tools.
 *
 * Every tool gets a 'mod_lti:activityplacement' placement:
 * - default_usage is 'enabled' for tools shown in the activity chooser, and 'disabled' for other tools. A hidden tool stays
 *   hidden whatever its placement says, but keeps its course overrides for when it is shown again.
 * - supports_deep_linking and deep_linking_url come from the tool config. If a tool has several rows for one, the last is used.
 * - A course override becomes the status of the placement in that course. Main shows a tool in a course when any of its
 *   override rows says so, and a tool can have several, so the status is enabled when any of them does.
 *
 * Anything which already exists is left alone, so running this again creates nothing.
 */
function mod_lti_create_default_placements(): void {
    global $DB;

    $placementtypeid = $DB->get_field('lti_placement_type', 'id', ['type' => 'mod_lti:activityplacement'], MUST_EXIST);

    $DB->execute(
        "INSERT INTO {lti_placement} (toolid, placementtypeid)
              SELECT t.id, pt.id
                FROM {lti_types} t
                JOIN {lti_placement_type} pt ON pt.id = :placementtypeid
               WHERE NOT EXISTS (SELECT 1
                                   FROM {lti_placement} p
                                  WHERE p.toolid = t.id AND p.placementtypeid = pt.id)",
        ['placementtypeid' => $placementtypeid]
    );

    $missing = "NOT EXISTS (SELECT 1 FROM {lti_placement_config} pc WHERE pc.placementid = p.id AND pc.name = :existingname)";

    $DB->execute(
        "INSERT INTO {lti_placement_config} (placementid, name, value)
              SELECT p.id, 'default_usage', CASE WHEN t.coursevisible = :chooser THEN 'enabled' ELSE 'disabled' END
                FROM {lti_placement} p
                JOIN {lti_types} t ON t.id = p.toolid
               WHERE p.placementtypeid = :placementtypeid AND $missing",
        [
            'chooser' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
            'placementtypeid' => $placementtypeid,
            'existingname' => 'default_usage',
        ]
    );

    $notempty = $DB->sql_isnotempty('lti_types_config', 'tc.value', false, true);
    $toolconfig = ['supports_deep_linking' => 'contentitem', 'deep_linking_url' => 'toolurl_ContentItemSelectionRequest'];
    foreach ($toolconfig as $name => $toolname) {
        $DB->execute(
            "INSERT INTO {lti_placement_config} (placementid, name, value)
                  SELECT p.id, '$name', tc.value
                    FROM {lti_placement} p
                    JOIN {lti_types_config} tc ON tc.typeid = p.toolid AND tc.name = :toolname
                   WHERE p.placementtypeid = :placementtypeid AND $notempty AND $missing
                         AND NOT EXISTS (SELECT 1
                                           FROM {lti_types_config} later
                                          WHERE later.typeid = tc.typeid AND later.name = tc.name AND later.id > tc.id)",
            ['toolname' => $toolname, 'placementtypeid' => $placementtypeid, 'existingname' => $name]
        );
    }

    $DB->execute(
        "INSERT INTO {lti_placement_status} (placementid, contextid, status)
              SELECT p.id, ctx.id, MAX(CASE WHEN cv.coursevisible = :chooser THEN 1 ELSE 0 END)
                FROM {lti_placement} p
                JOIN {lti_coursevisible} cv ON cv.typeid = p.toolid
                JOIN {context} ctx ON ctx.instanceid = cv.courseid AND ctx.contextlevel = :contextlevel
               WHERE p.placementtypeid = :placementtypeid
                     AND NOT EXISTS (SELECT 1
                                       FROM {lti_placement_status} ps
                                      WHERE ps.placementid = p.id AND ps.contextid = ctx.id)
            GROUP BY p.id, ctx.id",
        [
            'chooser' => \core_ltix\constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
            'contextlevel' => CONTEXT_COURSE,
            'placementtypeid' => $placementtypeid,
        ]
    );
}
