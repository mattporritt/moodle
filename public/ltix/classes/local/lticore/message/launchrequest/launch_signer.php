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

namespace core_ltix\local\lticore\message\launchrequest;

use core_ltix\oauth_helper;

/**
 * OAuth signing of LTI 1.1 and 2.0 launch messages.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class launch_signer {
    /**
     * Sign the parameters of a launch which is posted to the launch URL.
     *
     * The signature covers the parameters in the query string of the URL. The tool reads those from the URL, so they are not
     * returned, else the tool would see them twice and reject the signature.
     *
     * @param array $params The launch parameters.
     * @param string $launchurl The URL the launch is posted to.
     * @param string $key The OAuth consumer key.
     * @param string $secret The OAuth consumer secret.
     * @return array The parameters to post, including the signature.
     */
    public static function sign(array $params, string $launchurl, string $key, string $secret): array {
        $signed = oauth_helper::sign_parameters($params, $launchurl, 'POST', $key, $secret);
        return array_diff_key($signed, (new \moodle_url($launchurl))->params());
    }
}
