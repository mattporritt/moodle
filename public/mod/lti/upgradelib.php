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
 * Deprecated functions used by mod_lti install and upgrade.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Checks that the site has a platform private key, and generates one if it does not.
 *
 * @deprecated since Moodle 6.0
 * @return string A warning message if a private key does not exist and cannot be generated.
 */
#[\core\attribute\deprecated(
    reason: 'Use \\core_ltix\\oauth_helper::verify_private_key() instead',
    since: '6.0',
    mdl: 'MDL-79113',
)]
function mod_lti_verify_private_key() {
    \core\deprecation::emit_deprecation_if_present(__FUNCTION__);
    return \core_ltix\oauth_helper::verify_private_key();
}
