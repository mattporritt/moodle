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

/**
 * This file contains the class for restore of this gradebookservices plugin
 *
 * @package    ltixservice_gradebookservices
 * @copyright  2017 Cengage Learning http://www.cengage.com
 * @author     Dirk Singels, Diego del Blanco, Claude Vervoort
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * Restore plugin class.
 *
 * Provides the necessary information
 * needed to restore the lineitems related with the lti activity (coupled),
 * and all the uncoupled ones from the course.
 *
 * @package    ltixservice_gradebookservices
 * @copyright  2017 Cengage Learning http://www.cengage.com
 * @author     Dirk Singels, Diego del Blanco, Claude Vervoort
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_ltixservice_gradebookservices_plugin extends restore_plugin {
    /**
     * Returns the plugin structure to attach to the XML element.
     *
     * Backups made before the service became a core plugin type (Moodle 5.3 and earlier) hold the line items under the
     * old subplugin element, subplugin_ltiservice_gradebookservices_lti. Both elements are restored.
     *
     * @return restore_path_element[] array of elements to be processed on restore.
     */
    protected function define_lti_plugin_structure() {

        $paths = [];
        $elename = $this->get_namefor('lineitem');
        $elepath = $this->get_pathfor('/lineitems/lineitem');
        $paths[] = new restore_path_element($elename, $elepath);
        $legacypath = $this->connectionpoint->get_path() . '/subplugin_ltiservice_gradebookservices_lti/lineitems/lineitem';
        $paths[] = new restore_path_element($elename . '_legacy', $legacypath);
        return $paths;
    }

    /**
     * Processes one lineitem from a backup made before the service became a core plugin type.
     *
     * @param mixed $data
     * @return void
     */
    public function process_ltixservice_gradebookservices_lineitem_legacy($data) {
        $this->process_ltixservice_gradebookservices_lineitem($data);
    }

    /**
     * Processes one lineitem
     *
     * @param mixed $data
     * @return void
     */
    public function process_ltixservice_gradebookservices_lineitem($data) {
        global $DB;
        $data = (object)$data;
        // The coupled lineitems are restored as any other grade item
        // so we will only create the entry in the ltixservice_gradebookservices table.
        // We will try to find a valid toolproxy in the system.
        // If it has been found before... we use it.
        /* cache parent property to account for missing PHPDoc type specification */
        /** @var backup_activity_task $activitytask */
        $activitytask = $this->task;
        $courseid = $activitytask->get_courseid();
        if ($data->typeid != null) {
            if ($ltitypeid = $this->get_mappingid('ltitype', $data->typeid)) {
                $newtypeid = $ltitypeid;
            } else { // If not, then we will call our own function to find it.
                $newtypeid = $this->find_typeid($data, $courseid);
            }
        } else {
            $newtypeid = null;
        }
        if ($data->toolproxyid != null) {
            $ltitoolproxy = $this->get_mappingid('ltitoolproxy', $data->toolproxyid);
            if ($ltitoolproxy && $ltitoolproxy != 0) {
                $newtoolproxyid = $ltitoolproxy;
            } else { // If not, then we will call our own function to find it.
                $newtoolproxyid = $this->find_proxy_id($data);
            }
        } else {
            $newtoolproxyid = null;
        }
        if ($data->ltilinkid != null) {
            if ($data->ltilinkid != $this->get_old_parentid('lti')) {
                // This is a linked item, but not for the current lti link, so skip it.
                return;
            }
            $ltilinkid = $this->get_new_parentid('lti');
        } else {
            $ltilinkid = null;
        }
        $resourceid = null;
        if (property_exists($data, 'resourceid')) {
            $resourceid = $data->resourceid;
        }
        // If this has not been restored before.
        if ($this->get_mappingid('gbsgradeitemrestored', $data->id, 0) == 0) {
            $newgbsid = $DB->insert_record('ltixservice_gradebookservices', (object) [
                    'gradeitemid' => 0,
                    'courseid' => $courseid,
                    'toolproxyid' => $newtoolproxyid,
                    'ltilinkid' => $ltilinkid,
                    'typeid' => $newtypeid,
                    'baseurl' => $data->baseurl,
                    'resourceid' => $resourceid,
                    'tag' => $data->tag,
                    'subreviewparams' => $data->subreviewparams ?? '',
                    'subreviewurl' => $data->subreviewurl ?? '',
            ]);
            $this->set_mapping('gbsgradeitemoldid', $newgbsid, $data->gradeitemid);
            $this->set_mapping('gbsgradeitemrestored', $data->id, $data->id);
        }
    }

    /**
     * If the toolproxy is not in the mapping (or it is 0)
     * we try to find the toolproxyid.
     * If none is found, then we set it to 0.
     *
     * @param mixed $data
     * @return integer $newtoolproxyid
     */
    private function find_proxy_id($data) {
        global $DB;
        $newtoolproxyid = 0;
        $oldtoolproxyguid = $data->guid;
        $oldtoolproxyvendor = $data->vendorcode;

        $dbtoolproxyjsonparams = ['guid' => $oldtoolproxyguid, 'vendorcode' => $oldtoolproxyvendor];
        $dbtoolproxy = $DB->get_field('lti_tool_proxies', 'id', $dbtoolproxyjsonparams, IGNORE_MISSING);
        if ($dbtoolproxy) {
            $newtoolproxyid = $dbtoolproxy;
        }
        return $newtoolproxyid;
    }

    /**
     * If the typeid is not in the mapping or it is 0, (it should be most of the times)
     * we will try to find the better typeid that matches with the lineitem.
     * If none is found, then we set it to 0.
     *
     * @param stdClass $data
     * @param int $courseid
     * @return int The item type id
     */
    private function find_typeid($data, $courseid) {
        global $DB;
        $newtypeid = 0;
        $oldtypeid = $data->typeid;

        // 1. Find a type with the same id in the same course.
        $dbtypeidparameter = ['id' => $oldtypeid, 'course' => $courseid, 'baseurl' => $data->baseurl];
        $dbtype = $DB->get_field_select(
            'lti_types',
            'id',
            "id=:id
                AND course=:course AND " . $DB->sql_compare_text('baseurl') . "=:baseurl",
            $dbtypeidparameter
        );
        if ($dbtype) {
            $newtypeid = $dbtype;
        } else {
            // 2. Find a site type for all the courses (course == 1), but with the same id.
            $dbtypeidparameter = ['id' => $oldtypeid, 'baseurl' => $data->baseurl];
            $dbtype = $DB->get_field_select(
                'lti_types',
                'id',
                "id=:id
                    AND course=1 AND " . $DB->sql_compare_text('baseurl') . "=:baseurl",
                $dbtypeidparameter
            );
            if ($dbtype) {
                $newtypeid = $dbtype;
            } else {
                // 3. Find a type with the same baseurl in the actual site.
                $dbtypeidparameter = ['course' => $courseid, 'baseurl' => $data->baseurl];
                $dbtype = $DB->get_field_select(
                    'lti_types',
                    'id',
                    "course=:course
                        AND " . $DB->sql_compare_text('baseurl') . "=:baseurl",
                    $dbtypeidparameter
                );
                if ($dbtype) {
                    $newtypeid = $dbtype;
                } else {
                    // 4. Find a site type for all the courses (course == 1) with the same baseurl.
                    $dbtypeidparameter = ['course' => 1, 'baseurl' => $data->baseurl];
                    $dbtype = $DB->get_field_select(
                        'lti_types',
                        'id',
                        "course=1
                            AND " . $DB->sql_compare_text('baseurl') . "=:baseurl",
                        $dbtypeidparameter
                    );
                    if ($dbtype) {
                        $newtypeid = $dbtype;
                    }
                }
            }
        }
        return $newtypeid;
    }

    /**
     * We call the after_restore_lti to update the grade_items id's that we didn't know in the moment of creating
     * the gradebookservices rows.
     */
    protected function after_restore_lti() {
        global $DB;
        $activitytask = $this->task;
        $courseid = $activitytask->get_courseid();
        $gbstoupdate = $DB->get_records('ltixservice_gradebookservices', ['gradeitemid' => 0, 'courseid' => $courseid]);
        foreach ($gbstoupdate as $gbs) {
            $oldgradeitemid = $this->get_mappingid('gbsgradeitemoldid', $gbs->id, 0);
            $newgradeitemid = $this->get_mappingid('grade_item', $oldgradeitemid, 0);
            if ($newgradeitemid > 0) {
                $gbs->gradeitemid = $newgradeitemid;
                if (!isset($gbs->resourceid)) {
                    // Before 3.9 resourceid was stored in grade_item->idnumber.
                    $gbs->resourceid = $DB->get_field_select('grade_items', 'idnumber', "id=:id", ['id' => $newgradeitemid]);
                }
                $DB->update_record('ltixservice_gradebookservices', $gbs);
            }
        }
        // Pre 3.9 backups did not include a gradebookservices record. Adding one here if missing for the restored instance.
        $gi = $DB->get_record('grade_items', ['itemtype' => 'mod', 'itemmodule' => 'lti', 'courseid' => $courseid,
            'iteminstance' => $this->task->get_activityid()]);
        if ($gi) {
            $gbs = $DB->get_records('ltixservice_gradebookservices', ['gradeitemid' => $gi->id]);
            if (empty($gbs)) {
                // The currently restored LTI link has a grade item but no gbs, so let's create a gbs entry.
                if ($instance = $DB->get_record('lti', ['id' => $gi->iteminstance])) {
                    if ($tool = \core_ltix\helper::get_instance_type($instance)) {
                        $DB->insert_record('ltixservice_gradebookservices', (object) [
                            'gradeitemid' => $gi->id,
                            'courseid' => $courseid,
                            'toolproxyid' => $tool->toolproxyid,
                            'ltilinkid' => $gi->iteminstance,
                            'typeid' => $tool->id,
                            'baseurl' => $tool->baseurl,
                            'resourceid' => $gi->idnumber,
                        ]);
                    }
                }
            }
        }
    }
}
