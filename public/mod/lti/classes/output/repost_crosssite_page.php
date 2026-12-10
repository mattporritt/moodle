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
 * Render a page containing a simple form which reposts to self via JS.
 *
 * The purpose of this form is to resend a cross-site request to self, which allows the browsers to include the Moodle
 * session cookie alongside the original POST data, allowing LTI flows to function despite browsers blocking
 * cross-site cookies.
 *
 * @copyright  2021 Cengage
 * @package    mod_lti
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace mod_lti\output;

/**
 * Render a page containing a simple form which reposts to self via JS.
 *
 * The implementation lives in \core_ltix\output\repost_crosssite_page.
 *
 * @copyright  2021 Cengage
 * @package    mod_lti
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0 MDL-90832 Use \core_ltix\output\repost_crosssite_page instead.
 */
#[\core\attribute\deprecated(
    reason: 'Use \core_ltix\output\repost_crosssite_page instead',
    since: '6.0',
    mdl: 'MDL-90832',
)]
class repost_crosssite_page extends \core_ltix\output\repost_crosssite_page {
}
