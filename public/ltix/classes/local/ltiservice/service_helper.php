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

use stdclass;
use SimpleXMLElement;
use Exception;
use coding_exception;
use core_ltix\helper;
use core_ltix\local\legacy_plugin_helper;
use core_ltix\oauth_helper;

/**
 * This class exposes functions for LTI 1.3 Service Plugin Management.
 *
 * @package    core_ltix
 * @copyright  2023 Ismael Texidor-Rodriguez (Turnitin)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class service_helper {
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
     * Accepts grades.
     */
    public static function accepts_grades($ltiinstance) {
        global $DB;

        $acceptsgrades = true;
        $ltitype = $DB->get_record('lti_types', ['id' => $ltiinstance->typeid]);

        if (empty($ltitype->toolproxyid)) {
            $typeconfig = helper::get_config($ltiinstance);

            $typeacceptgrades = isset($typeconfig['acceptgrades'])
                ? $typeconfig['acceptgrades']
                : \core_ltix\constants::LTI_SETTING_DELEGATE;

            if (
                !($typeacceptgrades == \core_ltix\constants::LTI_SETTING_ALWAYS ||
                ($typeacceptgrades == \core_ltix\constants::LTI_SETTING_DELEGATE &&
                    $ltiinstance->instructorchoiceacceptgrades == \core_ltix\constants::LTI_SETTING_ALWAYS))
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
     */
    public static function update_grade($ltiinstance, $userid, $launchid, $gradeval) {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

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

        $record = $DB->get_record('lti_submission', ['ltiid' => $ltiinstance->id, 'userid' => $userid,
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
                'ltiid' => $ltiinstance->id,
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
     */
    public static function read_grade($ltiinstance, $userid) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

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
     */
    public static function delete_grade($ltiinstance, $userid) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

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
     * @param object $ltiinstance
     * @param object $parsed
     * @throws Exception
     */
    public static function verify_sourcedid($ltiinstance, $parsed) {
        $sourceid = \core_ltix\helper::build_sourcedid(
            $parsed->instanceid,
            $parsed->userid,
            $ltiinstance->servicesalt,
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
