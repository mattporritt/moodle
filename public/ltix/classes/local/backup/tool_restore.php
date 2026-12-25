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
use core_ltix\local\lticore\models\resource_link;
use core_ltix\local\ltiopenid\registration_helper;
use core_ltix\local\placement\placement_repository;
use core_ltix\local\placement\placement_status;
use restore_path_element;
use restore_structure_step;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Restore helpers for the LTI data that core_ltix owns: tools, their config and resource links.
 *
 * This is the counterpart of {@see tool_backup}. A component that uses LTI creates one of these in its restore
 * structure step, adds the paths from {@see tool_restore::get_paths()}, and calls the matching method from the
 * step's process_* method for each element. A tool is restored only once per restore, however many items use it, and
 * the owner stores the returned tool id on its own item.
 *
 * The rules, by scenario (the same rules mod_lti has always used):
 *
 * - A course tool is created in the restored course, once per restore, with its config. The ltitype mapping makes
 *   every later item that uses it share it.
 * - A site tool is matched, not created. On the same site it is matched by id. Config is not restored for a matched tool.
 * - A site tool is not matched on another site. The item is restored with no tool.
 * - A course tool that already exists in the course with the same URL and name is reused instead of created.
 * - A resource link is restored with its item. Its item, context and tool follow the restored item and tool.
 * - The tool settings of a link follow the restored link and tool. With no restored tool they are not restored.
 * - The link text is a copy of the item's content, so it can hold content links. The owner decodes them by adding
 *   {@see tool_restore::get_decode_content()} to its restore task's decode contents.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_restore {
    /** @var string The restore mapping of the resource links, for owners to decode the content links in their text. */
    public const RESOURCE_LINK_MAPPING = 'ltiresourcelink';

    /** @var restore_structure_step The step that restores the item that uses the tool. */
    private restore_structure_step $step;

    /** @var bool Whether the last tool restored was created, rather than matched. Config is added only to new tools. */
    private bool $newtype = false;

    /** @var \stdClass[] The tool settings of the item, which wait for its resource link to be restored. */
    private array $toolsettings = [];

    /** @var resource_link|null The last resource link restored. */
    private ?resource_link $resourcelink = null;

    /**
     * Create the helper for a structure step.
     *
     * @param restore_structure_step $step The step that restores the item that uses the tool.
     */
    public function __construct(restore_structure_step $step) {
        $this->step = $step;
    }

    /**
     * Get the restore paths for the LTI data of an item.
     *
     * The step needs a process_* method for each path, named after the path element: process_ltitype, and so on.
     *
     * @param string $parentpath The path of the element the data is under, such as '/activity/lti'.
     * @return restore_path_element[] The paths.
     */
    public static function get_paths(string $parentpath): array {
        return [
            new restore_path_element('ltitype', "{$parentpath}/ltitype"),
            new restore_path_element('ltitypesconfig', "{$parentpath}/ltitype/ltitypesconfigs/ltitypesconfig"),
            new restore_path_element('ltitypesconfigencrypted', "{$parentpath}/ltitype/ltitypesconfigs/ltitypesconfigencrypted"),
            new restore_path_element('ltitoolproxy', "{$parentpath}/ltitype/ltitoolproxy"),
            new restore_path_element('ltitoolsetting', "{$parentpath}/ltitype/ltitoolproxy/ltitoolsettings/ltitoolsetting"),
            new restore_path_element('lticoursevisible', "{$parentpath}/lticoursevisible"),
            new restore_path_element('ltiresourcelink', "{$parentpath}/ltiresourcelink"),
            new restore_path_element('ltilinksetting', "{$parentpath}/ltiresourcelink/ltilinksettings/ltilinksetting"),
        ];
    }

    /**
     * Get the decode content that restores the content links in the text of the restored resource links.
     *
     * Backup encodes the links in every element, so the text of a link is encoded like the content it copies. A
     * component that restores resource links returns this from its restore task's define_decode_contents(), with
     * the decode rules for the links its content can hold.
     *
     * @return \restore_decode_content The decode content for the resource link text.
     */
    public static function get_decode_content(): \restore_decode_content {
        return new \restore_decode_content('lti_resource_link', ['text'], self::RESOURCE_LINK_MAPPING);
    }

    /**
     * Restore a tool, or match it to a tool that is already on the site.
     *
     * @param array|\stdClass $data The ltitype data from the backup.
     * @return int|null The id of the restored or matched tool, or null if there is none.
     */
    public function process_type(array|\stdClass $data): ?int {
        global $DB, $USER;

        $data = (object) $data;
        $oldid = $data->id;
        if (!empty($data->createdby)) {
            $data->createdby = $this->step->get_mappingid('user', $data->createdby) ?: $USER->id;
        }

        $courseid = $this->get_courseid();
        $data->course = ($this->step->get_mappingid('course', $data->course) == $courseid) ? $courseid : SITEID;

        // Try to find an existing tool with the same properties.
        $typeid = $this->find_existing_type($data);

        $this->newtype = false;
        if (!$typeid && $data->course == $courseid) {
            unset($data->toolproxyid); // Course tools can not use LTI 2.
            if (!empty($data->clientid)) {
                // Need to rebuild clientid to ensure uniqueness.
                $data->clientid = registration_helper::get()->new_clientid();
            }
            // The activity chooser option is held in the activity placement, which the new tool needs.
            $shown = ($data->coursevisible ?? null) == constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER;
            if ($shown) {
                $data->coursevisible = constants::LTI_COURSEVISIBLE_PRECONFIGURED;
            }
            $typeid = $DB->insert_record('lti_types', $data);
            if (($data->coursevisible ?? null) == constants::LTI_COURSEVISIBLE_PRECONFIGURED) {
                helper::set_shown_in_activity_chooser($typeid, $shown);
            }
            $this->newtype = true;
            $this->step->set_mapping('ltitype', $oldid, $typeid);
        }

        return $typeid ?: null;
    }

    /**
     * Restore a tool config value. Config is added only when the tool was created by this restore.
     *
     * @param array|\stdClass $data The ltitypesconfig data from the backup.
     */
    public function process_type_config(array|\stdClass $data): void {
        global $DB;

        $data = (object) $data;
        $data->typeid = $this->step->get_new_parentid('ltitype');

        if ($data->typeid && $this->newtype) {
            if ($data->name == 'servicesalt') {
                $data->value = uniqid('', true);
            }
            if ($data->name == 'coursevisible' && $data->value == constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER) {
                $data->value = constants::LTI_COURSEVISIBLE_PRECONFIGURED;
            }
            $DB->insert_record('lti_types_config', $data);
            $this->add_deep_linking_placement_config($data->typeid, $data->name, $data->value);
        }
    }

    /**
     * Restore an encrypted tool config value, such as the key or secret.
     *
     * @param array|\stdClass $data The ltitypesconfigencrypted data from the backup.
     */
    public function process_type_config_encrypted(array|\stdClass $data): void {
        global $DB;

        $data = (object) $data;
        $data->typeid = $this->step->get_new_parentid('ltitype');

        if ($data->typeid && $this->newtype) {
            $data->value = $this->step->decrypt($data->value);
            if (!is_null($data->value)) {
                $DB->insert_record('lti_types_config', $data);
            }
        }
    }

    /**
     * Restore the tool settings of an item for an LTI 2 tool.
     *
     * The settings belong to the resource link of the item, which comes later in the backup, so
     * {@see self::process_resource_link()} saves them. A backup made before 6.0 has no resource link and its settings are not
     * restored, as it selected them by the wrong id and they may be those of another activity.
     *
     * @param array|\stdClass $data The ltitoolsetting data from the backup.
     */
    public function process_tool_setting(array|\stdClass $data): void {
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $this->toolsettings[] = $data;
    }

    /**
     * Restore the visibility of a tool in the course.
     *
     * Every activity using the tool carries it. It is only applied when the course has not already chosen whether to show the
     * tool. A course backup also carries the placement statuses, which {@see self::restore_placement_status()} applies
     * afterwards.
     *
     * @param array|\stdClass $data The lticoursevisible data from the backup.
     */
    public function process_course_visible(array|\stdClass $data): void {
        $data = (object) $data;
        $typeid = $this->step->get_new_parentid('ltitype');
        if (!$typeid) {
            return;
        }
        $courseid = $this->get_courseid();
        $shown = $data->coursevisible == constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER;

        $placementid = placement_repository::get_placement_id($typeid, 'mod_lti:activityplacement', true);
        $contextid = \core\context\course::instance($courseid)->id;
        if ($placementid && placement_repository::get_placement_status($placementid, $contextid) === null) {
            helper::set_activity_placement_status_in_course($typeid, $courseid, $shown);
        }
    }

    /**
     * Restore the status a placement had in the course.
     *
     * Call this after the activities are restored, as that is when course tools are created. The status is skipped when its
     * tool was not restored: a course tool which no activity uses, or a site tool in a backup from another site.
     *
     * @param array|\stdClass $data The ltiplacementstatus data from the backup.
     */
    public function restore_placement_status(array|\stdClass $data): void {
        global $DB;

        $data = (object) $data;
        $typeid = $this->step->get_mappingid('ltitype', $data->toolid);
        if (
            !$typeid && $this->step->get_task()->is_samesite()
            && $DB->record_exists('lti_types', ['id' => $data->toolid, 'course' => SITEID])
        ) {
            $typeid = $data->toolid;
        }
        if (!$typeid) {
            return;
        }

        $status = placement_status::from((int) $data->status);
        if ($data->placementtype === 'mod_lti:activityplacement') {
            // This also updates the course override, which would otherwise disagree with the status.
            helper::set_activity_placement_status_in_course($typeid, $this->get_courseid(), $status === placement_status::ENABLED);
            return;
        }

        $placementid = placement_repository::get_placement_id($typeid, $data->placementtype, true);
        if ($placementid) {
            placement_repository::set_placement_status(
                $placementid,
                \core\context\course::instance($this->get_courseid())->id,
                $status
            );
        }
    }

    /**
     * Restore the resource link of an item, with its tool settings.
     *
     * The link takes the restored item, its context and its tool. Its services salt is the one of the restored item,
     * which restore generates new, so launches of the item and the link agree. The link gets a new id.
     *
     * @param array|\stdClass $data The ltiresourcelink data from the backup.
     * @param string $component The component that owns the link.
     * @param string $itemtype The type of the link within the component.
     * @param int $itemid The id of the restored item.
     * @param int $contextid The id of the context of the restored item.
     * @param string|null $servicesalt The services salt of the restored item.
     * @return resource_link The restored link.
     */
    public function process_resource_link(
        array|\stdClass $data,
        string $component,
        string $itemtype,
        int $itemid,
        int $contextid,
        ?string $servicesalt
    ): resource_link {
        global $DB;

        $data = (object) $data;

        $link = resource_link::get_record(['component' => $component, 'itemtype' => $itemtype, 'itemid' => $itemid]);
        $link = $link ?: new resource_link();
        $link->from_record((object) [
            // A tool that was not restored leaves the link with no tool, as it does the item.
            'typeid' => (int) $this->step->get_mappingid('ltitype', $data->typeid ?? 0, 0),
            'component' => $component,
            'itemtype' => $itemtype,
            'itemid' => $itemid,
            'contextid' => $contextid,
            'url' => $data->url,
            'title' => $data->title,
            'text' => $data->text ?? null,
            'textformat' => $data->textformat,
            'gradable' => $data->gradable,
            'launchcontainer' => $data->launchcontainer,
            'customparams' => $data->customparams ?? null,
            'icon' => $data->icon ?? null,
            'servicesalt' => $servicesalt,
        ]);
        $link->save();

        // The tool proxy comes from the restored tool, as only the first item that uses a tool restores it.
        $toolproxyid = $this->toolsettings ? $DB->get_field('lti_types', 'toolproxyid', ['id' => $link->get('typeid')]) : null;
        if ($toolproxyid) {
            foreach ($this->toolsettings as $toolsetting) {
                $toolsetting->toolproxyid = $toolproxyid;
                $toolsetting->resourcelinkid = $link->get('id');
                $DB->insert_record('lti_tool_settings', $toolsetting);
            }
        }
        $this->toolsettings = [];
        $this->resourcelink = $link;

        // The link text is a copy of the item's content, so it holds content-link placeholders that restore decodes later.
        // The owner decodes the 'text' field of the mapped links, see {@see tool_restore::RESOURCE_LINK_MAPPING}.
        $this->step->set_mapping(self::RESOURCE_LINK_MAPPING, $data->id, $link->get('id'));

        return $link;
    }

    /**
     * Add the deep linking config of a restored course tool to its activity placement, as the upgrade does for existing tools.
     *
     * @param int $typeid The id of the tool.
     * @param string $name The name of the tool config value.
     * @param string|null $value The tool config value.
     */
    private function add_deep_linking_placement_config(int $typeid, string $name, ?string $value): void {
        $names = ['contentitem' => 'supports_deep_linking', 'toolurl_ContentItemSelectionRequest' => 'deep_linking_url'];
        if (!isset($names[$name]) || (string) $value === '') {
            return;
        }
        $placementid = placement_repository::get_placement_id($typeid, 'mod_lti:activityplacement');
        if ($placementid) {
            placement_repository::insert_or_update_placement_config((object) [
                'placementid' => $placementid,
                'name' => $names[$name],
                'value' => $value,
            ]);
        }
    }

    /**
     * Restore a tool setting of a resource link, for a tool with no tool proxy.
     *
     * The setting goes with the link restored by {@see self::process_resource_link()}, which the backup holds it under.
     *
     * @param array|\stdClass $data The ltilinksetting data from the backup.
     */
    public function process_link_setting(array|\stdClass $data): void {
        global $DB;

        $data = (object) $data;
        $data->typeid = $this->resourcelink->get('typeid');

        if (!$data->typeid) {
            return;
        }

        $data->course = $this->get_courseid();
        $data->resourcelinkid = $this->resourcelink->get('id');
        $DB->insert_record('lti_tool_settings', $data);
    }

    /**
     * Find a tool on this site that matches a tool from the backup.
     *
     * @param \stdClass $data The ltitype data from the backup.
     * @return int|null The id of the matching tool, or null if there is none.
     */
    private function find_existing_type(\stdClass $data): ?int {
        global $DB;

        if ($typeid = $this->step->get_mappingid('ltitype', $data->id)) {
            return $typeid;
        }

        $params = (array) $data;
        if ($this->step->get_task()->is_samesite()) {
            // If we are restoring on the same site, try to find a tool with the same id.
            $sql = 'id = :id AND course = :course';
            $sql .= ($data->toolproxyid) ? ' AND toolproxyid = :toolproxyid' : ' AND toolproxyid IS NULL';
            if ($DB->record_exists_select('lti_types', $sql, $params)) {
                $this->step->set_mapping('ltitype', $data->id, $data->id);
                if ($data->toolproxyid) {
                    $this->step->set_mapping('ltitoolproxy', $data->toolproxyid, $data->toolproxyid);
                }
                return $data->id;
            }
        }

        if ($data->course != $this->get_courseid()) {
            // Site tools are not backed up and are not restored.
            return null;
        }

        // Now try to find the same tool on the current site available in this course.
        // Compare only the fields baseurl, course and name, if they are the same we assume it is the same tool.
        // LTI 2 is not possible in the course so we add "toolproxyid IS NULL" to the query.
        $sql = 'SELECT id
                  FROM {lti_types}
                 WHERE ' . $DB->sql_compare_text('baseurl', 255) . ' = ' . $DB->sql_compare_text(':baseurl', 255) . '
                       AND course = :course AND name = :name AND toolproxyid IS NULL';
        if ($type = $DB->get_record_sql($sql, $params, IGNORE_MULTIPLE)) {
            $this->step->set_mapping('ltitype', $data->id, $type->id);
            return (int) $type->id;
        }

        return null;
    }

    /**
     * Get the id of the course being restored into.
     *
     * @return int The course id.
     */
    private function get_courseid(): int {
        return (int) $this->step->get_task()->get_courseid();
    }
}
