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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Callbacks of the LTI source test fixture ltisource_testold.
 *
 * @package   ltisource_testold
 * @copyright 2026 Matt Porritt <matt.porritt@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add a known custom parameter to the launch.
 *
 * @param stdClass $instance The tool instance.
 * @param string $endpoint The launch endpoint.
 * @param array $requestparams The launch parameters.
 * @return array The parameters to add.
 */
function ltisource_testold_before_launch($instance, $endpoint, $requestparams) {
    return ['custom_oldsource' => 'old'];
}

/**
 * Record that the add instance hook ran.
 */
function ltisource_testold_add_instance_hook() {
    set_config('hookcalled', 1, 'ltisource_testold');
}

/**
 * Handle the fixture message type.
 *
 * @param stdClass $data The LTI request data.
 */
function ltisource_testold_fixture_message($data) {
    set_config('messagehandled', 1, 'ltisource_testold');
}
