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
 * Handle sending a user to a tool provider to initiate a content-item selection.
 *
 * This script is kept so links to the old URL keep working. It runs the core_ltix script in place, with no redirect.
 *
 * @package mod_lti
 * @copyright  2015 Vital Source Technologies http://vitalsource.com
 * @author     Stephen Vickers
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0 MDL-91040 Use /ltix/contentitemselection.php instead.
 */

require_once(__DIR__ . '/../../config.php');

$course = get_course(required_param('course', PARAM_INT));
require_login($course);

// The core_ltix script takes a context and a placement type instead of a course, and checks the access to them.
$_POST['contextid'] = \core\context\course::instance($course->id)->id;
$_POST['placementtype'] = 'mod_lti:activityplacement';

require(__DIR__ . '/../../ltix/contentitemselection.php');
