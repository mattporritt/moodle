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
 * Handle the return from the Tool Provider after selecting a content item.
 *
 * @package    core_ltix
 * @copyright  2015 Vital Source Technologies http://vitalsource.com
 * @author     Stephen Vickers
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_ltix\local\placement\content_item_selection;
use core_ltix\local\placement\placements_manager;

require_once(__DIR__ . '/../config.php');

$id = required_param('id', PARAM_INT);
$contextid = required_param('contextid', PARAM_INT);
$selectionid = required_param('selection', PARAM_ALPHANUM);

$jwt = optional_param('JWT', '', PARAM_RAW);

[$context, $course, $cm] = get_context_info_array($contextid);

$pageurl = new moodle_url('/ltix/contentitem_return.php');
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('popup');
$PAGE->set_context($context);

// Cross-Site causes the cookie to be lost if not POSTed from same site.
global $_POST;
if (!empty($_POST["repost"])) {
    // Unset the param so that LTI 1.1 signature validation passes.
    unset($_POST["repost"]);
} else if (!isloggedin()) {
    header_remove("Set-Cookie");
    $output = $PAGE->get_renderer('core_ltix');
    $page = new \core_ltix\output\repost_crosssite_page($_SERVER['REQUEST_URI'], $_POST);
    echo $output->header();
    echo $output->render($page);
    echo $output->footer();
    return;
}

if (!empty($jwt)) {
    $params = \core_ltix\oauth_helper::convert_from_jwt($id, $jwt);
    $consumerkey = $params['oauth_consumer_key'] ?? '';
    $messagetype = $params['lti_message_type'] ?? '';
    $version = $params['lti_version'] ?? '';
    $items = $params['content_items'] ?? '';
    $errormsg = $params['lti_errormsg'] ?? '';
    $msg = $params['lti_msg'] ?? '';
} else {
    $consumerkey = required_param('oauth_consumer_key', PARAM_RAW);
    $messagetype = required_param('lti_message_type', PARAM_TEXT);
    $version = required_param('lti_version', PARAM_TEXT);
    $items = optional_param('content_items', '', PARAM_RAW);
    $errormsg = optional_param('lti_errormsg', '', PARAM_TEXT);
    $msg = optional_param('lti_msg', '', PARAM_TEXT);
    \core_ltix\oauth_helper::verify_oauth_signature($id, $consumerkey);
}

// Check access and capabilities.
require_login($course, true, $cm);
require_sesskey();
require_capability('moodle/course:manageactivities', $context);

// The user must have started this selection, and still have access to the placement they started it for.
$selection = content_item_selection::get($selectionid);
if (!$selection || $selection->toolid !== $id || $selection->contextid !== $context->id) {
    throw new moodle_exception('invalidrequest', 'error');
}
content_item_selection::require_access($context, $selection->placementtype);

// Content can be returned once. The cross-site repost above is done by now, so this is the only request that gets here.
$selection->finish();

$returndata = null;
if (empty($errormsg) && !empty($items)) {
    try {
        $tool = \core_ltix\helper::get_type($id);
        if (!$tool) {
            throw new moodle_exception('errortooltypenotfound', 'core_ltix');
        }
        $contentitems = \core_ltix\helper::get_content_items_from_response($tool, $messagetype, $version, $items);
        if ($contentitems) {
            $formatter = placements_manager::get_instance()
                ->get_deeplinking_placement_instance($selection->placementtype)
                ->get_content_item_data_formatter();
            // Without a formatter, the placement gets the list of content items, in the LTI 1.1 Content-Item format.
            $returndata = $formatter ? $formatter->format($contentitems, $tool) : (object) ['items' => $contentitems];
        }
    } catch (moodle_exception $e) {
        $errormsg = $e->getMessage();
    }
}

echo $OUTPUT->header();

// Call JS module to redirect the user to the course page or close the dialogue on error/cancel.
// The module reads the data from the page, as several items are too large for the arguments of js_call_amd().
echo html_writer::div('', '', ['data-region' => 'contentitem-return', 'data-returndata' => json_encode($returndata)]);
$PAGE->requires->js_call_amd('core_ltix/contentitem_return', 'init');

echo $OUTPUT->footer();

// The page that started the selection fetches these messages from the session when the dialogue closes. This page is in
// that dialogue, so add them after its own header and footer, which would otherwise take them.
if ($errormsg) {
    // Content item selection has encountered an error.
    \core\notification::add_to_session($errormsg, \core\notification::ERROR);
} else if (!empty($returndata)) {
    // Means success.
    if (!$msg) {
        $msg = get_string('successfullyfetchedtoolconfigurationfromcontent', 'core_ltix');
    }
    \core\notification::add_to_session($msg, \core\notification::SUCCESS);
}
