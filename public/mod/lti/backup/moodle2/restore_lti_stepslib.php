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
//
// This file is part of BasicLTI4Moodle
//
// BasicLTI4Moodle is an IMS BasicLTI (Basic Learning Tools for Interoperability)
// consumer for Moodle 1.9 and Moodle 2.0. BasicLTI is a IMS Standard that allows web
// based learning tools to be easily integrated in LMS as native ones. The IMS BasicLTI
// specification is part of the IMS standard Common Cartridge 1.1 Sakai and other main LMS
// are already supporting or going to support BasicLTI. This project Implements the consumer
// for Moodle. Moodle is a Free Open source Learning Management System by Martin Dougiamas.
// BasicLTI4Moodle is a project iniciated and leaded by Ludo(Marc Alier) and Jordi Piguillem
// at the GESSI research group at UPC.
// SimpleLTI consumer for Moodle is an implementation of the early specification of LTI
// by Charles Severance (Dr Chuck) htp://dr-chuck.com , developed by Jordi Piguillem in a
// Google Summer of Code 2008 project co-mentored by Charles Severance and Marc Alier.
//
// BasicLTI4Moodle is copyright 2009 by Marc Alier Forment, Jordi Piguillem and Nikolas Galanis
// of the Universitat Politecnica de Catalunya http://www.upc.edu
// Contact info: Marc Alier Forment granludo @ gmail.com or marc.alier @ upc.edu.

/**
 * This file contains all the restore steps that will be used
 * by the restore_lti_activity_task
 *
 * @package mod_lti
 * @copyright  2009 Marc Alier, Jordi Piguillem, Nikolas Galanis
 *  marc.alier@upc.edu
 * @copyright  2009 Universitat Politecnica de Catalunya http://www.upc.edu
 * @author     Marc Alier
 * @author     Jordi Piguillem
 * @author     Nikolas Galanis
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

use core_ltix\local\backup\tool_restore;
use mod_lti\local\backup\legacy_restore;
use mod_lti\local\activity_resource_link;

/**
 * Structure step to restore one lti activity
 */
class restore_lti_activity_structure_step extends restore_activity_structure_step {

    /** @var tool_restore The core_ltix helper that restores the tool and the resource link of the activity. */
    protected tool_restore $toolrestore;

    /** @var int[] The ids of the submissions restored for the activity. */
    protected array $newsubmissionids = [];

    protected function define_structure() {

        $this->toolrestore = new tool_restore($this);

        $paths = array();
        // To know if we are including userinfo.
        $userinfo = $this->get_setting_value('userinfo');

        $lti = new restore_path_element('lti', '/activity/lti');
        $paths[] = $lti;
        // The tool, its course visibility and the resource link are core_ltix data.
        $paths = array_merge($paths, tool_restore::get_paths('/activity/lti'));

        if ($userinfo) {
            $submission = new restore_path_element('ltisubmission', '/activity/lti/ltisubmissions/ltisubmission');
            $paths[] = $submission;
        }

        // Add support for subplugin structures.
        $this->add_subplugin_structure('ltisource', $lti);
        $this->add_subplugin_structure('ltiservice', $lti);
        // The core plugin types hold the data of the LTI services, such as line items, and sources.
        $this->add_plugin_structure('ltixservice', $lti);
        // Core has no ltixsource plugin yet, so this is wiring only and is not covered by a test.
        $this->add_plugin_structure('ltixsource', $lti);
        // Backups made before core_ltix hold the plugin data under the old subplugin elements. The plugins of the
        // same name in the core plugin types restore it, through the plugin objects added above.
        $this->prepare_pathelements(legacy_restore::get_paths($this->pathelements, $lti));

        // Return the paths wrapped into standard activity structure.
        return $this->prepare_activity_structure($paths);
    }

