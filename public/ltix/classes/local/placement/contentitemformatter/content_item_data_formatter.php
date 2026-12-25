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

namespace core_ltix\local\placement\contentitemformatter;

/**
 * Turns the content items that a tool returns into the data that a placement uses.
 *
 * A placement provides its formatter through deeplinking_placement_handler::get_content_item_data_formatter().
 *
 * @package    core_ltix
 * @copyright  2025 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class content_item_data_formatter {
    /**
     * Format the content items.
     *
     * The result is passed as JSON to processContentItemReturnData() in the placement's JavaScript module, which extends
     * core_ltix/contentitem_selection.
     *
     * @param array $contentitems the content items the tool returned, as objects in the LTI 1.1 Content-Item format.
     * @param object $tool the tool, a record from the lti_types table.
     * @return object|null the formatted data, or null if there is nothing to pass on.
     */
    abstract public function format(array $contentitems, object $tool): ?object;
}
