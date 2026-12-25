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
 * Base class for defining a content item selection request to an LTI tool provider that supports Content-Item type messages.
 *
 * @module     core_ltix/contentitem_selection
 * @copyright  2024 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      6.0
 */

import Notification from 'core/notification';
import {getString} from 'core/str';
import Templates from 'core/templates';
import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import Pending from 'core/pending';
import Url from 'core/url';

/** @constant {Object} The object containing the relevant selectors. */
const Selectors = {
    loadingContainer: '.contentitem-loading-container',
    failedContainer: '#tool-loading-failed',
    iframe: '#contentitem-page-iframe',
    requestForm: '#contentitem-request-form',
};

/**
 * Whether a selection dialogue is being opened, or is open.
 *
 * There is one for the page, as the tool returns the content to one object, through the global scope.
 *
 * @type {boolean}
 */
let selectionInProgress = false;

export default class ContentItemSelection {

    /** @property {int|null} toolID The tool ID. */
    toolID = null;

    /** @property {int|null} contextID The context ID. */
    contextID = null;

    /** @property {string|null} placementType The placement class information. */
    placementType = null;

    /** @property {string|null} defaultTitle Default title to pass to the tool inside the deep_linking_settings claim. */
    defaultTitle = null;

    /** @property {string|null} defaultText Default text to pass to the tool inside the deep_linking_settings claim. */
    defaultText = null;

    /** @property {Object} flags Flags controlling tool behaviour. */
    flags = {};

    /** @property {Object|null} modal The modal object. */
    modal = null;

    /**
     * Initializes the content item selection process.
     *
     * @param {int} toolID The tool ID.
     * @param {int} contextID The context ID.
     * @param {string} placementType The placement class information.
     * @param {string|null} defaultTitle Default title to pass to the tool inside the deep_linking_settings claim.
     * @param {string|null} defaultText Default text to pass to the tool inside the deep_linking_settings claim.
     * @param {Object} flags Flags: 'ltiallowlocalnetwork', the tool URL to allow local network access to.
     * @returns {void}
     */
    static async init(toolID, contextID, placementType, defaultTitle = null, defaultText = null, flags = {}) {
        const contentItem = new this(toolID, contextID, placementType, defaultTitle, defaultText, flags);
        contentItem.registerEventListeners();
    }

    /**
     * The class constructor.
     *
     * @param {int} toolID The tool ID.
     * @param {int} contextID The context ID.
     * @param {string} placementType The placement class information.
     * @param {string|null} defaultTitle Default title to pass to the tool inside the deep_linking_settings claim.
     * @param {string|null} defaultText Default text to pass to the tool inside the deep_linking_settings claim.
     * @param {Object} flags Flags: 'ltiallowlocalnetwork', the tool URL to allow local network access to.
     * @returns {void}
     */
    constructor(toolID, contextID, placementType, defaultTitle = null, defaultText = null, flags = {}) {
        this.toolID = toolID;
        this.contextID = contextID;
        this.placementType = placementType;
        this.defaultTitle = defaultTitle;
        this.defaultText = defaultText;
        this.flags = flags;
    }

    /**
     * Registers the listener events for the content item selection.
     *
     * @returns {void}
     */
    registerEventListeners() {
        document.addEventListener('click', async (e) => {
            // Content item selection request has been initiated.
            if (e.target.closest(this.getContentItemTriggerSelector())) {
                e.preventDefault();
                if (selectionInProgress) {
                    return;
                }
                selectionInProgress = true;
                const pendingPromise = new Pending('core_ltix/contentitem_selection:open');
                try {
                    // The return page, in the iframe, passes the returned data to this object through the global scope.
                    globalThis['contentItem'] = this;
                    this.customContentItemTriggerActions();
                    this.modal = await this.showModal();
                    this.submitForm();
                } catch (error) {
                    selectionInProgress = false;
                    Notification.exception(error);
                }
                pendingPromise.resolve();
            }
        });
    }

    /**
     * Shows the content item selection modal.
     *
     * @returns {Promise} The modal promise.
     */
    async showModal() {
        const modal = await Modal.create({
            title: await getString('selectcontent', 'core_ltix'),
            body: await this.renderModalBody(),
            templateContext: {classes: 'contentitem-modal'},
        });

        // Handle hidden event.
        modal.getRoot().on(ModalEvents.hidden, () => {
            modal.destroy();
            this.modal = null;
            selectionInProgress = false;
            // Show the notifications that the return page added.
            Notification.fetchNotifications();
        });

        modal.show();

        return modal;
    }

    /**
     * Renders the content item selection modal body.
     *
     * @returns {Promise} The modal body promise.
     */
    async renderModalBody() {
        const context = {
            url: Url.relativeUrl('/ltix/contentitemselection.php'),
            postData: {
                toolid: this.toolID,
                contextid: this.contextID,
                placementtype: this.placementType,
                defaulttitle: this.defaultTitle,
                defaulttext: this.defaultText
            }
        };

        // Only set when the site allows tools to access the local network.
        if (this.flags.ltiallowlocalnetwork) {
            context.localNetworkAccess = this.flags.ltiallowlocalnetwork;
        }

        return Templates.render('core_ltix/contentitem_selection', context);
    }

    /**
     * Auto-submits the content item selection request form to contentitemselection.php followed by rendering the content in
     * the iframe.
     *
     * @returns {void}
     */
    submitForm() {
        const modalRoot = this.modal.getRoot()[0];
        const iframe = modalRoot.querySelector(Selectors.iframe);

        setTimeout(() => {
            modalRoot.querySelector(Selectors.failedContainer)?.classList.remove('hidden');
        }, 20000);

        iframe.addEventListener('load', () => {
            modalRoot.querySelector(Selectors.loadingContainer).classList.add('hidden');
            iframe.classList.remove('hidden');
        });

        modalRoot.querySelector(Selectors.requestForm).submit();
    }

    /**
     * Defines the action that occurs right after the content item selection data is returned.
     *
     * @param {Object|null} returnData The returned data, or null if the selection was cancelled or failed.
     * @returns {void}
     */
    contentItemReturnAction(returnData) {
        if (this.modal) {
            this.modal.hide();
        }
        if (returnData) {
            this.processContentItemReturnData(returnData);
        }
    }

    /**
     * Defines any custom actions that will occur right after initiating the content item selection request.
     *
     * @returns {void}
     */
    customContentItemTriggerActions() {
        return;
    }

    /**
     * Defines the selector of the element that initiates the content item selection request.
     *
     * @returns {string} The selector.
     */
    getContentItemTriggerSelector() {
        throw new Error(`getContentItemTriggerSelector() must be implemented in ${this.constructor.name}`);
    }

    /**
     * Defines the logic for processing the content item return data.
     *
     * @param {Object} returnData The returned data.
     * @returns {void}
     */
    processContentItemReturnData(returnData) { // eslint-disable-line no-unused-vars
        throw new Error(`processContentItemReturnData() must be implemented in ${this.constructor.name}`);
    }
}
