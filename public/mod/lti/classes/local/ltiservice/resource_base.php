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

namespace mod_lti\local\ltiservice;

/**
 * The mod_lti\local\ltiservice\resource_base class.
 *
 * @deprecated since Moodle 6.0 use \core_ltix\local\ltiservice\resource_base instead.
 * @see \core_ltix\local\ltiservice\resource_base
 *
 * @package    mod_lti
 * @since      Moodle 2.8
 * @copyright  2014 Vital Source Technologies http://vitalsource.com
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\deprecated(
    reason: 'Use \core_ltix\local\ltiservice\resource_base instead',
    since: '6.0',
    mdl: 'MDL-90827',
)]
abstract class resource_base extends \core_ltix\local\ltiservice\resource_base {
}
