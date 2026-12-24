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

namespace core_ltix\local\placement;

use core\exception\coding_exception;

/**
 * Placement repository class.
 *
 * This class abstracts the data access layer, encapsulating the logic for retrieving and manipulating placement-related
 * data through dedicated methods.
 *
 * @package    core_ltix
 * @copyright  2025 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class placement_repository {
    /**
     * Whether a placement of a given type is enabled in a particular tool in a given course.
     *
     * @param string $placementtype The placement type string. e.g. 'mod_lti:activityplacement'.
     * @param int $toolid The tool ID.
     * @param int $courseid The course ID.
     * @return bool Whether the placement of a given type is enabled for the tool in the course.
     * @throws coding_exception If the provided placement type is not valid.
     * @throws \dml_exception
     */
    public static function is_placement_enabled_for_tool_in_course(string $placementtype, int $toolid, int $courseid): bool {
        global $DB;

        [$fromwhere, $params] = self::get_enabled_placement_sql($placementtype, $courseid);

        return $DB->record_exists_sql("SELECT p.id $fromwhere AND t.id = :toolid", $params + ['toolid' => $toolid]);
    }

    /**
     * Get a list of tools having an enabled placement of the given type in the given context.
     *
     * Omits placements for tools not available to the context (e.g. excludes placements for hidden tools).
     *
     * @param string $placementtype the placement type string
     * @param int $courseid the course id
     * @return array the list of placements
     * @throws coding_exception if the placement type is invalid.
     */
    public static function get_tools_with_enabled_placement_in_course(string $placementtype, int $courseid): array {
        global $DB;

        [$fromwhere, $params] = self::get_enabled_placement_sql($placementtype, $courseid);

        return $DB->get_records_sql("SELECT t.* $fromwhere", $params);
    }

    /**
     * Get the SQL finding the tools which are available in a course and have a placement of the given type enabled there.
     *
     * The tool is aliased as 't' and its placement as 'p'. Further conditions can be appended with AND.
     *
     * @param string $placementtype the placement type string.
     * @param int $courseid the course id.
     * @return array the FROM and WHERE clauses, and their parameters.
     * @throws coding_exception if the placement type is invalid.
     * @throws \dml_exception
     */
    private static function get_enabled_placement_sql(string $placementtype, int $courseid): array {
        global $DB, $SITE;

        if (!placements_manager::is_valid_placement_type($placementtype)) {
            throw new coding_exception("Invalid placement type.");
        }

        $coursecontext = \core\context\course::instance($courseid);
        $coursecategory = $DB->get_field('course', 'category', ['id' => $courseid]);

        $sql = <<<EOF
            FROM {lti_types} t
            JOIN {lti_placement} p ON t.id = p.toolid
            JOIN {lti_placement_type} pt ON p.placementtypeid = pt.id AND pt.type = :placementtype
            LEFT JOIN {lti_placement_config} pc ON p.id = pc.placementid AND pc.name = :placementconfigname
            LEFT JOIN {lti_placement_status} ps ON p.id = ps.placementid AND ps.contextid = :contextid
            LEFT JOIN {lti_types_categories} tc ON t.id = tc.typeid
            WHERE t.state = :active
                AND t.course IN (:courseid, :siteid)
                AND (tc.id IS NULL OR tc.categoryid = :categoryid)
                AND t.coursevisible = :coursevisible
                AND (
                    ps.status = :placementenabledstatus
                    OR (ps.status IS NULL AND pc.value = :placementconfigvalue)
                )
        EOF;

        $params = [
            'placementtype' => $placementtype,
            'contextid' => $coursecontext->id,
            'active' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'siteid' => $SITE->id,
            'courseid' => $courseid,
            'categoryid' => $coursecategory,
            'placementenabledstatus' => placement_status::ENABLED->value,
            'placementconfigname' => 'default_usage',
            'placementconfigvalue' => 'enabled',
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
        ];

        return [$sql, $params];
    }

    /**
     * Get placement configuration for a specific tool and placement type.
     *
     * @param int $toolid The tool ID to get placement config for
     * @param string $placementtype The placement type string
     * @return \stdClass Object containing placement configuration
     * @throws coding_exception if the placement type is invalid.
     * @throws \dml_exception
     */
    public static function get_placement_config_by_placement_type(int $toolid, string $placementtype): \stdClass {
        global $DB;

        if (!placements_manager::is_valid_placement_type($placementtype)) {
            throw new coding_exception("Invalid placement type.");
        }

        $sql = "SELECT c.name, c.value
                  FROM {lti_placement_config} c
                  JOIN {lti_placement} p ON p.id = c.placementid
                  JOIN {lti_placement_type} pt ON pt.id = p.placementtypeid
                 WHERE p.toolid = :toolid AND pt.type = :placementtype";

        $params = [
            'toolid' => $toolid,
            'placementtype' => $placementtype,
        ];

        $configrecords = $DB->get_records_sql($sql, $params);

        $configs = new \stdClass();
        foreach ($configrecords as $record) {
            $configs->{$record->name} = $record->value;
        }

        return $configs;
    }

    /**
     * Load the placement configuration from the database.
     *
     * @param int $toolid The tool id.
     * @return object The placement configuration, in the form described by {@see self::update_placement_config()}.
     * @throws \dml_exception
     */
    public static function load_placement_config(int $toolid): object {
        global $DB;

        $config = new \stdClass();

        // Get the placement types for this tool.
        $toolplacements = $DB->get_records_menu('lti_placement', ['toolid' => $toolid], 'id ASC', 'id,placementtypeid');

        $config->toolplacements = array_values($toolplacements);

        // Get the placement configs for this tool.
        $configrecords = $DB->get_records_list('lti_placement_config', 'placementid', array_keys($toolplacements));

        foreach ($configrecords as $record) {
            // Suffix to append to the config element names so that they match the form element names.
            $elementsuffix = '_placementconfig' . $toolplacements[$record->placementid];

            $config->{$record->name . $elementsuffix} = $record->value;
        }

        return $config;
    }

    /**
     * Save the placement configuration for a tool type.
     *
     * The tool ends up with exactly the placements listed in $config->toolplacements: missing ones are created, and any
     * others are deleted along with their configuration and status.
     *
     * $config has these properties:
     * - toolplacements: int[] ids of the placement types (lti_placement_type.id) the tool has a placement for.
     * - <name>_placementconfig<placementtypeid>: the value of the setting <name> for the placement of that type. For
     *   example, default_usage_placementconfig3 sets 'default_usage' ('enabled' or 'disabled') for placement type 3.
     *
     * Other properties are ignored. Settings which are not passed keep their stored value. A default_usage which is
     * neither passed nor stored is 'enabled' if other settings are passed for the placement, and 'disabled' if not.
     *
     * @param object $type The tool type object, of which only the id is used.
     * @param object $config The placement configuration.
     * @return void
     * @throws coding_exception if a listed placement type does not exist.
     * @throws \dml_exception
     */
    public static function update_placement_config(object $type, object $config): void {
        global $DB;

        $placementtypeids = $config->toolplacements;
        $registeredplacementtypes = $DB->get_records('lti_placement_type');

        // Check every listed type before writing anything.
        $unknownids = array_diff($placementtypeids, array_keys($registeredplacementtypes));
        if (!empty($unknownids)) {
            throw new coding_exception('Invalid placement type id: ' . implode(', ', $unknownids));
        }

        $transaction = $DB->start_delegated_transaction();

        foreach ($placementtypeids as $placementtypeid) {
            $placementdata = [
                'toolid' => $type->id,
                'placementtypeid' => $placementtypeid,
            ];

            // Use the existing placement ID if found; otherwise, insert a new record and return its ID.
            $placementid = $DB->get_field('lti_placement', 'id', $placementdata)
                ?: $DB->insert_record('lti_placement', $placementdata);

            // Now save the placement config for this placement.
            // Suffix used for the config element names in $config.
            $elementsuffix = "_placementconfig{$placementtypeid}";

            // Get config for this placement type from $config.
            $placementconfig = array_filter(
                get_object_vars($config),
                fn($val, $key) => str_ends_with($key, $elementsuffix),
                ARRAY_FILTER_USE_BOTH
            );

            // If not passed in, keep the stored default usage. A new placement is disabled when it has no config.
            $placementconfig["default_usage{$elementsuffix}"] ??= $DB->get_field(
                'lti_placement_config',
                'value',
                ['placementid' => $placementid, 'name' => 'default_usage']
            ) ?: (empty($placementconfig) ? 'disabled' : 'enabled');

            // Save the config values.
            foreach ($placementconfig as $name => $value) {
                $configrow = (object) [
                    'placementid' => $placementid,
                    'name' => str_replace($elementsuffix, '', $name),
                    'value' => $value,
                ];

                self::insert_or_update_placement_config($configrow);
            }
        }

        // Remove any placement config records that are not in the current list.
        $idstoremove = array_diff(array_keys($registeredplacementtypes), $placementtypeids);

        if (!empty($idstoremove)) {
            self::delete_tool_placements($type->id, $idstoremove);
        }

        $transaction->allow_commit();
    }

    /**
     * Insert or update a placement config record.
     *
     * @param object $record Placement config record.
     * @return void
     * @throws \dml_exception
     */
    public static function insert_or_update_placement_config(object $record): void {
        global $DB;

        // Check if the record already exists.
        $existingrecord = $DB->get_record('lti_placement_config', [
            'placementid' => $record->placementid,
            'name' => $record->name,
        ]);

        // Update the existing placement config if found; otherwise, insert a new record.
        if ($existingrecord) {
            $record->id = $existingrecord->id;
            $DB->update_record('lti_placement_config', $record);
        } else {
            $DB->insert_record('lti_placement_config', $record);
        }
    }

    /**
     * Removes tool placements and related config.
     *
     * @param int $toolid The tool ID.
     * @param array $placementtypeids (optional) Array of placement type IDs used to specify only specific tool placements
     *                                to delete. If not specified, all tool placements will be deleted.
     * @return void
     * @throws \dml_exception
     */
    public static function delete_tool_placements(int $toolid, array $placementtypeids = []): void {
        global $DB;

        $sqlparams = ['toolid' => $toolid];
        $wheresql = "toolid = :toolid";

        // Add placement type filter if placement type IDs have been provided.
        if (!empty($placementtypeids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($placementtypeids, SQL_PARAMS_NAMED);
            $wheresql .= " AND placementtypeid $insql";
            $sqlparams += $inparams;
        }

        // Build subquery used for both placement config and placement status deletions.
        $subquery = "placementid IN (SELECT id FROM {lti_placement} WHERE $wheresql)";

        $transaction = $DB->start_delegated_transaction();

        // Delete related placement configs.
        $DB->delete_records_select('lti_placement_config', $subquery, $sqlparams);

        // Delete related placement statuses.
        $DB->delete_records_select('lti_placement_status', $subquery, $sqlparams);

        // Delete the placements.
        $DB->delete_records_select('lti_placement', $wheresql, $sqlparams);

        $transaction->allow_commit();
    }

    /**
     * Removes the placement status overrides set in a context.
     *
     * @param int $contextid The context ID.
     * @return void
     * @throws \dml_exception
     */
    public static function delete_placement_statuses_in_context(int $contextid): void {
        global $DB;

        $DB->delete_records('lti_placement_status', ['contextid' => $contextid]);
    }

    /**
     * Get the tools which have a placement of the given type enabled, without looking at any one course.
     *
     * A site tool is included when the placement is enabled by default, whatever any course says. A course tool can only be used
     * in its own course, so the status set there is used first.
     *
     * @param string $placementtype the placement type string.
     * @return array the tool records, keyed by id.
     * @throws coding_exception if the placement type is invalid.
     * @throws \dml_exception
     */
    public static function get_tools_with_enabled_placement(string $placementtype): array {
        global $DB;

        if (!placements_manager::is_valid_placement_type($placementtype)) {
            throw new coding_exception("Invalid placement type.");
        }

        $sql = "SELECT t.*
                  FROM {lti_types} t
                  JOIN {lti_placement} p ON p.toolid = t.id
                  JOIN {lti_placement_type} pt ON pt.id = p.placementtypeid
             LEFT JOIN {lti_placement_config} pc ON pc.placementid = p.id AND pc.name = :configname
             LEFT JOIN {context} ctx ON ctx.instanceid = t.course AND ctx.contextlevel = :contextlevel AND t.course <> :siteid
             LEFT JOIN {lti_placement_status} ps ON ps.placementid = p.id AND ps.contextid = ctx.id
                 WHERE pt.type = :placementtype
                       AND t.coursevisible = :coursevisible
                       AND (ps.status = :enabledstatus OR (ps.status IS NULL AND pc.value = :configvalue))
              ORDER BY t.state DESC, t.timemodified DESC";

        return $DB->get_records_sql($sql, [
            'placementtype' => $placementtype,
            'configname' => 'default_usage',
            'configvalue' => 'enabled',
            'contextlevel' => CONTEXT_COURSE,
            'siteid' => SITEID,
            'enabledstatus' => placement_status::ENABLED->value,
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
        ]);
    }

    /**
     * Get the id of a tool's placement of the given type, optionally creating the placement.
     *
     * A created placement is disabled by default.
     *
     * @param int $toolid the tool id.
     * @param string $placementtype the placement type string.
     * @param bool $create whether to create the placement when the tool has none.
     * @return int|null the placement id, or null if there is none or the placement type is not registered.
     * @throws \dml_exception
     */
    public static function get_placement_id(int $toolid, string $placementtype, bool $create = false): ?int {
        global $DB;

        $placementtypeid = $DB->get_field('lti_placement_type', 'id', ['type' => $placementtype]);
        if (!$placementtypeid) {
            return null;
        }

        $params = ['toolid' => $toolid, 'placementtypeid' => $placementtypeid];
        $placementid = $DB->get_field('lti_placement', 'id', $params);
        if (!$placementid && $create) {
            $placementid = $DB->insert_record('lti_placement', $params);
            self::insert_or_update_placement_config((object) [
                'placementid' => $placementid,
                'name' => 'default_usage',
                'value' => 'disabled',
            ]);
        }

        return $placementid ?: null;
    }

    /**
     * Get the status a placement has been given in a context.
     *
     * @param int $placementid the placement id.
     * @param int $contextid the context id.
     * @return placement_status|null the status, or null if the context has none and the placement's default applies.
     * @throws \dml_exception
     */
    public static function get_placement_status(int $placementid, int $contextid): ?placement_status {
        global $DB;

        $status = $DB->get_field('lti_placement_status', 'status', ['placementid' => $placementid, 'contextid' => $contextid]);

        return $status === false ? null : placement_status::from((int) $status);
    }

    /**
     * Set the status of a placement in a context.
     *
     * @param int $placementid the placement id.
     * @param int $contextid the context id.
     * @param placement_status $status the status.
     * @return void
     * @throws \dml_exception
     */
    public static function set_placement_status(int $placementid, int $contextid, placement_status $status): void {
        global $DB;

        $params = ['placementid' => $placementid, 'contextid' => $contextid];
        if ($id = $DB->get_field('lti_placement_status', 'id', $params)) {
            $DB->set_field('lti_placement_status', 'status', $status->value, ['id' => $id]);
        } else {
            $DB->insert_record('lti_placement_status', $params + ['status' => $status->value]);
        }
    }

    /**
     * Remove the status of a placement in a context, so that the placement's default applies there.
     *
     * @param int $placementid the placement id.
     * @param int $contextid the context id.
     * @return void
     * @throws \dml_exception
     */
    public static function delete_placement_status(int $placementid, int $contextid): void {
        global $DB;

        $DB->delete_records('lti_placement_status', ['placementid' => $placementid, 'contextid' => $contextid]);
    }
}
