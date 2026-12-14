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
 * File manager UI, reimplemented as a native ES module.
 *
 * This is a modern, framework-free rewrite of the legacy YUI2/YUI3 module
 * `lib/form/filemanager.js`. It renders the icon, tree and table views natively
 * (duplicating, not importing, `Y.Node.prototype.fp_display_filelist` from
 * `repository/filepicker.js`) and talks to `repository/draftfiles_ajax.php` with
 * `fetch()`.
 *
 * Accessibility improvements over the legacy module:
 * 1. The view-mode toggles now expose their active state via `aria-pressed`, not just a visual `checked` class.
 * 2. The tree view uses native `<button aria-expanded>` disclosure controls instead of the YUI TreeView widget.
 * 3. Table-view selection checkboxes each get a visually-hidden associated `<label>`, giving every checkbox an accessible name.
 * 4. Every label in the file-info and make-folder dialogs is associated with its control through a real `id`/`for` pair.
 *
 * @module     core_form/filemanager
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import config from '@moodle/lms/core/config';
import Pending from '@moodle/lms/core/pending';
import {getString} from '@moodle/lms/core/stringUtils';
import {requireManyAsync} from '@moodle/lms/core/amd';

// The options object, the AJAX response nodes and the interop contracts with the
// (still legacy, still YUI) filepicker.js and dndupload.js all use snake_case
// property names defined server-side (client_id, accepted_types, thumbnail_width,
// datemodified_f, filepicker_callback, ...). Renaming them would break that
// contract, so the naming-convention rule is disabled for the shared types below.

/** A directory-tree node, as returned by the `list` action. */
type TreeNode = {
    filepath: string;
    children?: TreeNode[];
};

/** One segment of the breadcrumb path returned by the `list` action. */
type PathSegment = {
    name: string;
    path: string;
};

/** A file or folder node, as returned by the `list` action. */
type FileNode = {
    type?: string;
    filename?: string;
    filepath?: string;
    path?: string;
    fullname: string;
    title?: string;
    shorttitle?: string;
    description?: string;
    thumbnail_title?: string;
    thumbnail?: string;
    realthumbnail?: string;
    thumbnail_width?: number;
    thumbnail_height?: number;
    icon?: string;
    realicon?: string;
    isref?: boolean;
    refcount?: number;
    originalmissing?: boolean;
    sortorder?: number;
    status?: number;
    children?: unknown;
    license?: string;
    author?: string;
    url?: string;
    original?: string;
    reflist?: string;
} & Record<string, unknown>;

/** The response of the `list` action. */
type ListResponse = {
    list?: FileNode[];
    path?: PathSegment[];
    tree?: TreeNode;
    filecount: number;
    filepath?: string;
};

/** A license, as listed in the filepicker options. */
type License = {
    shortname: string;
    fullname: string;
    enabled?: boolean | number | string;
};

/** The filepicker options embedded in the init data. */
type FilepickerOptions = {
    accepted_types?: string[];
    defaultlicense?: string;
    rememberuserlicensepref?: boolean;
    licenses?: License[];
    repositories?: unknown;
} & Record<string, unknown>;

/** The init data embedded by `core_files_renderer::render_form_filemanager()`. */
type FilemanagerOptions = {
    client_id: string;
    itemid?: number;
    maxfiles: number;
    maxbytes: number;
    areamaxbytes?: number;
    maxfilenamelength?: number;
    mainfile?: boolean;
    subdirs?: boolean;
    author?: string;
    filecount?: number;
    context?: {id: number};
    userprefs?: Record<string, string | number | boolean>;
    filepicker?: FilepickerOptions;
    templates?: Record<string, string>;
    strings?: Record<string, string>;
};

/** Substitution values accepted by the client-side string expansion. */
type StringParameter = Record<string, string | number> | string | number;

/** A pending focus hint, applied once the list has been re-rendered. */
type FocusAction = {
    action: string;
    newfilename?: string;
};

/** The view modes: icons, tree and table (details). */
type ViewMode = 1 | 2 | 3;

/** The minimal part of a core/modal instance this module uses. */
type ModalInstance = {
    setTitle: (title: string) => void;
    setBody: (body: string) => void;
    getBody: () => ArrayLike<HTMLElement>;
    getRoot: () => {one: (eventName: string, callback: () => void) => void};
    show: () => void;
    hide: () => void;
    destroy: () => void;
};

/**
 * The part of the AMD core/modal module this module uses.
 *
 * AMD modules with only a default export resolve to that export directly, not to a `{default}` wrapper.
 */
type ModalModule = {
    create: (modalConfig: Record<string, unknown>) => Promise<ModalInstance>;
};

/** The part of the AMD core/modal_events module this module uses. */
type ModalEventsModule = {shown: string};

/** The part of the AMD core/notification module this module uses. */
type NotificationModule = {
    alert: (
        title: string | Promise<string>,
        message: string | Promise<string>,
        cancelText: string | Promise<string>,
    ) => Promise<unknown>;
    addNotification: (notification: {message: string; type: string}) => unknown;
    exception: (error: unknown) => unknown;
    saveCancelPromise: (
        title: string | Promise<string>,
        question: string | Promise<string>,
        saveLabel: string | Promise<string>,
    ) => Promise<unknown>;
};

/** The part of the AMD core_form/changechecker module this module uses. */
type ChangeCheckerModule = {
    markFormChangedFromNode: (node: Element) => void;
};

/** The part of the AMD core_form/events module this module uses. */
type FormEventsModule = {
    notifyUploadStarted: (elementId: string) => unknown;
    notifyUploadCompleted: (elementId: string) => unknown;
    notifyUploadChanged: (elementId: string) => unknown;
};

/** The part of the AMD core_user/repository module this module uses. */
type UserRepositoryModule = {
    setUserPreference: (name: string, value: string | number | null) => unknown;
};

/** The legacy YUI globals this module still bridges to. */
declare const YUI: () => {use: (...modules: Array<string | ((Y: unknown) => void)>) => void};
declare const M: {
    core_filepicker: {show: (Y: unknown, options: Record<string, unknown>) => void};
    form_dndupload: {init: (Y: unknown, options: Record<string, unknown>) => void};
};

/** The per-file upload progress elements. */
type ProgressBar = {
    progressOuter: HTMLElement;
    progressInner: HTMLElement;
    progressInnerText: HTMLElement;
};

/** The result of working out what to send for a rename/move. */
type UpdatePlan = {
    action: string;
    params: Record<string, string | number>;
};

/** The legacy-compatible manager object handed to dndupload.js. */
type ManagerBridge = {
    readonly filecount: number;
    readonly currentpath: string;
    readonly options: ListResponse;
    filepicker_callback: () => void;
    filemanager: {get: (attribute: string) => string | null};
    refresh: (filepath?: string, action?: FocusAction) => Promise<ListResponse | undefined>;
    startUpload: () => void;
    uploadFinished: () => void;
    startProgress: (fileName: string) => void;
    updateProgress: (fileName: string, percent: number) => void;
    showProgress: () => void;
    hideProgress: () => void;
    clearProgress: () => void;
};

/** Counter backing {@link uniqueId}. */
let uidCounter = 0;

/**
 * Generate a short, module-unique DOM id for id/for associations.
 *
 * @param prefix Prefix for the generated id.
 * @returns A unique id string.
 */
const uniqueId = (prefix: string): string => {
    uidCounter++;
    return `${prefix}${uidCounter}`;
};

/**
 * Whether an optional string has any content.
 *
 * @param value The value to test.
 * @returns True when the value is a non-empty string.
 */
const hasText = (value: string | null | undefined): value is string => value !== undefined && value !== null && value !== '';

/**
 * Whether an optional count is greater than zero.
 *
 * @param value The count to test.
 * @returns True when the count is set and positive.
 */
const hasCount = (value: number | undefined): value is number => value !== undefined && value > 0;

/**
 * The first non-empty value of a node's properties, as text.
 *
 * @param node The file or folder, as returned by the list action.
 * @param keys The property names to try, in order of preference.
 * @returns The value as text, or '' when none of the properties has a value.
 */
const firstValue = (node: FileNode, keys: string[]): string => {
    for (const key of keys) {
        const value = node[key];
        if ((typeof value === 'string' && value !== '') || (typeof value === 'number' && value !== 0)) {
            return String(value);
        }
    }

    return '';
};

/**
 * Increment a file/folder name, e.g. "New folder" -> "New folder (1)".
 *
 * Faithful copy of the global `increment_filename()` in
 * `lib/javascript-static.js`; inlined here to avoid depending on a YUI-era
 * global from a modern ES module.
 *
 * @param filename The name to increment.
 * @param ignoreExtension Do not split off an extension (for folders).
 * @returns The incremented name.
 */
const incrementFilename = (filename: string, ignoreExtension: boolean): string => {
    let extension = '';
    let basename = filename;

    if (!ignoreExtension) {
        const dotPosition = filename.lastIndexOf('.');
        if (dotPosition !== -1) {
            basename = filename.slice(0, dotPosition);
            extension = filename.slice(dotPosition);
        }
    }

    let number = 0;
    const existing = /^(?<base>.*) \((?<count>\d+)\)$/u.exec(basename);
    if (existing?.groups) {
        number = Number(existing.groups.count);
        basename = existing.groups.base;
    }

    number++;
    return `${basename} (${number})${extension}`;
};

/**
 * Escape a plain string for safe insertion as HTML text.
 *
 * @param text The raw text.
 * @returns HTML-escaped text.
 */
const escapeHtml = (text: string): string => {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
};

/**
 * Find a required element, failing loudly if the server-rendered markup lacks it.
 *
 * @param parent The element to search within.
 * @param selector The CSS selector.
 * @returns The matching element.
 */
const requireElement = <T extends HTMLElement = HTMLElement>(parent: ParentNode, selector: string): T => {
    const element = parent.querySelector<T>(selector);
    if (!element) {
        throw new Error(`core_form/filemanager: missing element ${selector}`);
    }

    return element;
};

