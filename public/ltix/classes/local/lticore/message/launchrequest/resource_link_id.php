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

namespace core_ltix\local\lticore\message\launchrequest;

use core_ltix\local\lticore\exception\lti_exception;
use core_ltix\local\lticore\models\resource_link;
use core_ltix\local\ltiservice\service_helper;

/**
 * The resource_link_id that launch messages send to tools.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class resource_link_id {
    /**
     * Get the resource_link_id to send for a resource link.
     *
     * Tools know the link of an lti activity by the activity id. Other links send their own id with a prefix, so that it can
     * never be the same as an activity id.
     *
     * @param resource_link $resourcelink The resource link being launched.
     * @return string The resource_link_id.
     * @throws lti_exception If the link is an activity link and its activity does not exist.
     */
    public static function for_link(resource_link $resourcelink): string {
        if (
            $resourcelink->get('component') !== 'mod_lti'
                || $resourcelink->get('itemtype') !== 'mod_lti:activityplacement'
        ) {
            return 'link-' . $resourcelink->get('id');
        }

        $activityid = service_helper::get_tool_link_id($resourcelink);
        if ($activityid === null) {
            throw new lti_exception('errorresourcelinkactivitynotfound', 'core_ltix');
        }
        return (string) $activityid;
    }
}
