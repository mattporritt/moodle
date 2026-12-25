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
 * Processes the result of LTI tool creation from a Content-Item message type.
 *
 * @module     core_ltix/contentitem_return
 * @copyright  2016 Jun Pataleta <jun@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      3.2
 */

/**
 * Get the returned data from the page. It is not an argument of the module, as it can be too large for one.
 *
 * @returns {Object|null} The returned data, or null if the selection was cancelled or failed.
 */
const getReturnData = () => JSON.parse(document.querySelector('[data-region="contentitem-return"]').dataset.returndata);

/**
 * Pass the returned data to the page that started the selection.
 *
 * @param {Object|null} returnData The returned data, or null if the selection was cancelled or failed. Read from the page if
 *     not given.
 */
export const init = (returnData = getReturnData()) => {
    // The page is normally in the iframe of the selection modal, and parent is the window itself when it is not.
    const opener = window.parent;
    if (opener.contentItem) {
        opener.contentItem.contentItemReturnAction(returnData);
    } else {
        // Selections started by the deprecated mod_lti/contentitem module.
        opener.processContentItemReturnData(returnData);
    }
};