    protected function process_lti($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->course = $this->get_courseid();
        $data->servicesalt = uniqid('', true);

        // Any changes to the list of dates that needs to be rolled should be same during course restore and course reset.
        // See MDL-9367.

         // Grade used to be a float (whole numbers only), restore as int.
        $data->grade = (int) $data->grade;

        $data->typeid = 0;

        // Try to decrypt resourcekey and password. Null if not possible (DB default).
        // Note these fields were originally encrypted on backup using {link @encrypted_final_element}.
        $data->resourcekey = isset($data->resourcekey) ? $this->decrypt($data->resourcekey) : null;
        $data->password = isset($data->password) ? $this->decrypt($data->password) : null;

        $newitemid = $DB->insert_record('lti', $data);

        // Immediately after inserting "activity" record, call this.
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Process an lti type restore
     * @param mixed $data The data from backup XML file
     * @return void
     */
    protected function process_ltitype($data) {
        global $DB;

        $typeid = $this->toolrestore->process_type($data);

        // Add the typeid entry back to LTI module.
        $DB->update_record('lti', ['id' => $this->get_new_parentid('lti'), 'typeid' => $typeid]);
    }

    /**
     * Process an lti coursevisible restore
     * @param mixed $data The data from backup XML file
     * @return void
     */
    protected function process_lticoursevisible($data) {
        $this->toolrestore->process_course_visible($data);
    }

    /**
     * Process an lti config restore
     * @param mixed $data The data from backup XML file
     */
    protected function process_ltitypesconfig($data) {
        $this->toolrestore->process_type_config($data);
    }

    /**
     * Process an lti config restore
     * @param mixed $data The data from backup XML file
     */
    protected function process_ltitypesconfigencrypted($data) {
        $this->toolrestore->process_type_config_encrypted($data);
    }

    /**
     * Process a restore of LTI tool registration
     * This method is empty because we actually process registration as part of process_ltitype()
     * @param mixed $data The data from backup XML file
     */
    protected function process_ltitoolproxy($data) {

    }

    /**
     * Process an lti tool registration settings restore (only settings for the current activity)
     * @param mixed $data The data from backup XML file
     */
    protected function process_ltitoolsetting($data) {
        $this->toolrestore->process_tool_setting($data);
    }

    /**
     * Process the restore of the resource link of the activity
     * @param mixed $data The data from backup XML file
     */
    protected function process_ltiresourcelink($data) {
        global $DB;

        $servicesalt = $DB->get_field('lti', 'servicesalt', ['id' => $this->get_new_parentid('lti')]);
        $this->toolrestore->process_resource_link(
            $data,
            activity_resource_link::COMPONENT,
            activity_resource_link::ITEMTYPE,
            $this->task->get_moduleid(),
            $this->task->get_contextid(),
            $servicesalt ?: null
        );
    }

    /**
     * Process the restore of a tool setting of the resource link of the activity
     * @param mixed $data The data from backup XML file
     */
    protected function process_ltilinksetting($data) {
        $this->toolrestore->process_link_setting($data);
    }

    /**
     * Process a submission restore
     * @param mixed $data The data from backup XML file
     */
    protected function process_ltisubmission($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;

        // The resource link may not be restored yet, so after_execute() sets the link of the submissions.
        $data->ltiresourcelinkid = 0;

        $data->datesubmitted = $this->apply_date_offset($data->datesubmitted);
        $data->dateupdated = $this->apply_date_offset($data->dateupdated);
        if ($data->userid > 0) {
            $data->userid = $this->get_mappingid('user', $data->userid);
        }

        $newitemid = $DB->insert_record('lti_submission', $data);

        $this->set_mapping('ltisubmission', $oldid, $newitemid);
        $this->newsubmissionids[] = $newitemid;
    }

    protected function after_execute() {
        global $DB;

        // Point the restored submissions at the resource link of the restored activity.
        if ($this->newsubmissionids) {
            [$insql, $inparams] = $DB->get_in_or_equal($this->newsubmissionids);
            $link = $DB->get_record('lti_resource_link', [
                'component' => activity_resource_link::COMPONENT,
                'itemtype' => activity_resource_link::ITEMTYPE,
                'itemid' => $this->task->get_moduleid(),
            ], 'id');
            if ($link) {
                $DB->set_field_select('lti_submission', 'ltiresourcelinkid', $link->id, "id $insql", $inparams);
            } else {
                // Without a link the submissions belong to nothing.
                $DB->delete_records_select('lti_submission', "id $insql", $inparams);
            }
        }

        // Add lti related files, no need to match by itemname (just internally handled context).
        $this->add_related_files('mod_lti', 'intro', null);
    }
}
