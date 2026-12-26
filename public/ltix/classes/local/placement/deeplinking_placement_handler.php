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

use core\context;
use core_ltix\local\placement\contentitemformatter\content_item_data_formatter;

/**
 * Abstract class modelling deep linking placements.
 *
 * @package    core_ltix
 * @copyright  2025 Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class deeplinking_placement_handler implements placement_handler {
    /**
     * Require the capabilities that this placement needs before content can be selected for it.
     *
     * Runs when the selection starts and again when the tool returns the content, in addition to
     * 'moodle/course:manageactivities', which is always required. Throw a required_capability_exception to refuse the user.
     *
     * @param context $context the context the content is selected for. Always a course, or inside one.
     * @return void
     */
    public function content_item_selection_capabilities(context $context): void {
    }

    /**
     * Get the formatter that turns the content items a tool returns into the data that this placement uses.
     *
     * Without a formatter, the placement's JavaScript gets an object with the list of content items in its 'items' property.
     * The items are in the LTI 1.1 Content-Item format, which the items of an LTI 1.3 tool are converted to.
     *
     * @return content_item_data_formatter|null null to pass the content items on without formatting them.
     */
    public function get_content_item_data_formatter(): ?content_item_data_formatter {
        return null;
    }
}
