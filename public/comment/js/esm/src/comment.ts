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
 * Comment area behaviour - ESM replacement for the legacy YUI2 comment/comment.js.
 *
 * The comment list is rendered server side and loaded through the core_get_fragment
 * web service. Adding and deleting comments use the core_comment web services.
 *
 * @module     core_comment/comment
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fetchOne} from '@moodle/lms/core/ajax';
import {requireAsync} from '@moodle/lms/core/amd';
import Pending from '@moodle/lms/core/pending';

/** Options passed to {@link init} by the PHP side (comment manager or tool_lp template). */
export type CommentOptions = {
    /** Unique client identifier for this comment area. */
    client_id: string;
    /** Comment area name. */
    commentarea: string;
    /** Item ID the comments are attached to. */
    itemid: number;
    /** Initial page (0-based). */
    page?: number;
    /** Course ID. */
    courseid: number;
    /** Context ID. */
    contextid: number;
    /** Context level short name, for example "module" or "course". */
    contextlevel: string;
    /** Context instance ID. */
    instanceid: number;
    /** Component name. */
    component: string;
    /** True to hide the toggle link. */
    notoggle?: boolean;
    /** True to expand the comments as soon as the area is initialised. */
    autostart?: boolean;
};

type FragmentResponse = {
    html: string;
};

type NotificationModule = {
    exception: (error: unknown) => void;
};

/**
 * Show an exception to the user using the standard Moodle notification.
 *
 * @param error The error to display.
 */
const showException = async (error: unknown): Promise<void> => {
    const Notification = await requireAsync<NotificationModule>('core/notification');
    Notification.exception(error);
};

/**
 * Run an operation, reporting failures to the user and marking the pending state complete either way.
 *
 * @param key The pending key, used by Behat to wait for the operation.
 * @param operation The operation to run.
 */
