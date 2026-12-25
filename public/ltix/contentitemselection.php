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
 * Handle sending a user to a tool provider to initiate a content-item selection.
 *
 * @package    core_ltix
 * @copyright  2024 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_ltix\local\placement\content_item_selection;

require_once(__DIR__ . '/../config.php');

$id = required_param('id', PARAM_INT);
$contextid = required_param('contextid', PARAM_INT);
$placementtype = required_param('placementtype', PARAM_RAW);
$title = optional_param('title', '', PARAM_TEXT);
$text = optional_param('text', '', PARAM_RAW);

// Check access and capabilities.
[$context, $course, $cm] = get_context_info_array($contextid);
require_login($course, true, $cm);
content_item_selection::require_access($context, $placementtype);
content_item_selection::require_deep_linking($id, $placementtype);

$selection = content_item_selection::start($id, $context, $placementtype);

$config = \core_ltix\helper::get_type_type_config($id);
if ($config->lti_ltiversion === \core_ltix\constants::LTI_VERSION_1P3) {
    if (!isset($SESSION->lti_initiatelogin_status)) {
        echo \core_ltix\helper::initiate_login(
            $course->id,
            0,
            null,
            $config,
            'ContentItemSelectionRequest',
            $title,
            $text,
            selectionid: $selection->id,
        );
        exit;
    } else {
        unset($SESSION->lti_initiatelogin_status);
    }
}

// Prepare the request.
$request = \core_ltix\helper::build_content_item_selection_request(
    $id,
    $course,
    $selection->get_return_url(),
    $title,
    $text,
    [],
    [],
);

// Get the launch HTML.
echo \core_ltix\helper::post_launch_html($request->params, $request->url, false);
