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

namespace core_ltix\local\ltiservice;

use coding_exception;
use core_ltix\helper;
use core_ltix\local\legacy_plugin_helper;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\course_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\resource_link_context;
use core_ltix\local\lticore\message\context\item\user_context;
use core_ltix\local\lticore\message\type\message_type_factory;
use core_ltix\local\lticore\models\resource_link;
use core_ltix\local\placement\service\resource_link_manager;
use core_ltix\oauth_helper;
use Exception;
use SimpleXMLElement;
use stdclass;

/**
 * This class exposes functions for LTI 1.3 Service Plugin Management.
 *
 * @package    core_ltix
 * @copyright  2023 Ismael Texidor-Rodriguez (Turnitin)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class service_helper {
    /**
     * Get the link id that tools know a resource link by.
     *
     * Tools hold the activity id, not the id of the resource link, so only the link of an lti activity has one.
     *
     * @param resource_link|null $resourcelink The resource link, or null for a launch that has none.
     * @return int|null The lti activity id, or null if there is no link or it is not an lti activity link.
     */
    public static function get_tool_link_id(?resource_link $resourcelink): ?int {
        if (
            $resourcelink?->get('component') !== 'mod_lti'
                || $resourcelink->get('itemtype') !== 'mod_lti:activityplacement'
        ) {
            return null;
        }
        $cm = get_coursemodule_from_id('lti', $resourcelink->get('itemid'), 0, false, IGNORE_MISSING);
        return $cm ? (int) $cm->instance : null;
    }

    /**
     * Build a launch context for a launch in a course, with the link of the lti activity if there is one.
     *
     * @param string $messagetype The message type, e.g. 'basic-lti-launch-request'.
     * @param \stdClass $course The course the launch is in.
     * @param int|null $cmid The course module id of the lti activity being launched, if any.
     * @param \stdClass|null $user The user launching, if known.
     * @return launch_context
     */
    public static function build_launch_context(
        string $messagetype,
        \stdClass $course,
        ?int $cmid,
        ?\stdClass $user = null,
    ): launch_context {
        $contexts = [new course_context($course)];
        if ($user) {
            $contexts[] = new user_context($user);
        }
        $resourcelink = $cmid ? resource_link_manager::get_resource_link_by_item(
            component: 'mod_lti',
            itemtype: 'mod_lti:activityplacement',
            itemid: $cmid,
        ) : null;
        if ($resourcelink) {
            $contexts[] = new resource_link_context($resourcelink);
        }

        $messagetype = \core\di::get(message_type_factory::class)->from_string($messagetype);
        return launch_context::instance(new message_context($messagetype), ...$contexts);
    }

    /**
     * Build a launch context from the current course and request, for the deprecated parse_value() methods.
     *
     * @return launch_context
     */
    public static function build_request_launch_context(): launch_context {
        global $COURSE;

        $cmid = optional_param('id', 0, PARAM_INT);
        if (!$cmid) {
            $hint = json_decode(optional_param('lti_message_hint', '', PARAM_TEXT));
            $cmid = (int) ($hint->cmid ?? 0);
        }

        return self::build_launch_context('basic-lti-launch-request', $COURSE, $cmid);
    }

    /**
     * Get contexts.
     */
    public static function get_contexts($json) {

        $contexts = [];
        if (isset($json->{'@context'})) {
            foreach ($json->{'@context'} as $context) {
                if (is_object($context)) {
                    $contexts = array_merge(get_object_vars($context), $contexts);
                }
            }
        }

        return $contexts;
    }

    /**
     * Get response xml.
     */
    public static function get_response_xml($codemajor, $description, $messageref, $messagetype) {
        $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><imsx_POXEnvelopeResponse />');
        $xml->addAttribute('xmlns', 'http://www.imsglobal.org/services/ltiv1p1/xsd/imsoms_v1p0');

        $headerinfo = $xml->addChild('imsx_POXHeader')->addChild('imsx_POXResponseHeaderInfo');

        $headerinfo->addChild('imsx_version', 'V1.0');
        $headerinfo->addChild('imsx_messageIdentifier', (string)mt_rand());

        $statusinfo = $headerinfo->addChild('imsx_statusInfo');
        $statusinfo->addchild('imsx_codeMajor', $codemajor);
        $statusinfo->addChild('imsx_severity', 'status');
        $statusinfo->addChild('imsx_description', $description);
        $statusinfo->addChild('imsx_messageRefIdentifier', $messageref);
        $incomingtype = str_replace('Response', 'Request', $messagetype);
        $statusinfo->addChild('imsx_operationRefIdentifier', $incomingtype);

        $xml->addChild('imsx_POXBody')->addChild($messagetype);

        return $xml;
    }

    /**
     * Parse message id.
     */
    public static function parse_message_id($xml) {
        if (empty($xml->imsx_POXHeader)) {
            return '';
        }

        $node = $xml->imsx_POXHeader->imsx_POXRequestHeaderInfo->imsx_messageIdentifier;
        $messageid = (string)$node;

        return $messageid;
    }

    /**
     * Parse grade replace message.
     */
    public static function parse_grade_replace_message($xml) {
        $node = $xml->imsx_POXBody->replaceResultRequest->resultRecord->sourcedGUID->sourcedId;
        $resultjson = json_decode((string)$node);
        if (is_null($resultjson)) {
            throw new Exception('Invalid sourcedId in result message');
        }
        $node = $xml->imsx_POXBody->replaceResultRequest->resultRecord->result->resultScore->textString;

        $score = (string) $node;
        if (! is_numeric($score)) {
            throw new Exception('Score must be numeric');
        }
        $grade = floatval($score);
        if ($grade < 0.0 || $grade > 1.0) {
            throw new Exception('Score not between 0.0 and 1.0');
        }

        $parsed = new stdClass();
        $parsed->gradeval = $grade;

        $parsed->instanceid = $resultjson->data->instanceid;
        $parsed->userid = $resultjson->data->userid;
        $parsed->launchid = $resultjson->data->launchid;
        $parsed->typeid = $resultjson->data->typeid;
        $parsed->sourcedidhash = $resultjson->hash;

        $parsed->messageid = self::parse_message_id($xml);

        return $parsed;
    }

    /**
     * Parse grade read message.
     */
    public static function parse_grade_read_message($xml) {
        $node = $xml->imsx_POXBody->readResultRequest->resultRecord->sourcedGUID->sourcedId;
        $resultjson = json_decode((string)$node);
        if (is_null($resultjson)) {
            throw new Exception('Invalid sourcedId in result message');
        }

        $parsed = new stdClass();
        $parsed->instanceid = $resultjson->data->instanceid;
        $parsed->userid = $resultjson->data->userid;
        $parsed->launchid = $resultjson->data->launchid;
        $parsed->typeid = $resultjson->data->typeid;
        $parsed->sourcedidhash = $resultjson->hash;

        $parsed->messageid = self::parse_message_id($xml);

        return $parsed;
    }

    /**
     * Parse grade delete message.
     */
    public static function parse_grade_delete_message($xml) {
        $node = $xml->imsx_POXBody->deleteResultRequest->resultRecord->sourcedGUID->sourcedId;
        $resultjson = json_decode((string)$node);
        if (is_null($resultjson)) {
            throw new Exception('Invalid sourcedId in result message');
        }

        $parsed = new stdClass();
        $parsed->instanceid = $resultjson->data->instanceid;
        $parsed->userid = $resultjson->data->userid;
        $parsed->launchid = $resultjson->data->launchid;
        $parsed->typeid = $resultjson->data->typeid;
        $parsed->sourcedidhash = $resultjson->hash;

        $parsed->messageid = self::parse_message_id($xml);

        return $parsed;
    }

    /**
     * Get the resource link of a mod_lti activity.
     *
     * The lis_result_sourcedid issued to tools holds the id of the activity, not of its resource link, and the two differ for
     * links created after the upgrade that backfilled them. The link is found through the course module of the activity.
     *
     * @param int $activityid The id of the lti activity.
     * @return resource_link The resource link of the activity.
     * @throws Exception If the activity or its link does not exist.
     */
    public static function get_resource_link_by_activity(int $activityid): resource_link {
        $resourcelink = self::find_resource_link_by_activity($activityid);
        if (!$resourcelink) {
            // The tool may hold a sourcedid for an activity that has been deleted.
            throw new Exception('The requested resource link does not exist');
        }
        return $resourcelink;
    }

    /**
     * Find the resource link of a mod_lti activity, if it has one.
     *
     * @param int $activityid The id of the lti activity, which is the link id that tools hold.
     * @return resource_link|null The resource link, or null if the activity or its link does not exist.
     */
    public static function find_resource_link_by_activity(int $activityid): ?resource_link {
        $cm = get_coursemodule_from_instance('lti', $activityid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        return resource_link_manager::get_resource_link_by_item(
            component: 'mod_lti',
            itemtype: 'mod_lti:activityplacement',
            itemid: $cm->id,
        );
    }

    /**
     * Get the activity that holds a resource link, for the grade functions.
     *
     * @param resource_link $resourcelink The resource link.
     * @return stdClass The lti activity record.
     */
    private static function get_activity(resource_link $resourcelink): stdClass {
        global $DB;

        $context = \context::instance_by_id($resourcelink->get('contextid'));
        if ($context->contextlevel !== CONTEXT_MODULE) {
            throw new Exception('The resource link is not in an activity.');
        }
        $cm = get_coursemodule_from_id('lti', $context->instanceid, 0, false, MUST_EXIST);
        return $DB->get_record('lti', ['id' => $cm->instance], '*', MUST_EXIST);
    }

    /**
     * Whether the tool of an instance accepts grades.
     *
     * @param \stdClass $ltiinstance The lti instance.
     * @return bool True when grades are accepted.
     */
    public static function accepts_grades($ltiinstance) {
        return self::tool_accepts_grades(
            (int) $ltiinstance->typeid,
            $ltiinstance->instructorchoiceacceptgrades == \core_ltix\constants::LTI_SETTING_ALWAYS
        );
    }

    /**
     * Whether the tool of a resource link accepts grades.
     *
     * @param resource_link $resourcelink The resource link.
     * @return bool True when grades are accepted.
     */
    public static function resource_link_accepts_grades(resource_link $resourcelink): bool {
        return self::tool_accepts_grades($resourcelink->get('typeid'), (bool) $resourcelink->get('gradable'));
    }

    /**
     * Whether a tool accepts grades.
     *
     * @param int $typeid The tool type id, 0 for a manually configured tool.
     * @param bool $gradable Whether the instructor chose to accept grades for the activity or link.
     * @return bool True when grades are accepted.
     */
    private static function tool_accepts_grades(int $typeid, bool $gradable): bool {
        global $DB;

        $acceptsgrades = true;
        $ltitype = $DB->get_record('lti_types', ['id' => $typeid]);

        if (empty($ltitype->toolproxyid)) {
            $typeconfig = helper::get_type_config($typeid);

            $typeacceptgrades = $typeconfig['acceptgrades'] ?? \core_ltix\constants::LTI_SETTING_DELEGATE;

            if (
                !($typeacceptgrades == \core_ltix\constants::LTI_SETTING_ALWAYS ||
                ($typeacceptgrades == \core_ltix\constants::LTI_SETTING_DELEGATE && $gradable))
            ) {
                $acceptsgrades = false;
            }
        } else {
            $enabledcapabilities = explode("\n", $ltitype->enabledcapability);
            $acceptsgrades = in_array('Result.autocreate', $enabledcapabilities) ||
                in_array('BasicOutcome.url', $enabledcapabilities);
        }

        return $acceptsgrades;
    }

    /**
     * Set the passed user ID to the session user.
     *
     * @param int $userid
     */
    public static function set_session_user($userid) {
        global $DB;

        if ($user = $DB->get_record('user', ['id' => $userid])) {
            \core\session\manager::set_user($user);
        }
    }

    /**
     * Update grade.
     *
     * @param resource_link $resourcelink The resource link of the activity.
     * @param int $userid The user the grade is for.
     * @param int $launchid The launch the grade is for.
     * @param float $gradeval The grade as a fraction of the maximum grade.
     * @return bool True when the grade was updated.
     */
    public static function update_grade(resource_link $resourcelink, $userid, $launchid, $gradeval) {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        $ltiinstance = self::get_activity($resourcelink);

        $params = [];
        $params['itemname'] = $ltiinstance->name;

        $gradeval = $gradeval * floatval($ltiinstance->grade);

        $grade = new stdClass();
        $grade->userid   = $userid;
        $grade->rawgrade = $gradeval;

        $status = grade_update(
            \core_ltix\constants::LTI_SOURCE,
            $ltiinstance->course,
            \core_ltix\constants::LTI_ITEM_TYPE,
            \core_ltix\constants::LTI_ITEM_MODULE,
            $ltiinstance->id,
            0,
            $grade,
            $params
        );

        $record = $DB->get_record('lti_submission', ['ltiresourcelinkid' => $resourcelink->get('id'), 'userid' => $userid,
            'launchid' => $launchid], 'id');
        if ($record) {
            $id = $record->id;
        } else {
            $id = null;
        }

        if (!empty($id)) {
            $DB->update_record('lti_submission', [
                'id' => $id,
                'dateupdated' => time(),
                'gradepercent' => $gradeval,
                'state' => 2,
            ]);
        } else {
            $DB->insert_record('lti_submission', [
                'ltiresourcelinkid' => $resourcelink->get('id'),
                'userid' => $userid,
                'datesubmitted' => time(),
                'dateupdated' => time(),
                'gradepercent' => $gradeval,
                'originalgrade' => $gradeval,
                'launchid' => $launchid,
                'state' => 1,
            ]);
        }

        return $status == GRADE_UPDATE_OK;
    }

    /**
     * Read grade.
     *
     * @param resource_link $resourcelink The resource link of the activity.
     * @param int $userid The user.
     * @return float|null The grade as a fraction of the maximum grade, or null when there is none.
     */
    public static function read_grade(resource_link $resourcelink, $userid) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $ltiinstance = self::get_activity($resourcelink);

        $grades = grade_get_grades(
            $ltiinstance->course,
            \core_ltix\constants::LTI_ITEM_TYPE,
            \core_ltix\constants::LTI_ITEM_MODULE,
            $ltiinstance->id,
            $userid
        );

        $ltigrade = floatval($ltiinstance->grade);

        if (!empty($ltigrade) && isset($grades) && isset($grades->items[0]) && is_array($grades->items[0]->grades)) {
            foreach ($grades->items[0]->grades as $agrade) {
                $grade = $agrade->grade;
                if (isset($grade)) {
                    return $grade / $ltigrade;
                }
            }
        }
    }

    /**
     * Delete grade.
     *
     * @param resource_link $resourcelink The resource link of the activity.
     * @param int $userid The user.
     * @return bool True when the grade was deleted.
     */
    public static function delete_grade(resource_link $resourcelink, $userid) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $ltiinstance = self::get_activity($resourcelink);

        $grade = new stdClass();
        $grade->userid   = $userid;
        $grade->rawgrade = null;

        $status = grade_update(
            \core_ltix\constants::LTI_SOURCE,
            $ltiinstance->course,
            \core_ltix\constants::LTI_ITEM_TYPE,
            \core_ltix\constants::LTI_ITEM_MODULE,
            $ltiinstance->id,
            0,
            $grade
        );

        return $status == GRADE_UPDATE_OK;
    }

    /**
     * Verify message.
     */
    public static function verify_message($key, $sharedsecrets, $body, $headers = null) {
        foreach ($sharedsecrets as $secret) {
            $signaturefailed = false;

            try {
                // TODO: Switch to core oauthlib once implemented - MDL-30149.
                oauth_helper::handle_oauth_body_post($key, $secret, $body, $headers);
            } catch (Exception $e) {
                debugging('LTI message verification failed: ' . $e->getMessage());
                $signaturefailed = true;
            }

            if (!$signaturefailed) {
                return $secret; // Return the secret used to sign the message).
            }
        }

        return false;
    }

    /**
     * Validate source ID from external request
     *
     * @param resource_link $resourcelink The resource link of the activity.
     * @param object $parsed
     * @throws Exception
     */
    public static function verify_sourcedid(resource_link $resourcelink, $parsed) {
        $sourceid = \core_ltix\helper::build_sourcedid(
            $parsed->instanceid,
            $parsed->userid,
            $resourcelink->get('servicesalt'),
            $parsed->typeid,
            $parsed->launchid
        );

        if ($sourceid->hash != $parsed->sourcedidhash) {
            throw new Exception('SourcedId hash not valid');
        }
    }

    /**
     * Extend the LTI services through the ltixsource plugins, and the deprecated ltisource plugins.
     *
     * @param stdClass $data LTI request data
     * @return bool
     * @throws coding_exception
     */
    public static function extend_lti_services($data) {
        $plugins = [];
        foreach (legacy_plugin_helper::get_plugins('ltixsource', 'ltisource') as $component) {
            if (component_callback_exists($component, $data->messagetype)) {
                $plugins[] = $component;
            }
        }
        if (!empty($plugins)) {
            // There can only be one.
            if (count($plugins) > 1) {
                throw new coding_exception('More than one LTI source plugin handler found: ' . implode(', ', $plugins));
            }
            $data->xml = new SimpleXMLElement($data->body);
            component_callback($plugins[0], $data->messagetype, [$data]);

            return true;
        }
        return false;
    }
}
