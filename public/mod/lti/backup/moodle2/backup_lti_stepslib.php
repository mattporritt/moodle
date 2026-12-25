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
 * This file contains all the backup steps that will be used
 * by the backup_lti_activity_task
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

use core_ltix\local\backup\tool_backup;
use mod_lti\local\activity_resource_link;

/**
 * Define the complete assignment structure for backup, with file and id annotations
 */
class backup_lti_activity_structure_step extends backup_activity_structure_step {

    /**
     * Defines structure of activity backup
     * @return backup_nested_element
     */
    protected function define_structure() {
        global $DB;

        // To know if we are including userinfo.
        $userinfo = $this->get_setting_value('userinfo');

        // Define each element separated.
        $lti = new backup_nested_element('lti', array('id'), array(
            'name',
            'intro',
            'introformat',
            'timecreated',
            'timemodified',
            'typeid',
            'toolurl',
            'securetoolurl',
            'preferheight',
            'launchcontainer',
            'instructorchoicesendname',
            'instructorchoicesendemailaddr',
            'instructorchoiceacceptgrades',
            'instructorchoiceallowroster',
            'instructorchoiceallowsetting',
            'grade',
            'instructorcustomparameters',
            'debuglaunch',
            'showtitlelaunch',
            'showdescriptionlaunch',
            'icon',
            'secureicon',
            new encrypted_final_element('resourcekey'),
            new encrypted_final_element('password'),
            )
        );

        $ltisubmissions = new backup_nested_element('ltisubmissions');
        $ltisubmission = new backup_nested_element('ltisubmission', array('id'), array(
            'userid',
            'datesubmitted',
            'dateupdated',
            'gradepercent',
            'originalgrade',
            'launchid',
            'state'
        ));

        // Define sources.
        $ltirecord = $DB->get_record('lti', ['id' => $this->task->get_activityid()]);
        $lti->set_source_array([$ltirecord]);
        $typeid = $ltirecord->typeid ? (int) $ltirecord->typeid : null;

        // Build the tree. The tool, its course visibility and the resource link are core_ltix data.
        tool_backup::add_tool_structure(
            $lti,
            $typeid,
            activity_resource_link::COMPONENT,
            activity_resource_link::ITEMTYPE
        );
        $lti->add_child($ltisubmissions);
        $ltisubmissions->add_child($ltisubmission);
        tool_backup::add_course_visibility_structure($lti, $typeid, (int) $ltirecord->course);
        tool_backup::add_resource_link_structure($lti, activity_resource_link::COMPONENT, activity_resource_link::ITEMTYPE);

        // All the rest of elements only happen if we are including user info.
        if ($userinfo) {
            // The submissions of the activity are those of its resource link.
            $ltisubmission->set_source_sql(
                "SELECT s.id, s.userid, s.datesubmitted, s.dateupdated, s.gradepercent, s.originalgrade, s.launchid, s.state
                   FROM {lti_submission} s
                   JOIN {lti_resource_link} rl ON rl.id = s.ltiresourcelinkid
                  WHERE rl.component = ? AND rl.itemtype = ? AND rl.itemid = ?",
                [
                    backup_helper::is_sqlparam(activity_resource_link::COMPONENT),
                    backup_helper::is_sqlparam(activity_resource_link::ITEMTYPE),
                    backup::VAR_MODID,
                ]
            );
        }

        // Define id annotations
        $ltisubmission->annotate_ids('user', 'userid');

        // Define file annotations.
        $lti->annotate_files('mod_lti', 'intro', null); // This file areas haven't itemid.

        // Add support for subplugin structures.
        $this->add_subplugin_structure('ltisource', $lti, true);
        $this->add_subplugin_structure('ltiservice', $lti, true);
        // The core plugin types hold the data of the LTI services, such as line items, and sources.
        $this->add_plugin_structure('ltixservice', $lti, true);
        // Core has no ltixsource plugin yet, so this is wiring only and is not covered by a test.
        $this->add_plugin_structure('ltixsource', $lti, true);

        // Return the root element (lti), wrapped into standard activity structure.
        return $this->prepare_activity_structure($lti);
    }
}
