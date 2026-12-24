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
 * Tests for the mod_lti upgrade helpers.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('mod_lti_create_resource_links')]
#[CoversFunction('mod_lti_create_default_placements')]
final class upgradelib_test extends \advanced_testcase {
    /**
     * Test that every activity gets one link, and that running the step again changes nothing.
     */
    public function test_create_resource_links(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $ltis = [];
        foreach ([0, 0, 0] as $i) {
            $ltis[] = $this->getDataGenerator()->create_module('lti', [
                'course' => $course->id,
                'name' => $i . str_repeat('n', 300),
                'instructorcustomparameters' => 'a=1',
            ]);
        }
        // Activities as they were before step 2: a manual one (typeid 0) and a restored one (typeid null).
        $DB->set_field('lti', 'typeid', null, ['id' => $ltis[1]->id]);
        $DB->delete_records('lti_resource_link');

        $before = time();
        mod_lti_create_resource_links();

        $this->assertSame(3, $DB->count_records('lti_resource_link'));
        foreach ($ltis as $lti) {
            $cm = get_coursemodule_from_instance('lti', $lti->id);
            $link = $DB->get_record('lti_resource_link', ['id' => $lti->id], '*', MUST_EXIST);
            $this->assertEquals($cm->id, $link->itemid);
            $this->assertEquals(\core\context\module::instance($cm->id)->id, $link->contextid);
            $this->assertSame('mod_lti', $link->component);
            $this->assertSame('mod_lti:activityplacement', $link->itemtype);
            $this->assertEquals(0, $link->typeid);
            $this->assertEquals(1, $link->gradable);
            $this->assertSame('a=1', $link->customparams);
            $this->assertSame($lti->servicesalt, $link->servicesalt);
            $this->assertSame(255, \core_text::strlen($link->title));
            $this->assertGreaterThanOrEqual($before, $link->timecreated);
            $this->assertGreaterThanOrEqual($before, $link->timemodified);
            $this->assertEquals(0, $link->usermodified);
        }

        // Running it again changes nothing.
        $rows = $DB->get_records('lti_resource_link');
        mod_lti_create_resource_links();
        $this->assertEquals($rows, $DB->get_records('lti_resource_link'));

        // The sequence was reset, so a new activity does not collide with the backfilled ids.
        $new = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $newcm = get_coursemodule_from_instance('lti', $new->id);
        $this->assertNotNull(\mod_lti\local\activity_resource_link::get($newcm->id));
        $this->assertSame(4, $DB->count_records('lti_resource_link'));
    }

    /**
     * Test that running the step again after an activity was created later, whose link id differs from its lti id, changes
     * nothing and does not fail.
     */
    public function test_rerun_after_new_activity(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $DB->delete_records('lti_resource_link');
        mod_lti_create_resource_links();

        // Created after the backfill, so its link id comes from the sequence and differs from its lti id when ids drift.
        $DB->delete_records('lti', ['id' => -1]);
        $new = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $newcm = get_coursemodule_from_instance('lti', $new->id);
        $newlink = \mod_lti\local\activity_resource_link::get($newcm->id);
        // Force the drift seen on real sites.
        $DB->set_field('lti_resource_link', 'id', $newlink->get('id') + 1000, ['id' => $newlink->get('id')]);

        $rows = $DB->get_records('lti_resource_link');
        mod_lti_create_resource_links();
        $this->assertEquals($rows, $DB->get_records('lti_resource_link'));
    }

