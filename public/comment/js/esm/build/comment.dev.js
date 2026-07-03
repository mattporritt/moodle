var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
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
import { fetchOne } from "@moodle/lms/core/ajax";
import { requireAsync } from "@moodle/lms/core/amd";
import Pending from "@moodle/lms/core/pending";
const showException = /* @__PURE__ */ __name(async (error) => {
  const Notification = await requireAsync("core/notification");
  Notification.exception(error);
}, "showException");
const runPending = /* @__PURE__ */ __name(async (key, operation) => {
  const pending = new Pending(key);
  try {
    await operation();
  } catch (error) {
    await showException(error);
  } finally {
    pending.resolve();
  }
}, "runPending");
const init = /* @__PURE__ */ __name((options) => {
  const cid = options.client_id;
  const ctrl = document.querySelector(`#comment-ctrl-${cid}`);
  if (!ctrl) {
    return;
  }
  const toggleLink = document.querySelector(`#comment-link-${cid}`);
  const container = document.querySelector(`#comment-list-container-${cid}`);
  const textarea = document.querySelector(`#dlg-content-${cid}`);
  const postButton = document.querySelector(`#comment-action-post-${cid}`);
  const cancelButton = document.querySelector(`#comment-action-cancel-${cid}`);
  const fetchCommentList = /* @__PURE__ */ __name(async (page) => {
    const args = {
      contextid: options.contextid,
      component: options.component,
      itemid: options.itemid,
      area: options.commentarea,
      courseid: options.courseid,
      page,
      client_id: cid
    };
    const response = await fetchOne({
      methodname: "core_get_fragment",
      args: {
        component: "core_comment",
        callback: "comment_list",
        contextid: options.contextid,
        args: Object.entries(args).map(([name, value]) => ({ name, value }))
      }
    });
    return response.html;
  }, "fetchCommentList");
  const setLinkCount = /* @__PURE__ */ __name((total) => {
    const counter = document.querySelector(`#comment-link-text-${cid} .comment-link-count`);
    if (counter) {
      counter.textContent = String(Math.max(total, 0));
    }
  }, "setLinkCount");
  const updateLinkCount = /* @__PURE__ */ __name((root) => {
    const total = root.querySelector(`:scope #comment-list-${cid}`)?.dataset.total;
    if (total !== void 0) {
      setLinkCount(Number(total));
    }
  }, "updateLinkCount");
  const loadPage = /* @__PURE__ */ __name(async (page) => {
    await runPending("core_comment/comment:load", async () => {
      const html = await fetchCommentList(page);
      if (container) {
        container.innerHTML = html;
        updateLinkCount(container);
        registerPagination();
        registerDeleteButtons();
      }
    });
  }, "loadPage");
  const registerPagination = /* @__PURE__ */ __name(() => {
    container?.querySelectorAll(`:scope [id^="comment-page-${CSS.escape(cid)}-"]`).forEach((link) => {
      const match = new RegExp(String.raw`^comment-page-${cid}-(\d+)$`, "u").exec(link.id);
      if (!match) {
        return;
      }
      const targetPage = Number(match[1]);
      link.addEventListener("click", (event_) => {
        event_.preventDefault();
        void loadPage(targetPage);
      });
    });
  }, "registerPagination");
  const registerDeleteButtons = /* @__PURE__ */ __name(() => {
    container?.querySelectorAll(`:scope [id^="comment-delete-${CSS.escape(cid)}-"]`).forEach((link) => {
      if (link.dataset.commentDeleteBound !== void 0) {
        return;
      }
      const match = new RegExp(String.raw`^comment-delete-${cid}-(\d+)$`, "u").exec(link.id);
      if (!match) {
        return;
      }
      link.dataset.commentDeleteBound = "true";
      const commentId = Number(match[1]);
      link.addEventListener("click", (event_) => {
        event_.preventDefault();
        void deleteComment(commentId);
      });
      link.addEventListener("keydown", (event_) => {
        if (!(event_.key === "Enter" || event_.key === " ")) {
          return;
        }
        event_.preventDefault();
        void deleteComment(commentId);
      });
    });
  }, "registerDeleteButtons");
  const deleteComment = /* @__PURE__ */ __name(async (commentId) => {
    await runPending("core_comment/comment:delete", async () => {
      await fetchOne({
        methodname: "core_comment_delete_comments",
        args: { comments: [commentId] }
      });
      container?.querySelector(`:scope #comment-${commentId}-${cid}`)?.remove();
      const counter = document.querySelector(`#comment-link-text-${cid} .comment-link-count`);
      if (counter) {
        setLinkCount(Number(counter.textContent) - 1);
      }
    });
  }, "deleteComment");
  const highlightComment = /* @__PURE__ */ __name((item) => {
    if (!item) {
      return;
    }
    item.classList.remove("comment-highlighted");
    requestAnimationFrame(() => {
      item.classList.add("comment-highlighted");
    });
  }, "highlightComment");
  const appendNewestComment = /* @__PURE__ */ __name(async () => {
    if (!container) {
      return;
    }
    const html = await fetchCommentList(0);
    const existingList = container.querySelector(`:scope #comment-list-${cid}`);
    let newest = null;
    if (existingList) {
      const fresh = document.createElement("div");
      fresh.innerHTML = html;
      updateLinkCount(fresh);
      const candidate = fresh.querySelector(`:scope #comment-list-${cid}`)?.lastElementChild ?? null;
      if (candidate?.tagName === "LI") {
        existingList.append(candidate);
        newest = candidate;
      }
    } else {
      container.innerHTML = html;
      updateLinkCount(container);
      registerPagination();
      const items = container.querySelectorAll(":scope .comment-list > li:not(.first)");
      newest = items.length > 0 ? items[items.length - 1] : null;
    }
    registerDeleteButtons();
    highlightComment(newest);
  }, "appendNewestComment");
  const postComment = /* @__PURE__ */ __name(async () => {
    const content = textarea?.value.trim() ?? "";
    if (!textarea || content === "") {
      return;
    }
    await runPending("core_comment/comment:post", async () => {
      textarea.disabled = true;
      try {
        await fetchOne({
          methodname: "core_comment_add_comments",
          args: {
            comments: [{
              contextlevel: options.contextlevel,
              instanceid: options.instanceid,
              component: options.component,
              content,
              itemid: options.itemid,
              area: options.commentarea
            }]
          }
        });
        textarea.value = "";
        await appendNewestComment();
      } finally {
        textarea.disabled = false;
      }
    });
  }, "postComment");
  const show = /* @__PURE__ */ __name((page) => {
    ctrl.style.display = "block";
    toggleLink?.setAttribute("aria-expanded", "true");
    if (options.autostart) {
      registerDeleteButtons();
      registerPagination();
    } else {
      void loadPage(page);
    }
  }, "show");
  const hide = /* @__PURE__ */ __name(() => {
    ctrl.style.display = "none";
    toggleLink?.setAttribute("aria-expanded", "false");
    if (textarea) {
      textarea.value = "";
    }
  }, "hide");
  if (toggleLink) {
    if (options.notoggle) {
      toggleLink.style.display = "none";
    }
    toggleLink.addEventListener("click", (event_) => {
      event_.preventDefault();
      if (ctrl.style.display === "block") {
        hide();
      } else {
        show(0);
      }
    });
    toggleLink.addEventListener("keydown", (event_) => {
      if (!(event_.key === "Enter" || event_.key === " ")) {
        return;
      }
      event_.preventDefault();
      toggleLink.click();
    });
  }
  postButton?.addEventListener("click", (event_) => {
    event_.preventDefault();
    void postComment();
  });
  cancelButton?.addEventListener("click", (event_) => {
    event_.preventDefault();
    hide();
  });
  if (options.autostart) {
    show(options.page ?? 0);
  }
}, "init");
export {
  init
};
//# sourceMappingURL=comment.dev.js.map
