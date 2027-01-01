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
 * Behat step definitions for mod_lti.
 *
 * @package    mod_lti
 * @category   test
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat step definitions for mod_lti.
 *
 * @package    mod_lti
 * @category   test
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_lti extends behat_base {
    /**
     * Visit the edit page of a tool from the given course and check that it is refused.
     *
     * This is a single step because an error page fails any step which ends on it.
     *
     * @Then /^editing the "(?P<tool>[^"]*)" tool in course "(?P<course>[^"]*)" should fail with "(?P<error>[^"]*)"$/
     *
     * @param string $tool The tool name.
     * @param string $course The course full name, short name or ID number.
     * @param string $error The expected error message.
     */
    public function editing_the_tool_in_course_should_fail_with(string $tool, string $course, string $error): void {
        global $DB;

        $url = new moodle_url('/mod/lti/coursetooledit.php', [
            'course' => $this->get_course_id($course),
            'typeid' => $DB->get_field('lti_types', 'id', ['name' => $tool], MUST_EXIST),
        ]);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));

        $text = $this->find('xpath', "//div[@data-rel='fatalerror']")->getText();
        // A missing language string would be shown as "error/identifier".
        if (!str_contains($text, $error) || str_contains($text, 'error/')) {
            throw new ExpectationException("Unexpected error message: {$text}", $this->getSession());
        }

        // Leave the error page, so that the checks run after this step pass.
        $this->getSession()->visit($this->locate_path('/'));
    }
}
