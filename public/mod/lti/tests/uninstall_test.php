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

use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Tests for the mod_lti uninstall hook.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('xmldb_lti_uninstall')]
final class uninstall_test extends \advanced_testcase {
    /**
     * Test that uninstalling removes the links of mod_lti activities and keeps links owned by other components.
     */
    public function test_uninstall_removes_only_mod_lti_resource_links(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/uninstall.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $this->assertSame(2, $DB->count_records('lti_resource_link', ['component' => 'mod_lti']));

        $other = new \core_ltix\local\lticore\models\resource_link();
        $other->from_record((object) [
            'typeid' => 0,
            'component' => 'mod_other',
            'itemtype' => 'mod_other:placement',
            'itemid' => 1,
            'contextid' => \core\context\course::instance($course->id)->id,
            'title' => 'Other',
            'url' => 'https://example.com',
        ]);
        $other->save();

        $this->assertTrue(xmldb_lti_uninstall());

        $this->assertSame(0, $DB->count_records('lti_resource_link', ['component' => 'mod_lti']));
        $this->assertSame(1, $DB->count_records('lti_resource_link', ['component' => 'mod_other']));
        $this->assertTrue($DB->get_manager()->table_exists('lti_resource_link'));
    }
}
