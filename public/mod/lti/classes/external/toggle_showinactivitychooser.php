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

namespace mod_lti\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * External function to toggle showinactivitychooser setting.
 *
 * @package    mod_lti
 * @copyright  2023 Ilya Tregubov <ilya.a.tregubov@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @deprecated since Moodle 6.0 use \core_ltix\external\toggle_showinactivitychooser instead
 */
#[\core\attribute\deprecated(
    reason: 'Use \core_ltix\external\toggle_showinactivitychooser instead',
    since: '6.0',
    mdl: 'MDL-90832',
)]
class toggle_showinactivitychooser extends external_api {
    /**
     * Get parameter definition.
     *
     * @deprecated since Moodle 6.0
     * @return external_function_parameters
     */
    #[\core\attribute\deprecated(
        reason: 'Use \core_ltix\external\toggle_showinactivitychooser::execute_parameters() instead',
        since: '6.0',
        mdl: 'MDL-90832',
    )]
    public static function execute_parameters(): external_function_parameters {
        return \core_ltix\external\toggle_showinactivitychooser::execute_parameters();
    }

    /**
     * Toggles showinactivitychooser setting.
     *
     * @deprecated since Moodle 6.0
     * @param int $tooltypeid the id of the course external tool type.
     * @param int $courseid the id of the course we are in.
     * @param bool $showinactivitychooser Show in activity chooser setting.
     * @return bool true or false
     */
    #[\core\attribute\deprecated(
        reason: 'Use \core_ltix\external\toggle_showinactivitychooser::execute() instead',
        since: '6.0',
        mdl: 'MDL-90832',
    )]
    public static function execute(int $tooltypeid, int $courseid, bool $showinactivitychooser): bool {
        \core\deprecation::emit_deprecation_if_present([self::class, __FUNCTION__]);
        return \core_ltix\external\toggle_showinactivitychooser::execute($tooltypeid, $courseid, $showinactivitychooser);
    }

    /**
     * Get service returns definition.
     *
     * @deprecated since Moodle 6.0
     * @return external_value
     */
    #[\core\attribute\deprecated(
        reason: 'Use \core_ltix\external\toggle_showinactivitychooser::execute_returns() instead',
        since: '6.0',
        mdl: 'MDL-90832',
    )]
    public static function execute_returns(): external_value {
        return \core_ltix\external\toggle_showinactivitychooser::execute_returns();
    }

    /**
     * Mark the function as deprecated.
     *
     * @return bool
     */
    public static function execute_is_deprecated() {
        return true;
    }
}
