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

use core_courseformat\hook\after_cm_name_edited;

/**
 * Hook callbacks for mod_lti.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Keep the resource link title in step when an activity is renamed outside the activity update.
     *
     * This covers inline renaming and Duplicate, which renames the copy after it has been restored.
     *
     * @param after_cm_name_edited $hook The hook.
     */
    public static function after_cm_name_edited(after_cm_name_edited $hook): void {
        $cm = $hook->get_cm();
        if ($cm->modname === 'lti') {
            activity_resource_link::update_title($cm->id, $hook->get_newname());
        }
    }
}
