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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the external tool activity settings form.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_lti_mod_form::class)]
final class mod_form_test extends \advanced_testcase {
    /**
     * Test that the form can be built for a tool with no launch container, such as a newly registered LTI 2 tool.
     */
    public function test_tool_without_a_launch_container(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/lti/mod_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Tool',
            'baseurl' => 'https://example.com/tool',
        ]);
        $DB->delete_records('lti_types_config', ['typeid' => $typeid, 'name' => 'launchcontainer']);
        $PAGE->set_course($course);
        [, , , , $data] = prepare_new_moduleinfo_data($course, 'lti', 0);
        $data->typeid = $typeid;

        new \mod_lti_mod_form($data, 0, null, $course);

        $this->assertDebuggingNotCalled();
    }
}
