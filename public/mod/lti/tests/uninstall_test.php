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
     * Test that uninstalling removes the links, submissions and settings of mod_lti activities and keeps those of other components.
     */
    public function test_uninstall_removes_only_mod_lti_link_data(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/uninstall.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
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

        $record = [
            'userid' => $this->getDataGenerator()->create_user()->id, 'datesubmitted' => 1, 'dateupdated' => 1,
            'gradepercent' => 0, 'originalgrade' => 0, 'launchid' => 1, 'state' => 1,
        ];
        $mylinkid = \mod_lti\local\activity_resource_link::get($lti->cmid)->get('id');
        $DB->insert_record('lti_submission', ['ltiresourcelinkid' => $mylinkid] + $record);
        $DB->insert_record('lti_submission', ['ltiresourcelinkid' => $other->get('id')] + $record);

        \core_ltix\helper::set_tool_settings(['key' => 'mine'], -1, $course->id, $mylinkid);
        \core_ltix\helper::set_tool_settings(['key' => 'other'], -1, $course->id, $other->get('id'));

        $this->assertTrue(xmldb_lti_uninstall());

        // Only the submissions and settings of the links of mod_lti go.
        $this->assertEquals([$other->get('id')], array_column($DB->get_records('lti_tool_settings'), 'resourcelinkid'));
        $this->assertEquals([$other->get('id')], array_column($DB->get_records('lti_submission'), 'ltiresourcelinkid'));

        $this->assertSame(0, $DB->count_records('lti_resource_link', ['component' => 'mod_lti']));
        $this->assertSame(1, $DB->count_records('lti_resource_link', ['component' => 'mod_other']));
        $this->assertTrue($DB->get_manager()->table_exists('lti_resource_link'));
    }
}
