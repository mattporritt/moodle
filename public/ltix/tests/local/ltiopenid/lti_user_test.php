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

namespace core_ltix\local\ltiopenid;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests covering lti_user.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(lti_user::class)]
final class lti_user_test extends \basic_testcase {
    /**
     * Values of "0" are kept, as they are valid data.
     */
    public function test_get_unformatted_userdata_keeps_zero(): void {
        $user = new lti_user(id: '0', givenname: '0', idnumber: '0', username: '0');

        $this->assertSame([
            'user_id' => '0',
            'lis_person_name_given' => '0',
            'lis_person_sourcedid' => '0',
            'ext_user_username' => '0',
        ], $user->get_unformatted_userdata());
    }

    /**
     * Values which are null or empty strings are left out.
     */
    public function test_get_unformatted_userdata_omits_missing_values(): void {
        $user = new lti_user(id: '12', name: '', email: null, idnumber: '');

        $this->assertSame(['user_id' => '12'], $user->get_unformatted_userdata());
    }
}
