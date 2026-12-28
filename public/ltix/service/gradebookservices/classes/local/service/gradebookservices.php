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
 * This file contains a class definition for the LTI Gradebook Services
 *
 * @package    ltixservice_gradebookservices
 * @copyright  2017 Cengage Learning http://www.cengage.com
 * @author     Dirk Singels, Diego del Blanco, Claude Vervoort
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace ltixservice_gradebookservices\local\service;

use core\attribute\deprecated;
use core\deprecation;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\course_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\resource_link_context;
use core_ltix\local\lticore\message\type\message_type_factory;
use core_ltix\local\lticore\models\resource_link;
use core_ltix\local\ltiservice\resource_base;
use core_ltix\local\ltiservice\service_base;
use core_ltix\local\ltiservice\service_helper;
use core_ltix\local\placement\service\resource_link_manager;
use ltixservice_gradebookservices\local\resources\lineitem;
use ltixservice_gradebookservices\local\resources\lineitems;
use ltixservice_gradebookservices\local\resources\results;
use ltixservice_gradebookservices\local\resources\scores;
use moodle_url;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * A service implementing LTI Gradebook Services.
 *
 * @package    ltixservice_gradebookservices
 * @copyright  2017 Cengage Learning http://www.cengage.com
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradebookservices extends service_base {
    /** Read-only access to Gradebook services */
    public const GRADEBOOKSERVICES_READ = 1;
    /** Full access to Gradebook services */
    public const GRADEBOOKSERVICES_FULL = 2;
    /** Scope for full access to Lineitem service */
    public const SCOPE_GRADEBOOKSERVICES_LINEITEM = 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem';
    /** Scope for full access to Lineitem service */
    public const SCOPE_GRADEBOOKSERVICES_LINEITEM_READ = 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem.readonly';
    /** Scope for access to Result service */
    public const SCOPE_GRADEBOOKSERVICES_RESULT_READ = 'https://purl.imsglobal.org/spec/lti-ags/scope/result.readonly';
    /** Scope for access to Score service */
    public const SCOPE_GRADEBOOKSERVICES_SCORE = 'https://purl.imsglobal.org/spec/lti-ags/scope/score';


    /**
     * Class constructor.
     */
    public function __construct() {

        parent::__construct();
        $this->id = 'gradebookservices';
        $this->name = get_string($this->get_component_id(), $this->get_component_id());
    }

    /**
     * Get the resources for this service.
     *
     * @return resource_base[]
     */
    public function get_resources() {

        // The containers should be ordered in the array after their elements.
        // Lineitems should be after lineitem.
        if (empty($this->resources)) {
            $this->resources = [];
            $this->resources[] = new lineitem($this);
            $this->resources[] = new lineitems($this);
            $this->resources[] = new results($this);
            $this->resources[] = new scores($this);
        }

        return $this->resources;
    }

    /**
     * Get the scope(s) permitted for this service.
     *
     * @return array
     */
    public function get_permitted_scopes() {

        $scopes = [];
        $ok = !empty($this->get_type());
        if ($ok && isset($this->get_typeconfig()['ltixservice_gradesynchronization'])) {
            if (!empty($setting = $this->get_typeconfig()['ltixservice_gradesynchronization'])) {
                $scopes[] = self::SCOPE_GRADEBOOKSERVICES_LINEITEM_READ;
                $scopes[] = self::SCOPE_GRADEBOOKSERVICES_RESULT_READ;
                $scopes[] = self::SCOPE_GRADEBOOKSERVICES_SCORE;
                if ($setting == self::GRADEBOOKSERVICES_FULL) {
                    $scopes[] = self::SCOPE_GRADEBOOKSERVICES_LINEITEM;
                }
            }
        }

        return $scopes;
    }

    /**
     * Get the scopes defined by this service.
     *
     * @return array
     */
    public function get_scopes() {
        return [self::SCOPE_GRADEBOOKSERVICES_LINEITEM_READ, self::SCOPE_GRADEBOOKSERVICES_RESULT_READ,
            self::SCOPE_GRADEBOOKSERVICES_SCORE, self::SCOPE_GRADEBOOKSERVICES_LINEITEM];
    }

    /**
     * Adds form elements for gradebook sync add/edit page.
     *
     * @param \MoodleQuickForm $mform Moodle quickform object definition
     */
    public function get_configuration_options(&$mform) {

        $selectelementname = 'ltixservice_gradesynchronization';
        $identifier = 'grade_synchronization';
        $options = [
            get_string('nevergs', $this->get_component_id()),
            get_string('partialgs', $this->get_component_id()),
            get_string('alwaysgs', $this->get_component_id()),
        ];

        $mform->addElement('select', $selectelementname, get_string($identifier, $this->get_component_id()), $options);
        $mform->setType($selectelementname, 'int');
        $mform->setDefault($selectelementname, 0);
        $mform->addHelpButton($selectelementname, $identifier, $this->get_component_id());
    }

    /**
     * For submission review, if there is a dedicated URL, use it as the target link.
     *
     * @param string $messagetype message type for this launch
     * @param string $targetlinkuri current target link uri
     * @param string|null $customstr concatenated list of custom parameters
     * @param int $courseid
     * @param null|object $lti LTI Instance.
     *
     * @return array containing the target link URL and the custom params string to use.
     */
    public function override_endpoint(
        string $messagetype,
        string $targetlinkuri,
        ?string $customstr,
        int $courseid,
        ?object $lti = null
    ): array {
        global $DB;
        if ($messagetype == 'LtiSubmissionReviewRequest' && isset($lti->id)) {
            $conditions = ['courseid' => $courseid, 'ltilinkid' => $lti->id];
            $coupledlineitems = $DB->get_records('ltixservice_gradebookservices', $conditions);
            if (count($coupledlineitems) == 1) {
                $item = reset($coupledlineitems);
                $url = $item->subreviewurl;
                $subreviewparams = $item->subreviewparams;
                if (!empty($url) && $url != 'DEFAULT') {
                    $targetlinkuri = $url;
                }
                if (!empty($subreviewparams)) {
                    if (!empty($customstr)) {
                        $customstr .= "\n{$subreviewparams}";
                    } else {
                        $customstr = $subreviewparams;
                    }
                }
            }
        }
        return [$targetlinkuri, $customstr];
    }

    /**
     * Return an array of key/claim mapping allowing LTI 1.1 custom parameters
     * to be transformed to LTI 1.3 claims.
     *
     * @return array Key/value pairs of params to claim mapping.
     */
    public function get_jwt_claim_mappings(): array {
        return [
            'custom_gradebookservices_scope' => [
                'suffix' => 'ags',
                'group' => 'endpoint',
                'claim' => 'scope',
                'isarray' => true,
            ],
            'custom_lineitems_url' => [
                'suffix' => 'ags',
                'group' => 'endpoint',
                'claim' => 'lineitems',
                'isarray' => false,
            ],
            'custom_lineitem_url' => [
                'suffix' => 'ags',
                'group' => 'endpoint',
                'claim' => 'lineitem',
                'isarray' => false,
            ],
            'custom_results_url' => [
                'suffix' => 'ags',
                'group' => 'endpoint',
                'claim' => 'results',
                'isarray' => false,
            ],
            'custom_result_url' => [
                'suffix' => 'ags',
                'group' => 'endpoint',
                'claim' => 'result',
                'isarray' => false,
            ],
            'custom_scores_url' => [
                'suffix' => 'ags',
                'group' => 'endpoint',
                'claim' => 'scores',
                'isarray' => false,
            ],
            'custom_score_url' => [
                'suffix' => 'ags',
                'group' => 'endpoint',
                'claim' => 'score',
                'isarray' => false,
            ],
        ];
    }

    /**
     * Get the target link URI for a launch, which a submission review launch may override.
     *
     * @param string $targetlinkuri The target link URI of the link.
     * @param launch_context $launchcontext The launch context.
     * @return string
     */
    public function override_target_endpoint(string $targetlinkuri, launch_context $launchcontext): string {
        global $DB;

        $messagetype = $launchcontext->require(message_context::class)->messagetype;
        $subreview = \core\di::get(message_type_factory::class)->from_string('LtiSubmissionReviewRequest');
        $linkid = service_helper::get_tool_link_id($launchcontext->get(resource_link_context::class)?->resourcelink);
        if (!$messagetype->equals($subreview) || !$linkid) {
            return $targetlinkuri;
        }

        // A submission review launch goes to the line item's review URL, if the link has one line item which sets it.
        $course = $launchcontext->require(course_context::class)->course;
        $lineitems = $DB->get_records('ltixservice_gradebookservices', ['courseid' => $course->id, 'ltilinkid' => $linkid]);
        if (count($lineitems) == 1) {
            $url = reset($lineitems)->subreviewurl;
            if (!empty($url) && $url != 'DEFAULT') {
                return $url;
            }
        }

        return $targetlinkuri;
    }

    /**
     * Return an array of key/values to add to the launch parameters.
     *
     * @param launch_context $launchcontext The launch context.
     * @return array Key/value pairs to add as launch parameters.
     */
    public function get_launch_params(launch_context $launchcontext): array {
        global $DB;
        $courseid = $launchcontext->require(course_context::class)->course->id;
        $typeid = $this->get_type()->id;
        $modlti = service_helper::get_tool_link_id($launchcontext->get(resource_link_context::class)?->resourcelink);
        $launchparameters = [];
        // Only inject parameters if the service is enabled for this tool.
        if (isset($this->get_typeconfig()['ltixservice_gradesynchronization'])) {
            if (
                $this->get_typeconfig()['ltixservice_gradesynchronization'] == self::GRADEBOOKSERVICES_READ ||
                    $this->get_typeconfig()['ltixservice_gradesynchronization'] == self::GRADEBOOKSERVICES_FULL
            ) {
                // Check for used in context is only needed because there is no explicit site tool - course relation.
                if ($this->is_allowed_in_context($typeid, $courseid)) {
                    $id = null;
                    if (!is_null($modlti)) {
                        $conditions = ['courseid' => $courseid, 'itemtype' => 'mod',
                                'itemmodule' => 'lti', 'iteminstance' => $modlti];

                        $coupledlineitems = $DB->get_records('grade_items', $conditions);
                        $conditionsgbs = ['courseid' => $courseid, 'ltilinkid' => $modlti];
                        $lineitemsgbs = $DB->get_records('ltixservice_gradebookservices', $conditionsgbs);
                        // If a link has more that one attached grade items, per spec we do not populate line item url.
                        if (count($lineitemsgbs) == 1) {
                            $id = reset($lineitemsgbs)->gradeitemid;
                        }
                        if (count($lineitemsgbs) < 2 && count($coupledlineitems) == 1) {
                            $coupledid = reset($coupledlineitems)->id;
                            if (!is_null($id) && $id != $coupledid) {
                                $id = null;
                            } else {
                                $id = $coupledid;
                            }
                        }
                    }
                    $launchparameters['gradebookservices_scope'] = implode(',', $this->get_permitted_scopes());
                    $launchparameters['lineitems_url'] = '$LineItems.url';
                    if (!is_null($id)) {
                        $launchparameters['lineitem_url'] = '$LineItem.url';
                    }
                }
            }
        }
        return $launchparameters;
    }

    /**
     * Fetch the lineitem instances.
     *
     * @param string $courseid ID of course
     * @param string $resourceid Resource identifier used for filtering, may be null
     * @param string $ltilinkid Resource Link identifier used for filtering, may be null
     * @param string $tag
     * @param int $limitfrom Offset for the first line item to include in a paged set
     * @param int $limitnum Maximum number of line items to include in the paged set
     * @param string $typeid
     *
     * @return array
     * @throws \Exception
     */
    public function get_lineitems($courseid, $resourceid, $ltilinkid, $tag, $limitfrom, $limitnum, $typeid) {
        global $DB;

        // Select all lti potential linetiems in site.
        $params = ['courseid' => $courseid];

        $sql = "SELECT i.*
                  FROM {grade_items} i
                 WHERE (i.courseid = :courseid)
               ORDER BY i.id";
        $lineitems = $DB->get_records_sql($sql, $params);

        // For each one, check the gbs id, and check that toolproxy matches. If so, add the
        // tag to the result and add it to a final results array.
        $lineitemstoreturn = [];
        $lineitemsandtotalcount = [];
        if ($lineitems) {
            foreach ($lineitems as $lineitem) {
                $gbs = $this->find_ltiservice_gradebookservice_for_lineitem($lineitem->id);
                if (
                    $gbs && (!isset($tag) || (isset($tag) && $gbs->tag == $tag))
                        && (!isset($ltilinkid) || (isset($ltilinkid) && $gbs->ltilinkid == $ltilinkid))
                        && (!isset($resourceid) || (isset($resourceid) && $gbs->resourceid == $resourceid))
                ) {
                    if (is_null($typeid)) {
                        if ($this->get_tool_proxy()->id == $gbs->toolproxyid) {
                            array_push($lineitemstoreturn, $lineitem);
                        }
                    } else {
                        if ($typeid == $gbs->typeid) {
                            array_push($lineitemstoreturn, $lineitem);
                        }
                    }
                } else if (
                    ($lineitem->itemtype == 'mod' && $lineitem->itemmodule == 'lti'
                        && !isset($resourceid) && !isset($tag)
                        && (!isset($ltilinkid) || (isset($ltilinkid)
                        && $lineitem->iteminstance == $ltilinkid)))
                ) {
                    // This fallback returns line items for links with no gbs row, which only exist if they were
                    // created before MDL-60416. The grade item then relates to a mod_lti activity, and the link
                    // identifier is still the activity id. Check that the link belongs to our tool.
                    $resourcelink = self::get_lti_link($lineitem->iteminstance, $courseid);
                    if ($resourcelink) {
                        $tool = self::get_link_tool($resourcelink, $courseid);
                        if (is_null($typeid)) {
                            if (($tool) && ($this->get_tool_proxy()->id == $tool->toolproxyid)) {
                                array_push($lineitemstoreturn, $lineitem);
                            }
                        } else {
                            if (($tool) && ($tool->id == $typeid)) {
                                array_push($lineitemstoreturn, $lineitem);
                            }
                        }
                    }
                }
            }
            $lineitemsandtotalcount = [];
            array_push($lineitemsandtotalcount, count($lineitemstoreturn));
            // Return the right array based in the paging parameters limit and from.
            if (($limitnum) && ($limitnum > 0)) {
                $lineitemstoreturn = array_slice($lineitemstoreturn, $limitfrom, $limitnum);
            }
            array_push($lineitemsandtotalcount, $lineitemstoreturn);
        }
        return $lineitemsandtotalcount;
    }

    /**
     * Fetch a lineitem instance.
     *
     * Returns the lineitem instance if found, otherwise false.
     *
     * @param string $courseid ID of course
     * @param string $itemid ID of lineitem
     * @param string $typeid
     *
     * @return \ltixservice_gradebookservices\local\resources\lineitem|bool
     */
    public function get_lineitem($courseid, $itemid, $typeid) {
        global $DB, $CFG;

        require_once($CFG->libdir . '/gradelib.php');
        $lineitem = \grade_item::fetch(['id' => $itemid]);
        if ($lineitem) {
            $gbs = $this->find_ltiservice_gradebookservice_for_lineitem($itemid);
            if (!$gbs) {
                // This fallback returns a line item for a link with no gbs row, which only exists if it was created
                // before MDL-60416. Check that the link belongs to our tool.
                $resourcelink = self::get_lti_link($lineitem->iteminstance, $courseid);
                if ($resourcelink) {
                    $tool = self::get_link_tool($resourcelink, $courseid);
                    if (is_null($typeid)) {
                        if (!(($tool) && ($this->get_tool_proxy()->id == $tool->toolproxyid))) {
                            return false;
                        }
                    } else {
                        if (!(($tool) && ($tool->id == $typeid))) {
                            return false;
                        }
                    }
                } else {
                    return false;
                }
            }
        }
        return $lineitem;
    }

    /**
     * Adds a decoupled (standalone) line item.
     * Decoupled line items are not directly attached to
     * an lti instance activity. They are recorded in
     * the gradebook as manual activities and the
     * gradebookservices is used to associate that manual column
     * with the tool in addition to storing the LTI related
     * metadata (resource id, tag).
     *
     * @param string $courseid ID of course
     * @param string $label label of lineitem
     * @param float $maximumscore maximum score of lineitem
     * @param string $baseurl
     * @param int|null $ltilinkid id of lti instance this line item is associated with
     * @param string|null $resourceid resource id of lineitem
     * @param string|null $tag tag of lineitem
     * @param int $typeid lti type to which this line item is associated with
     * @param int|null $toolproxyid lti2 tool proxy to which this lineitem is associated to
     *
     * @return int id of the created gradeitem
     */
    public function add_standalone_lineitem(
        string $courseid,
        string $label,
        float $maximumscore,
        string $baseurl,
        ?int $ltilinkid,
        ?string $resourceid,
        ?string $tag,
        int $typeid,
        ?int $toolproxyid = null
    ): int {
        global $DB;
        $params = [];
        $params['itemname'] = $label;
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax']  = $maximumscore;
        $params['grademin']  = 0;
        $item = new \grade_item(['id' => 0, 'courseid' => $courseid]);
        \grade_item::set_properties($item, $params);
        $item->itemtype = 'manual';
        $item->grademax = $maximumscore;
        $id = $item->insert('mod/ltixservice_gradebookservices');
        $DB->insert_record('ltixservice_gradebookservices', (object)[
                'gradeitemid' => $id,
                'courseid' => $courseid,
                'toolproxyid' => $toolproxyid,
                'typeid' => $typeid,
                'baseurl' => $baseurl,
                'ltilinkid' => $ltilinkid,
                'resourceid' => $resourceid,
                'tag' => $tag,
        ]);
        return $id;
    }

    /**
     * Set a grade item.
     *
     * @param object $gradeitem Grade Item record
     * @param object $score Result object
     * @param int $userid User ID
     *
     * @throws \Exception
     * @deprecated since Moodle 3.7 MDL-62599 - please do not use this function any more.
     * @see gradebookservices::save_grade_item($gradeitem, $score, $userid)
     */
    public static function save_score($gradeitem, $score, $userid) {
        $service = new gradebookservices();
        $service->save_grade_item($gradeitem, $score, $userid);
    }

    /**
     * Saves a score received from the LTI tool.
     *
     * @param object $gradeitem Grade Item record
     * @param object $score Result object
     * @param int $userid User ID
     *
     * @throws \Exception
     */
    public function save_grade_item($gradeitem, $score, $userid) {
        global $DB, $CFG;
        $source = 'mod' . $this->get_component_id();
        if ($DB->get_record('user', ['id' => $userid]) === false) {
            throw new \Exception('', 400);
        }
        require_once($CFG->libdir . '/gradelib.php');
        $finalgrade = null;
        $timemodified = null;
        if (isset($score->scoreGiven)) {
            $finalgrade = grade_floatval($score->scoreGiven);
            $max = 1;
            if (isset($score->scoreMaximum)) {
                $max = $score->scoreMaximum;
            }
            if (!is_null($max) && grade_floats_different($max, $gradeitem->grademax) && grade_floats_different($max, 0.0)) {
                // Rescale to match the grade item maximum.
                $finalgrade = grade_floatval($finalgrade * $gradeitem->grademax / $max);
            }
            if (isset($score->timestamp)) {
                $timemodified = strtotime($score->timestamp);
            } else {
                $timemodified = time();
            }
        }
        $feedbackformat = FORMAT_MOODLE;
        $feedback = null;
        if (!empty($score->comment)) {
            $feedback = $score->comment;
            $feedbackformat = FORMAT_PLAIN;
        }

        if ($gradeitem->is_manual_item()) {
            $result = $gradeitem->update_final_grade($userid, $finalgrade, null, $feedback, FORMAT_PLAIN, null, $timemodified);
        } else {
            if (!$grade = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $userid])) {
                $grade = new \grade_grade();
                $grade->userid = $userid;
                $grade->itemid = $gradeitem->id;
            }
            $grade->rawgrademax = $score->scoreMaximum;
            $grade->timemodified = $timemodified;
            $grade->feedbackformat = $feedbackformat;
            $grade->feedback = $feedback;
            $grade->rawgrade = $finalgrade;
            $grade->dategraded = $timemodified;
            $status = grade_update(
                $source,
                $gradeitem->courseid,
                $gradeitem->itemtype,
                $gradeitem->itemmodule,
                $gradeitem->iteminstance,
                $gradeitem->itemnumber,
                $grade
            );

            $result = ($status == GRADE_UPDATE_OK);
        }
        if (!$result) {
            debugging("failed to save score for item " . $gradeitem->id . " and user " . $grade->userid);
            throw new \Exception('', 500);
        }
    }

    /**
     * Get the json object representation of the grade item
     *
     * @param object $item Grade Item record
     * @param string $endpoint Endpoint for lineitems container request
     * @param string $typeid
     *
     * @return object
     */
    public static function item_for_json($item, $endpoint, $typeid) {

        $lineitem = new \stdClass();
        if (is_null($typeid)) {
            $typeidstring = "";
        } else {
            $typeidstring = "?type_id={$typeid}";
        }
        $lineitem->id = "{$endpoint}/{$item->id}/lineitem" . $typeidstring;
        $lineitem->label = $item->itemname;
        $lineitem->scoreMaximum = floatval($item->grademax);
        $gbs = self::find_ltiservice_gradebookservice_for_lineitem($item->id);
        if ($gbs) {
            $lineitem->resourceId = (!empty($gbs->resourceid)) ? $gbs->resourceid : '';
            $lineitem->tag = (!empty($gbs->tag)) ? $gbs->tag : '';
            if (isset($gbs->ltilinkid)) {
                $lineitem->resourceLinkId = strval($gbs->ltilinkid);
                $lineitem->ltiLinkId = strval($gbs->ltilinkid);
            }
            if (!empty($gbs->subreviewurl)) {
                $submissionreview = new \stdClass();
                if ($gbs->subreviewurl != 'DEFAULT') {
                    $submissionreview->url = $gbs->subreviewurl;
                }
                if (!empty($gbs->subreviewparams)) {
                    $submissionreview->custom = \core_ltix\helper::split_parameters($gbs->subreviewparams);
                }
                $lineitem->submissionReview = $submissionreview;
            }
        } else {
            // Links with no gbs row are only those created before MDL-60416. Their grade item is the activity's, and
            // the link identifier sent to tools is still the activity id.
            $lineitem->tag = '';
            if (isset($item->iteminstance)) {
                $lineitem->resourceLinkId = strval($item->iteminstance);
                $lineitem->ltiLinkId = strval($item->iteminstance);
            }
        }

        return $lineitem;
    }

    /**
     * Get the object matching the JSON representation of the result.
     *
     * @param object  $grade              Grade record
     * @param string  $endpoint           Endpoint for lineitem
     * @param int  $typeid                The id of the type to include in the result url.
     *
     * @return object
     */
    public static function result_for_json($grade, $endpoint, $typeid) {

        if (is_null($typeid)) {
            $id = "{$endpoint}/results?user_id={$grade->userid}";
        } else {
            $id = "{$endpoint}/results?type_id={$typeid}&user_id={$grade->userid}";
        }
        $result = new \stdClass();
        $result->id = $id;
        $result->userId = $grade->userid;
        if (!empty($grade->finalgrade)) {
            $result->resultScore = floatval($grade->finalgrade);
            $result->resultMaximum = floatval($grade->rawgrademax);
            if (!empty($grade->feedback)) {
                $result->comment = $grade->feedback;
            }
            if (is_null($typeid)) {
                $result->scoreOf = $endpoint;
            } else {
                $result->scoreOf = "{$endpoint}?type_id={$typeid}";
            }
            $result->timestamp = date('c', $grade->timemodified);
        }
        return $result;
    }

    /**
     * Get the resource link of an LTI activity in a course.
     *
     * The link identifier tools use is still the activity id, so the link is found through the activity's placement.
     * This only checks that the link exists in the course. It does NOT check that the calling tool owns the link,
     * so it must not be used in place of {@see self::check_lti_id()} or {@see self::check_lti_1x_id()}.
     *
     * @param mixed $linkid The link identifier used by tools (the lti activity id).
     * @param int $course The course id.
     * @return resource_link|null The resource link, or null if the link does not exist in the course.
     */
    public static function get_lti_link($linkid, $course): ?resource_link {
        $cm = get_coursemodule_from_instance('lti', (int) $linkid, (int) $course, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        return resource_link_manager::get_resource_link_by_item(
            component: 'mod_lti',
            itemtype: 'mod_lti:activityplacement',
            itemid: (int) $cm->id,
        );
    }

    /**
     * Get the tool a resource link launches.
     *
     * @param resource_link $link The resource link.
     * @param int $course The course id.
     * @return \stdClass|false|null The tool, or a falsy value if none matches.
     */
    protected static function get_link_tool(resource_link $link, $course) {
        global $DB;
        if ($link->get('typeid') != 0) {
            return $DB->get_record('lti_types', ['id' => $link->get('typeid')]);
        }
        // The link has no tool (for example it came from a backup), so match by URL.
        return \core_ltix\helper::get_tool_by_url_match($link->get('url'), $course);
    }

    /**
     * Check if an LTI link is valid for the tool proxy.
     *
     * @param string $linkid The link identifier used by tools (the lti activity id).
     * @param string $course The course.
     * @param string $toolproxy The tool proxy id.
     * @param resource_link|null $link The resource link, if already fetched with get_lti_link().
     *
     * @return boolean
     */
    public static function check_lti_id($linkid, $course, $toolproxy, ?resource_link $link = null) {
        $link ??= self::get_lti_link($linkid, $course);
        if (!$link) {
            return false;
        }
        $tool = self::get_link_tool($link, $course);
        return $tool && $toolproxy == $tool->toolproxyid;
    }

    /**
     * Check if an LTI link is valid when we are in a LTI 1.x case.
     *
     * @param string $linkid The link identifier used by tools (the lti activity id).
     * @param string $course The course.
     * @param string $typeid The lti type id.
     * @param resource_link|null $link The resource link, if already fetched with get_lti_link().
     *
     * @return boolean
     */
    public static function check_lti_1x_id($linkid, $course, $typeid, ?resource_link $link = null) {
        $link ??= self::get_lti_link($linkid, $course);
        if (!$link) {
            return false;
        }
        $tool = self::get_link_tool($link, $course);
        return $tool && $typeid == $tool->id;
    }

    /**
     * Updates the tag, resourceid and submission review values for a grade item coupled to an lti link instance.
     *
     * @param object $ltiinstance The lti instance to which the grade item is coupled to
     * @param string|null $resourceid The resourceid to apply to the lineitem. If empty string which will be stored as null.
     * @param string|null $tag The tag to apply to the lineitem. If empty string which will be stored as null.
     * @param moodle_url|null $subreviewurl The submission review target link URL
     * @param string|null $subreviewparams The submission review custom parameters.
     *
     */
    #[deprecated(
        replacement: 'gradebookservices::update_coupled_lineitem()',
        since: '6.0',
        mdl: 'MDL-86034',
    )]
    public static function update_coupled_gradebookservices(
        object $ltiinstance,
        ?string $resourceid,
        ?string $tag,
        ?\moodle_url $subreviewurl,
        ?string $subreviewparams
    ): void {
        deprecation::emit_deprecation_if_present([self::class, __FUNCTION__]);
        self::save_instance_lineitem($ltiinstance, $resourceid, $tag, $subreviewurl, $subreviewparams);
    }

    /**
     * Updates the tag, resourceid and submission review values for the grade item of a resource link.
     *
     * The $link parameter is a plain object with the following shape:
     *   - resourcelink: resource_link
     *   - lineitem: object with the following properties:
     *       - resourceid: string|null
     *       - tag: string|null
     *       - subreviewurl: string|null
     *       - subreviewparams: string|null
     *       - gradeitem: object|null (optional; the grade_items record for this link)
     *
     * @param object $link The link data object.
     */
    public static function update_coupled_lineitem(object $link): void {
        global $DB;

        $resourcelink = $link->resourcelink;
        $gradeitem = $link->lineitem->gradeitem ?? null;
        $typeid = (int) $resourcelink->get('typeid');
        if (empty($gradeitem) || !$typeid) {
            // No grade item, or no tool to say whether the service applies, so there is no gbs row to update.
            return;
        }

        $subreviewurl = !empty($link->lineitem->subreviewurl)
            ? (new moodle_url($link->lineitem->subreviewurl))->out(false)
            : null;
        self::save_lineitem_data(
            $gradeitem,
            $typeid,
            $link->lineitem->resourceid ?? null,
            $link->lineitem->tag ?? null,
            $subreviewurl,
            $link->lineitem->subreviewparams ?? null
        );
    }

    /**
     * Save the line item data of an lti activity record, for the deprecated instance methods.
     *
     * @param object $lti The lti record.
     * @param string|null $resourceid The resourceid to apply to the lineitem.
     * @param string|null $tag The tag to apply to the lineitem.
     * @param moodle_url|null $subreviewurl The submission review target link URL.
     * @param string|null $subreviewparams The submission review custom parameters.
     */
    private static function save_instance_lineitem(
        object $lti,
        ?string $resourceid,
        ?string $tag,
        ?moodle_url $subreviewurl,
        ?string $subreviewparams
    ): void {
        global $DB;

        if (empty($lti->typeid)) {
            return;
        }
        $gradeitem = $DB->get_record('grade_items', ['itemmodule' => 'lti', 'iteminstance' => $lti->id]);
        if ($gradeitem) {
            self::save_lineitem_data(
                $gradeitem,
                (int) $lti->typeid,
                $resourceid,
                $tag,
                $subreviewurl?->out(false),
                $subreviewparams
            );
        }
    }

    /**
     * Create or update the gbs row of an activity's grade item.
     *
     * @param object $gradeitem The grade_items record.
     * @param int $typeid The tool type id.
     * @param string|null $resourceid The line item resource id.
     * @param string|null $tag The line item tag.
     * @param string|null $subreviewurl The submission review target link URL.
     * @param string|null $subreviewparams The submission review custom parameters.
     */
    private static function save_lineitem_data(
        object $gradeitem,
        int $typeid,
        ?string $resourceid,
        ?string $tag,
        ?string $subreviewurl,
        ?string $subreviewparams
    ): void {
        global $DB;

        $resourceid = (isset($resourceid) && empty(trim($resourceid))) ? null : $resourceid;
        $tag = (isset($tag) && empty(trim($tag))) ? null : $tag;

        $gbs = self::find_ltiservice_gradebookservice_for_lineitem($gradeitem->id);
        if ($gbs) {
            $gbs->resourceid = $resourceid;
            $gbs->tag = $tag;
            $gbs->subreviewurl = $subreviewurl;
            $gbs->subreviewparams = $subreviewparams;
            $DB->update_record('ltixservice_gradebookservices', $gbs);
        } else if ($DB->record_exists('lti_types', ['id' => $typeid])) {
            // Only create the row while the tool still exists. Deleting a tool removes its rows, and an
            // activity left behind must not recreate one that points at the deleted tool.
            $baseurl = \core_ltix\helper::get_type_type_config($typeid)->lti_toolurl;
            $DB->insert_record('ltixservice_gradebookservices', (object) [
                'gradeitemid' => $gradeitem->id,
                'courseid' => $gradeitem->courseid,
                'typeid' => $typeid,
                'baseurl' => $baseurl,
                // The link identifier tools use is still the activity id, which is the grade item's instance.
                'ltilinkid' => $gradeitem->iteminstance,
                'resourceid' => $resourceid,
                'tag' => $tag,
                'subreviewurl' => $subreviewurl,
                'subreviewparams' => $subreviewparams,
            ]);
        }
    }

    /**
     * Called after a resource link is added.
     *
     * @param object $link The link data object. See {@see self::update_coupled_lineitem()}.
     */
    public function link_added(object $link): void {
        self::update_coupled_lineitem($link);
    }

    /**
     * Called after a resource link is updated.
     *
     * @param object $link The link data object. See {@see self::update_coupled_lineitem()}.
     */
    public function link_updated(object $link): void {
        self::update_coupled_lineitem($link);
    }

    /**
     * Called when a new LTI Instance is added.
     *
     * @param object $lti LTI Instance.
     */
    #[deprecated(
        replacement: 'gradebookservices::link_added()',
        since: '6.0',
        mdl: 'MDL-86034',
    )]
    public function instance_added(object $lti): void {
        deprecation::emit_deprecation_if_present([self::class, __FUNCTION__]);
        self::save_instance_lineitem(
            $lti,
            $lti->lineitemresourceid ?? null,
            $lti->lineitemtag ?? null,
            isset($lti->lineitemsubreviewurl) ? new moodle_url($lti->lineitemsubreviewurl) : null,
            $lti->lineitemsubreviewparams ?? null
        );
    }

    /**
     * Called when a new LTI Instance is updated.
     *
     * @param object $lti LTI Instance.
     */
    #[deprecated(
        replacement: 'gradebookservices::link_updated()',
        since: '6.0',
        mdl: 'MDL-86034',
    )]
    public function instance_updated(object $lti): void {
        deprecation::emit_deprecation_if_present([self::class, __FUNCTION__]);
        self::save_instance_lineitem(
            $lti,
            $lti->lineitemresourceid ?? null,
            $lti->lineitemtag ?? null,
            isset($lti->lineitemsubreviewurl) ? new moodle_url($lti->lineitemsubreviewurl) : null,
            $lti->lineitemsubreviewparams ?? null
        );
    }

    /**
     * Set the form data when displaying the LTI Instance form.
     *
     * @param object $defaultvalues Default form values.
     */
    public function set_instance_form_values(object $defaultvalues): void {
        $defaultvalues->lineitemresourceid = '';
        $defaultvalues->lineitemtag = '';
        $defaultvalues->subreviewurl = '';
        $defaultvalues->subreviewparams = '';
        if (is_object($defaultvalues) && !empty($defaultvalues->resourcelinkid)) {
            $link = resource_link_manager::get_resource_link_by_id((int) $defaultvalues->resourcelinkid);
            $gbs = $link ? self::find_ltiservice_gradebookservice_for_lti($link) : null;
            if ($gbs) {
                $defaultvalues->lineitemresourceid = $gbs->resourceid;
                $defaultvalues->lineitemtag = $gbs->tag;
                $defaultvalues->lineitemsubreviewurl = $gbs->subreviewurl;
                $defaultvalues->lineitemsubreviewparams = $gbs->subreviewparams;
            }
        }
    }

    /**
     * Deletes orphaned rows from the 'ltixservice_gradebookservices' table.
     *
     * Sometimes, if a gradebook entry is deleted and it was a lineitem
     * the row in the table ltixservice_gradebookservices can become an orphan
     * This method will clean these orphans. It will happens based on a task
     * because it is not urgent and we don't want to slow the service
     */
    public static function delete_orphans_gradebookservices_rows() {
        global $DB;

        $sql = "DELETE
                  FROM {ltixservice_gradebookservices}
                 WHERE gradeitemid NOT IN (SELECT id
                                             FROM {grade_items} gi)";
        $DB->execute($sql);
    }

    /**
     * Check if a user can be graded in a course
     *
     * @param int $courseid The course
     * @param int $userid The user
     * @return bool
     */
    public static function is_user_gradable_in_course($courseid, $userid) {
        global $CFG;

        $gradableuser = false;
        $coursecontext = \context_course::instance($courseid);
        if (is_enrolled($coursecontext, $userid, '', false)) {
            $roles = get_user_roles($coursecontext, $userid);
            $gradebookroles = explode(',', $CFG->gradebookroles);
            foreach ($roles as $role) {
                foreach ($gradebookroles as $gradebookrole) {
                    if ($role->roleid === $gradebookrole) {
                        $gradableuser = true;
                    }
                }
            }
        }

        return $gradableuser;
    }

    /**
     * Find the right element in the ltixservice_gradebookservices table for a resource link.
     *
     * A row whose grade item no longer exists is stale and is not returned.
     *
     * @param resource_link $link The resource link of an LTI activity.
     * @return object|null gradebookservice for this link, if there is one.
     */
    public static function find_ltiservice_gradebookservice_for_lti(resource_link $link): ?object {
        global $DB;

        // The link identifier tools use is still the activity id, which is the instance of the link's course module.
        $sql = "SELECT gbs.*
                  FROM {ltixservice_gradebookservices} gbs
                  JOIN {grade_items} gi ON gi.id = gbs.gradeitemid
                  JOIN {course_modules} cm ON cm.instance = gi.iteminstance
                 WHERE cm.id = :cmid AND gi.itemtype = 'mod' AND gi.itemmodule = 'lti'";
        $gbs = $DB->get_record_sql($sql, ['cmid' => $link->get('itemid')], IGNORE_MULTIPLE);
        return $gbs ?: null;
    }

    /**
     * Find the right element in the ltixservice_gradebookservices table for a lineitem
     *
     * @param string $lineitemid The lineitem (gradeitem) id
     * @return object gradebookservice if it exists
     */
    public static function find_ltiservice_gradebookservice_for_lineitem($lineitemid) {
        global $DB;
        if ($lineitemid) {
            return $DB->get_record(
                'ltixservice_gradebookservices',
                ['gradeitemid' => $lineitemid]
            );
        }
    }

    /**
     * Validates specific ISO 8601 format of the timestamps.
     *
     * @param string $date The timestamp to check.
     * @return boolean true or false if the date matches the format.
     *
     */
    public static function validate_iso8601_date($date) {
        if (
            preg_match('/^([\+-]?\d{4}(?!\d{2}\b))((-?)((0[1-9]|1[0-2])' .
                '(\3([12]\d|0[1-9]|3[01]))?|W([0-4]\d|5[0-2])(-?[1-7])?|(00[1-9]|0[1-9]\d|[12]\d{2}|3([0-5]\d|6[1-6])))' .
                '([T\s]((([01]\d|2[0-3])((:?)[0-5]\d)?|24\:?00)([\.,]\d+(?!:))?)?(\17[0-5]\d([\.,]\d+)?)' .
                '?([zZ]|([\+-])([01]\d|2[0-3]):?([0-5]\d)?)?)?)?$/', $date) > 0
        ) {
            return true;
        } else {
            return false;
        }
    }
}
