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

namespace core_ltix\local\lticore\message\payload\parameters\processor\resolver\common;

use core_ltix\helper;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\resource_link_context;
use core_ltix\local\lticore\message\context\item\tool_context;
use core_ltix\local\lticore\message\context\item\user_context;
use core_ltix\local\lticore\message\payload\parameters\pipeline\core\parameters_processor;
use core_ltix\local\ltiservice\service_helper;

/**
 * Resolves lis basic outcomes parameters.
 *
 * @internal
 * @package    core_ltix
 * @copyright  2026 Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lis_bo_resolver implements parameters_processor {
    #[\Override]
    public function process(array $parameters, launch_context $data): array {
        global $CFG;

        $resourcelink = $data->require(resource_link_context::class)->resourcelink;
        $toolconfig = $data->require(tool_context::class)->toolconfig;
        $user = $data->require(user_context::class)->user;

        // Tools know a link by its activity id. The services can't find other links, so they get no sourcedid.
        $activityid = service_helper::get_tool_link_id($resourcelink);

        if (!empty($resourcelink->get('servicesalt')) && $activityid !== null) {
            $sourcedid = json_encode(
                helper::build_sourcedid(
                    (string) $activityid,
                    $user->id,
                    $resourcelink->get('servicesalt'),
                    $toolconfig->tool->id
                )
            );
            $parameters['lis_result_sourcedid'] = $sourcedid;

            $serviceurl = new \moodle_url('/ltix/service.php');
            $serviceurl = $serviceurl->out();

            $forcessl = false;
            if (!empty($CFG->ltix_forcessl)) {
                $forcessl = true;
            } else if (!empty($CFG->mod_lti_forcessl)) {
                // TODO MDL-90295: remove the mod_lti_forcessl fallback when its deprecation period ends.
                debugging('mod_lti_forcessl is deprecated. Please use ltix_forcessl instead.', DEBUG_DEVELOPER);
                $forcessl = true;
            }

            if ((isset($toolconfig->config->forcessl) && ($toolconfig->config->forcessl == '1')) || $forcessl) {
                $serviceurl = helper::ensure_url_is_https($serviceurl);
            }
            $parameters['lis_outcome_service_url'] = $serviceurl;
        }

        return $parameters;
    }
}
