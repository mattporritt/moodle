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
 * Deprecated entry point for the LTI site administration page that moved to core_ltix.
 *
 * This script is kept so bookmarks and links to the old URL keep working. It runs the
 * core_ltix script in place, with no redirect.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0 MDL-90831 Use /ltix/externalregistrationreturn.php instead.
 */

// The core_ltix script loads config.php.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
require(__DIR__ . '/../../ltix/externalregistrationreturn.php');
