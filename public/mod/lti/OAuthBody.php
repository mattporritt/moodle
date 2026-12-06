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
 * Deprecated include for the LTI OAuth body functions, which moved to core_ltix.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0
 * @see        \core_ltix\oauth_helper
 */

namespace moodle\mod\lti;

defined('MOODLE_INTERNAL') || die();

global $CFG;

debugging(
    'The mod/lti/OAuthBody.php file is deprecated. Use \\core_ltix\\oauth_helper instead.',
    DEBUG_DEVELOPER,
);

require_once($CFG->dirroot . '/mod/lti/OAuth.php');
require_once($CFG->dirroot . '/mod/lti/TrivialStore.php');

/**
 * Gets the OAuth consumer key, or the type id for a bearer token, from the request headers.
 *
 * @deprecated since Moodle 6.0
 * @param int|null $typeid LTI type ID.
 * @param string[]|null $scopes Scopes which give permission for the current request.
 * @return string|int|bool The OAuth consumer key, the type id of a valid bearer token, true if no scope is needed, else false.
 */
#[\core\attribute\deprecated(
    reason: 'Use \\core_ltix\\oauth_helper::get_oauth_key_from_headers() instead',
    since: '6.0',
    mdl: 'MDL-79518',
)]
function get_oauth_key_from_headers($typeid = null, $scopes = null) {
    \core\deprecation::emit_deprecation_if_present(__FUNCTION__);
    return \core_ltix\oauth_helper::get_oauth_key_from_headers($typeid, $scopes);
}

/**
 * Verifies the OAuth signature of a request with a signed body and returns the body.
 *
 * @deprecated since Moodle 6.0
 * @param string $oauthconsumerkey The consumer key.
 * @param string $oauthconsumersecret The shared secret.
 * @param string $body The request body.
 * @param array|null $requestheaders The request headers, or null to read them from the request.
 * @return string The request body.
 */
#[\core\attribute\deprecated(
    reason: 'Use \\core_ltix\\oauth_helper::handle_oauth_body_post() instead',
    since: '6.0',
    mdl: 'MDL-79518',
)]
function handle_oauth_body_post($oauthconsumerkey, $oauthconsumersecret, $body, $requestheaders = null) {
    \core\deprecation::emit_deprecation_if_present(__FUNCTION__);
    return \core_ltix\oauth_helper::handle_oauth_body_post($oauthconsumerkey, $oauthconsumersecret, $body, $requestheaders);
}
