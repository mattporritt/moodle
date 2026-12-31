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
 * Behat fixture: a tool that displays the message type and the user of the launch it receives.
 *
 * It accepts LTI 1.1 launches and the LTI 1.3 OpenID Connect login flow. Signatures are not verified.
 *
 * @package    mod_lti
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../../../config.php');

defined('BEHAT_SITE_RUNNING') || die('Only available on Behat test server');

$iss = optional_param('iss', '', PARAM_URL);
$idtoken = optional_param('id_token', '', PARAM_RAW);

if ($iss) {
    // LTI 1.3 login initiation: send the authentication request back to the platform.
    $params = [
        'scope' => 'openid',
        'response_type' => 'id_token',
        'response_mode' => 'form_post',
        'prompt' => 'none',
        'client_id' => required_param('client_id', PARAM_TEXT),
        'redirect_uri' => (new moodle_url('/mod/lti/tests/fixtures/launch_display_tool.php'))->out(false),
        'login_hint' => required_param('login_hint', PARAM_TEXT),
        'lti_message_hint' => required_param('lti_message_hint', PARAM_RAW),
        'state' => random_string(),
        'nonce' => random_string(),
    ];

    echo html_writer::start_tag('form', [
        'id' => 'authrequest',
        'method' => 'post',
        'action' => (new moodle_url('/mod/lti/auth.php'))->out(false),
    ]);
    foreach ($params as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    echo html_writer::end_tag('form');
    echo html_writer::script('document.getElementById("authrequest").submit();');
    die;
}

if ($idtoken) {
    $payload = explode('.', $idtoken)[1];
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    $messagetype = $claims['https://purl.imsglobal.org/spec/lti/claim/message_type'] ?? '';
    $foruserid = $claims['https://purl.imsglobal.org/spec/lti/claim/for_user']['user_id'] ?? 0;
} else {
    $messagetype = required_param('lti_message_type', PARAM_TEXT);
    $foruserid = optional_param('for_user_id', 0, PARAM_INT);
}

$foruser = $foruserid ? fullname(core_user::get_user($foruserid, '*', MUST_EXIST)) : 'none';

echo html_writer::tag('p', 'Message type: ' . s($messagetype));
echo html_writer::tag('p', 'For user: ' . s($foruser));
