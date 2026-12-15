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

namespace mod_lti;

/**
 * Tests for request_tool.php.
 *
 * @package    mod_lti
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class request_tool_test extends \advanced_testcase {
    /**
     * Run request_tool.php as a teacher for an LTI activity and return its output.
     *
     * @param string $toolurl The tool URL of the activity.
     * @return string The page output.
     */
    private function request_tool(string $toolurl): string {
        global $CFG, $DB, $OUTPUT, $PAGE, $USER;

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $DB->set_field('lti', 'toolurl', $toolurl, ['id' => $lti->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        // Start each run with a fresh page so the script can be run more than once in a test.
        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();

        $_GET['instanceid'] = $lti->id;
        $_GET['sesskey'] = sesskey();
        // The script includes config.php with a path relative to its own directory.
        $cwd = getcwd();
        chdir($CFG->dirroot . '/mod/lti');
        ob_start();
        try {
            require($CFG->dirroot . '/mod/lti/request_tool.php');
        } finally {
            $output = ob_get_clean();
            chdir($cwd);
        }
        return $output;
    }

    /**
     * A request for an activity with no tool URL is refused and adds no tool type.
     */
    public function test_request_for_activity_with_no_tool_url_is_refused(): void {
        global $DB;
        $this->resetAfterTest();

        $before = $DB->count_records('lti_types');
        $output = $this->request_tool('');

        $this->assertStringContainsString(get_string('lti_tool_request_nourl', 'lti'), $output);
        $this->assertSame($before, $DB->count_records('lti_types'));
    }

    /**
     * A request for an activity with a whitespace-only tool URL is refused and adds no tool type.
     */
    public function test_request_for_activity_with_whitespace_tool_url_is_refused(): void {
        global $DB;
        $this->resetAfterTest();

        $before = $DB->count_records('lti_types');
        $output = $this->request_tool("  \t ");

        $this->assertStringContainsString(get_string('lti_tool_request_nourl', 'lti'), $output);
        $this->assertSame($before, $DB->count_records('lti_types'));
    }

    /**
     * A tool URL with surrounding whitespace is stored as given, so a repeated request is detected.
     */
    public function test_repeated_request_for_tool_url_with_leading_whitespace_adds_one_pending_tool(): void {
        global $DB;
        $this->resetAfterTest();

        $this->request_tool(' unmatched.example.com/launch');
        $output = $this->request_tool(' unmatched.example.com/launch');

        $this->assertStringContainsString(get_string('lti_tool_request_existing', 'lti'), $output);
        $this->assertEquals(1, $DB->count_records('lti_types'));
    }

    /**
     * A request for a URL that matches no tool adds a pending tool type.
     */
    public function test_request_for_unmatched_tool_url_adds_pending_tool(): void {
        global $DB;
        $this->resetAfterTest();

        $output = $this->request_tool('https://unmatched.example.com/launch');

        $this->assertStringContainsString(get_string('lti_tool_request_added', 'lti'), $output);
        $types = $DB->get_records('lti_types');
        $this->assertCount(1, $types);
        $type = reset($types);
        $this->assertEquals('unmatched.example.com', $type->baseurl);
        $this->assertEquals(LTI_TOOL_STATE_PENDING, $type->state);
    }

    /**
     * A second request for the same unmatched URL reports it was already submitted and adds no second tool type.
     */
    public function test_repeated_request_for_unmatched_tool_url_adds_one_pending_tool(): void {
        global $DB;
        $this->resetAfterTest();

        $this->request_tool('https://unmatched.example.com/launch');
        $output = $this->request_tool('https://unmatched.example.com/other');

        $this->assertStringContainsString(get_string('lti_tool_request_existing', 'lti'), $output);
        $this->assertEquals(1, $DB->count_records('lti_types'));
    }
}
