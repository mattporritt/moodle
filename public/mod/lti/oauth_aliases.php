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
 * Aliases from the old mod_lti OAuth class names to the core_ltix classes.
 *
 * Loaded by locallib.php, so code that only includes locallib.php still finds the old names. The old class names are
 * intentionally not flagged at runtime: PHP cannot attach an attribute or a notice to a class alias, and flagging the load of
 * this file would raise a notice on every mod_lti page. They are deprecated since 6.0 by this docblock and by the upgrade
 * note. The mod/lti/OAuth.php, TrivialStore.php and OAuthBody.php include stubs raise a notice for code that includes them.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/ltix/OAuth.php');
require_once($CFG->dirroot . '/ltix/TrivialStore.php');

(function (): void {
    foreach (
        [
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
        'TrivialOAuthDataStore',
        ] as $classname
    ) {
        if (!class_exists("moodle\\mod\\lti\\{$classname}", false)) {
            class_alias("core_ltix\\{$classname}", "moodle\\mod\\lti\\{$classname}");
        }
    }
})();
