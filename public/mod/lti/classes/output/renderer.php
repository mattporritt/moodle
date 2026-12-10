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

/**
 * Renderer class for template library.
 *
 * @package    mod_lti
 * @copyright  2015 Ryan Wyllie <ryan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace mod_lti\output;

use plugin_renderer_base;

/**
 * Renderer class for template library.
 *
 * @package    mod_lti
 * @copyright  2015 Ryan Wyllie <ryan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0 MDL-90832 Use \core_ltix\output\renderer instead.
 */
#[\core\attribute\deprecated(
    reason: 'Use \core_ltix\output\renderer instead',
    since: '6.0',
    mdl: 'MDL-90832',
)]
class renderer extends plugin_renderer_base {
    /**
     * Render the reposting of the cross site request.
     *
     * @param repost_crosssite_page $page the page renderable.
     *
     * @return string rendered html for the page.
     */
    public function render_repost_crosssite_page(repost_crosssite_page $page): string {
        $data = $page->export_for_template($this);
        return parent::render_from_template('core_ltix/repost_crosssite', $data);
    }
}
