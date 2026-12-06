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
 * Deprecated include for the LTI trivial OAuth data store, which moved to core_ltix.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0
 * @see        ltix/TrivialStore.php
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;

debugging(
    'The mod/lti/TrivialStore.php file is deprecated. The class moved to core_ltix, see ltix/TrivialStore.php.',
    DEBUG_DEVELOPER,
);

require_once($CFG->dirroot . '/mod/lti/OAuth.php');
require_once($CFG->dirroot . '/ltix/TrivialStore.php');

class_alias(\core_ltix\TrivialOAuthDataStore::class, 'moodle\\mod\\lti\\TrivialOAuthDataStore');
