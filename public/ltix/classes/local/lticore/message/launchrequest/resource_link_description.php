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

use core_ltix\local\lticore\models\resource_link;

/**
 * The resource link description that launch messages send to tools.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class resource_link_description {
    /**
     * Get the description of a resource link as plain text.
     *
     * @param resource_link $resourcelink The resource link being launched.
     * @return string|null The description, or null if the link has none.
     */
    public static function for_link(resource_link $resourcelink): ?string {
        $description = $resourcelink->get('text');
        if ($description === null) {
            return null;
        }

        $context = \context::instance_by_id($resourcelink->get('contextid'));
        $html = format_text($description, $resourcelink->get('textformat'), ['context' => $context]);

        // This may look weird, but this is required for new lines so we generate the same OAuth signature as the tool provider.
        return str_replace("\n", "\r\n", trim(html_to_text($html, 0, false)));
    }
}
