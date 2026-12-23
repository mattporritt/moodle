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

use core_ltix\local\placement\placement_status;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the core_ltix hook listener.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(hook_listener::class)]
final class hook_listener_test extends \advanced_testcase {
    /**
     * Deleting a course removes the placement statuses set in it, and nothing else.
     */
    public function test_delete_course_placement_statuses(): void {
        global $DB;
        $this->resetAfterTest();

        /** @var \core_ltix_generator $ltigenerator */
        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $type = $ltigenerator->create_placement_type(['component' => 'core_ltix', 'placementtype' => 'core_ltix:myplacement']);
        $toolid = $ltigenerator->create_tool_types(['name' => 'Site tool', 'baseurl' => 'https://example.com/tool']);
        $placement = $ltigenerator->create_tool_placements(['toolid' => $toolid, 'placementtypeid' => $type->id]);

        $contextids = [];
        foreach ([$course, $othercourse] as $each) {
            $contextids[] = $contextid = \core\context\course::instance($each->id)->id;
            $ltigenerator->create_placement_status_in_context($placement->id, placement_status::ENABLED, $contextid);
        }

        delete_course($course, false);

        $this->assertEquals([$contextids[1]], array_values($DB->get_fieldset('lti_placement_status', 'contextid')));
        $this->assertTrue($DB->record_exists('lti_placement', ['id' => $placement->id]));
        $this->assertTrue($DB->record_exists('lti_placement_config', ['placementid' => $placement->id]));
    }
}
