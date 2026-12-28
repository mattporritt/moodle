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
 * This file contains a class definition for the Context Settings resource
 *
 * @package    ltixservice_toolsettings
 * @copyright  2014 Vital Source Technologies http://vitalsource.com
 * @author     Stephen Vickers
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace ltixservice_toolsettings\local\resources;

use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\resource_link_context;
use core_ltix\local\ltiservice\service_helper;
use ltixservice_toolsettings\local\service\toolsettings;

/**
 * A resource implementing the Context-level (ToolProxyBinding) Settings.
 *
 * @package    ltixservice_toolsettings
 * @since      Moodle 2.8
 * @copyright  2014 Vital Source Technologies http://vitalsource.com
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class linksettings extends \core_ltix\local\ltiservice\resource_base {
    /**
     * Class constructor.
     *
     * @param \core_ltix\local\ltiservice\service_base $service Service instance
     */
    public function __construct($service) {

        parent::__construct($service);
        $this->id = 'LtiLinkSettings';
        $this->template = '/links/{link_id}(/custom)';
        $this->variables[] = 'LtiLink.custom.url';
        $this->formats[] = 'application/vnd.ims.lti.v2.toolsettings+json';
        $this->formats[] = 'application/vnd.ims.lti.v2.toolsettings.simple+json';
        $this->methods[] = 'GET';
        $this->methods[] = 'PUT';
    }

    /**
     * Execute the request for this resource.
     *
     * @param \core_ltix\local\ltiservice\response $response  Response object for this request.
     */
    public function execute($response) {
        global $COURSE;

        $params = $this->parse_template();
        $linkid = $params['link_id'];
        $bubble = optional_param('bubble', '', PARAM_ALPHA);
        $contenttype = $response->get_accept();
        $simpleformat = !empty($contenttype) && ($contenttype == $this->formats[1]);
        $ok = (empty($bubble) || ((($bubble == 'distinct') || ($bubble == 'all')))) &&
             (!$simpleformat || empty($bubble) || ($bubble != 'all')) &&
             (empty($bubble) || ($response->get_request_method() == self::HTTP_GET));
        if (!$ok) {
            $response->set_code(406);
        }

        $systemsetting = null;
        $contextsetting = null;
        $resourcelink = null;
        if ($ok) {
            $ok = !empty($linkid);
            if ($ok) {
                // Tools hold the activity id as the link id, so find the resource link from the activity.
                $resourcelink = service_helper::find_resource_link_by_activity((int) $linkid);
                // Always authenticate the caller before revealing whether the link exists. When the link is
                // unknown there is no type to check against, so the type is derived from the access token.
                $typeid = $resourcelink ? $resourcelink->get('typeid') : 0;
                $ok = $this->check_tool($typeid, $response->get_request_data(), [toolsettings::SCOPE_TOOL_SETTINGS]);
            }
            if (!$ok) {
                $response->set_code(401);
            } else if (!$resourcelink) {
                $response->set_code(404);
                return;
            }
        }
        if ($ok) {
            $context = \core\context::instance_by_id($resourcelink->get('contextid'));
            $courseid = $context->get_course_context()->instanceid;
            if (!empty($this->get_service()->get_tool_proxy())) {
                $id = $this->get_service()->get_tool_proxy()->id;
            } else {
                $id = -$this->get_service()->get_type()->id;
            }
            if ($response->get_request_method() == 'GET') {
                $linksettings = \core_ltix\helper::get_tool_settings($id, $courseid, $resourcelink->get('id'));
                if (!empty($bubble)) {
                    $contextsetting = new contextsettings($this->get_service());
                    if ($COURSE == 'site') {
                        $contextsetting->params['context_type'] = 'Group';
                    } else {
                        $contextsetting->params['context_type'] = 'CourseSection';
                    }
                    $contextsetting->params['context_id'] = $courseid;
                    if ($id >= 0) {
                        $contextsetting->params['vendor_code'] = $this->get_service()->get_tool_proxy()->vendorcode;
                    } else {
                        $contextsetting->params['vendor_code'] = 'tool';
                    }
                    $contextsetting->params['product_code'] = abs($id);
                    $contextsettings = \core_ltix\helper::get_tool_settings($id, $courseid);
                    $systemsetting = new systemsettings($this->get_service());
                    if ($id >= 0) {
                        $systemsetting->params['config_type'] = 'toolproxy';
                    } else {
                        $systemsetting->params['config_type'] = 'tool';
                    }
                    $systemsetting->params['tool_proxy_id'] = abs($id);
                    $systemsettings = \core_ltix\helper::get_tool_settings($id);
                    if ($bubble == 'distinct') {
                        toolsettings::distinct_settings($systemsettings, $contextsettings, $linksettings);
                    }
                } else {
                    $contextsettings = null;
                    $systemsettings = null;
                }
                $json = '';
                if ($simpleformat) {
                    $response->set_content_type($this->formats[1]);
                    $json .= "{";
                } else {
                    $response->set_content_type($this->formats[0]);
                    $json .= "{\n  \"@context\":\"http://purl.imsglobal.org/ctx/lti/v2/ToolSettings\",\n  \"@graph\":[\n";
                }
                $settings = toolsettings::settings_to_json($systemsettings, $simpleformat, 'ToolProxy', $systemsetting);
                $json .= $settings;
                $isfirst = strlen($settings) <= 0;
                $settings = toolsettings::settings_to_json($contextsettings, $simpleformat, 'ToolProxyBinding', $contextsetting);
                if (strlen($settings) > 0) {
                    if (!$isfirst) {
                        $json .= ",";
                        if (!$simpleformat) {
                            $json .= "\n";
                        }
                    }
                    $isfirst = false;
                }
                $json .= $settings;
                $settings = toolsettings::settings_to_json($linksettings, $simpleformat, 'LtiLink', $this);
                if ((strlen($settings) > 0) && !$isfirst) {
                    $json .= ",";
                    if (!$simpleformat) {
                        $json .= "\n";
                    }
                }
                $json .= $settings;
                if ($simpleformat) {
                    $json .= "\n}";
                } else {
                    $json .= "\n  ]\n}";
                }
                $response->set_body($json);
            } else { // PUT.
                $settings = null;
                if ($response->get_content_type() == $this->formats[0]) {
                    $json = json_decode($response->get_request_data());
                    $ok = !empty($json);
                    if ($ok) {
                        $ok = isset($json->{"@graph"}) && is_array($json->{"@graph"}) && (count($json->{"@graph"}) == 1) &&
                              ($json->{"@graph"}[0]->{"@type"} == 'LtiLink');
                    }
                    if ($ok) {
                        $settings = $json->{"@graph"}[0]->custom;
                        unset($settings->{'@id'});
                    }
                } else {  // Simple JSON.
                    $json = json_decode($response->get_request_data(), true);
                    $ok = !empty($json);
                    if ($ok) {
                        $ok = is_array($json);
                    }
                    if ($ok) {
                        $settings = $json;
                    }
                }
                if ($ok) {
                    \core_ltix\helper::set_tool_settings($settings, $id, $courseid, $resourcelink->get('id'));
                } else {
                    $response->set_code(406);
                }
            }
        }
    }

    /**
     * Parse a value for custom parameter substitution variables.
     *
     * @param string $value String to be parsed
     * @param launch_context $launchcontext The launch context.
     * @return string
     */
    public function parse_val(string $value, launch_context $launchcontext): string {
        if (str_contains($value, '$LtiLink.custom.url')) {
            $id = service_helper::get_tool_link_id($launchcontext->get(resource_link_context::class)?->resourcelink);
            if ($id) {
                $this->params['link_id'] = $id;
            }
            $value = str_replace('$LtiLink.custom.url', parent::get_endpoint(), $value);
        }
        return $value;
    }
}
