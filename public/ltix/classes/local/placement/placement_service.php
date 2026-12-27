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

use core_ltix\helper;
use core_ltix\local\lticore\models\resource_link;

/**
 * Placement service class.
 *
 * @package    core_ltix
 * @copyright  2025 Muhammad Arnaldo <muhammad.arnaldo@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class placement_service {
    /**
     * Get the launch container for a resource link.
     *
     * This lets a placement decide how to present a link before it is launched. The link's launch container is used, then
     * the tool's, then embed without blocks. Phones and tablets always replace the Moodle window.
     *
     * The tool is the link's tool or, for a link without one, the configured site tool matching the link's URL, as when an
     * activity is launched.
     *
     * @param resource_link $link The resource link.
     * @return int One of the \core_ltix\constants::LTI_LAUNCH_CONTAINER_* constants.
     */
    public static function get_launch_container_for_link(resource_link $link): int {
        $typeid = $link->get('typeid');
        if (!$typeid && ($tool = helper::get_tool_by_url_match($link->get('url')))) {
            $typeid = $tool->id;
        }

        return (int) helper::get_launch_container(
            (object) ['launchcontainer' => $link->get('launchcontainer')],
            $typeid ? helper::get_type_config($typeid) : []
        );
    }
}