const runPending = async (key: string, operation: () => Promise<void>): Promise<void> => {
    const pending = new Pending(key);
    try {
        await operation();
    } catch (error) {
        await showException(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Initialise a comment area.
 *
 * @param options The comment area options.
 */
export const init = (options: CommentOptions): void => {
    const cid = options.client_id;

    const ctrl = document.querySelector<HTMLElement>(`#comment-ctrl-${cid}`);
    if (!ctrl) {
        // Fail gracefully: element not present (e.g. embedded view with discarded blocks).
        return;
    }

    const toggleLink = document.querySelector<HTMLElement>(`#comment-link-${cid}`);
    const container = document.querySelector<HTMLElement>(`#comment-list-container-${cid}`);
    const textarea = document.querySelector<HTMLTextAreaElement>(`#dlg-content-${cid}`);
    const postButton = document.querySelector<HTMLElement>(`#comment-action-post-${cid}`);
    const cancelButton = document.querySelector<HTMLElement>(`#comment-action-cancel-${cid}`);

    /**
     * Fetch the server rendered comment list for a page.
     *
     * @param page The 0-based page number.
     * @returns The rendered HTML.
     */
    const fetchCommentList = async (page: number): Promise<string> => {
        const args = {
            contextid: options.contextid,
            component: options.component,
            itemid: options.itemid,
            area: options.commentarea,
            courseid: options.courseid,
            page,
            client_id: cid,
        };
        const response = await fetchOne<FragmentResponse>({
            methodname: 'core_get_fragment',
            args: {
                component: 'core_comment',
                callback: 'comment_list',
                contextid: options.contextid,
                args: Object.entries(args).map(([name, value]) => ({name, value})),
            },
        });
        return response.html;
    };

    /**
     * Set the number shown in the "Comments (N)" toggle link, where the page has one.
     *
     * @param total The total number of comments.
     */
    const setLinkCount = (total: number): void => {
        const counter = document.querySelector(`#comment-link-text-${cid} .comment-link-count`);
        if (counter) {
            counter.textContent = String(Math.max(total, 0));
        }
    };

    /**
     * Update the toggle link count from the total reported by a rendered comment list.
     *
     * @param root The element containing the rendered comment list.
     */
    const updateLinkCount = (root: ParentNode): void => {
        const total = root.querySelector<HTMLElement>(`:scope #comment-list-${cid}`)?.dataset.total;
        if (total !== undefined) {
            setLinkCount(Number(total));
        }
    };

    /**
     * Load the comment list for the given page and replace the container contents.
     *
     * @param page The 0-based page number.
     */
    const loadPage = async (page: number): Promise<void> => {
        await runPending('core_comment/comment:load', async () => {
            const html = await fetchCommentList(page);
            if (container) {
                container.innerHTML = html;
                updateLinkCount(container);
                registerPagination();
                registerDeleteButtons();
            }
        });
    };

    /**
     * Attach click handlers to the pagination links within this comment area.
     */
    const registerPagination = (): void => {
        container?.querySelectorAll<HTMLAnchorElement>(`:scope [id^="comment-page-${CSS.escape(cid)}-"]`).forEach(link => {
            const match = new RegExp(String.raw`^comment-page-${cid}-(\d+)$`, 'u').exec(link.id);
            if (!match) {
                return;
            }

            const targetPage = Number(match[1]);
            link.addEventListener('click', event_ => {
                event_.preventDefault();
                void loadPage(targetPage);
            });
        });
    };

    /**
     * Attach handlers to the delete controls within this comment area.
     *
     * Controls that already have a handler are skipped, so this is safe to call after appending a comment.
     */
    const registerDeleteButtons = (): void => {
        container?.querySelectorAll<HTMLElement>(`:scope [id^="comment-delete-${CSS.escape(cid)}-"]`).forEach(link => {
            if (link.dataset.commentDeleteBound !== undefined) {
                return;
            }

            const match = new RegExp(String.raw`^comment-delete-${cid}-(\d+)$`, 'u').exec(link.id);
            if (!match) {
                return;
            }

            link.dataset.commentDeleteBound = 'true';
            const commentId = Number(match[1]);
            link.addEventListener('click', event_ => {
                event_.preventDefault();
                void deleteComment(commentId);
            });
            link.addEventListener('keydown', event_ => {
                if (!(event_.key === 'Enter' || event_.key === ' ')) {
                    return;
                }

                event_.preventDefault();
                void deleteComment(commentId);
            });
        });
    };

    /**
     * Delete a comment, removing only its DOM node.
     *
     * A full reload is deliberately avoided: it would always fetch page 0, resetting the visible page
     * and discarding comments appended locally after posting.
     *
     * @param commentId The ID of the comment to delete.
     */
    const deleteComment = async (commentId: number): Promise<void> => {
        await runPending('core_comment/comment:delete', async () => {
            await fetchOne({
                methodname: 'core_comment_delete_comments',
                args: {comments: [commentId]},
            });
            container?.querySelector(`:scope #comment-${commentId}-${cid}`)?.remove();
            const counter = document.querySelector(`#comment-link-text-${cid} .comment-link-count`);
            if (counter) {
                setLinkCount(Number(counter.textContent) - 1);
            }
        });
    };

    /**
     * Apply the CSS highlight animation (see theme/boost/scss/moodle/core.scss) to a comment item.
     *
     * @param item The comment list item.
     */
    const highlightComment = (item: Element | null): void => {
        if (!item) {
            return;
        }

        item.classList.remove('comment-highlighted');
        requestAnimationFrame(() => {
            item.classList.add('comment-highlighted');
        });
    };

    /**
     * Fetch the first page and append only the newest comment to the displayed list.
     *
     * A full reload is deliberately avoided: it would drop older comments already visible beyond page 0.
     */
    const appendNewestComment = async (): Promise<void> => {
        if (!container) {
            return;
        }

        const html = await fetchCommentList(0);
        const existingList = container.querySelector(`:scope #comment-list-${cid}`);
        let newest: Element | null = null;

        if (existingList) {
            const fresh = document.createElement('div');
            fresh.innerHTML = html;
            updateLinkCount(fresh);
            const candidate = fresh.querySelector(`:scope #comment-list-${cid}`)?.lastElementChild ?? null;
            if (candidate?.tagName === 'LI') {
                existingList.append(candidate);
                newest = candidate;
            }
        } else {
            // No list rendered yet, for example when the first comment is posted.
            container.innerHTML = html;
            updateLinkCount(container);
            registerPagination();
            const items = container.querySelectorAll(':scope .comment-list > li:not(.first)');
            newest = items.length > 0 ? items[items.length - 1] : null;
        }

        registerDeleteButtons();
        highlightComment(newest);
    };

    /**
     * Post the textarea content as a new comment.
     */
    const postComment = async (): Promise<void> => {
        const content = textarea?.value.trim() ?? '';
        if (!textarea || content === '') {
            return;
        }

        await runPending('core_comment/comment:post', async () => {
            textarea.disabled = true;
            try {
                await fetchOne({
                    methodname: 'core_comment_add_comments',
                    args: {
                        comments: [{
                            contextlevel: options.contextlevel,
                            instanceid: options.instanceid,
                            component: options.component,
                            content,
                            itemid: options.itemid,
                            area: options.commentarea,
                        }],
                    },
                });
                textarea.value = '';
                await appendNewestComment();
            } finally {
                textarea.disabled = false;
            }
        });
    };

    /**
     * Show the comment area, loading the comments unless they were rendered with the page.
     *
     * @param page The 0-based page to load.
     */
    const show = (page: number): void => {
        ctrl.style.display = 'block';
        toggleLink?.setAttribute('aria-expanded', 'true');
        if (options.autostart) {
            registerDeleteButtons();
            registerPagination();
        } else {
            void loadPage(page);
        }
    };

    /**
     * Hide the comment area and discard any unsaved text.
     */
    const hide = (): void => {
        ctrl.style.display = 'none';
        toggleLink?.setAttribute('aria-expanded', 'false');
        if (textarea) {
            textarea.value = '';
        }
    };

    if (toggleLink) {
        if (options.notoggle) {
            toggleLink.style.display = 'none';
        }

        toggleLink.addEventListener('click', event_ => {
            event_.preventDefault();
            if (ctrl.style.display === 'block') {
                hide();
            } else {
                show(0);
            }
        });
        toggleLink.addEventListener('keydown', event_ => {
            if (!(event_.key === 'Enter' || event_.key === ' ')) {
                return;
            }

            event_.preventDefault();
            toggleLink.click();
        });
    }

    postButton?.addEventListener('click', event_ => {
        event_.preventDefault();
        void postComment();
    });

    cancelButton?.addEventListener('click', event_ => {
        event_.preventDefault();
        hide();
    });

    if (options.autostart) {
        show(options.page ?? 0);
    }
};
