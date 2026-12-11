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
 * Submits a request to administrators to add a tool configuration for the requested site.
 *
 * @package    core_ltix
 * @copyright  Copyright (c) 2011 Moodlerooms Inc. (http://www.moodlerooms.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Chris Scribner
 */

require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/constants.php');

$instanceid = required_param('instanceid', PARAM_INT);

// Set the URL first, so navigation is set up for this page when it is run from the old mod_lti URL.
$url = new moodle_url('/ltix/request_tool.php', ['instanceid' => $instanceid]);
$PAGE->set_url($url);

$lti = $DB->get_record('lti', ['id' => $instanceid], '*', MUST_EXIST);
$course = $DB->get_record('course', ['id' => $lti->course], '*', MUST_EXIST);
$cm = get_coursemodule_from_instance('lti', $lti->id, $lti->course, false, MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course);

require_sesskey();

require_capability('moodle/ltix:requesttooladd', context_course::instance($lti->course));

// A blank or whitespace-only tool URL has no domain to request a tool for.
$baseurl = trim((string) \core_ltix\helper::get_domain_from_url($lti->toolurl));

$pagetitle = strip_tags($course->shortname);
$PAGE->set_title($pagetitle);
$PAGE->set_heading($course->fullname);

$PAGE->set_pagelayout('incourse');

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($lti->name, true, ['context' => $context]));

if (empty($baseurl)) {
    // The activity does not specify a tool URL, so there is nothing to request a tool for.
    echo $OUTPUT->notification(get_string('lti_tool_request_nourl', 'core_ltix'), \core\output\notification::NOTIFY_ERROR);
} else if (!\core_ltix\helper::get_tool_by_url_match($lti->toolurl, $lti->course, LTI_TOOL_STATE_ANY)) {
    // There are no tools (active, pending, or rejected) for the launch URL. Create a new pending tool.
    $tooltype = new stdClass();
    $toolconfig = new stdClass();

    $toolconfig->lti_toolurl = $baseurl;
    $toolconfig->lti_typename = $toolconfig->lti_toolurl;

    \core_ltix\helper::add_type($tooltype, $toolconfig);

    echo get_string('lti_tool_request_added', 'core_ltix');
} else {
    echo get_string('lti_tool_request_existing', 'core_ltix');
}

echo $OUTPUT->footer();
