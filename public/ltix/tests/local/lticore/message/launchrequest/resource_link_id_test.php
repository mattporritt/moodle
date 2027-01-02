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

namespace core_ltix\local\lticore\message\launchrequest;

use core_ltix\local\lticore\exception\lti_exception;
use core_ltix\local\lticore\models\resource_link;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for resource_link_id.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(resource_link_id::class)]
final class resource_link_id_test extends \advanced_testcase {
    /**
     * An activity link sends the activity id, not its own id or the course module id.
     */
    public function test_activity_link_sends_the_activity_id(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);

        $link = new resource_link(0, (object) [
            'id' => $activity->id + 1000,
            'component' => 'mod_lti',
            'itemtype' => 'mod_lti:activityplacement',
            'itemid' => $activity->cmid,
        ]);

        $this->assertSame((string) $activity->id, resource_link_id::for_link($link));
    }

    /**
     * A link of another placement sends a prefixed id, even when an activity has the same number.
     */
    public function test_other_link_sends_a_prefixed_id(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);

        $link = new resource_link(0, (object) [
            'id' => $activity->id,
            'component' => 'core_course',
            'itemtype' => 'core_course:coursenavigation',
            'itemid' => $course->id,
        ]);

        $this->assertSame('link-' . $activity->id, resource_link_id::for_link($link));
    }

    /**
     * An activity link without an activity can't be launched.
     */
    public function test_activity_link_without_activity_throws(): void {
        $this->resetAfterTest();

        $link = new resource_link(0, (object) [
            'id' => 5,
            'component' => 'mod_lti',
            'itemtype' => 'mod_lti:activityplacement',
            'itemid' => 12345,
        ]);

        $this->expectException(lti_exception::class);
        $this->expectExceptionMessage(get_string('errorresourcelinkactivitynotfound', 'core_ltix'));
        resource_link_id::for_link($link);
    }
}
