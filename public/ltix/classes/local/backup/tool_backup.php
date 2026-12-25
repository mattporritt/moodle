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

namespace core_ltix\local\backup;

use core_ltix\constants;
use core_ltix\helper;
use backup;
use backup_helper;
use backup_nested_element;
use encrypted_final_element;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');

/**
 * Backup helpers for the LTI data that core_ltix owns: tools, their config and resource links.
 *
 * A component that uses LTI calls these from its backup structure step, passing the element the data goes under.
 * The element names and nesting are the ones mod_lti has always used, so the backup format is unchanged.
 *
 * What is backed up, by scenario (the same rules mod_lti has always used):
 *
 * - The activity uses a course tool: the tool, its config (the key and secret encrypted), and for an LTI 2 tool its tool
 *   proxy reference and the tool settings of this activity.
 * - The tool is not an LTI 2 tool: the tool settings of this activity go with its resource link, for course and site tools.
 * - The activity uses a site tool: only the fields needed to match the tool on restore (id, course, name, toolproxyid).
 *   Site tool config is never backed up, because backups are not a safe place for it.
 * - The activity uses no tool (the tool details are entered on the activity): no tool element.
 * - The activity uses a tool that no longer exists: no tool element.
 * - Several activities use one tool: each activity backs up the tool, and restore creates it once.
 * - Course visibility of the tool in the course is backed up when the activity uses a tool.
 * - The resource link of the item is backed up when it has one.
 *
 * Tools are included when the item uses them, which is how mod_lti has always decided. Deciding it by tool instance is
 * MDL-79973.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_backup {
    /** @var string[] The fields of a site tool that are backed up. The rest is not safe to leave in a backup. */
    private const SITE_TOOL_FIELDS = ['id', 'course', 'name', 'toolproxyid'];

    /**
     * Add the tool the item uses, with its config and tool proxy, under an element.
     *
     * Adds an ltitype element as a child of $parent. Call it before any elements that should come after it.
     *
     * @param backup_nested_element $parent The element to add the tool under.
     * @param int|null $typeid The id of the tool the item uses, if any.
     * @param string $component The component that owns the resource link of the item.
     * @param string $itemtype The type of the resource link within the component.
     * @param int $itemid The id of the item, or a backup::VAR_* constant that resolves to it.
     */
    public static function add_tool_structure(
        backup_nested_element $parent,
        ?int $typeid,
        string $component,
        string $itemtype,
        int $itemid = backup::VAR_MODID
    ): void {
        $ltitype = new backup_nested_element('ltitype', ['id'], [
            'name',
            'baseurl',
            'tooldomain',
            'state',
            'course',
            'coursevisible',
            'ltiversion',
            'clientid',
            'toolproxyid',
            'enabledcapability',
            'parameter',
            'icon',
            'secureicon',
            'createdby',
            'timecreated',
            'timemodified',
            'description',
        ]);

        $ltitypesconfigs = new backup_nested_element('ltitypesconfigs');
        $ltitypesconfig = new backup_nested_element('ltitypesconfig', ['id'], ['name', 'value']);
        $ltitypesconfigencrypted = new backup_nested_element('ltitypesconfigencrypted', ['id'], [
            'name',
            new encrypted_final_element('value'),
        ]);

        $ltitoolproxy = new backup_nested_element('ltitoolproxy', ['id']);
        $ltitoolsettings = new backup_nested_element('ltitoolsettings');
        $ltitoolsetting = new backup_nested_element('ltitoolsetting', ['id'], ['settings', 'timecreated', 'timemodified']);

        $parent->add_child($ltitype);
        $ltitype->add_child($ltitypesconfigs);
        $ltitypesconfigs->add_child($ltitypesconfig);
        $ltitypesconfigs->add_child($ltitypesconfigencrypted);
        $ltitype->add_child($ltitoolproxy);
        $ltitoolproxy->add_child($ltitoolsettings);
        $ltitoolsettings->add_child($ltitoolsetting);

        $typedata = self::retrieve_type($typeid);
        $ltitype->set_source_array($typedata ? [$typedata] : []);

        if (isset($typedata->baseurl)) {
            // Add type config values only if the type was backed up. Encrypt password and resourcekey.
            $params = [
                backup_helper::is_sqlparam($typedata->id),
                backup_helper::is_sqlparam('password'),
                backup_helper::is_sqlparam('resourcekey'),
            ];
            $ltitypesconfig->set_source_sql(
                "SELECT id, name, value
                   FROM {lti_types_config}
                  WHERE typeid = ? AND name <> ? AND name <> ?",
                $params
            );
            $ltitypesconfigencrypted->set_source_sql(
                "SELECT id, name, value
                   FROM {lti_types_config}
                  WHERE typeid = ? AND (name = ? OR name = ?)",
                $params
            );
        }

        if (!empty($typedata->toolproxyid)) {
            // An LTI 2 tool: add the tool settings of the resource link of the current item.
            $ltitoolproxy->set_source_array([['id' => $typedata->toolproxyid]]);
            $ltitoolsetting->set_source_sql(
                "SELECT s.id, s.settings, s.timecreated, s.timemodified
                   FROM {lti_tool_settings} s
                   JOIN {lti_resource_link} rl ON rl.id = s.resourcelinkid
                  WHERE s.toolproxyid = ? AND s.course = ? AND rl.component = ? AND rl.itemtype = ? AND rl.itemid = ?",
                [
                    backup_helper::is_sqlparam($typedata->toolproxyid),
                    backup::VAR_COURSEID,
                    backup_helper::is_sqlparam($component),
                    backup_helper::is_sqlparam($itemtype),
                    $itemid,
                ]
            );
        } else {
            $ltitoolproxy->set_source_array([]);
        }

        // Define id annotations.
        $ltitype->annotate_ids('user', 'createdby');
        $ltitype->annotate_ids('course', 'course');
    }

    /**
     * Add the course visibility of the tool the item uses under an element.
     *
     * Adds an lticoursevisible element as a child of $parent.
     *
     * @param backup_nested_element $parent The element to add the visibility under.
     * @param int|null $typeid The id of the tool the item uses, if any.
     * @param int $courseid The id of the course being backed up.
     */
    public static function add_course_visibility_structure(
        backup_nested_element $parent,
        ?int $typeid,
        int $courseid
    ): void {
        global $DB;

        $lticoursevisible = new backup_nested_element('lticoursevisible', ['id'], [
            'typeid',
            'courseid',
            'coursevisible',
        ]);
        $parent->add_child($lticoursevisible);

        // A tool can have several rows for a course. It is shown if any says so, so back up the highest value.
        $records = $typeid ? $DB->get_records(
            'lti_coursevisible',
            ['typeid' => $typeid, 'courseid' => $courseid],
            'coursevisible DESC, id ASC',
            '*',
            0,
            1
        ) : [];
        $lticoursevisible->set_source_array(array_values($records));
    }

    /**
     * Add the placement statuses set in a course under the course element.
     *
     * Adds an ltiplacementstatuses element as a child of $course. Only the statuses of site tools and of the course's own tools
     * are included.
     *
     * @param backup_nested_element $course The course element of the course structure step.
     */
    public static function add_placement_status_structure(backup_nested_element $course): void {
        $statuses = new backup_nested_element('ltiplacementstatuses');
        $status = new backup_nested_element('ltiplacementstatus', ['id'], ['toolid', 'placementtype', 'status']);
        $course->add_child($statuses);
        $statuses->add_child($status);

        $status->set_source_sql(
            "SELECT ps.id, p.toolid, pt.type AS placementtype, ps.status
               FROM {lti_placement_status} ps
               JOIN {lti_placement} p ON p.id = ps.placementid
               JOIN {lti_placement_type} pt ON pt.id = p.placementtypeid
               JOIN {lti_types} t ON t.id = p.toolid
              WHERE ps.contextid = ? AND (t.course = ? OR t.course = ?)",
            [backup::VAR_CONTEXTID, backup::VAR_COURSEID, backup_helper::is_sqlparam(SITEID)]
        );
    }

    /**
     * Add the resource link of an item under an element.
     *
     * Adds an ltiresourcelink element as a child of $parent. The item and context ids and the services salt are not
     * backed up as restore sets them from the restored item.
     *
     * The tool settings that the tool of the link stored for it are added under the link. These are the settings of
     * tools with no tool proxy, such as LTI 1.3 tools. {@see self::add_tool_structure()} adds those of LTI 2 tools.
     *
     * @param backup_nested_element $parent The element to add the resource link under.
     * @param string $component The component that owns the resource link.
     * @param string $itemtype The type of the resource link within the component.
     * @param int $itemid The id of the item, or a backup::VAR_* constant that resolves to it.
     */
    public static function add_resource_link_structure(
        backup_nested_element $parent,
        string $component,
        string $itemtype,
        int $itemid = backup::VAR_MODID
    ): void {
        $resourcelink = new backup_nested_element('ltiresourcelink', ['id'], [
            'typeid',
            'component',
            'itemtype',
            'url',
            'title',
            'text',
            'textformat',
            'gradable',
            'launchcontainer',
            'customparams',
            'icon',
        ]);
        $ltilinksettings = new backup_nested_element('ltilinksettings');
        $ltilinksetting = new backup_nested_element('ltilinksetting', ['id'], ['settings', 'timecreated', 'timemodified']);

        $parent->add_child($resourcelink);
        $resourcelink->add_child($ltilinksettings);
        $ltilinksettings->add_child($ltilinksetting);

        $resourcelink->set_source_sql(
            "SELECT id, typeid, component, itemtype, url, title, text, textformat, gradable, launchcontainer, customparams, icon
               FROM {lti_resource_link}
              WHERE component = ? AND itemtype = ? AND itemid = ?",
            [backup_helper::is_sqlparam($component), backup_helper::is_sqlparam($itemtype), $itemid]
        );

        // Only the settings of the tool the link uses now. Restore gives them the id of the restored tool.
        $ltilinksetting->set_source_sql(
            "SELECT s.id, s.settings, s.timecreated, s.timemodified
               FROM {lti_tool_settings} s
               JOIN {lti_resource_link} rl ON rl.id = s.resourcelinkid AND rl.typeid = s.typeid
              WHERE rl.id = ? AND s.course = ?",
            [backup::VAR_PARENTID, backup::VAR_COURSEID]
        );
    }

    /**
     * Get the tool record to back up for a tool id.
     *
     * Site tools are not backed up except for the fields needed to match them on restore. Course tools are backed up
     * in full.
     *
     * @param int|null $typeid The id of the tool, if any.
     * @return \stdClass|null The tool record to back up, or null if there is none.
     */
    public static function retrieve_type(?int $typeid): ?\stdClass {
        global $DB;

        if (!$typeid) {
            return null;
        }

        $record = $DB->get_record('lti_types', ['id' => $typeid]);
        if (!$record) {
            return null;
        }

        if ($record->course == SITEID) {
            foreach ($record as $key => $value) {
                if (!in_array($key, self::SITE_TOOL_FIELDS)) {
                    $record->$key = null;
                }
            }
        }

        if ($record->course != SITEID && helper::is_shown_in_activity_chooser($record->id, $record->course)) {
            // The value a course tool had before placements, which restore and older sites use to show the tool.
            $record->coursevisible = constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER;
        }

        return $record;
    }
}
