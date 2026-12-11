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

namespace core_ltix;

/**
 * Tests that the old mod_lti URLs for the moved pages still answer in place.
 *
 * The old scripts run the core_ltix script directly, so they must not redirect, must not output debugging and must
 * leave the page set up for the new /ltix/ URL. The course tools pages are covered by the legacy_urls Behat feature.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class legacy_urls_test extends \advanced_testcase {
    /**
     * Provides the new and old locations of the moved scripts.
     *
     * @return array
     */
    public static function directory_provider(): array {
        return [
            'New URL' => ['ltix'],
            'Old URL' => ['mod/lti'],
        ];
    }

    /**
     * Run a script as a teacher for an LTI activity and return its output.
     *
     * @param string $script The script path relative to the site root.
     * @param array $params The request parameters, in addition to a valid sesskey.
     * @param \stdClass $teacher The user to run the script as.
     * @return string The page output.
     */
    private function run_script(string $script, array $params, \stdClass $teacher): string {
        global $CFG, $DB, $OUTPUT, $PAGE, $USER;

        $this->setUser($teacher);

        // Start each run with a fresh page so the script can be run more than once in a test.
        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();

        $_GET = $params + ['sesskey' => sesskey()];
        ob_start();
        try {
            require($CFG->dirroot . '/' . $script);
        } finally {
            $output = ob_get_clean();
            $_GET = [];
        }
        return $output;
    }

    /**
     * Create a course with a teacher and an LTI activity that has no matching tool.
     *
     * @return array The course, the LTI activity and the teacher.
     */
    private function create_activity(): array {
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'toolurl' => 'https://unmatched.example.com/launch',
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        return [$course, $lti, $teacher];
    }

    /**
     * The launch error page shows the same output, and links to the /ltix/ URLs, at the old and new URLs.
     *
     * @param string $directory The directory that holds the script.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('directory_provider')]
    public function test_return_page(string $directory): void {
        global $PAGE;
        $this->resetAfterTest();
        [$course, $lti, $teacher] = $this->create_activity();

        $output = $this->run_script("{$directory}/return.php", [
            'course' => $course->id,
            'instanceid' => $lti->id,
            'lti_errormsg' => 'Test launch error',
            'unsigned' => 1,
        ], $teacher);

        $this->assertStringContainsString(get_string('lti_launch_error', 'core_ltix') . 'Test launch error', $output);
        $this->assertStringContainsString('/ltix/coursetools.php?id=' . $course->id, $output);
        $this->assertStringContainsString('/ltix/request_tool.php?instanceid=' . $lti->id, $output);
        $this->assertStringNotContainsString('/mod/lti/', $output);
        // The page is set up for the new URL, whichever URL the script was reached at.
        $this->assertStringStartsWith('/ltix/return.php', $PAGE->url->out_as_local_url(false));
    }

    /**
     * The tool request page adds a pending tool, and reports an existing request, at the old and new URLs.
     *
     * @param string $directory The directory that holds the script.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('directory_provider')]
    public function test_request_tool_page(string $directory): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        [, $lti, $teacher] = $this->create_activity();

        $output = $this->run_script("{$directory}/request_tool.php", ['instanceid' => $lti->id], $teacher);
        $this->assertStringContainsString(get_string('lti_tool_request_added', 'core_ltix'), $output);
        $this->assertEquals(1, $DB->count_records('lti_types'));
        $this->assertStringStartsWith('/ltix/request_tool.php', $PAGE->url->out_as_local_url(false));

        $output = $this->run_script("{$directory}/request_tool.php", ['instanceid' => $lti->id], $teacher);
        $this->assertStringContainsString(get_string('lti_tool_request_existing', 'core_ltix'), $output);
        $this->assertEquals(1, $DB->count_records('lti_types'));
    }

    /**
     * A student is refused at the old and new URLs.
     *
     * @param string $directory The directory that holds the script.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('directory_provider')]
    public function test_request_tool_page_refuses_student(string $directory): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $lti] = $this->create_activity();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->expectException(\required_capability_exception::class);
        try {
            $this->run_script("{$directory}/request_tool.php", ['instanceid' => $lti->id], $student);
        } finally {
            $this->assertEquals(0, $DB->count_records('lti_types'));
        }
    }
}
