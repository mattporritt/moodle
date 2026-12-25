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

use core_ltix\local\placement\deeplinking_placement_handler;
use core_ltix\local\placement\placements_manager;
use mod_lti\lti\placement\contentitemformatter\form\content_item_to_form_formatter;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Mod LTI activityplacement handler testing.
 *
 * @package    mod_lti
 * @copyright  Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\mod_lti\lti\placement\activityplacement::class)]
final class activityplacement_test extends \advanced_testcase {
    /**
     * Test confirming that an instance of the handler can be fetched when needed.
     *
     * @return void
     */
    public function test_get_instance(): void {
        $this->assertInstanceOf(
            deeplinking_placement_handler::class,
            placements_manager::get_instance()->get_deeplinking_placement_instance('mod_lti:activityplacement')
        );
    }

    /**
     * Selecting content for the activity placement needs the capability to add course tools.
     *
     * @return void
     */
    public function test_content_item_selection_capabilities(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $handler = placements_manager::get_instance()->get_deeplinking_placement_instance('mod_lti:activityplacement');

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $handler->content_item_selection_capabilities($context);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'teacher'));
        $this->expectException(\core\exception\required_capability_exception::class);
        $handler->content_item_selection_capabilities($context);
    }

    /**
     * The activity placement turns content items into activity form data.
     *
     * @return void
     */
    public function test_get_content_item_data_formatter(): void {
        $handler = placements_manager::get_instance()->get_deeplinking_placement_instance('mod_lti:activityplacement');

        $this->assertInstanceOf(content_item_to_form_formatter::class, $handler::get_content_item_data_formatter());
    }
}