    /**
     * Test that an activity whose id is held by another activity's link still gets exactly one link.
     */
    public function test_id_collision(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $first = $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $second = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'instructorchoiceacceptgrades' => 1]);
        $firstcm = get_coursemodule_from_instance('lti', $first->id);
        $secondcm = get_coursemodule_from_instance('lti', $second->id);
        $DB->delete_records('lti_resource_link');

        // The first activity's link sits on the second activity's lti id.
        $link = new \core_ltix\local\lticore\models\resource_link();
        $link->from_record((object) [
            'typeid' => 0,
            'component' => 'mod_lti',
            'itemtype' => 'mod_lti:activityplacement',
            'itemid' => $firstcm->id,
            'contextid' => \core\context\module::instance($firstcm->id)->id,
            'title' => 'First',
            'url' => 'https://example.com',
        ]);
        $link->save();
        $DB->set_field('lti_resource_link', 'id', $second->id, ['id' => $link->get('id')]);

        mod_lti_create_resource_links();

        $this->assertSame(2, $DB->count_records('lti_resource_link'));
        $this->assertSame(1, $DB->count_records('lti_resource_link', ['itemid' => $firstcm->id]));
        $this->assertSame(1, $DB->count_records('lti_resource_link', ['itemid' => $secondcm->id]));
        $this->assertNotEquals($second->id, $DB->get_field('lti_resource_link', 'id', ['itemid' => $secondcm->id]));
        $this->assertEquals(1, $DB->get_field('lti_resource_link', 'gradable', ['itemid' => $secondcm->id]));

        $rows = $DB->get_records('lti_resource_link');
        mod_lti_create_resource_links();
        $this->assertEquals($rows, $DB->get_records('lti_resource_link'));
    }

    /**
     * Test that the placements, their config and course status follow how each tool is shown, and that running the step
     * again changes nothing.
     */
    public function test_create_default_placements(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lti/db/upgradelib.php');
        $this->resetAfterTest();

        $courses = [];
        foreach ([1, 2, 3] as $i) {
            $courses[$i] = $this->getDataGenerator()->create_course();
        }
        // Tools as main stores them. They are inserted directly, as saving a tool now creates its placement.
        $tools = [];
        foreach (['hidden' => 0, 'preconfigured' => 1, 'chooser' => 2] as $name => $coursevisible) {
            $tools[$name] = $DB->insert_record('lti_types', [
                'course' => SITEID,
                'name' => $name,
                'baseurl' => 'https://example.com/' . $name,
                'tooldomain' => 'example.com',
                'coursevisible' => $coursevisible,
                'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
                'createdby' => 2,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }
        foreach (['contentitem' => '1', 'toolurl_ContentItemSelectionRequest' => 'https://example.com/select'] as $name => $value) {
            // The table allows several rows for a name, of which reading the tool config returns the last.
            $DB->insert_record('lti_types_config', ['typeid' => $tools['chooser'], 'name' => $name, 'value' => '0']);
            $DB->insert_record('lti_types_config', ['typeid' => $tools['chooser'], 'name' => $name, 'value' => $value]);
        }
        // Restore leaves several override rows for a tool in a course. Main shows the tool when any of them says so.
        $overrides = [
            ['hidden', 1, 2],
            ['preconfigured', 1, 2],
            ['preconfigured', 1, 1],
            ['chooser', 2, 1],
            ['chooser', 2, 1],
            ['chooser', 3, 1],
            ['chooser', 3, 2],
        ];
        foreach ($overrides as [$tool, $course, $coursevisible]) {
            $DB->insert_record('lti_coursevisible', [
                'typeid' => $tools[$tool],
                'courseid' => $courses[$course]->id,
                'coursevisible' => $coursevisible,
            ]);
        }

        mod_lti_create_default_placements();

        $placements = $DB->get_records_menu('lti_placement', [], '', 'toolid, id');
        $this->assertEqualsCanonicalizing(array_values($tools), array_keys($placements));

        $config = fn(string $tool): array => $DB->get_records_menu(
            'lti_placement_config',
            ['placementid' => $placements[$tools[$tool]]],
            'name',
            'name, value'
        );
        $this->assertEquals(['default_usage' => 'disabled'], $config('hidden'));
        $this->assertEquals(['default_usage' => 'disabled'], $config('preconfigured'));
        $this->assertEquals([
            'deep_linking_url' => 'https://example.com/select',
            'default_usage' => 'enabled',
            'supports_deep_linking' => '1',
        ], $config('chooser'));

        $status = fn(string $tool, int $course) => $DB->get_field('lti_placement_status', 'status', [
            'placementid' => $placements[$tools[$tool]],
            'contextid' => \core\context\course::instance($courses[$course]->id)->id,
        ]);
        $this->assertEquals(1, $status('hidden', 1));
        $this->assertEquals(1, $status('preconfigured', 1));
        $this->assertEquals(0, $status('chooser', 2));
        $this->assertEquals(1, $status('chooser', 3));
        $this->assertSame(4, $DB->count_records('lti_placement_status'));

        $rows = fn(): array => [
            $DB->get_records('lti_placement'),
            $DB->get_records('lti_placement_config'),
            $DB->get_records('lti_placement_status'),
        ];
        $before = $rows();
        mod_lti_create_default_placements();
        $this->assertEquals($before, $rows());

        // The hidden tool is in no chooser. Once it is shown again, it returns to the course which switched it on.
        $shown = fn(int $course): bool => \core_ltix\local\placement\placement_repository::is_placement_enabled_for_tool_in_course(
            'mod_lti:activityplacement',
            $tools['hidden'],
            $courses[$course]->id
        );
        $this->assertFalse($shown(1));
        \core_ltix\helper::update_type(
            (object) ['id' => $tools['hidden']],
            (object) ['lti_coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED]
        );
        $this->assertTrue($shown(1));
        $this->assertFalse($shown(2));
    }
}
