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
 * Deprecated include for the LTI OAuth classes, which moved to core_ltix.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0
 * @see        ltix/OAuth.php
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;

debugging(
    'The mod/lti/OAuth.php file is deprecated. The classes moved to core_ltix, see ltix/OAuth.php.',
    DEBUG_DEVELOPER,
);

require_once($CFG->dirroot . '/ltix/OAuth.php');

foreach ([
    'OAuthException',
    'OAuthConsumer',
    'OAuthToken',
    'OAuthSignatureMethod',
    'OAuthSignatureMethod_HMAC',
    'OAuthSignatureMethod_HMAC_SHA1',
    'OAuthSignatureMethod_HMAC_SHA256',
    'OAuthSignatureMethod_PLAINTEXT',
    'OAuthSignatureMethod_RSA_SHA1',
    'OAuthRequest',
    'OAuthServer',
    'OAuthDataStore',
    'OAuthUtil',
] as $classname) {
    class_alias("core_ltix\\{$classname}", "moodle\\mod\\lti\\{$classname}");
}
