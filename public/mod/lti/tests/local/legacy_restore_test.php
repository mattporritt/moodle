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

namespace mod_lti\local;

use backup;
use mod_lti\local\backup\legacy_restore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for the restore of backups made before core_ltix.
 *
 * @package    mod_lti
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(legacy_restore::class)]
final class legacy_restore_test extends \advanced_testcase {
    /**
     * Test that the legacy path is the path under the old subplugin element.
     *
     * @param string $path The path under the plugin element.
     * @param string $oldtype The old subplugin type.
     * @param string $newtype The core plugin type.
     * @param string $expected The legacy path.
     */
    #[DataProvider('legacy_path_provider')]
    public function test_get_legacy_path(string $path, string $oldtype, string $newtype, string $expected): void {
        $this->assertSame($expected, legacy_restore::get_legacy_path($path, $oldtype, $newtype, 'example', '/activity/lti'));
    }

    /**
     * Data for {@see self::test_get_legacy_path()}.
     *
     * @return array[] The test cases.
     */
    public static function legacy_path_provider(): array {
        return [
            'service' => [
                '/activity/lti/plugin_ltixservice_example_lti/lineitems/lineitem',
                'ltiservice',
                'ltixservice',
                '/activity/lti/subplugin_ltiservice_example_lti/lineitems/lineitem',
            ],
            'source' => [
                '/activity/lti/plugin_ltixsource_example_lti',
                'ltisource',
                'ltixsource',
                '/activity/lti/subplugin_ltisource_example_lti',
            ],
        ];
    }

    /**
     * Test that a backup in the structure of Moodle 5.3 is restored.
     *
     * The backup has the plugin data under the old subplugin elements, including those of plugins that no longer
     * exist, and no resource link.
     */
    public function test_restore_of_a_backup_made_before_core_ltix(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_course_tool_types([
            'name' => 'Course tool', 'baseurl' => 'https://tool.example.com/launch', 'course' => $course->id,
            'ltixservice_gradesynchronization' => 2,
        ]);
        foreach (['One', 'Two'] as $name) {
            $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'name' => $name, 'typeid' => $typeid]);
        }
        // A graded activity, so that the backup holds a line item of the gradebookservices plugin.
        $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id, 'name' => 'Graded', 'typeid' => $typeid, 'instructorchoiceacceptgrades' => 1,
            'grade' => 80, 'lineitemresourceid' => 'resource-1', 'lineitemtag' => 'tag-1',
        ]);

        $controller = new \backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $backupid = $controller->get_backupid();
        $controller->execute_plan();
        $file = $controller->get_results()['backup_destination'];
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), "{$CFG->tempdir}/backup/{$backupid}");
        $controller->destroy();

        $files = glob("{$CFG->tempdir}/backup/{$backupid}/activities/lti_*/lti.xml");
        $this->assertCount(3, $files);
        foreach ($files as $file) {
            $xml = file_get_contents($file);
            $this->assertStringContainsString('<ltiresourcelink', $xml);
            // Make it a 5.3 backup: no resource link, and plugin data under the old subplugin elements.
            $xml = preg_replace('~<ltiresourcelink .*?</ltiresourcelink>~s', '', $xml);
            $xml = str_replace('plugin_ltixservice_', 'subplugin_ltiservice_', $xml);
            // A plugin of the old types that has no counterpart in the core plugin types.
            $xml = str_replace(
                '</lti>',
                '<subplugin_ltisource_gone_lti><data id="1"/></subplugin_ltisource_gone_lti></lti>',
                $xml
            );
            file_put_contents($file, $xml);
        }

        $newcourseid = \restore_dbops::create_new_course('Restored', 'RESTORED', $course->category);
        $restore = new \restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();

        // One course tool for both activities, and each activity has its link.
        $this->assertEquals(1, $DB->count_records('lti_types', ['course' => $newcourseid]));
        $newtypeid = $DB->get_field('lti_types', 'id', ['course' => $newcourseid]);
        $this->assertCount(3, $DB->get_records('lti', ['course' => $newcourseid, 'typeid' => $newtypeid]));
        foreach (get_fast_modinfo($newcourseid)->get_instances_of('lti') as $cm) {
            $link = activity_resource_link::get($cm->id);
            $this->assertNotNull($link);
            $this->assertEquals($newtypeid, $link->get('typeid'));
        }

        // The line item of the graded activity came through the shim to the gradebookservices plugin, and only once.
        $activity = $DB->get_record('lti', ['course' => $newcourseid, 'name' => 'Graded'], '*', MUST_EXIST);
        $lineitems = $DB->get_records('ltixservice_gradebookservices', ['courseid' => $newcourseid, 'ltilinkid' => $activity->id]);
        $this->assertCount(1, $lineitems);
        $lineitem = reset($lineitems);
        $this->assertEquals('resource-1', $lineitem->resourceid);
        $this->assertEquals('tag-1', $lineitem->tag);
        $this->assertNotEmpty($lineitem->gradeitemid);
    }

    /**
     * Test that a legacy path is added only for the elements of the plugins of the core plugin types.
     */
    public function test_get_paths_mirrors_only_plugin_elements(): void {
        $lti = new \restore_path_element('lti', '/activity/lti');
        $pobject = new class {
            /**
             * Stand-in for the process method of a restore plugin.
             *
             * @param array $data The data.
             */
            public function process_lineitem($data): void {
            }
        };
        $service = new \restore_path_element('lineitem', '/activity/lti/plugin_ltixservice_example_lti/lineitems/lineitem');
        $service->set_processing_object($pobject);
        $other = new \restore_path_element('ltisubmission', '/activity/lti/ltisubmissions/ltisubmission');
        $other->set_processing_object(new class {
            /**
             * Stand-in for the process method of the step.
             *
             * @param array $data The data.
             */
            public function process_ltisubmission($data): void {
            }
        });

        $paths = legacy_restore::get_paths([$lti, $service, $other], $lti);

        $this->assertCount(1, $paths);
        $this->assertSame('/activity/lti/subplugin_ltiservice_example_lti/lineitems/lineitem', $paths[0]->get_path());
        // The processing object is the one of the current path, not a new one.
        $this->assertSame($pobject, $paths[0]->get_processing_object());
    }
}
