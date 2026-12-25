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

namespace mod_lti\local;

use core\context\module;
use core_ltix\local\lticore\models\resource_link;
use core_ltix\local\placement\service\resource_link_manager;
use core_text;

/**
 * Creates, updates and deletes the core_ltix resource link of a mod_lti activity.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_resource_link {
    /** @var string The resource link component. */
    public const COMPONENT = 'mod_lti';

    /** @var string The resource link item type of an activity placement. See mod/lti/db/lti.php. */
    public const ITEMTYPE = 'mod_lti:activityplacement';

    /**
     * Create the resource link for an activity, or update it if it already exists.
     *
     * @param \stdClass $lti The lti record, with its coursemodule set.
     * @param int $cmid The course module id.
     * @return resource_link The saved resource link.
     */
    public static function save(\stdClass $lti, int $cmid): resource_link {
        global $DB;

        $link = self::get($cmid);
        // Activities with no tool (manually configured, or restored without the tool) have a typeid of null or 0.
        $typeid = (int) ($lti->typeid ?? 0);
        $url = $lti->toolurl ?? '';
        $title = core_text::substr($lti->name, 0, 255);
        $text = $lti->intro ?? null;
        $textformat = $lti->introformat ?? FORMAT_MOODLE;
        // A link is gradable when its activity accepts grades back from the tool.
        $gradable = isset($lti->instructorchoiceacceptgrades) &&
            $lti->instructorchoiceacceptgrades == \core_ltix\constants::LTI_SETTING_ALWAYS;
        $launchcontainer = $lti->launchcontainer ?? \core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT;
        $customparams = !empty($lti->instructorcustomparameters) ? $lti->instructorcustomparameters : null;
        $icon = !empty($lti->icon) ? $lti->icon : null;

        if ($link) {
            resource_link_manager::update_resource_link($link, [
                'typeid' => $typeid,
                'url' => $url,
                'title' => $title,
                'text' => $text,
                'textformat' => $textformat,
                'gradable' => $gradable,
                'launchcontainer' => $launchcontainer,
                'customparams' => $customparams,
                'icon' => $icon,
            ]);
            return $link;
        }

        // The salt is generated when the activity is created and does not change, so it is only set when the link is
        // created and is never updated. Form data does not carry it, so a link created by an update takes the salt from
        // the activity record. Add, restore and the upgrade all create the link with the activity's salt.
        $servicesalt = $lti->servicesalt ?? ($DB->get_field('lti', 'servicesalt', ['id' => $lti->id]) ?: null);

        return resource_link_manager::create_resource_link(
            component: self::COMPONENT,
            itemtype: self::ITEMTYPE,
            context: module::instance($cmid),
            toolid: $typeid,
            itemid: $cmid,
            url: $url,
            title: $title,
            text: $text,
            textformat: $textformat,
            gradable: $gradable,
            servicesalt: $servicesalt,
            launchcontainer: $launchcontainer,
            icon: $icon,
            customparams: $customparams
        );
    }

    /**
     * Update the title of the resource link of an activity, if it has one.
     *
     * Used when the activity is renamed without going through the activity update, such as inline editing or Duplicate.
     *
     * @param int $cmid The course module id.
     * @param string $name The new activity name.
     */
    public static function update_title(int $cmid, string $name): void {
        $link = self::get($cmid);
        if ($link) {
            resource_link_manager::update_resource_link($link, ['title' => core_text::substr($name, 0, 255)]);
        }
    }

    /**
     * Delete the resource link of an activity, and with it the submissions and tool settings, if it has a link.
     *
     * @param int $cmid The course module id.
     */
    public static function delete(int $cmid): void {
        $link = self::get($cmid);
        if ($link) {
            resource_link_manager::delete_resource_link($link);
        }
    }

    /**
     * Get the resource link of an activity.
     *
     * @param int $cmid The course module id.
     * @return resource_link|null The resource link, or null if the activity has none.
     */
    public static function get(int $cmid): ?resource_link {
        return resource_link_manager::get_resource_link_by_item(self::COMPONENT, self::ITEMTYPE, $cmid);
    }
}
