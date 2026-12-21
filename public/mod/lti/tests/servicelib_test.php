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

use mod_lti\local\activity_resource_link;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/lti/servicelib.php');

/**
 * Tests for the deprecated Basic Outcomes wrappers in servicelib.php.
 *
 * The wrappers find the resource link of the activity they are given and use the core_ltix service helper.
 *
 * @package    mod_lti
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class servicelib_test extends \advanced_testcase {
    /**
     * Create a graded activity and a student.
     *
     * @return array [the activity, the student]
     */
    private function create_graded_activity(): array {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $lti = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'instructorchoiceacceptgrades' => 1,
            'grade' => 100,
        ]);
        return [$lti, $student];
    }

    /**
     * The deprecated wrappers write, read and delete a grade through the link of the activity, and record the submission on it.
     */
    public function test_grade_wrappers_use_the_link_of_the_activity(): void {
        global $DB;

        [$lti, $student] = $this->create_graded_activity();
        // Make the link id differ from the activity id, as for a link created after the slice 2 backfill.
        $link = activity_resource_link::get($lti->cmid);
        $newid = $lti->id + 5000;
        $DB->set_field('lti_resource_link', 'id', $newid, ['id' => $link->get('id')]);

        $this->assertTrue(lti_update_grade($lti, $student->id, 99, 0.5));
        $this->assertDebuggingCalledCount(1);
        $this->assertSame(1, $DB->count_records('lti_submission', ['ltiresourcelinkid' => $newid, 'userid' => $student->id]));

        $grade = lti_read_grade($lti, $student->id);
        $this->assertDebuggingCalledCount(1);
        $this->assertEquals(0.5, $grade);

        $this->assertTrue(lti_delete_grade($lti, $student->id));
        $this->assertDebuggingCalledCount(1);
        $this->assertNull(lti_read_grade($lti, $student->id));
        $this->assertDebuggingCalledCount(1);
    }

    /**
     * The wrappers refuse an activity that has no resource link.
     */
    public function test_grade_wrappers_refuse_an_activity_without_a_link(): void {
        global $DB;

        [$lti, $student] = $this->create_graded_activity();
        $DB->delete_records('lti_resource_link', ['component' => 'mod_lti']);

        foreach (['lti_update_grade' => [99, 0.5], 'lti_read_grade' => [], 'lti_delete_grade' => []] as $function => $extra) {
            try {
                $function($lti, $student->id, ...$extra);
                $this->fail("$function accepted an activity without a link");
            } catch (\Exception $e) {
                $this->assertSame('The requested resource link does not exist', $e->getMessage());
            }
            $this->assertDebuggingCalledCount(1);
        }

        $parsed = (object) ['userid' => $student->id, 'instanceid' => $lti->id, 'sourcedidhash' => 'x'];
        try {
            lti_verify_sourcedid($lti, $parsed);
            $this->fail('lti_verify_sourcedid accepted an activity without a link');
        } catch (\Exception $e) {
            $this->assertSame('The requested resource link does not exist', $e->getMessage());
        }
        $this->assertDebuggingCalledCount(1);
    }
}
