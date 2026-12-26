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
 * An LTI 1.1 tool for Behat that returns the content chosen in it.
 *
 * The tool must be configured with the consumer key and secret below.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_ltix\oauth_helper;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- This page acts as the external tool, and is for Behat only.
require_once(__DIR__ . '/../../../config.php');

defined('BEHAT_SITE_RUNNING') || die('Only available on Behat test server');

$returnurl = required_param('content_item_return_url', PARAM_URL);

$item = fn(string $title): array => [
    '@type' => 'LtiLinkItem',
    'mediaType' => 'application/vnd.ims.lti.v1.ltilink',
    'title' => $title,
    'text' => "{$title} is long enough that two items are over the size limit of js_call_amd(). " . str_repeat('Text. ', 100),
    'url' => (new \core\url('/ltix/tests/fixtures/deep_linking_tool.php', ['item' => $title]))->out(false),
];
$choices = [
    'Return one item' => [$item('Chapter 1')],
    'Return two items' => [$item('Chapter 1'), $item('Chapter 2')],
    'Cancel selection' => [],
    'Return an error' => [],
];

echo html_writer::start_tag('html', ['lang' => 'en']);
echo html_writer::tag('head', html_writer::tag('title', 'Deep linking tool'));
echo html_writer::start_tag('body');
foreach ($choices as $label => $items) {
    $params = ['lti_message_type' => 'ContentItemSelection', 'lti_version' => 'LTI-1p0'];
    if ($items) {
        $params['content_items'] = json_encode([
            '@context' => 'http://purl.imsglobal.org/ctx/lti/v1/ContentItem',
            '@graph' => $items,
        ]);
    }
    if ($label === 'Return an error') {
        $params['lti_errormsg'] = 'The tool could not return the content';
    }
    $params = oauth_helper::sign_parameters($params, $returnurl, 'POST', 'behatkey', 'behatsecret');

    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $returnurl]);
    foreach ($params as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    echo html_writer::tag('button', $label, ['type' => 'submit']);
    echo html_writer::end_tag('form');
}
echo html_writer::end_tag('body');
echo html_writer::end_tag('html');
