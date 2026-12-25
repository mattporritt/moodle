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

namespace core_ltix\local\placement\service;

use core\context;
use core_ltix\constants;
use core_ltix\local\lticore\models\resource_link;

/**
 * Placement resource link manager class.
 *
 * This placement service class provides standard CRUD functionality for resource link data.
 *
 * @package    core_ltix
 * @copyright  2025 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class resource_link_manager {
    /**
     * Creates a resource link.
     *
     * This method allows creation of resource links for a specified placement in a given tool.
     * Before creation is allowed, the context is validated, and the item type must be a registered placement type of the
     * component.
     *
     * The tool and its placement are not checked. Placement status controls where a tool is offered, not which links can
     * exist: activities keep their link when the tool is hidden or switched off. Code offering tools to a user must check
     * the status itself, with {@see \core_ltix\local\placement\placement_repository::is_placement_enabled_for_tool_in_course()}.
     *
     * This method has many parameters and several of the same type, so call it with named arguments to avoid swapping
     * two of them, for example `create_resource_link(component: 'mod_lti', itemtype: 'mod_lti:activityplacement', ...)`.
     *
     * @param string $component The component that owns the resource link. e.g. 'mod_lti'.
     * @param string $itemtype The item type (placement type) of the resource link. e.g. 'mod_lti:activityplacement'.
     * @param context $context The context associated with the placement type.
     * @param int $toolid The tool ID.
     * @param int $itemid The ID of the item the resource link is attached to.
     * @param string $url The resource link URL.
     * @param string $title The title of the resource link.
     * @param string|null $text The description of the resource being linked to.
     * @param string $textformat The format of the text field (e.g. FORMAT_MOODLE, FORMAT_HTML, ...).
     * @param bool $gradable Whether the link supports score posting from the tool.
     * @param string|null $servicesalt The LTI 1.0/1.1 hash salt used in generation of lis_result_sourcedid.
     * @param int|null $launchcontainer Constant that specifies the link should be displayed
     *                                     (e.g. LTI_LAUNCH_CONTAINER_DEFAULT, LTI_LAUNCH_CONTAINER_WINDOW, etc).
     * @param string|null $icon The icon associated to the resource link.
     * @param string|null $customparams The additional custom parameters that should be included in launches.
     * @return resource_link The created resource link persistent object.
     * @throws \coding_exception If the context is not a course or module context, the item type is not a registered placement
     *                           type, or it belongs to another component.
     * @throws \core\invalid_persistent_exception If the data is not valid, for example a title that is too long.
     */
    public static function create_resource_link(
        string $component,
        string $itemtype,
        context $context,
        int $toolid,
        int $itemid,
        string $url,
        string $title,
        ?string $text = null,
        string $textformat = FORMAT_MOODLE,
        bool $gradable = false,
        ?string $servicesalt = null,
        ?int $launchcontainer = constants::LTI_LAUNCH_CONTAINER_DEFAULT,
        ?string $icon = null,
        ?string $customparams = null
    ): resource_link {
        global $DB;

        // Validate the context. Currently, tools can only be used within the course or module context. This check ensures
        // that the provided context is one of these two types.
        // NOTE: If tool usage is expanded to support additional contexts in the future, this validation logic will need
        // to be revisited and updated accordingly.
        if (!($context instanceof \core\context\course || $context instanceof \core\context\module)) {
            throw new \coding_exception("Invalid context.");
        }

        $placementcomponent = $DB->get_field('lti_placement_type', 'component', ['type' => $itemtype]);
        if ($placementcomponent === false) {
            throw new \coding_exception("Invalid placement type: '{$itemtype}'.");
        }

        if ($component !== $placementcomponent) {
            throw new \coding_exception(
                "Invalid component: '{$component}'. The item type '{$itemtype}' belongs to '{$placementcomponent}'."
            );
        }

        $resourcelink = new resource_link(0, (object) [
            'typeid' => $toolid,
            'component' => $component,
            'itemtype' => $itemtype,
            'contextid' => $context->id,
            'itemid' => $itemid,
            'url' => $url,
            'title' => $title,
            ...(isset($text) ? ['text' => $text] : []),
            'textformat' => $textformat,
            'gradable' => $gradable,
            ...(!empty($servicesalt) ? ['servicesalt' => $servicesalt] : []),
            ...(isset($launchcontainer) ? ['launchcontainer' => $launchcontainer] : []),
            ...(!empty($icon) ? ['icon' => $icon] : []),
            ...(!empty($customparams) ? ['customparams' => $customparams] : []),
        ]);

        return $resourcelink->create();
    }

    /**
     * Returns a resource link by ID.
     *
     * @param int $id The ID of the resource link to return.
     * @return resource_link|null The resource link persistent object, or null if it does not exist.
     */
    public static function get_resource_link_by_id(int $id): ?resource_link {
        $resourcelink = resource_link::get_record(['id' => $id]);

        return $resourcelink ?: null;
    }

    /**
     * Returns a resource link by the item it is attached to.
     *
     * A resource link is identified by its component, item type and item ID. The item ID alone is not unique, as it may be
     * shared by links of different components and item types.
     *
     * @param string $component The component that owns the resource link. e.g. 'mod_lti'.
     * @param string $itemtype The item type of the resource link. e.g. 'mod_lti:activityplacement'.
     * @param int $itemid The item ID of the resource link to return.
     * @return resource_link|null The resource link persistent object, or null if it does not exist.
     */
    public static function get_resource_link_by_item(string $component, string $itemtype, int $itemid): ?resource_link {
        $resourcelink = resource_link::get_record([
            'component' => $component,
            'itemtype' => $itemtype,
            'itemid' => $itemid,
        ]);

        return $resourcelink ?: null;
    }

    /**
     * Updates the properties of a resource link.
     *
     * This method allows updating the allowed properties of a resource link based on the provided 'updatedata' array.
     * Properties such as 'component', 'itemtype', 'itemid', 'contextid' and 'servicesalt' cannot be updated, as there are
     * no valid use cases for modifying these properties directly. Passing any of them, or any other key that is not an
     * allowed property, throws a coding exception and nothing is updated. The 'typeid' can be updated as an item may be
     * matched to a tool after its link was created.
     *
     * @param resource_link $resourcelink The resource link to update.
     * @param array $updatedata An associative array of data to update.
     * @return bool True on success, or false if no updates were made.
     * @throws \coding_exception If the update data has a property that is not allowed to be updated.
     * @throws \core\invalid_persistent_exception If the data is not valid, for example a title that is too long.
     */
    public static function update_resource_link(resource_link $resourcelink, array $updatedata): bool {
        // Define allowed resource link properties that can be updated.
        $allowedproperties = ['typeid', 'url', 'title', 'text', 'textformat', 'gradable', 'launchcontainer', 'icon',
            'customparams'];

        // Reject any properties that are not allowed to be updated, so a mistake in the caller is not hidden.
        $disallowed = array_diff(array_keys($updatedata), $allowedproperties);
        if (!empty($disallowed)) {
            throw new \coding_exception('Resource link properties cannot be updated: ' . implode(', ', $disallowed));
        }

        // Early return if there is no data to update.
        if (empty($updatedata)) {
            return false;
        }

        // Loop through update data and set values.
        foreach ($updatedata as $property => $value) {
            $resourcelink->set($property, $value);
        }

        return $resourcelink->update();
    }

    /**
     * Deletes a resource link, its submissions and its tool settings.
     *
     * The submissions and settings belong to the link, so they are deleted with it for every component that owns
     * links.
     *
     * @param resource_link $resourcelink The resource link to delete.
     * @return bool True on success, or false if no deletion was performed.
     */
    public static function delete_resource_link(resource_link $resourcelink): bool {
        global $DB;

        $DB->delete_records('lti_submission', ['ltiresourcelinkid' => $resourcelink->get('id')]);
        $DB->delete_records('lti_tool_settings', ['resourcelinkid' => $resourcelink->get('id')]);
        return $resourcelink->delete();
    }
}
