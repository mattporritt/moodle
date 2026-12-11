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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;
use core_ltix\local\ltiopenid\jwks_helper;
use core_ltix\local\ltiopenid\registration_helper;
use Firebase\JWT\JWT;

/**
 * Behat steps for mod_lti.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_lti extends behat_base {
    /**
     * Request an LTI endpoint directly, without a browser session, and check the raw response.
     *
     * Redirects are not followed, so the first response is the one that is checked.
     *
     * The PHP debug output check looks for warning, notice, deprecation or fatal error text in the body.
     * A plain GET to a healthy endpoint emits none, so this check passes whether or not NO_DEBUG_DISPLAY is
     * defined. It guards against output being echoed, but is not proof that the constant is declared.
     * That is covered by the endpoint_bootstrap_test unit test.
     *
     * @Then /^the LTI endpoint "([^"]*)" should respond with status "(\d+)" and "([^"]*)" and set no cookie$/
     * @param string $path path relative to the site root
     * @param int $status expected HTTP status code
     * @param string $contenttype expected media type
     * @throws ExpectationException
     */
    public function the_lti_endpoint_should_respond_without_cookie(string $path, int $status, string $contenttype): void {
        global $CFG;

        $curl = new \curl();
        $body = (string) $curl->get("{$CFG->wwwroot}/{$path}", [], ['CURLOPT_FOLLOWLOCATION' => 0]);
        $headers = $curl->get_raw_response();
        $actualstatus = (int) ($curl->get_info()['http_code'] ?? 0);
        $raw = implode("\n", $headers);

        if ($actualstatus !== $status) {
            throw new ExpectationException(
                "{$path} responded with status {$actualstatus}, expected {$status}:\n{$raw}",
                $this->getSession()
            );
        }
        if (preg_grep('/^set-cookie:/i', $headers)) {
            throw new ExpectationException("{$path} sent a Set-Cookie header:\n{$raw}", $this->getSession());
        }
        if (!preg_grep('/^content-type:\s*' . preg_quote($contenttype, '/') . '/i', $headers)) {
            throw new ExpectationException("{$path} did not respond with {$contenttype}:\n{$raw}", $this->getSession());
        }
        if (preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:|^(Warning|Notice|Deprecated): /m', $body)) {
            throw new ExpectationException("{$path} body contains PHP debug output:\n{$body}", $this->getSession());
        }
    }

    /**
     * Register a new tool through the LTI dynamic registration endpoint, as a tool would.
     *
     * The request is sent directly with a registration token for a new registration, the same token that
     * mod/lti/startltiadvregistration.php creates. The endpoint must answer with the new client registration.
     *
     * @When /^a tool registers itself as "([^"]*)" using the LTI dynamic registration endpoint$/
     * @param string $name the client name the tool registers with
     * @throws ExpectationException
     */
    public function a_tool_registers_using_dynamic_registration(string $name): void {
        global $CFG;

        $now = time();
        $privatekey = jwks_helper::get_private_key();
        $token = JWT::encode([
            'sub' => registration_helper::get()->new_clientid(),
            'scope' => registration_helper::REG_TOKEN_OP_NEW_REG,
            'iat' => $now,
            'exp' => $now + HOURSECS,
        ], $privatekey['key'], 'RS256', $privatekey['kid']);

        $payload = json_encode([
            'application_type' => 'web',
            'response_types' => ['id_token'],
            'grant_types' => ['implict', 'client_credentials'],
            'initiate_login_uri' => 'https://client.example.org/lti/init',
            'redirect_uris' => ['https://client.example.org/callback'],
            'client_name' => $name,
            'jwks_uri' => 'https://client.example.org/.well-known/jwks.json',
            'token_endpoint_auth_method' => 'private_key_jwt',
            'https://purl.imsglobal.org/spec/lti-tool-configuration' => [
                'domain' => 'www.example.org',
                'target_link_uri' => 'https://www.example.org/lti',
            ],
        ]);

        $curl = new \curl();
        $curl->setHeader(['Authorization: Bearer ' . $token, 'Content-Type: application/json']);
        $body = (string) $curl->post("{$CFG->wwwroot}/mod/lti/openid-registration.php", $payload);
        $status = (int) ($curl->get_info()['http_code'] ?? 0);

        if ($status !== 200) {
            throw new ExpectationException(
                "Dynamic registration responded with status {$status}, expected 200:\n{$body}",
                $this->getSession()
            );
        }
        $response = json_decode($body, true);
        if (!is_array($response) || ($response['client_name'] ?? null) !== $name || empty($response['client_id'])) {
            throw new ExpectationException(
                "Dynamic registration did not return the new client registration:\n{$body}",
                $this->getSession()
            );
        }
    }

    /**
     * Convert page names to URLs for steps like 'When I am on the "[identifier]" "[page type]" page'.
     *
     * These are the old mod_lti URLs of the pages that moved to core_ltix. They must keep answering in place.
     *
     * Recognised page names are:
     * | pagetype                   | name meaning | description                                  |
     * | mod_lti > Old course tools | Course name  | The old URL of the course tools page         |
     * | mod_lti > Old add tool     | Course name  | The old URL of the add course tool page      |
     *
     * @param string $type identifies which type of page this is, e.g. 'Old course tools'.
     * @param string $identifier identifies the particular page, e.g. 'Course 1'.
     * @return moodle_url the corresponding URL.
     * @throws Exception with a meaningful error message if the specified page cannot be found.
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        switch (strtolower($type)) {
            case 'old course tools':
                return new moodle_url('/mod/lti/coursetools.php', ['id' => $this->get_course_id($identifier)]);
            case 'old add tool':
                return new moodle_url('/mod/lti/coursetooledit.php', ['course' => $this->get_course_id($identifier)]);
            default:
                throw new Exception("Unrecognised page type '{$type}'");
        }
    }
}