/**
 * Initialise a single file manager instance.
 *
 * The full options payload (the `form_filemanager` PHP class's data, extended
 * with `templates` - the pre-rendered HTML template strings - and `strings` -
 * a flat map of pre-fetched language strings) is too large to pass as a
 * `js_call_amd()` argument (Moodle warns above ~1KB of encoded arguments -
 * see `page_requirements_manager::js_call_amd()`). Instead, `render_form_filemanager()`
 * embeds it as a JSON `<script>` tag alongside the file manager markup, and
 * `init()` is only ever passed the small `client_id` string needed to find it.
 *
 * @param clientId The file manager instance id.
 */
export const init = async (clientId: string): Promise<void> => {
    const root = document.querySelector<HTMLElement>(`#filemanager-${clientId}`);
    if (!root) {
        return;
    }

    const initDataElement = document.querySelector(`#filemanager-${clientId}-initdata`);
    if (!hasText(initDataElement?.textContent)) {
        throw new Error(`core_form/filemanager: missing init data for ${clientId}`);
    }

    const options = JSON.parse(initDataElement.textContent) as FilemanagerOptions;

    // Native-ESM callers cannot statically import the AMD modules below, so load them once up front.
    const [
        modalModule,
        modalEventsModule,
        Notification,
        FormChangeChecker,
        FormEvent,
        UserRepository,
    ] = await requireManyAsync([
        'core/modal',
        'core/modal_events',
        'core/notification',
        'core_form/changechecker',
        'core_form/events',
        'core_user/repository',
    ]) as [
        ModalModule,
        ModalEventsModule,
        NotificationModule,
        ChangeCheckerModule,
        FormEventsModule,
        UserRepositoryModule,
    ];
    const Modal = modalModule;
    const ModalEvents = modalEventsModule;

    const strings = options.strings ?? {};
    const templates = options.templates ?? {};

    // Mutable per-instance state (was `this.*` on the legacy helper).
    let currentPath = '/';
    let viewMode: ViewMode = 1;
    let fileCount = options.filecount ?? 0;
    // Latest `list` response: {list, path, tree, filecount, filepath}.
    let listOptions: ListResponse = {filecount: fileCount};
    // Folder paths for the "Path" select (was set_current_tree).
    let availablePaths = ['/'];
    let tableSortKey = 'displayname';
    let tableSortDesc = false;

    const {maxfiles: maxFiles, maxbytes: maxBytes, areamaxbytes: areaMaxBytes} = options;
    const enableMainFile = options.mainfile;
    const userPreferences = options.userprefs ?? {};
    const progressBars = new Map<string, ProgressBar>();

    // Build the filepicker options (shared object mutated at show time, like legacy).
    const filepickerOptions: FilepickerOptions = {
        ...options.filepicker,
        client_id: clientId,
        context: options.context,
        maxfiles: maxFiles,
        maxbytes: maxBytes,
        areamaxbytes: areaMaxBytes,
        env: 'filemanager',
        itemid: options.itemid,
    };

    // Resolve the drag-and-drop container id (mirrors the legacy dndcontainer logic).
    let dndContainerId: string;
    const dndContainer = root.querySelector<HTMLElement>('.filemanager-container');
    if (root.classList.contains('filemanager-container') || !dndContainer) {
        dndContainerId = root.id;
    } else {
        if (dndContainer.id === '') {
            dndContainer.id = uniqueId('fm-dndcontainer-');
        }

        dndContainerId = dndContainer.id;
    }

    // Remove the path-element template from the breadcrumb bar and keep it for cloning.
    const pathBar = root.querySelector<HTMLElement>('.fp-pathbar');
    let pathNodeTemplate: HTMLElement | undefined;
    const pathFolder = root.querySelector<HTMLElement>('.fp-path-folder');
    if (pathFolder) {
        pathNodeTemplate = pathFolder.cloneNode(true) as HTMLElement;
        pathFolder.remove();
    }

    /**
     * Look up a pre-fetched language string, substituting `{$a}` / `{$a->x}`
     * placeholders client-side exactly as the legacy `M.util.get_string` did.
     *
     * @param key String identifier.
     * @param parameter Substitution value(s).
     * @returns The resolved string.
     */
    const preloadedString = (key: string, parameter?: StringParameter): string => {
        let string_ = strings[key] ?? `[[${key}]]`;
        if (parameter !== undefined) {
            if (typeof parameter === 'object') {
                for (const [property, value] of Object.entries(parameter)) {
                    string_ = string_.replaceAll(`{$a->${property}}`, () => String(value));
                }
            } else {
                string_ = string_.replaceAll('{$a}', () => String(parameter));
            }
        }

        return string_;
    };

    /**
     * Whether this file manager is inside a disabled form item.
     *
     * @returns True when the form item is disabled.
     */
    const isDisabled = (): boolean => Boolean(root.parentElement?.closest('.fitem.disabled'));

    /**
     * Clone a trusted, server-rendered HTML template string into a DOM element.
     *
     * Only ever called with the fixed `options.templates.*` strings; never with
     * file-supplied content.
     *
     * @param html The trusted markup of a server-rendered template.
     * @returns The first element of the parsed template.
     */
    const cloneTemplate = (html: string | undefined): HTMLElement => {
        const wrapper = document.createElement('div');
        wrapper.innerHTML = (html ?? '').trim();
        const element = wrapper.firstElementChild;
        if (!(element instanceof HTMLElement)) {
            throw new TypeError('core_form/filemanager: invalid template');
        }

        return element;
    };

    /**
     * Show the "updating" spinner state.
     */
    const wait = (): void => {
        root.classList.add('fm-updating');
    };

    /**
     * Build the list of folder paths for the "Path" select (was set_current_tree).
     *
     * @param tree The directory tree from a list response.
     */
    const setCurrentTree = (tree: TreeNode): void => {
        const paths = ['/'];
        const walk = (node: TreeNode | undefined): void => {
            const children = node?.children ?? [];
            for (const child of children) {
                paths.push(child.filepath);
                walk(child);
            }
        };

        walk(tree);
        availablePaths = paths;
    };

    /**
     * Send an AJAX request to draftfiles_ajax.php.
     *
     * Reproduces the legacy request shape with `fetch()`. Errors (network,
     * invalid JSON, or `data.error`) are surfaced once via `Notification.exception`
     * and the returned promise rejects so callers do not act on bad data. Every
     * request is wrapped in a `core/pending` marker resolved in all paths.
     *
     * @param action The draftfiles_ajax action.
     * @param parameters Extra POST parameters.
     * @param redraw Show the updating spinner while in flight.
     * @returns Resolves with the parsed response data.
     */
    const request = async<T = ListResponse>(
        action: string,
        parameters: Record<string, string | number> = {},
        redraw = false,
    ): Promise<T> => {
        const pending = new Pending(`core_form/filemanager:${action}`);
        if (redraw) {
            wait();
        }

        const url = `${config.wwwroot}/repository/draftfiles_ajax.php?action=${encodeURIComponent(action)}`;
        const body = new URLSearchParams({
            sesskey: config.sesskey,

            client_id: clientId,
            filepath: currentPath === '' ? '/' : currentPath,
            itemid: String(options.itemid ?? 0),
            ...Object.fromEntries(Object.entries(parameters).map(([key, value]) => [key, String(value)])),
        }).toString();

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
                body,
            });
            const text = await response.text();
            let data: unknown;
            try {
                data = JSON.parse(text);
            } catch {
                // Mirror the legacy 'invalidjson' handling: surface the raw response text.
                throw new Error(`${preloadedString('invalidjson')}:\n${text}`);
            }

            const response_ = data as {error?: unknown; tree?: TreeNode} | null;
            const failure = response_?.error;
            if (failure !== undefined && failure !== null && failure !== false && failure !== '') {
                // A plain-text server error needs wrapping so the exception dialog can show its message.
                throw typeof failure === 'string' ? new Error(failure) : data;
            }

            if (response_?.tree) {
                setCurrentTree(response_.tree);
            }

            return data as T;
        } catch (error) {
            void Notification.exception(error);
            throw error;
        } finally {
            pending.resolve();
        }
    };

    /**
     * Toggle the empty/max-files body classes based on the current file count.
     */
    const checkButtons = (): void => {
        root.classList.toggle('fm-nofiles', fileCount <= 0);
        root.classList.toggle('fm-maxfiles', fileCount >= maxFiles && maxFiles !== -1);
    };

    /**
     * Rebuild the breadcrumb path bar from the current list response.
     */
    const printPath = (): void => {
        if (!pathBar || !pathNodeTemplate) {
            return;
        }

        pathBar.textContent = '';
        pathBar.classList.add('empty');
        const segments = listOptions.path;
        if (segments && segments.length > 0 && viewMode !== 2) {
            for (const [index, segment] of segments.entries()) {
                const element = pathNodeTemplate.cloneNode(true) as HTMLElement;
                pathBar.append(element);
                if (index === 0) {
                    element.classList.add('first');
                }

                if (index === segments.length - 1) {
                    element.classList.add('last');
                }

                element.classList.add(index % 2 === 0 ? 'odd' : 'even');
                const link = element.querySelector('.fp-path-folder-name');
                if (link) {
                    link.textContent = segment.name;
                    link.addEventListener('click', event => {
                        event.preventDefault();
                        if (!isDisabled()) {
                            void refresh(segment.path);
                        }
                    });
                }
            }

            pathBar.classList.remove('empty');
        }
    };

    /**
     * Build the CSS class list for a file/folder node (was classnamecallback).
     *
     * @param node The file or folder, as returned by the list action.
     * @returns Class names.
     */
    const classesForNode = (node: FileNode): string[] => {
        const classes: string[] = [];
        if (node.type === 'folder' || (!hasText(node.type) && !hasText(node.filename))) {
            classes.push('fp-folder');
        }

        if (hasText(node.filename) || hasText(node.filepath) || (hasText(node.path) && node.path !== '/')) {
            classes.push('fp-hascontextmenu');
        }

        if (node.isref) {
            classes.push('fp-isreference');
        }

        if (hasCount(node.refcount)) {
            classes.push('fp-hasreferences');
        }

        if (node.originalmissing) {
            classes.push('fp-originalmissing');
        }

        if (node.sortorder === 1) {
            classes.push('fp-mainfile');
        }

        return classes;
    };

    /**
     * Whether a file/folder node is a folder.
     *
     * @param node The file or folder, as returned by the list action.
     * @returns Whether the node is a folder.
     */
    const fileIsFolder = (node: FileNode): boolean => Boolean(node.children) || node.type === 'folder';

    /**
     * The node's raw file name.
     *
     * @param node The file or folder, as returned by the list action.
     * @returns The node's file name.
     */
    const fileName = (node: FileNode): string => node.title ?? node.fullname;

    /**
     * The node's display name.
     *
     * @param node The file or folder, as returned by the list action.
     * @returns The node's display name.
     */
    const fileDisplayName = (node: FileNode): string => node.shorttitle ?? fileName(node);

    /**
     * The node's description/tooltip text.
     *
     * @param node The file or folder, as returned by the list action.
     * @returns The node's description/tooltip.
     */
    const fileDescription = (node: FileNode): string => node.description ?? node.thumbnail_title ?? fileName(node);

    /**
     * Value for a table cell, preferring the server-formatted variants.
     *
     * @param node The file or folder, as returned by the list action.
     * @param key Column key.
     * @returns The cell text.
     */
    const cellValue = (node: FileNode, key: string): string => {
        if (key === 'displayname') {
            return fileDisplayName(node);
        }

        return firstValue(node, [`${key}_f_s`, `${key}_f`, key]);
    };

    /**
     * Shared click handler for a file/folder row across all three views.
     *
     * @param event The originating event.
     * @param node The file or folder, as returned by the list action.
     */
    const selectionCallback = (event: Event, node: FileNode): void => {
        // Clicking the small context-menu icon always opens the file-info/actions
        // dialog, even for folders (reimplements the legacy rightclickcallback,
        // which fp_display_filelist routed .fp-contextmenu clicks to instead of
        // the plain folder-navigate/file-select callback).
        if (event.target instanceof Element && event.target.closest('.fp-contextmenu')) {
            void selectFile(node);
            return;
        }

        if (fileIsFolder(node)) {
            if (!isDisabled()) {
                void refresh(node.filepath);
            }
        } else {
            void selectFile(node);
        }
    };

    /**
     * Render the icon (grid) view.
     *
     * @param content The `.fp-content` container.
     * @param list Files to render.
     */
    const renderIconView = (content: HTMLElement, list: FileNode[]): void => {
        const view = document.createElement('div');
        view.className = 'fp-iconview';
        content.append(view);

        for (const node of list) {
            const element = cloneTemplate(templates.iconfilename);
            element.classList.add(...classesForNode(node));

            const filenameDiv = element.querySelector<HTMLElement>('.fp-filename');
            if (filenameDiv) {
                filenameDiv.textContent = fileDisplayName(node);
            }

            let width: number;
            let height: number;
            let source: string | undefined;
            if (hasText(node.thumbnail)) {
                width = node.thumbnail_width ?? 90;
                height = node.thumbnail_height ?? 90;
                source = node.realthumbnail ?? node.thumbnail;
            } else {
                width = 16;
                height = 16;
                source = node.realicon ?? node.icon;
            }

            if (filenameDiv) {
                filenameDiv.style.width = `${width}px`;
            }

            const imageDiv = element.querySelector<HTMLElement>('.fp-thumbnail');
            if (imageDiv) {
                imageDiv.style.width = `${width}px`;
                imageDiv.style.height = `${height}px`;
                const image = document.createElement('img');
                image.title = fileDescription(node);
                // SC 1.1.1 (Non-text Content, A) / image-redundant-alt: the filename is
                // already shown as real text next to this icon (see .fp-filename below),
                // so a non-empty alt here would have every screen reader announce it
                // twice. Match the table/tree view icon renderers, which already use ''.
                image.alt = '';
                image.style.maxWidth = `${width}px`;
                image.style.maxHeight = `${height}px`;
                image.src = source ?? '';
                imageDiv.append(image);
            }

            element.addEventListener('click', event => {
                event.preventDefault();
                selectionCallback(event, node);
            });
            view.append(element);
        }
    };

    /**
     * Append the node's icon image to an icon container, if the node has an icon.
     *
     * @param container The `.fp-icon` container, if present.
     * @param node The file or folder, as returned by the list action.
     */
    const appendNodeIcon = (container: Element | null, node: FileNode): void => {
        if (!container || !hasText(node.icon)) {
            return;
        }

        const image = document.createElement('img');
        image.src = node.realicon ?? node.icon;
        image.alt = '';
        container.append(image);
    };

    /**
     * Expand/collapse a tree folder, lazily loading (and caching) its children.
     *
     * Mirrors the legacy `treeview_dynload`: children are fetched once on first
     * expand and cached so re-expanding does not re-fetch.
     *
     * @param node The folder, as returned by the list action.
     * @param toggle The disclosure button.
     * @param childrenList The children container.
     */
    const toggleTreeFolder = (node: FileNode, toggle: HTMLElement, childrenList: HTMLElement): void => {
        const expanded = toggle.getAttribute('aria-expanded') === 'true';
        if (expanded) {
            toggle.setAttribute('aria-expanded', 'false');
            childrenList.hidden = true;
            return;
        }

        toggle.setAttribute('aria-expanded', 'true');
        childrenList.hidden = false;
        currentPath = node.filepath ?? node.path ?? '/';
        if (childrenList.dataset.loaded !== undefined) {
            return;
        }

        request('list', {filepath: node.filepath ?? ''}).then(data => {
            childrenList.dataset.loaded = '1';
            for (const child of data.list ?? []) {
                childrenList.append(buildTreeNode(child));
            }

            return data;
        }).catch(() => {
            // Allow a retry on the next expand if the request failed.
            toggle.setAttribute('aria-expanded', 'false');
            childrenList.hidden = true;
        });
    };

    /**
     * Build a single tree `<li>` for a node (folder or leaf).
     *
     * @param node The file or folder, as returned by the list action.
     * @returns The list item.
     */
    const buildTreeNode = (node: FileNode): HTMLElement => {
        const item = document.createElement('li');
        const row = cloneTemplate(templates.listfilename);
        row.classList.add(...classesForNode(node));

        const filenameSpan = row.querySelector('.fp-filename');
        if (filenameSpan) {
            filenameSpan.textContent = fileDisplayName(node);
        }

        appendNodeIcon(row.querySelector('.fp-icon'), node);
        const rowLink = row.querySelector('a');

        if (fileIsFolder(node)) {
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'fp-tree-toggle btn btn-icon btn-sm';
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', fileDisplayName(node));

            const childrenList = document.createElement('ul');
            childrenList.hidden = true;

            item.append(toggle, row, childrenList);

            const doToggle = (): void => {
                toggleTreeFolder(node, toggle, childrenList);
            };

            toggle.addEventListener('click', doToggle);
            rowLink?.addEventListener('click', event => {
                event.preventDefault();
                doToggle();
            });
        } else {
            item.append(row);
            rowLink?.addEventListener('click', event => {
                event.preventDefault();
                selectionCallback(event, node);
            });
        }

        return item;
    };

    /**
     * Render the tree view natively (no widget library).
     *
     * @param content The `.fp-content` container.
     * @param list Files at the current level.
     */
    const renderTreeView = (content: HTMLElement, list: FileNode[]): void => {
        const view = document.createElement('div');
        view.className = 'fp-treeview';
        content.append(view);
        const listElement = document.createElement('ul');
        view.append(listElement);
        for (const node of list) {
            listElement.append(buildTreeNode(node));
        }
    };

    /**
     * Build the header cell holding the select-all checkbox of the table view.
     *
     * @param parentId The id of the table view, used to group the checkboxes.
     * @returns The header cell.
     */
    const buildSelectAllHeader = (parentId: string): HTMLElement => {
        const selectHeader = document.createElement('th');
        selectHeader.scope = 'col';
        const togglerId = uniqueId('fm-selectall-');
        const toggler = document.createElement('input');
        toggler.type = 'checkbox';
        toggler.id = togglerId;
        toggler.dataset.action = 'toggle';
        toggler.dataset.toggle = 'toggler';
        toggler.dataset.togglegroup = `file-selections-${parentId}`;
        const togglerLabel = document.createElement('label');
        togglerLabel.className = 'visually-hidden';
        togglerLabel.setAttribute('for', togglerId);
        togglerLabel.textContent = preloadedString('selectallornone');
        selectHeader.append(togglerLabel, toggler);
        return selectHeader;
    };

    /**
     * Build a table row for a file/folder node.
     *
     * @param node The file or folder, as returned by the list action.
     * @param parentId The id of the table view, used to group the checkboxes.
     * @returns The row element, ready to append to the table body.
     */
    const buildTableRow = (node: FileNode, parentId: string): HTMLElement => {
        const row = document.createElement('tr');

        const checkCell = document.createElement('td');
        const checkboxId = uniqueId('fm-selectfile-');
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.id = checkboxId;
        checkbox.dataset.fieldtype = 'checkbox';
        checkbox.dataset.fullname = node.fullname;
        checkbox.dataset.action = 'toggle';
        checkbox.dataset.toggle = 'target';
        checkbox.dataset.togglegroup = `file-selections-${parentId}`;
        const checkboxLabel = document.createElement('label');
        checkboxLabel.className = 'visually-hidden';
        checkboxLabel.setAttribute('for', checkboxId);
        // Accessible name for the selection checkbox. Prefer a lang string if the
        // PHP step provides one; otherwise fall back to the legacy English literal.
        checkboxLabel.textContent = hasText(strings.selectfile)
            ? preloadedString('selectfile', node.fullname)
            : `Select file '${node.fullname}'`;
        checkCell.append(checkbox, checkboxLabel);
        row.append(checkCell);

        const nameCell = document.createElement('td');
        const nameContent = cloneTemplate(templates.listfilename);
        nameContent.classList.add(...classesForNode(node));
        const nameSpan = nameContent.querySelector('.fp-filename');
        if (nameSpan) {
            nameSpan.textContent = fileDisplayName(node);
        }

        appendNodeIcon(nameContent.querySelector('.fp-icon'), node);
        nameCell.append(nameContent);
        row.append(nameCell);

        for (const key of ['datemodified', 'size', 'mimetype']) {
            const cell = document.createElement('td');
            cell.textContent = cellValue(node, key);
            row.append(cell);
        }

        row.addEventListener('click', event => {
            // Clicks on the checkbox cell must not open the file dialog.
            if (event.target instanceof Element && event.target.closest('td') === checkCell) {
                return;
            }

            event.preventDefault();
            selectionCallback(event, node);
        });

        return row;
    };

    /**
     * Build a sortable column header for the table view.
     *
     * @param column The column key and label.
     * @param column.key The sort key the rows are ordered by.
     * @param column.label The visible column label.
     * @param content The `.fp-content` container.
     * @param list Files to render.
     * @returns The header cell.
     */
    const buildSortHeader = (column: {key: string; label: string}, content: HTMLElement, list: FileNode[]): HTMLElement => {
        const header = document.createElement('th');
        header.scope = 'col';
        if (tableSortKey === column.key) {
            header.setAttribute('aria-sort', tableSortDesc ? 'descending' : 'ascending');
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'fp-sort-btn btn btn-link p-0';
        button.textContent = column.label;
        button.addEventListener('click', () => {
            if (tableSortKey === column.key) {
                tableSortDesc = !tableSortDesc;
            } else {
                tableSortKey = column.key;
                tableSortDesc = false;
            }

            content.textContent = '';
            renderTableView(content, list);
        });
        header.append(button);
        return header;
    };

    /**
     * Render the table (details) view natively (no DataTable widget).
     *
     * @param content The `.fp-content` container.
     * @param list Files to render.
     */
    const renderTableView = (content: HTMLElement, list: FileNode[]): void => {
        const view = document.createElement('div');
        view.className = 'fp-tableview';
        const parentId = uniqueId('fp-tableview-');
        view.id = parentId;
        content.append(view);

        const table = document.createElement('table');
        table.className = 'table table-sm';
        const tableHead = document.createElement('thead');
        const headRow = document.createElement('tr');
        headRow.append(buildSelectAllHeader(parentId));

        const columns = [
            {key: 'displayname', label: preloadedString('name')},
            {key: 'datemodified', label: preloadedString('lastmodified')},
            {key: 'size', label: preloadedString('size')},
            {key: 'mimetype', label: preloadedString('type')},
        ];
        for (const column of columns) {
            headRow.append(buildSortHeader(column, content, list));
        }

        tableHead.append(headRow);
        table.append(tableHead);

        // Folders always sort first, then by the active column (in-memory sort).
        const sorted = [...list].sort((a, b) => {
            const aIsFolder = fileIsFolder(a);
            const bIsFolder = fileIsFolder(b);
            if (aIsFolder && !bIsFolder) {
                return -1;
            }

            if (!aIsFolder && bIsFolder) {
                return 1;
            }

            const aValue = cellValue(a, tableSortKey).toLowerCase();
            const bValue = cellValue(b, tableSortKey).toLowerCase();
            const direction = tableSortDesc ? -1 : 1;
            if (aValue > bValue) {
                return direction;
            }

            if (aValue < bValue) {
                return -direction;
            }

            return 0;
        });

        const tableBody = document.createElement('tbody');
        for (const node of sorted) {
            tableBody.append(buildTableRow(node, parentId));
        }

        table.append(tableBody);
        view.append(table);
    };

    /**
     * Render the file list into `.fp-content` for the current view mode.
     *
     * @param action Optional focus hint after render.
     */
    const viewFiles = (action?: FocusAction): void => {
        root.classList.remove('fm-updating', 'fm-noitems');
        const list = listOptions.list ?? [];

        // Notify about any files with a problem status (was in fp_display_filelist).
        for (const file of list) {
            if (!fileIsFolder(file) && file.status !== undefined && file.status !== 0) {
                getString('storedfilecannotreadfile', 'error', file.fullname)
                    .then(message => Notification.addNotification({message, type: 'error'}))
                    .catch((error: unknown) => Notification.exception(error));
            }
        }

        if (list.length === 0 && viewMode !== 2) {
            root.classList.add('fm-noitems');
            if (action?.action === 'delete') {
                root.querySelector<HTMLElement>(':scope .fp-btn-add a')?.focus();
            }

            return;
        }

        // The bulk-delete button only makes sense in the table (checkbox) view.
        root.querySelector('.fp-btn-delete')?.classList.toggle('d-none', viewMode === 1 || viewMode === 2);

        const content = requireElement(root, '.fp-content');
        content.textContent = '';
        if (viewMode === 2) {
            renderTreeView(content, list);
        } else if (viewMode === 3) {
            renderTableView(content, list);
        } else {
            renderIconView(content, list);
        }

        // Restore focus to a sensible target after certain actions.
        if (action?.action === 'updatefile' || action?.action === 'setmainfile') {
            for (const name of content.querySelectorAll('.fp-filename')) {
                if (name.textContent === action.newfilename) {
                    name.closest('a')?.focus();
                }
            }
        } else if (action?.action === 'delete') {
            root.querySelector<HTMLElement>(':scope .fp-btn-delete a')?.focus();
        }
    };

    /**
     * Redraw the breadcrumb and file list.
     *
     * @param action Optional focus hint.
     */
    const render = (action?: FocusAction): void => {
        printPath();
        viewFiles(action);
    };

    /**
     * Reload the file list for a path and re-render.
     *
     * Errors are already surfaced by request(), so callers fire-and-forget this.
     *
     * @param filepath Path to list.
     * @param action Optional post-render focus hint.
     * @returns Resolves with the list response, or undefined if the request failed.
     */
    async function refresh(filepath?: string, action?: FocusAction): Promise<ListResponse | undefined> {
        currentPath = filepath ?? currentPath;
        try {
            const data = await request('list', {filepath: currentPath}, true);
            fileCount = data.filecount;
            listOptions = data;
            checkButtons();
            render(action);
            return data;
        } catch {
            return undefined;
        }
    }

    /**
     * Return the currently-selected files (table view checkboxes).
     *
     * @returns Array of {filepath, filename}.
     */
    const getSelectedFiles = (): Array<{filepath?: string; filename?: string}> => {
        const marked = root.querySelectorAll<HTMLElement>('[data-togglegroup][data-toggle="target"]:checked');
        const filenames: Array<{filepath?: string; filename?: string}> = [];
        for (const item of marked) {
            const fileInfo = (listOptions.list ?? []).find(element => item.dataset.fullname === element.fullname);
            if (fileInfo) {
                filenames.push({filepath: fileInfo.filepath, filename: fileInfo.filename});
            }
        }

        return filenames;
    };

    /**
     * Display an inline error/info notification (replaces the legacy msg dialog).
     *
     * The `core/notification` error/info templates render the message with
     * `{{{message}}}` (raw HTML), so the pre-escaped/plain strings used here render
     * correctly and the `invalidfiletype` case can pass its accepted-types HTML
     * list through unchanged, matching the legacy behaviour.
     *
     * @param message The message (may contain trusted HTML).
     * @param type 'error' or 'info'.
     */
    const printMessage = (message: string, type: 'error' | 'info'): void => {
        void Notification.addNotification({message, type});
    };

    /**
     * Show a save/cancel confirmation dialog (reimplements show_confirm_dialog).
     *
     * @param dialog Dialog config.
     * @param dialog.message The message body.
     * @param dialog.onConfirm Called when the user confirms.
     * @param dialog.titleKey Title string key (default 'confirm').
     * @param dialog.titleComponent Title component (default 'moodle').
     */
    const showConfirmDialog = (dialog: {
        message: string;
        onConfirm: () => void;
        titleKey?: string;
        titleComponent?: string;
    }): void => {
        // Deliberately NOT wrapped in a core/pending marker: the promise only
        // settles once the user clicks a button, and Behat cannot interact with
        // the dialog to do that until it observes the page as JS-idle. Wrapping an
        // indefinite human-interaction wait in Pending deadlocks acceptance tests.
        const titleKey = dialog.titleKey ?? 'confirm';
        const titleComponent = dialog.titleComponent ?? 'moodle';
        const buttonKey = hasText(dialog.titleKey) ? 'rename' : 'yes';
        Notification.saveCancelPromise(
            getString(titleKey, titleComponent),
            dialog.message,
            getString(buttonKey, 'moodle'),
        ).then(() => {
            dialog.onConfirm();
            return undefined;
        }).catch(() => {
            // User cancelled.
        });
    };

    /**
     * Trigger a browser download without navigating away (hidden iframe), as legacy.
     *
     * @param url File URL.
     */
    const downloadViaIframe = (url: string): void => {
        const iframe = document.createElement('iframe');
        iframe.style.visibility = 'hidden';
        iframe.style.width = '1px';
        iframe.style.height = '1px';
        iframe.src = url;
        document.body.append(iframe);
    };

    /**
     * Read a user preference from the pre-loaded prefs (was get_preference).
     *
     * @param name The preference key, without the filemanager_ prefix.
     * @returns The preference value, or false if unset.
     */
    const getPreference = (name: string): string | number | boolean => userPreferences[name] ?? false;

    /**
     * Persist a user preference (was set_preference).
     *
     * @param name The preference key, without the filemanager_ prefix.
     * @param value The value to store.
     */
    const setPreference = (name: string, value: string | number): void => {
        if (userPreferences[name] === value) {
            return;
        }

        void UserRepository.setUserPreference(`filemanager_${name}`, value);
        userPreferences[name] = value;
    };

    /**
     * Whether a folder with the given name exists in the current listing.
     *
     * @param folderName The folder name to look for in the current listing.
     * @returns True if the folder exists.
     */
    const hasFolder = (folderName: string): boolean =>
        (listOptions.list ?? []).some(element => element.type === 'folder' && element.fullname === folderName);

    /**
     * Compute the parent folder path of a node (was get_parent_folder_name).
     *
     * @param node The file or folder, as returned by the list action.
     * @returns The parent folder path.
     */
    const getParentFolderName = (node: FileNode): string => {
        const nodePath = node.filepath ?? '';
        if (node.type !== 'folder' || nodePath.length < node.fullname.length + 1) {
            return nodePath;
        }

        const baseDirectory = nodePath.slice(0, nodePath.length - node.fullname.length - 1);
        const lastDirectory = nodePath.slice(nodePath.length - node.fullname.length - 2);
        if (lastDirectory === `/${node.fullname}/`) {
            return baseDirectory;
        }

        return nodePath;
    };

    /**
     * Validate a file extension against accepted types (verbatim from legacy).
     *
     * @param fileExtension Extension including dot (e.g. ".jpg").
     * @param acceptedTypes Space-separated accepted extension names or "".
     * @returns Whether the file type is allowed.
     */
    const isValidFileType = (fileExtension: string, acceptedTypes: string | null): boolean => {
        if (!hasText(acceptedTypes)) {
            return true;
        }

        const lowerExtension = fileExtension.toLowerCase();
        const extension = lowerExtension.startsWith('.') ? lowerExtension : `.${lowerExtension}`;
        const accepted = acceptedTypes
            .toLowerCase()
            .split(/\s+/u)
            .filter(Boolean);
        return accepted.includes(extension);
    };

    /**
     * Whether a license is enabled; the server sends this flag as the string '1' or '0'.
     *
     * @param license The license record.
     * @returns True when the license is enabled.
     */
    const isLicenseEnabled = (license: {enabled?: boolean | number | string}): boolean =>
        license.enabled === true || Number(license.enabled) === 1;

    /**
     * Populate a license `<select>` (reimplements populateLicensesSelect).
     *
     * @param selectElement The license dropdown to fill, if present.
     * @param node The file node (or undefined for a fresh selection).
     */
    const populateLicensesSelect = (selectElement: HTMLSelectElement | null, node?: FileNode): void => {
        if (!selectElement) {
            return;
        }

        selectElement.textContent = '';
        let selectedLicense = filepickerOptions.defaultlicense;
        const recentLicense = getPreference('recentlicense');
        if (node) {
            selectedLicense = node.license;
        } else if (filepickerOptions.rememberuserlicensepref === true && recentLicense !== false) {
            selectedLicense = String(recentLicense);
        }

        for (const license of Object.values(filepickerOptions.licenses ?? [])) {
            // Include the file's current license even if disabled, to avoid misleading info.
            if (!isLicenseEnabled(license) && license.shortname !== node?.license) {
                continue;
            }

            const option = document.createElement('option');
            option.selected = license.shortname === selectedLicense;
            option.value = license.shortname;
            option.textContent = license.fullname;
            selectElement.append(option);
        }
    };

    /**
     * Check for an extension change or a reference-count warning before a
     * file rename/move is applied, showing a validation message or a
     * confirmation dialog when one is needed.
     *
     * Split out of updateFile() to keep its cyclomatic complexity down; the
     * onConfirm callbacks re-enter updateFile(..., true) once the user
     * responds.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     * @param modal The file-info modal.
     * @param newFilename The new file name.
     * @returns True if a message or confirmation dialog was shown and the caller should stop for now.
     */
    const checkRenameWarnings = (body: HTMLElement, node: FileNode, modal: ModalInstance, newFilename: string): boolean => {
        let warnings = '';
        const originalParts = node.fullname.split('.');
        const originalExtension = originalParts.length > 1 ? originalParts.pop() ?? '' : '';
        const newParts = newFilename.split('.');
        const newExtension = newParts.length > 1 ? newParts.pop() ?? '' : '';
        const filetypesDescription = root.parentElement?.querySelector<HTMLElement>('.form-filetypes-descriptions');
        const acceptedTypes = filetypesDescription?.dataset.allAllowedExtensions ?? '';

        if (newExtension !== originalExtension) {
            if (newExtension === '') {
                warnings += `<li>${preloadedString('originalextensionremove', escapeHtml(originalExtension))}</li>`;
            } else if (isValidFileType(`.${newExtension}`, acceptedTypes)) {
                const stringVariables = {
                    originalextension: escapeHtml(originalExtension),
                    newextension: escapeHtml(newExtension),
                };
                showConfirmDialog({
                    message: preloadedString('originalextensionchange', stringVariables),
                    titleKey: 'updatefileextensiontitle',
                    titleComponent: 'repository',
                    onConfirm() {
                        updateFile(body, node, modal, true);
                    },
                });
                return true;
            } else {
                const stringVariables = {
                    fileextension: escapeHtml(newExtension),
                    acceptedfiletypes: filetypesDescription?.innerHTML ?? '',
                };
                printMessage(preloadedString('updateinvalidfiletype', stringVariables), 'error');
                // Revert the filename input to the original value.
                requireElement<HTMLInputElement>(body, '.fp-saveas input').value = node.fullname;
                return true;
            }
        }

        const referenceTotal = node.refcount ?? 0;
        if (referenceTotal > 0) {
            warnings += `<li>${preloadedString('aliaseschange', referenceTotal)}</li>`;
        }

        if (warnings.length > 0) {
            const confirmMessage = preloadedString('confirmrenamefile', referenceTotal);
            const message = `<p>${confirmMessage}</p><ul class="px-5">${warnings}</ul>`;
            showConfirmDialog({
                message,
                onConfirm() {
                    updateFile(body, node, modal, true);
                },
            });
            return true;
        }

        return false;
    };

    /**
     * Determine the update action/params for a folder rename/move,
     * prompting for confirmation first if needed.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     * @param modal The file-info modal.
     * @param confirmed Whether a confirmation has been accepted.
     * @param newFilename The new folder name.
     * @param targetPath The new folder path.
     * @param changed Whether the name or path changed.
     * @returns The update to proceed with, 'handled' if the caller should just return (a message or
     * confirmation dialog was already shown), or undefined if nothing changed.
     */
    const resolveFolderUpdate = (
        body: HTMLElement,
        node: FileNode,
        modal: ModalInstance,
        confirmed: boolean,
        newFilename: string,
        targetPath: string,
        changed: boolean,
    ): UpdatePlan | 'handled' | undefined => {
        if (newFilename === '') {
            printMessage(preloadedString('entername'), 'error');
            return 'handled';
        }

        if (!changed) {
            return undefined;
        }

        if (!confirmed) {
            showConfirmDialog({
                message: preloadedString('confirmrenamefolder'),
                onConfirm() {
                    updateFile(body, node, modal, true);
                },
            });
            modal.hide();
            return 'handled';
        }

        return {
            action: 'updatedir',
            params: {filepath: node.filepath ?? '', newdirname: newFilename, newfilepath: targetPath},
        };
    };

    /**
     * Determine the update action/params for a file rename/move/license/
     * author change, prompting for confirmation first if needed.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     * @param modal The file-info modal.
     * @param confirmed Whether a confirmation has been accepted.
     * @param change What the user changed in the dialog.
     * @param change.newFilename The new file name.
     * @param change.targetPath The new file path.
     * @param change.changed Whether the name or path changed.
     * @param change.otherChanged Whether the license or author changed.
     * @param change.newLicense The license chosen in the dialog.
     * @param change.newAuthor The author entered in the dialog.
     * @returns Same shape as resolveFolderUpdate().
     */
    const resolveFileUpdate = (
        body: HTMLElement,
        node: FileNode,
        modal: ModalInstance,
        confirmed: boolean,
        change: {
            newFilename: string;
            targetPath: string;
            changed: boolean;
            otherChanged: boolean;
            newLicense: string;
            newAuthor: string;
        },
    ): UpdatePlan | 'handled' | undefined => {
        const {newFilename, targetPath, changed, otherChanged, newLicense, newAuthor} = change;
        if (newFilename === '') {
            printMessage(preloadedString('enternewname'), 'error');
            return 'handled';
        }

        const maxFilenameLength = options.maxfilenamelength ?? 0;
        if (maxFilenameLength > 0 && [...newFilename].length > maxFilenameLength) {
            void Notification.alert(
                getString('filenametoolongtitle', 'repository'),
                preloadedString('filenametoolong', maxFilenameLength),
                getString('ok', 'moodle'),
            );
            return 'handled';
        }

        if (changed && !confirmed && checkRenameWarnings(body, node, modal, newFilename)) {
            return 'handled';
        }

        if (!(changed || otherChanged)) {
            return undefined;
        }

        return {
            action: 'updatefile',
            params: {
                filepath: node.filepath ?? '',
                filename: node.fullname,
                newfilename: newFilename,
                newfilepath: targetPath,
                newlicense: newLicense,
                newauthor: newAuthor,
            },
        };
    };

    /**
     * Read the value of the currently selected option of a select element.
     *
     * @param select The select element.
     * @returns The selected value, or '' when nothing is selected.
     */
    const selectedValue = (select: HTMLSelectElement): string => select.options[select.selectedIndex]?.value ?? '';

    /**
     * Apply a rename/move/license/author change to a file or folder.
     *
     * Reimplements the legacy `update_file()`, including extension-change and
     * reference-count confirmations and invalid-type warnings.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     * @param modal The file-info modal.
     * @param confirmed Whether a confirmation has been accepted.
     */
    const updateFile = (body: HTMLElement, node: FileNode, modal: ModalInstance, confirmed = false): void => {
        const selectRoot = body.querySelector('.fp-select') ?? body;
        const newFilename = requireElement<HTMLInputElement>(body, '.fp-saveas input').value.trim();
        const filenameChanged = Boolean(newFilename) && newFilename !== node.fullname;
        const targetPath = selectedValue(requireElement<HTMLSelectElement>(body, '.fp-path select'));
        const filepathChanged = targetPath !== getParentFolderName(node);
        const newAuthor = requireElement<HTMLInputElement>(body, '.fp-author input').value.trim();
        const authorChanged = newAuthor !== (node.author ?? '').trim();
        const newLicense = selectedValue(requireElement<HTMLSelectElement>(body, '.fp-license select'));
        const licenseChanged = newLicense !== node.license;
        const changed = filenameChanged || filepathChanged;

        const result = node.type === 'folder'
            ? resolveFolderUpdate(body, node, modal, confirmed, newFilename, targetPath, changed)
            : resolveFileUpdate(body, node, modal, confirmed, {
                newFilename,
                targetPath,
                changed,
                otherChanged: licenseChanged || authorChanged,
                newLicense,
                newAuthor,
            });

        if (result === 'handled') {
            return;
        }

        if (!result) {
            modal.hide();
            return;
        }

        selectRoot.classList.add('loading');
        request(result.action, result.params).then(data => {
            modal.hide();
            void refresh(data.filepath ?? '/', {action: result.action, newfilename: newFilename});
            FormChangeChecker.markFormChangedFromNode(root);
            return data;
        }).catch(() => {
            selectRoot.classList.remove('loading');
        });
    };

    /**
     * Wire up the delete button inside the file-info modal.
     *
     * @param button The delete control of the file-info dialog.
     * @param node The file or folder, as returned by the list action.
     * @param modal The file-info dialog.
     */
    const setupDeleteButton = (button: Element, node: FileNode, modal: ModalInstance): void => {
        button.addEventListener('click', event => {
            event.preventDefault();
            const parameters: Record<string, string> = {filepath: node.filepath ?? ''};
            let message: string;
            if (node.type === 'folder') {
                parameters.filename = '.';
                message = preloadedString('confirmdeletefolder');
            } else {
                parameters.filename = node.fullname;
                message = hasCount(node.refcount)
                    ? preloadedString('confirmdeletefilewithhref', node.refcount)
                    : preloadedString('confirmdeletefile');
            }

            modal.hide();
            showConfirmDialog({
                message,
                onConfirm() {
                    request('delete', parameters).then(data => {
                        fileCount--;
                        void refresh(data.filepath, {action: 'delete'});
                        FormChangeChecker.markFormChangedFromNode(root);
                        void FormEvent.notifyUploadChanged(root.id);
                        return data;
                    }).catch(() => {
                        // Error already surfaced by request().
                    });
                },
            });
        });
    };

    /**
     * Wire up a file-info modal button that sends a single request and then refreshes.
     *
     * @param button The button, if present.
     * @param selectRoot The element showing the loading state.
     * @param modal The file-info dialog.
     * @param buildRequest Builds the request, or returns undefined to ignore the click.
     * @param buildRequest.action The draftfiles_ajax action.
     * @param buildRequest.params The extra request parameters.
     * @param afterRequest Works out what to refresh once the request succeeded.
     */
    const setupRequestButton = (
        button: Element | null,
        selectRoot: Element,
        modal: ModalInstance,
        buildRequest: () => {action: string; params: Record<string, string | number>} | undefined,
        afterRequest: (data: ListResponse) => {path?: string; focus?: FocusAction} = data => ({path: data.filepath}),
    ): void => {
        button?.addEventListener('click', event => {
            event.preventDefault();
            const requestDetails = buildRequest();
            if (!requestDetails) {
                return;
            }

            selectRoot.classList.add('loading');
            request(requestDetails.action, requestDetails.params).then(data => {
                modal.hide();
                const {path, focus} = afterRequest(data);
                void refresh(path, focus);
                return data;
            }).catch(() => {
                selectRoot.classList.remove('loading');
            });
        });
    };

    /**
     * Wire up the buttons inside the file-info modal (reimplements setup_select_file).
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     * @param modal The file-info dialog.
     */
    const setupSelectButtons = (body: HTMLElement, node: FileNode, modal: ModalInstance): void => {
        const selectRoot = body.querySelector('.fp-select') ?? body;

        body.querySelector('.fp-file-update')?.addEventListener('click', event => {
            event.preventDefault();
            updateFile(body, node, modal);
        });
        // Enter in any form input triggers an update (was the 'enter' key binding).
        for (const input of body.querySelectorAll(':scope form input')) {
            input.addEventListener('keydown', event => {
                if ((event as KeyboardEvent).key !== 'Enter') {
                    return;
                }

                event.preventDefault();
                updateFile(body, node, modal);
            });
        }

        body.querySelector('.fp-file-download')?.addEventListener('click', event => {
            event.preventDefault();
            if (node.type !== 'folder' && hasText(node.url)) {
                downloadViaIframe(node.url);
            }
        });

        const deletionButton = body.querySelector('.fp-file-delete');
        if (deletionButton) {
            setupDeleteButton(deletionButton, node, modal);
        }

        setupRequestButton(
            body.querySelector('.fp-file-zip'),
            selectRoot,
            modal,
            () => (node.type === 'folder' ? {action: 'zip', params: {filepath: node.filepath ?? '', filename: '.'}} : undefined),
        );

        setupRequestButton(
            body.querySelector('.fp-file-unzip'),
            selectRoot,
            modal,
            () => (node.type === 'zip'
                ? {
                    action: 'unzip',
                    params: {
                        filepath: node.filepath ?? '',
                        filename: node.fullname,
                        // FILE_AREA_MAX_BYTES_UNLIMITED is -1.
                        areamaxbytes: areaMaxBytes ?? -1,
                    },
                }
                : undefined),
        );

        setupRequestButton(
            body.querySelector('.fp-file-setmain'),
            selectRoot,
            modal,
            () => (!enableMainFile || node.type === 'folder'
                ? undefined
                : {action: 'setmainfile', params: {filepath: node.filepath ?? '', filename: node.fullname}}),
            () => ({path: node.filepath, focus: {action: 'setmainfile', newfilename: node.fullname}}),
        );

        for (const button of body.querySelectorAll('.fp-file-cancel')) {
            button.addEventListener('click', event => {
                event.preventDefault();
                modal.hide();
            });
        }
    };

    // Lazily-created, reused file-info modal (mirrors the legacy this.selectui,
    // which was created once and shown/hidden repeatedly). Creating a *new* Modal
    // instance on every selection left the previous instance behind in the DOM
    // (core/modal's removeOnClose does not reliably remove it - confirmed via a
    // Behat faildump showing two stacked '.fp-select' modals, one stale-hidden and
    // one fresh-visible), and Behat's xpath-based lookups take the *first* DOM
    // match, so they kept finding the stale hidden copy. The body content is
    // replaced via setBody() on every open instead, which gives fresh DOM nodes
    // for the action buttons each time (so re-wiring their listeners below never
    // accumulates duplicate handlers), while the modal/backdrop shell itself is
    // reused rather than duplicated.
    //
    // The promise itself (not just its resolved value) is the singleton guard:
    // it is assigned synchronously before the first await, so a second call
    // arriving while creation is still in flight sees the promise already set
    // and awaits that same promise instead of starting a second Modal.create().
    let selectModalPromise: Promise<ModalInstance> | undefined;

    /**
     * Set the select-file dialog's type-specific classes and bind each
     * field's label to its control with a real id/for pair.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     */
    const prepareSelectFileLayout = (body: HTMLElement, node: FileNode): void => {
        const selectRoot = body.querySelector('.fp-select') ?? body;
        selectRoot.classList.remove('fp-folder', 'fp-file', 'fp-zip', 'fp-cansetmain', 'loading');
        if (node.type === 'folder' || node.type === 'zip') {
            selectRoot.classList.add(`fp-${node.type}`);
        } else {
            selectRoot.classList.add('fp-file');
        }

        if (enableMainFile && node.sortorder !== 1 && node.type === 'file') {
            selectRoot.classList.add('fp-cansetmain');
        }

        // Accessibility: bind each field label to its control with a real id/for pair.
        for (const group of body.querySelectorAll('.fp-saveas, .fp-path, .fp-author, .fp-license')) {
            const label = group.querySelector('label');
            const field = group.querySelector('input, select');
            if (label && field) {
                if (field.id === '') {
                    field.id = uniqueId('fm-field-');
                }

                label.setAttribute('for', field.id);
            }
        }
    };

    /**
     * Populate the select-file dialog's editable fields (name, author,
     * license, target path) for the given node.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     */
    const populateSelectFileFields = (body: HTMLElement, node: FileNode): void => {
        requireElement<HTMLInputElement>(body, '.fp-saveas input').value = node.fullname;
        const authorInput = requireElement<HTMLInputElement>(body, '.fp-author input');
        authorInput.value = node.author ?? '';
        const licenseSelect = body.querySelector<HTMLSelectElement>(':scope .fp-license select');
        populateLicensesSelect(licenseSelect, node);

        const pathSelect = requireElement<HTMLSelectElement>(body, '.fp-path select');
        pathSelect.textContent = '';
        const parentFolder = getParentFolderName(node);
        for (const path of availablePaths) {
            const option = document.createElement('option');
            option.value = path;
            option.textContent = path;
            if (path === parentFolder) {
                option.selected = true;
            }

            pathSelect.append(option);
        }

        const disable = node.type === 'folder';
        authorInput.disabled = disable;
        if (licenseSelect) {
            licenseSelect.disabled = disable;
        }
    };

    /**
     * Populate the select-file dialog's read-only static information
     * (dates, size, dimensions, thumbnail, reference count).
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     */
    const populateSelectFileStaticInfo = (body: HTMLElement, node: FileNode): void => {
        // Static file information (use server-formatted `_f` variants when present).
        for (const attribute of ['datemodified', 'datecreated', 'size', 'dimensions', 'original', 'reflist']) {
            const element = body.querySelector(`.fp-${attribute}`);
            if (!element) {
                continue;
            }

            const raw = firstValue(node, [`${attribute}_f`, attribute]);
            element.classList.toggle('fp-unknown', raw === '');
            const valueElement = element.querySelector('.fp-value');
            if (valueElement) {
                if (attribute === 'reflist') {
                    // The reflist attribute is a server-built list of <li> items (HTML).
                    valueElement.innerHTML = raw;
                } else {
                    valueElement.textContent = raw;
                }
            }
        }

        const thumbnail = body.querySelector('.fp-thumbnail');
        if (thumbnail) {
            thumbnail.textContent = '';
            const image = document.createElement('img');
            image.src = node.realthumbnail ?? node.thumbnail ?? '';
            image.style.maxHeight = `${node.thumbnail_height ?? 90}px`;
            image.style.maxWidth = `${node.thumbnail_width ?? 90}px`;
            // SC 1.1.1 (Non-text Content, A): this thumbnail is decorative - the
            // filename is already given as real text via the Name field above.
            image.alt = '';
            thumbnail.append(image);
        }

        const referenceCount = body.querySelector('.fp-refcount');
        if (referenceCount) {
            referenceCount.textContent = hasCount(node.refcount) ? preloadedString('referencesexist', node.refcount) : '';
        }
    };

    /**
     * Lazily fetch and render the original location of a reference file.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     */
    const fetchSelectFileOriginal = (body: HTMLElement, node: FileNode): void => {
        if (node.isref !== true || hasText(node.original)) {
            return;
        }

        const originalElement = body.querySelector('.fp-original');
        originalElement?.classList.remove('fp-unknown');
        originalElement?.classList.add('fp-loading');
        request<{original?: string}>('getoriginal', {filepath: node.filepath ?? '', filename: node.fullname}).then(data => {
            if (originalElement) {
                originalElement.classList.remove('fp-loading');
                const value = originalElement.querySelector('.fp-value');
                if (hasText(data.original)) {
                    node.original = data.original;
                    if (value) {
                        value.textContent = data.original;
                    }
                } else if (value) {
                    value.textContent = preloadedString('unknownsource');
                }
            }

            return data;
        }).catch(() => {
            // Error already surfaced by request().
        });
    };

    /**
     * Lazily fetch and render the list of references to a file.
     *
     * @param body The modal body element.
     * @param node The file or folder, as returned by the list action.
     */
    const fetchSelectFileReferences = (body: HTMLElement, node: FileNode): void => {
        if (!hasCount(node.refcount) || hasText(node.reflist)) {
            return;
        }

        const referenceList = body.querySelector('.fp-reflist');
        referenceList?.classList.remove('fp-unknown');
        referenceList?.classList.add('fp-loading');
        request<{references?: string[]}>('getreferences', {filepath: node.filepath ?? '', filename: node.fullname}).then(data => {
            if (referenceList) {
                referenceList.classList.remove('fp-loading');
                const value = referenceList.querySelector('.fp-value');
                if (value) {
                    value.innerHTML = data.references
                        ? data.references.map(reference => `<li>${escapeHtml(reference)}</li>`).join('')
                        : '';
                }
            }

            return data;
        }).catch(() => {
            // Error already surfaced by request().
        });
    };

    /**
     * Enhance the select-file dialog's help icons with popovers. Loaded
     * dynamically so this core module keeps only a soft, runtime dependency
     * on the theme-provided Bootstrap build.
     *
     * @param body The modal body element.
     */
    const enhanceSelectFilePopovers = (body: HTMLElement): void => {
        import('bootstrap').then(({Popover}) => {
            for (const element of body.querySelectorAll('[data-bs-toggle="popover"]')) {
                Popover.getOrCreateInstance(element);
            }

            return undefined;
        }).catch(() => {
            // Popovers are a progressive enhancement; ignore if unavailable.
        });
    };

    /**
     * Open the file-info/edit dialog for a file (reimplements select_file()).
     *
     * @param node The file or folder, as returned by the list action.
     */
    async function selectFile(node: FileNode): Promise<void> {
        if (isDisabled()) {
            return;
        }

        const pending = new Pending('core_form/filemanager:selectfile');
        selectModalPromise ??= Modal.create({large: true});
        const modal = await selectModalPromise;
        modal.setTitle(preloadedString('edita', node.fullname));
        modal.setBody(templates.fileselectlayout);
        // The core/modal API returns a jQuery object; de-jQuery immediately.
        const body = modal.getBody()[0];

        prepareSelectFileLayout(body, node);
        populateSelectFileFields(body, node);
        populateSelectFileStaticInfo(body, node);
        fetchSelectFileOriginal(body, node);
        fetchSelectFileReferences(body, node);
        enhanceSelectFilePopovers(body);

        setupSelectButtons(body, node, modal);
        modal.show();
        pending.resolve();
    }

    // The make-folder modal is created fresh on every open and destroyed (not just hidden) when it
    // closes, so no stale copy is left in the DOM and each open gets freshly wired listeners.
    // The flag guards against a second click arriving while the modal is still being created.
    let mkdirOpening = false;

    /**
     * Wire up the make-folder modal's inputs and buttons.
     *
     * @param mkdirModal The make-folder dialog.
     */
    const wireMkdirModal = (mkdirModal: ModalInstance): void => {
        const dialog = mkdirModal.getBody()[0];
        const input = requireElement<HTMLInputElement>(dialog, 'input');
        const label = dialog.querySelector('label');
        const newFolderButton = dialog.querySelector<HTMLButtonElement>('.fp-dlg-butcreate');

        // Accessibility: associate the label with the input via a generated id.
        const inputId = uniqueId('fm-newname-');
        input.id = inputId;
        label?.setAttribute('for', inputId);

        const validate = (): boolean => {
            const valid = input.value.length > 0;
            if (newFolderButton) {
                newFolderButton.disabled = !valid;
            }

            return valid;
        };

        const performAction = (): void => {
            const folderName = input.value;
            if (folderName === '') {
                mkdirModal.destroy();
                return;
            }

            request('mkdir', {filepath: currentPath, newdirname: folderName}).then(data => {
                mkdirModal.destroy();
                void refresh(data.filepath);
                FormChangeChecker.markFormChangedFromNode(root);
                return data;
            }).catch(() => {
                // Error already surfaced by request().
            });
        };

        newFolderButton?.addEventListener('click', event => {
            event.preventDefault();
            performAction();
        });
        input.addEventListener('keydown', event => {
            if (!(validate() && event.key === 'Enter')) {
                return;
            }

            event.preventDefault();
            performAction();
        });
        input.addEventListener('keyup', () => {
            validate();
        });
        input.addEventListener('change', () => {
            validate();
        });
        for (const button of dialog.querySelectorAll('.fp-dlg-butcancel')) {
            button.addEventListener('click', event => {
                event.preventDefault();
                mkdirModal.destroy();
            });
        }
    };

    /**
     * Open the "make a folder" dialog (reimplements the mkdir branch of setup_buttons).
     */
    const openMkdirDialog = async (): Promise<void> => {
        if (isDisabled()) {
            return;
        }

        const pending = new Pending('core_form/filemanager:mkdir');

        if (mkdirOpening) {
            pending.resolve();
            return;
        }

        mkdirOpening = true;
        let mkdirModal: ModalInstance;
        try {
            mkdirModal = await Modal.create({body: templates.mkdir, removeOnClose: true});
        } finally {
            mkdirOpening = false;
        }

        wireMkdirModal(mkdirModal);

        const dialog = mkdirModal.getBody()[0];
        const input = requireElement<HTMLInputElement>(dialog, 'input');
        const newFolderButton = dialog.querySelector<HTMLButtonElement>('.fp-dlg-butcreate');

        // Default (auto-incrementing) folder name.
        let folderName = preloadedString('newfolder');
        while (hasFolder(folderName)) {
            folderName = incrementFilename(folderName, true);
        }

        input.value = folderName;
        if (input.value.length > 0 && newFolderButton) {
            newFolderButton.disabled = false;
        }

        for (const element of dialog.querySelectorAll('.fp-dlg-curpath')) {
            element.textContent = currentPath;
        }

        mkdirModal.show();
        mkdirModal.getRoot().one(ModalEvents.shown, () => {
            input.focus();
            input.select();
        });
        pending.resolve();
    };

    /**
     * Refresh callback invoked after a successful filepicker upload
     * (reimplements filepicker_callback).
     */
    const filepickerCallback = (): void => {
        fileCount++;
        checkButtons();
        void refresh(currentPath);
        FormChangeChecker.markFormChangedFromNode(root);
        void FormEvent.notifyUploadChanged(root.id);
    };

    // The progress/refresh methods and live state are exposed to the legacy
    // (untouched) dndupload.js as its `filemanager` option. dndupload.js is still
    // YUI and reads a YUI-Node-like helper: it calls `.filepicker_callback()`, and
    // reads `.filecount`, `.options.list`, `.currentpath`, and `.filemanager.get('id')`.
    // Getters keep the first four in sync with live state; `.filemanager` is a minimal
    // shim exposing `.get('id')`.
    const showProgress = (): void => {
        root.classList.add('fpupload-inprogress');
    };

    /**
     * Hide the upload-in-progress state (only once all bars are cleared).
     */
    const hideProgress = (): void => {
        if (progressBars.size === 0) {
            root.classList.remove('fpupload-inprogress');
        }
    };

    /**
     * Remove all progress bars.
     */
    const clearProgress = (): void => {
        for (const progressBar of progressBars.values()) {
            progressBar.progressOuter.remove();
        }

        progressBars.clear();
    };

    /**
     * Begin showing progress for a file.
     *
     * @param name Name of the uploading file.
     */
    const startProgress = (name: string): void => {
        if (progressBars.has(name)) {
            return;
        }

        let displayFileName = name;
        if (displayFileName.length > 50) {
            displayFileName = `${displayFileName.slice(0, 49)}…`;
        }

        const progressOuter = document.createElement('div');
        progressOuter.textContent = displayFileName;
        const progress = document.createElement('div');
        progress.className = 'progress';
        const progressInner = document.createElement('div');
        progressInner.className = 'progress-bar';
        progressInner.setAttribute('role', 'progressbar');
        progressInner.setAttribute('aria-valuenow', '0');
        progressInner.setAttribute('aria-valuemin', '0');
        progressInner.setAttribute('aria-valuemax', '100');
        const progressInnerText = document.createElement('span');
        progressInnerText.className = 'visually-hidden';
        progressInner.append(progressInnerText);
        progress.append(progressInner);
        progressOuter.append(progress);

        const progressContainer = root.querySelector('.fpupload-progressbars');
        if (progressContainer) {
            progressContainer.textContent = '';
            progressContainer.append(progressOuter);
        }

        progressBars.set(name, {progressOuter, progressInner, progressInnerText});
    };

    /**
     * Update the progress display for a file.
     *
     * @param name Name of the uploading file.
     * @param percent Completion percentage.
     */
    const updateProgress = (name: string, percent: number): void => {
        startProgress(name);
        const progressBar = progressBars.get(name);
        if (!progressBar) {
            return;
        }

        progressBar.progressInner.style.width = `${percent}%`;
        progressBar.progressInner.setAttribute('aria-valuenow', String(percent));
        progressBar.progressInnerText.textContent = `${percent}% ${preloadedString('complete')}`;
    };

    /**
     * Start the upload process.
     */
    const startUpload = (): void => {
        clearProgress();
        showProgress();
        void FormEvent.notifyUploadStarted(root.id);
        const pickerButton = root.querySelector<HTMLElement>(':scope .fp-btn-add a');
        if (pickerButton) {
            pickerButton.style.display = 'none';
        }
    };

    /**
     * Finish the upload process.
     */
    const uploadFinished = (): void => {
        clearProgress();
        hideProgress();
        void FormEvent.notifyUploadCompleted(root.id);
        const pickerButton = root.querySelector<HTMLElement>(':scope .fp-btn-add a');
        if (pickerButton) {
            pickerButton.style.display = '';
        }
    };

    const manager: ManagerBridge = {
        get filecount() {
            return fileCount;
        },
        get currentpath() {
            return currentPath;
        },
        get options() {
            return listOptions;
        },
        // Required verbatim by dndupload.js update_filemanager().

        filepicker_callback: filepickerCallback,
        filemanager: {
            get: (attribute: string) => (attribute === 'id' ? root.id : root.getAttribute(attribute)),
        },
        refresh,
        startUpload,
        uploadFinished,
        startProgress,
        updateProgress,
        showProgress,
        hideProgress,
        clearProgress,
    };

    /**
     * Launch the (still YUI) file picker on demand via a fresh YUI sandbox.
     *
     * @param event The triggering event.
     */
    const showFilePicker = (event: Event): void => {
        event.preventDefault();
        if (isDisabled()) {
            return;
        }

        const pickerOptions = filepickerOptions;
        pickerOptions.formcallback = filepickerCallback;
        // Magic scope: the filepicker invokes formcallback bound to this object.
        pickerOptions.magicscope = manager;
        pickerOptions.savepath = currentPath;
        pickerOptions.previousActiveElement = event.target instanceof Element ? event.target.closest('a') : null;
        // Use the 'core_filepicker' *friendly* module name (registered globally on
        // every page by page_requirements_manager, fullpath repository/filepicker.js),
        // not the internal 'moodle-core_filepicker' YUI.add() name that file registers
        // itself under once loaded. The friendly module's `requires` list is what pulls
        // in 'moodle-core-notification-dialogue' (needed for M.core.dialogue, used
        // internally by filepicker.js's own panels) and the other YUI pieces filepicker.js
        // needs, so requesting it here is what makes this interop bridge reliable
        // regardless of whether anything else on the page already loaded the filepicker.
        // YUI is the legacy global YUI loader factory function, not a constructor.
        // eslint-disable-next-line new-cap
        YUI().use('core_filepicker', (Y: unknown) => {
            M.core_filepicker.show(Y, pickerOptions);
        });
    };

    /**
     * Reflect the active view mode on the toggle buttons, including aria-pressed.
     */
    const updateViewModeButtons = (): void => {
        const selectors: Record<ViewMode, string> = {1: '.fp-vb-icons', 2: '.fp-vb-tree', 3: '.fp-vb-details'};
        for (const button of root.querySelectorAll('.fp-vb-icons, .fp-vb-tree, .fp-vb-details')) {
            button.classList.remove('checked');
            button.setAttribute('aria-pressed', 'false');
        }

        const active = root.querySelector(selectors[viewMode]);
        if (active) {
            active.classList.add('checked');
            active.setAttribute('aria-pressed', 'true');
        }
    };

    /**
     * Wire up the bulk-download button.
     *
     * @param downloadButton The toolbar button that downloads the selected files.
     */
    const setupDownloadButton = (downloadButton: Element): void => {
        downloadButton.addEventListener('click', event => {
            event.preventDefault();
            if (isDisabled()) {
                return;
            }

            const spinner = root.querySelector<HTMLElement>('.fp-img-downloading');
            if (spinner?.style.display === 'inline') {
                return;
            }

            if (spinner) {
                spinner.style.display = 'inline';
            }

            const filenames = getSelectedFiles();
            request<{filepath: string; fileurl: string} | undefined>(
                'downloadselected',
                {selected: JSON.stringify(filenames)},
            ).then(data => {
                if (spinner) {
                    spinner.style.display = 'none';
                }

                if (data) {
                    void refresh(data.filepath);
                    downloadViaIframe(data.fileurl);
                } else {
                    printMessage(preloadedString('draftareanofiles'), 'error');
                }

                return data;
            }).catch(() => {
                if (spinner) {
                    spinner.style.display = 'none';
                }
            });
        });
    };

    /**
     * Wire up the bulk-delete button.
     *
     * @param deletionButton The toolbar button that deletes the selected files.
     */
    const setupBulkDeleteButton = (deletionButton: Element): void => {
        deletionButton.addEventListener('click', event => {
            event.preventDefault();
            const filenames = getSelectedFiles();
            if (filenames.length === 0) {
                printMessage(preloadedString('nofilesselected'), 'error');
                return;
            }

            showConfirmDialog({
                message: preloadedString('confirmdeleteselectedfile', filenames.length),
                onConfirm() {
                    request<string[]>('deleteselected', {selected: JSON.stringify(filenames)}).then(data => {
                        fileCount -= filenames.length;
                        if (Array.isArray(data) && data.length > 0) {
                            void refresh(data[0], {action: 'delete'});
                        }

                        FormChangeChecker.markFormChangedFromNode(root);
                        void FormEvent.notifyUploadChanged(root.id);
                        return data;
                    }).catch(() => {
                        // Error already surfaced by request().
                    });
                },
            });
        });
    };

    /**
     * Wire up one of the view-mode toggle buttons.
     *
     * @param button The toggle button.
     */
    const setupViewModeButton = (button: Element): void => {
        button.addEventListener('click', event => {
            event.preventDefault();
            const viewBar = root.querySelector('.fp-viewbar');
            if (isDisabled() || viewBar?.classList.contains('disabled')) {
                return;
            }

            if (button.classList.contains('fp-vb-tree')) {
                viewMode = 2;
            } else if (button.classList.contains('fp-vb-details')) {
                viewMode = 3;
            } else {
                viewMode = 1;
            }

            updateViewModeButtons();
            render();
            const content = root.querySelector<HTMLElement>('.fp-content');
            if (content) {
                content.setAttribute('tabindex', '0');
                content.focus();
            }

            setPreference('recentviewmode', viewMode);
        });
    };

    /**
     * Wire up the toolbar buttons and view-mode toggles.
     */
    const setupButtons = (): void => {
        root.querySelector('.fp-btn-add')?.addEventListener('click', showFilePicker);
        root.querySelector('.dndupload-arrow')?.addEventListener('click', showFilePicker);

        if (options.subdirs) {
            root.querySelector('.fp-btn-mkdir')?.addEventListener('click', event => {
                event.preventDefault();
                void openMkdirDialog();
            });
        } else {
            root.classList.add('fm-nomkdir');
        }

        const downloadButton = root.querySelector('.fp-btn-download');
        if (downloadButton) {
            setupDownloadButton(downloadButton);
        }

        const deletionButton = root.querySelector('.fp-btn-delete');
        if (deletionButton) {
            setupBulkDeleteButton(deletionButton);
        }

        for (const button of root.querySelectorAll('.fp-vb-icons, .fp-vb-tree, .fp-vb-details')) {
            setupViewModeButton(button);
        }
    };

    // --- Init sequence: reveal the UI, restore view mode, wire up, draw. ---
    root.classList.remove('fm-loading');
    root.classList.add('fm-loaded');

    const recentViewMode = Number(getPreference('recentviewmode'));
    viewMode = recentViewMode === 2 || recentViewMode === 3 ? recentViewMode : 1;
    updateViewModeButtons();
    setupButtons();
    // MDL-31113: always get the latest list from the server.
    void refresh(currentPath);

    // Bridge to the legacy drag-and-drop upload helper. Shape matches the legacy
    // bottom-of-file dndoptions block exactly.
    const dndOptions = {
        filemanager: manager,
        acceptedtypes: options.filepicker?.accepted_types,
        clientid: clientId,
        author: options.author,
        maxfiles: maxFiles,
        maxbytes: maxBytes,
        areamaxbytes: areaMaxBytes,
        itemid: options.itemid,
        repositories: filepickerOptions.repositories,
        containerid: dndContainerId,
        contextid: options.context ? options.context.id : 0,
    };
    // 'core_dndupload' (fullpath lib/form/dndupload.js) is only registered with the
    // page's YUI loader when something explicitly requires it - previously that was
    // the legacy $module['requires'] array passed to js_init_call() for this same
    // filemanager. Since PHP now loads this module via js_call_amd() instead, the PHP
    // loader change for this rewrite must explicitly register 'core_dndupload' with
    // $PAGE->requires->js_module(...) (see files/renderer.php) so this resolves here.
    // 'core_filepicker' pulls in 'moodle-core-notification-dialogue' for M.core.dialogue,
    // used internally by both filepicker.js and dndupload.js's own panels.
    // YUI is the legacy global YUI loader factory function, not a constructor.
    // eslint-disable-next-line new-cap
    YUI().use('core_filepicker', 'core_dndupload', (Y: unknown) => {
        M.form_dndupload.init(Y, dndOptions);
    });
};
