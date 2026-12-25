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

namespace core_ltix\local\placement;

use core\exception\moodle_exception;
use core_ltix\constants;
use core_ltix\helper;

/**
 * Tests for starting and finishing content selections.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(content_item_selection::class)]
final class content_item_selection_test extends \advanced_testcase {
    /** @var string The placement the content is selected for. */
    private const PLACEMENT = 'mod_lti:activityplacement';

    /**
     * Create a tool.
     *
     * @param int $deeplinking 1 if the tool supports deep linking, or 0.
     * @return int the tool ID.
     */
    private function create_tool(int $deeplinking): int {
        return $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_types([
            'name' => 'Tool',
            'baseurl' => 'https://tool.example.com/launch',
            'state' => constants::LTI_TOOL_STATE_CONFIGURED,
            'lti_contentitem' => $deeplinking,
        ]);
    }

    /**
     * A selection is kept until it is finished, and finishing it leaves the others.
     */
    public function test_selection_is_kept_until_it_is_finished(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \core\context\course::instance($this->getDataGenerator()->create_course()->id);
        $typeid = $this->create_tool(1);

        $first = content_item_selection::start($typeid, $context, self::PLACEMENT);
        $second = content_item_selection::start($typeid, $context, self::PLACEMENT);
        $this->assertEquals($first, content_item_selection::get($first->id));

        $first->finish();

        $this->assertNull(content_item_selection::get($first->id));
        $this->assertEquals($second, content_item_selection::get($second->id));
    }

    /**
     * Only the most recent selections are kept, as those that are closed without choosing content are never finished.
     */
    public function test_only_the_most_recent_selections_are_kept(): void {
        global $SESSION;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \core\context\course::instance($this->getDataGenerator()->create_course()->id);
        $typeid = $this->create_tool(1);

        $ids = [];
        for ($i = 0; $i < 12; $i++) {
            $ids[] = content_item_selection::start($typeid, $context, self::PLACEMENT)->id;
        }

        $this->assertSame(array_slice($ids, 2), array_keys($SESSION->ltix_contentitemselections));
    }

    /**
     * The selection page refuses a tool with deep linking off in the placement, or that is not in it.
     */
    public function test_tool_without_deep_linking_is_refused(): void {
        global $CFG, $SESSION, $USER, $DB, $PAGE, $OUTPUT;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \core\context\course::instance($this->getDataGenerator()->create_course()->id);
        $turnedoff = $this->create_tool(1);
        content_item_selection::require_deep_linking($turnedoff, self::PLACEMENT);
        helper::update_type((object) ['id' => $turnedoff], (object) ['lti_contentitem' => 0]);

        foreach ([$this->create_tool(0), $turnedoff, 0] as $typeid) {
            $_POST = ['id' => $typeid, 'contextid' => $context->id, 'placementtype' => self::PLACEMENT];
            try {
                include("{$CFG->dirroot}/ltix/contentitemselection.php");
                $this->fail('The selection was started');
            } catch (moodle_exception $e) {
                $this->assertSame('errordeeplinkingnotsupported', $e->errorcode);
            } finally {
                $_POST = [];
            }
        }
        $this->assertObjectNotHasProperty('ltix_contentitemselections', $SESSION);
    }
}
