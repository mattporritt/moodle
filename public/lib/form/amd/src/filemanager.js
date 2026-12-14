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
 * File manager UI.
 *
 * This is a thin backward-compatibility shim that delegates to the ESM
 * implementation, so PHP can keep loading the module with js_call_amd().
 * New JavaScript code should import from '@moodle/lms/core_form/filemanager' directly.
 *
 * @module     core_form/filemanager
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Module from 'core/esm!@moodle/lms/core_form/filemanager';

/**
 * Initialise a single file manager instance.
 *
 * @method init
 * @param {String} clientId The file manager instance id.
 * @returns {Promise<void>}
 */
export const init = (clientId) => Module.init(clientId);
