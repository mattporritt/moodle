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

namespace ltixservice_gradebookservices;

/**
 * Tests for the copy of line items from the old ltiservice_gradebookservices table on install.
 *
 * @package    ltixservice_gradebookservices
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_ltixservice_gradebookservices_install')]
final class install_test extends \advanced_testcase {
    /**
     * Set up the install function.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/ltix/service/gradebookservices/db/install.php');
    }

    /**
     * Create the temporary table that the core upgrade leaves for the install.
     */
    protected function create_tmp_table(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('tmp_ltiservice_gradebookservices');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('gradeitemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('toolproxyid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('typeid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('baseurl', XMLDB_TYPE_TEXT);
        $table->add_field('ltilinkid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('resourceid', XMLDB_TYPE_CHAR, '512');
        $table->add_field('tag', XMLDB_TYPE_CHAR, '255');
        $table->add_field('subreviewurl', XMLDB_TYPE_TEXT);
        $table->add_field('subreviewparams', XMLDB_TYPE_TEXT);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbman->create_table($table);
    }

    /**
     * Rows keep their id and data, rows of deleted tool types are skipped, and the temporary table goes.
     */
    public function test_rows_are_copied_with_their_ids(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Tool',
            'baseurl' => 'https://example.com/tool',
            'course' => SITEID,
        ]);
        $this->create_tmp_table();

        $row = fn(int $id, ?int $typeid, ?int $proxyid = null) => (object) [
            'id' => $id,
            'gradeitemid' => 100 + $id,
            'courseid' => $course->id,
            'toolproxyid' => $proxyid,
            'typeid' => $typeid,
            'baseurl' => 'https://tool.example.com/lineitem/' . $id,
            'ltilinkid' => 5,
            'resourceid' => 'res' . $id,
            'tag' => 'tag' . $id,
            'subreviewurl' => 'https://tool.example.com/review',
            'subreviewparams' => 'a=b',
        ];
        // Ids with a gap, to show the ids are not renumbered.
        $DB->import_record('tmp_ltiservice_gradebookservices', $row(7, $typeid));
        $DB->import_record('tmp_ltiservice_gradebookservices', $row(9, 0, 3));
        $DB->import_record('tmp_ltiservice_gradebookservices', $row(12, null));
        // The tool type of this row was deleted.
        $DB->import_record('tmp_ltiservice_gradebookservices', $row(15, $typeid + 1000));

        $this->assertTrue(xmldb_ltixservice_gradebookservices_install());

        $copied = $DB->get_records('ltixservice_gradebookservices', null, 'id');
        $this->assertEquals([7, 9, 12], array_keys($copied));
        $this->assertEquals($row(7, $typeid), $copied[7]);
        $this->assertEquals($row(9, 0, 3), $copied[9]);
        $this->assertNull($copied[12]->typeid);
        $this->assertFalse($DB->get_manager()->table_exists('tmp_ltiservice_gradebookservices'));

        // The next row continues after the highest id, so it cannot clash with a line item a tool already holds.
        $new = $row(0, $typeid);
        unset($new->id);
        $next = $DB->insert_record('ltixservice_gradebookservices', $new);
        $this->assertGreaterThan(12, $next);
    }

    /**
     * With no temporary table, as on a fresh install, the install does nothing.
     */
    public function test_nothing_happens_without_the_temporary_table(): void {
        global $DB;
        $this->resetAfterTest();

        $this->assertTrue(xmldb_ltixservice_gradebookservices_install());
        $this->assertSame(0, $DB->count_records('ltixservice_gradebookservices'));
    }
}
