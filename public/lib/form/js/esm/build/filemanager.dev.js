var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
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
import config from "@moodle/lms/core/config";
import Pending from "@moodle/lms/core/pending";
import { getString } from "@moodle/lms/core/stringUtils";
import { requireManyAsync } from "@moodle/lms/core/amd";
let uidCounter = 0;
const uniqueId = /* @__PURE__ */ __name((prefix) => {
  uidCounter++;
  return `${prefix}${uidCounter}`;
}, "uniqueId");
const hasText = /* @__PURE__ */ __name((value) => value !== void 0 && value !== null && value !== "", "hasText");
const hasCount = /* @__PURE__ */ __name((value) => value !== void 0 && value > 0, "hasCount");
const firstValue = /* @__PURE__ */ __name((node, keys) => {
  for (const key of keys) {
    const value = node[key];
    if (typeof value === "string" && value !== "" || typeof value === "number" && value !== 0) {
      return String(value);
    }
  }
  return "";
}, "firstValue");
const incrementFilename = /* @__PURE__ */ __name((filename, ignoreExtension) => {
  let extension = "";
  let basename = filename;
  if (!ignoreExtension) {
    const dotPosition = filename.lastIndexOf(".");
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
}, "incrementFilename");
const escapeHtml = /* @__PURE__ */ __name((text) => {
  const div = document.createElement("div");
  div.textContent = text;
  return div.innerHTML;
}, "escapeHtml");
const requireElement = /* @__PURE__ */ __name((parent, selector) => {
  const element = parent.querySelector(selector);
  if (!element) {
    throw new Error(`core_form/filemanager: missing element ${selector}`);
  }
  return element;
}, "requireElement");
const init = /* @__PURE__ */ __name(async (clientId) => {
  const root = document.querySelector(`#filemanager-${clientId}`);
  if (!root) {
    return;
  }
  const initDataElement = document.querySelector(`#filemanager-${clientId}-initdata`);
  if (!hasText(initDataElement?.textContent)) {
    throw new Error(`core_form/filemanager: missing init data for ${clientId}`);
  }
  const options = JSON.parse(initDataElement.textContent);
  const [
    modalModule,
    modalEventsModule,
    Notification,
    FormChangeChecker,
    FormEvent,
    UserRepository
  ] = await requireManyAsync([
    "core/modal",
    "core/modal_events",
    "core/notification",
    "core_form/changechecker",
    "core_form/events",
    "core_user/repository"
  ]);
  const Modal = modalModule;
  const ModalEvents = modalEventsModule;
  const strings = options.strings ?? {};
  const templates = options.templates ?? {};
  let currentPath = "/";
  let viewMode = 1;
  let fileCount = options.filecount ?? 0;
  let listOptions = { filecount: fileCount };
  let availablePaths = ["/"];
  let tableSortKey = "displayname";
  let tableSortDesc = false;
  const { maxfiles: maxFiles, maxbytes: maxBytes, areamaxbytes: areaMaxBytes } = options;
  const enableMainFile = options.mainfile;
  const userPreferences = options.userprefs ?? {};
  const progressBars = /* @__PURE__ */ new Map();
  const filepickerOptions = {
    ...options.filepicker,
    client_id: clientId,
    context: options.context,
    maxfiles: maxFiles,
    maxbytes: maxBytes,
    areamaxbytes: areaMaxBytes,
    env: "filemanager",
    itemid: options.itemid
  };
  let dndContainerId;
  const dndContainer = root.querySelector(".filemanager-container");
  if (root.classList.contains("filemanager-container") || !dndContainer) {
    dndContainerId = root.id;
  } else {
    if (dndContainer.id === "") {
      dndContainer.id = uniqueId("fm-dndcontainer-");
    }
    dndContainerId = dndContainer.id;
  }
  const pathBar = root.querySelector(".fp-pathbar");
  let pathNodeTemplate;
  const pathFolder = root.querySelector(".fp-path-folder");
  if (pathFolder) {
    pathNodeTemplate = pathFolder.cloneNode(true);
    pathFolder.remove();
  }
  const preloadedString = /* @__PURE__ */ __name((key, parameter) => {
    let string_ = strings[key] ?? `[[${key}]]`;
    if (parameter !== void 0) {
      if (typeof parameter === "object") {
        for (const [property, value] of Object.entries(parameter)) {
          string_ = string_.replaceAll(`{$a->${property}}`, () => String(value));
        }
      } else {
        string_ = string_.replaceAll("{$a}", () => String(parameter));
      }
    }
    return string_;
  }, "preloadedString");
  const isDisabled = /* @__PURE__ */ __name(() => Boolean(root.parentElement?.closest(".fitem.disabled")), "isDisabled");
  const cloneTemplate = /* @__PURE__ */ __name((html) => {
    const wrapper = document.createElement("div");
    wrapper.innerHTML = (html ?? "").trim();
    const element = wrapper.firstElementChild;
    if (!(element instanceof HTMLElement)) {
      throw new TypeError("core_form/filemanager: invalid template");
    }
    return element;
  }, "cloneTemplate");
  const wait = /* @__PURE__ */ __name(() => {
    root.classList.add("fm-updating");
  }, "wait");
  const setCurrentTree = /* @__PURE__ */ __name((tree) => {
    const paths = ["/"];
    const walk = /* @__PURE__ */ __name((node) => {
      const children = node?.children ?? [];
      for (const child of children) {
        paths.push(child.filepath);
        walk(child);
      }
    }, "walk");
    walk(tree);
    availablePaths = paths;
  }, "setCurrentTree");
  const request = /* @__PURE__ */ __name(async (action, parameters = {}, redraw = false) => {
    const pending = new Pending(`core_form/filemanager:${action}`);
    if (redraw) {
      wait();
    }
    const url = `${config.wwwroot}/repository/draftfiles_ajax.php?action=${encodeURIComponent(action)}`;
    const body = new URLSearchParams({
      sesskey: config.sesskey,
      client_id: clientId,
      filepath: currentPath === "" ? "/" : currentPath,
      itemid: String(options.itemid ?? 0),
      ...Object.fromEntries(Object.entries(parameters).map(([key, value]) => [key, String(value)]))
    }).toString();
    try {
      const response = await fetch(url, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body
      });
      const text = await response.text();
      let data;
      try {
        data = JSON.parse(text);
      } catch {
        throw new Error(`${preloadedString("invalidjson")}:
${text}`);
      }
      const response_ = data;
      const failure = response_?.error;
      if (failure !== void 0 && failure !== null && failure !== false && failure !== "") {
        throw typeof failure === "string" ? new Error(failure) : data;
      }
      if (response_?.tree) {
        setCurrentTree(response_.tree);
      }
      return data;
    } catch (error) {
      void Notification.exception(error);
      throw error;
    } finally {
      pending.resolve();
    }
  }, "request");
  const checkButtons = /* @__PURE__ */ __name(() => {
    root.classList.toggle("fm-nofiles", fileCount <= 0);
    root.classList.toggle("fm-maxfiles", fileCount >= maxFiles && maxFiles !== -1);
  }, "checkButtons");
  const printPath = /* @__PURE__ */ __name(() => {
    if (!pathBar || !pathNodeTemplate) {
      return;
    }
    pathBar.textContent = "";
    pathBar.classList.add("empty");
    const segments = listOptions.path;
    if (segments && segments.length > 0 && viewMode !== 2) {
      for (const [index, segment] of segments.entries()) {
        const element = pathNodeTemplate.cloneNode(true);
        pathBar.append(element);
        if (index === 0) {
          element.classList.add("first");
        }
        if (index === segments.length - 1) {
          element.classList.add("last");
        }
        element.classList.add(index % 2 === 0 ? "odd" : "even");
        const link = element.querySelector(".fp-path-folder-name");
        if (link) {
          link.textContent = segment.name;
          link.addEventListener("click", (event) => {
            event.preventDefault();
            if (!isDisabled()) {
              void refresh(segment.path);
            }
          });
        }
      }
      pathBar.classList.remove("empty");
    }
  }, "printPath");
  const classesForNode = /* @__PURE__ */ __name((node) => {
    const classes = [];
    if (node.type === "folder" || !hasText(node.type) && !hasText(node.filename)) {
      classes.push("fp-folder");
    }
    if (hasText(node.filename) || hasText(node.filepath) || hasText(node.path) && node.path !== "/") {
      classes.push("fp-hascontextmenu");
    }
    if (node.isref) {
      classes.push("fp-isreference");
    }
    if (hasCount(node.refcount)) {
      classes.push("fp-hasreferences");
    }
    if (node.originalmissing) {
      classes.push("fp-originalmissing");
    }
    if (node.sortorder === 1) {
      classes.push("fp-mainfile");
    }
    return classes;
  }, "classesForNode");
  const fileIsFolder = /* @__PURE__ */ __name((node) => Boolean(node.children) || node.type === "folder", "fileIsFolder");
  const fileName = /* @__PURE__ */ __name((node) => node.title ?? node.fullname, "fileName");
  const fileDisplayName = /* @__PURE__ */ __name((node) => node.shorttitle ?? fileName(node), "fileDisplayName");
  const fileDescription = /* @__PURE__ */ __name((node) => node.description ?? node.thumbnail_title ?? fileName(node), "fileDescription");
  const cellValue = /* @__PURE__ */ __name((node, key) => {
    if (key === "displayname") {
      return fileDisplayName(node);
    }
    return firstValue(node, [`${key}_f_s`, `${key}_f`, key]);
  }, "cellValue");
  const selectionCallback = /* @__PURE__ */ __name((event, node) => {
    if (event.target instanceof Element && event.target.closest(".fp-contextmenu")) {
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
  }, "selectionCallback");
  const renderIconView = /* @__PURE__ */ __name((content, list) => {
    const view = document.createElement("div");
    view.className = "fp-iconview";
    content.append(view);
    for (const node of list) {
      const element = cloneTemplate(templates.iconfilename);
      element.classList.add(...classesForNode(node));
      const filenameDiv = element.querySelector(".fp-filename");
      if (filenameDiv) {
        filenameDiv.textContent = fileDisplayName(node);
      }
      let width;
      let height;
      let source;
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
      const imageDiv = element.querySelector(".fp-thumbnail");
      if (imageDiv) {
        imageDiv.style.width = `${width}px`;
        imageDiv.style.height = `${height}px`;
        const image = document.createElement("img");
        image.title = fileDescription(node);
        image.alt = "";
        image.style.maxWidth = `${width}px`;
        image.style.maxHeight = `${height}px`;
        image.src = source ?? "";
        imageDiv.append(image);
      }
      element.addEventListener("click", (event) => {
        event.preventDefault();
        selectionCallback(event, node);
      });
      view.append(element);
    }
  }, "renderIconView");
  const appendNodeIcon = /* @__PURE__ */ __name((container, node) => {
    if (!container || !hasText(node.icon)) {
      return;
    }
    const image = document.createElement("img");
    image.src = node.realicon ?? node.icon;
    image.alt = "";
    container.append(image);
  }, "appendNodeIcon");
  const toggleTreeFolder = /* @__PURE__ */ __name((node, toggle, childrenList) => {
    const expanded = toggle.getAttribute("aria-expanded") === "true";
    if (expanded) {
      toggle.setAttribute("aria-expanded", "false");
      childrenList.hidden = true;
      return;
    }
    toggle.setAttribute("aria-expanded", "true");
    childrenList.hidden = false;
    currentPath = node.filepath ?? node.path ?? "/";
    if (childrenList.dataset.loaded !== void 0) {
      return;
    }
    request("list", { filepath: node.filepath ?? "" }).then((data) => {
      childrenList.dataset.loaded = "1";
      for (const child of data.list ?? []) {
        childrenList.append(buildTreeNode(child));
      }
      return data;
    }).catch(() => {
      toggle.setAttribute("aria-expanded", "false");
      childrenList.hidden = true;
    });
  }, "toggleTreeFolder");
  const buildTreeNode = /* @__PURE__ */ __name((node) => {
    const item = document.createElement("li");
    const row = cloneTemplate(templates.listfilename);
    row.classList.add(...classesForNode(node));
    const filenameSpan = row.querySelector(".fp-filename");
    if (filenameSpan) {
      filenameSpan.textContent = fileDisplayName(node);
    }
    appendNodeIcon(row.querySelector(".fp-icon"), node);
    const rowLink = row.querySelector("a");
    if (fileIsFolder(node)) {
      const toggle = document.createElement("button");
      toggle.type = "button";
      toggle.className = "fp-tree-toggle btn btn-icon btn-sm";
      toggle.setAttribute("aria-expanded", "false");
      toggle.setAttribute("aria-label", fileDisplayName(node));
      const childrenList = document.createElement("ul");
      childrenList.hidden = true;
      item.append(toggle, row, childrenList);
      const doToggle = /* @__PURE__ */ __name(() => {
        toggleTreeFolder(node, toggle, childrenList);
      }, "doToggle");
      toggle.addEventListener("click", doToggle);
      rowLink?.addEventListener("click", (event) => {
        event.preventDefault();
        doToggle();
      });
    } else {
      item.append(row);
      rowLink?.addEventListener("click", (event) => {
        event.preventDefault();
        selectionCallback(event, node);
      });
    }
    return item;
  }, "buildTreeNode");
  const renderTreeView = /* @__PURE__ */ __name((content, list) => {
    const view = document.createElement("div");
    view.className = "fp-treeview";
    content.append(view);
    const listElement = document.createElement("ul");
    view.append(listElement);
    for (const node of list) {
      listElement.append(buildTreeNode(node));
    }
  }, "renderTreeView");
  const buildSelectAllHeader = /* @__PURE__ */ __name((parentId) => {
    const selectHeader = document.createElement("th");
    selectHeader.scope = "col";
    const togglerId = uniqueId("fm-selectall-");
    const toggler = document.createElement("input");
    toggler.type = "checkbox";
    toggler.id = togglerId;
    toggler.dataset.action = "toggle";
    toggler.dataset.toggle = "toggler";
    toggler.dataset.togglegroup = `file-selections-${parentId}`;
    const togglerLabel = document.createElement("label");
    togglerLabel.className = "visually-hidden";
    togglerLabel.setAttribute("for", togglerId);
    togglerLabel.textContent = preloadedString("selectallornone");
    selectHeader.append(togglerLabel, toggler);
    return selectHeader;
  }, "buildSelectAllHeader");
  const buildTableRow = /* @__PURE__ */ __name((node, parentId) => {
    const row = document.createElement("tr");
    const checkCell = document.createElement("td");
    const checkboxId = uniqueId("fm-selectfile-");
    const checkbox = document.createElement("input");
    checkbox.type = "checkbox";
    checkbox.id = checkboxId;
    checkbox.dataset.fieldtype = "checkbox";
    checkbox.dataset.fullname = node.fullname;
    checkbox.dataset.action = "toggle";
    checkbox.dataset.toggle = "target";
    checkbox.dataset.togglegroup = `file-selections-${parentId}`;
    const checkboxLabel = document.createElement("label");
    checkboxLabel.className = "visually-hidden";
    checkboxLabel.setAttribute("for", checkboxId);
    checkboxLabel.textContent = hasText(strings.selectfile) ? preloadedString("selectfile", node.fullname) : `Select file '${node.fullname}'`;
    checkCell.append(checkbox, checkboxLabel);
    row.append(checkCell);
    const nameCell = document.createElement("td");
    const nameContent = cloneTemplate(templates.listfilename);
    nameContent.classList.add(...classesForNode(node));
    const nameSpan = nameContent.querySelector(".fp-filename");
    if (nameSpan) {
      nameSpan.textContent = fileDisplayName(node);
    }
    appendNodeIcon(nameContent.querySelector(".fp-icon"), node);
    nameCell.append(nameContent);
    row.append(nameCell);
    for (const key of ["datemodified", "size", "mimetype"]) {
      const cell = document.createElement("td");
      cell.textContent = cellValue(node, key);
      row.append(cell);
    }
    row.addEventListener("click", (event) => {
      if (event.target instanceof Element && event.target.closest("td") === checkCell) {
        return;
      }
      event.preventDefault();
      selectionCallback(event, node);
    });
    return row;
  }, "buildTableRow");
  const buildSortHeader = /* @__PURE__ */ __name((column, content, list) => {
    const header = document.createElement("th");
    header.scope = "col";
    if (tableSortKey === column.key) {
      header.setAttribute("aria-sort", tableSortDesc ? "descending" : "ascending");
    }
    const button = document.createElement("button");
    button.type = "button";
    button.className = "fp-sort-btn btn btn-link p-0";
    button.textContent = column.label;
    button.addEventListener("click", () => {
      if (tableSortKey === column.key) {
        tableSortDesc = !tableSortDesc;
      } else {
        tableSortKey = column.key;
        tableSortDesc = false;
      }
      content.textContent = "";
      renderTableView(content, list);
    });
    header.append(button);
    return header;
  }, "buildSortHeader");
  const renderTableView = /* @__PURE__ */ __name((content, list) => {
    const view = document.createElement("div");
    view.className = "fp-tableview";
    const parentId = uniqueId("fp-tableview-");
    view.id = parentId;
    content.append(view);
    const table = document.createElement("table");
    table.className = "table table-sm";
    const tableHead = document.createElement("thead");
    const headRow = document.createElement("tr");
    headRow.append(buildSelectAllHeader(parentId));
    const columns = [
      { key: "displayname", label: preloadedString("name") },
      { key: "datemodified", label: preloadedString("lastmodified") },
      { key: "size", label: preloadedString("size") },
      { key: "mimetype", label: preloadedString("type") }
    ];
    for (const column of columns) {
      headRow.append(buildSortHeader(column, content, list));
    }
    tableHead.append(headRow);
    table.append(tableHead);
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
    const tableBody = document.createElement("tbody");
    for (const node of sorted) {
      tableBody.append(buildTableRow(node, parentId));
    }
    table.append(tableBody);
    view.append(table);
  }, "renderTableView");
  const viewFiles = /* @__PURE__ */ __name((action) => {
    root.classList.remove("fm-updating", "fm-noitems");
    const list = listOptions.list ?? [];
    for (const file of list) {
      if (!fileIsFolder(file) && file.status !== void 0 && file.status !== 0) {
        getString("storedfilecannotreadfile", "error", file.fullname).then((message) => Notification.addNotification({ message, type: "error" })).catch((error) => Notification.exception(error));
      }
    }
    if (list.length === 0 && viewMode !== 2) {
      root.classList.add("fm-noitems");
      if (action?.action === "delete") {
        root.querySelector(":scope .fp-btn-add a")?.focus();
      }
      return;
    }
    root.querySelector(".fp-btn-delete")?.classList.toggle("d-none", viewMode === 1 || viewMode === 2);
    const content = requireElement(root, ".fp-content");
    content.textContent = "";
    if (viewMode === 2) {
      renderTreeView(content, list);
    } else if (viewMode === 3) {
      renderTableView(content, list);
    } else {
      renderIconView(content, list);
    }
    if (action?.action === "updatefile" || action?.action === "setmainfile") {
      for (const name of content.querySelectorAll(".fp-filename")) {
        if (name.textContent === action.newfilename) {
          name.closest("a")?.focus();
        }
      }
    } else if (action?.action === "delete") {
      root.querySelector(":scope .fp-btn-delete a")?.focus();
    }
  }, "viewFiles");
  const render = /* @__PURE__ */ __name((action) => {
    printPath();
    viewFiles(action);
  }, "render");
  async function refresh(filepath, action) {
    currentPath = filepath ?? currentPath;
    try {
      const data = await request("list", { filepath: currentPath }, true);
      fileCount = data.filecount;
      listOptions = data;
      checkButtons();
      render(action);
      return data;
    } catch {
      return void 0;
    }
  }
  __name(refresh, "refresh");
  const getSelectedFiles = /* @__PURE__ */ __name(() => {
    const marked = root.querySelectorAll('[data-togglegroup][data-toggle="target"]:checked');
    const filenames = [];
    for (const item of marked) {
      const fileInfo = (listOptions.list ?? []).find((element) => item.dataset.fullname === element.fullname);
      if (fileInfo) {
        filenames.push({ filepath: fileInfo.filepath, filename: fileInfo.filename });
      }
    }
    return filenames;
  }, "getSelectedFiles");
  const printMessage = /* @__PURE__ */ __name((message, type) => {
    void Notification.addNotification({ message, type });
  }, "printMessage");
  const showConfirmDialog = /* @__PURE__ */ __name((dialog) => {
    const titleKey = dialog.titleKey ?? "confirm";
    const titleComponent = dialog.titleComponent ?? "moodle";
    const buttonKey = hasText(dialog.titleKey) ? "rename" : "yes";
    Notification.saveCancelPromise(
      getString(titleKey, titleComponent),
      dialog.message,
      getString(buttonKey, "moodle")
    ).then(() => {
      dialog.onConfirm();
      return void 0;
    }).catch(() => {
    });
  }, "showConfirmDialog");
  const downloadViaIframe = /* @__PURE__ */ __name((url) => {
    const iframe = document.createElement("iframe");
    iframe.style.visibility = "hidden";
    iframe.style.width = "1px";
    iframe.style.height = "1px";
    iframe.src = url;
    document.body.append(iframe);
  }, "downloadViaIframe");
  const getPreference = /* @__PURE__ */ __name((name) => userPreferences[name] ?? false, "getPreference");
  const setPreference = /* @__PURE__ */ __name((name, value) => {
    if (userPreferences[name] === value) {
      return;
    }
    void UserRepository.setUserPreference(`filemanager_${name}`, value);
    userPreferences[name] = value;
  }, "setPreference");
  const hasFolder = /* @__PURE__ */ __name((folderName) => (listOptions.list ?? []).some((element) => element.type === "folder" && element.fullname === folderName), "hasFolder");
  const getParentFolderName = /* @__PURE__ */ __name((node) => {
    const nodePath = node.filepath ?? "";
    if (node.type !== "folder" || nodePath.length < node.fullname.length + 1) {
      return nodePath;
    }
    const baseDirectory = nodePath.slice(0, nodePath.length - node.fullname.length - 1);
    const lastDirectory = nodePath.slice(nodePath.length - node.fullname.length - 2);
    if (lastDirectory === `/${node.fullname}/`) {
      return baseDirectory;
    }
    return nodePath;
  }, "getParentFolderName");
  const isValidFileType = /* @__PURE__ */ __name((fileExtension, acceptedTypes) => {
    if (!hasText(acceptedTypes)) {
      return true;
    }
    const lowerExtension = fileExtension.toLowerCase();
    const extension = lowerExtension.startsWith(".") ? lowerExtension : `.${lowerExtension}`;
    const accepted = acceptedTypes.toLowerCase().split(/\s+/u).filter(Boolean);
    return accepted.includes(extension);
  }, "isValidFileType");
  const isLicenseEnabled = /* @__PURE__ */ __name((license) => license.enabled === true || Number(license.enabled) === 1, "isLicenseEnabled");
  const populateLicensesSelect = /* @__PURE__ */ __name((selectElement, node) => {
    if (!selectElement) {
      return;
    }
    selectElement.textContent = "";
    let selectedLicense = filepickerOptions.defaultlicense;
    const recentLicense = getPreference("recentlicense");
    if (node) {
      selectedLicense = node.license;
    } else if (filepickerOptions.rememberuserlicensepref === true && recentLicense !== false) {
      selectedLicense = String(recentLicense);
    }
    for (const license of Object.values(filepickerOptions.licenses ?? [])) {
      if (!isLicenseEnabled(license) && license.shortname !== node?.license) {
        continue;
      }
      const option = document.createElement("option");
      option.selected = license.shortname === selectedLicense;
      option.value = license.shortname;
      option.textContent = license.fullname;
      selectElement.append(option);
    }
  }, "populateLicensesSelect");
  const checkRenameWarnings = /* @__PURE__ */ __name((body, node, modal, newFilename) => {
    let warnings = "";
    const originalParts = node.fullname.split(".");
    const originalExtension = originalParts.length > 1 ? originalParts.pop() ?? "" : "";
    const newParts = newFilename.split(".");
    const newExtension = newParts.length > 1 ? newParts.pop() ?? "" : "";
    const filetypesDescription = root.parentElement?.querySelector(".form-filetypes-descriptions");
    const acceptedTypes = filetypesDescription?.dataset.allAllowedExtensions ?? "";
    if (newExtension !== originalExtension) {
      if (newExtension === "") {
        warnings += `<li>${preloadedString("originalextensionremove", escapeHtml(originalExtension))}</li>`;
      } else if (isValidFileType(`.${newExtension}`, acceptedTypes)) {
        const stringVariables = {
          originalextension: escapeHtml(originalExtension),
          newextension: escapeHtml(newExtension)
        };
        showConfirmDialog({
          message: preloadedString("originalextensionchange", stringVariables),
          titleKey: "updatefileextensiontitle",
          titleComponent: "repository",
          onConfirm() {
            updateFile(body, node, modal, true);
          }
        });
        return true;
      } else {
        const stringVariables = {
          fileextension: escapeHtml(newExtension),
          acceptedfiletypes: filetypesDescription?.innerHTML ?? ""
        };
        printMessage(preloadedString("updateinvalidfiletype", stringVariables), "error");
        requireElement(body, ".fp-saveas input").value = node.fullname;
        return true;
      }
    }
    const referenceTotal = node.refcount ?? 0;
    if (referenceTotal > 0) {
      warnings += `<li>${preloadedString("aliaseschange", referenceTotal)}</li>`;
    }
    if (warnings.length > 0) {
      const confirmMessage = preloadedString("confirmrenamefile", referenceTotal);
      const message = `<p>${confirmMessage}</p><ul class="px-5">${warnings}</ul>`;
      showConfirmDialog({
        message,
        onConfirm() {
          updateFile(body, node, modal, true);
        }
      });
      return true;
    }
    return false;
  }, "checkRenameWarnings");
  const resolveFolderUpdate = /* @__PURE__ */ __name((body, node, modal, confirmed, newFilename, targetPath, changed) => {
    if (newFilename === "") {
      printMessage(preloadedString("entername"), "error");
      return "handled";
    }
    if (!changed) {
      return void 0;
    }
    if (!confirmed) {
      showConfirmDialog({
        message: preloadedString("confirmrenamefolder"),
        onConfirm() {
          updateFile(body, node, modal, true);
        }
      });
      modal.hide();
      return "handled";
    }
    return {
      action: "updatedir",
      params: { filepath: node.filepath ?? "", newdirname: newFilename, newfilepath: targetPath }
    };
  }, "resolveFolderUpdate");
  const resolveFileUpdate = /* @__PURE__ */ __name((body, node, modal, confirmed, change) => {
    const { newFilename, targetPath, changed, otherChanged, newLicense, newAuthor } = change;
    if (newFilename === "") {
      printMessage(preloadedString("enternewname"), "error");
      return "handled";
    }
    const maxFilenameLength = options.maxfilenamelength ?? 0;
    if (maxFilenameLength > 0 && [...newFilename].length > maxFilenameLength) {
      void Notification.alert(
        getString("filenametoolongtitle", "repository"),
        preloadedString("filenametoolong", maxFilenameLength),
        getString("ok", "moodle")
      );
      return "handled";
    }
    if (changed && !confirmed && checkRenameWarnings(body, node, modal, newFilename)) {
      return "handled";
    }
    if (!(changed || otherChanged)) {
      return void 0;
    }
    return {
      action: "updatefile",
      params: {
        filepath: node.filepath ?? "",
        filename: node.fullname,
        newfilename: newFilename,
        newfilepath: targetPath,
        newlicense: newLicense,
        newauthor: newAuthor
      }
    };
  }, "resolveFileUpdate");
  const selectedValue = /* @__PURE__ */ __name((select) => select.options[select.selectedIndex]?.value ?? "", "selectedValue");
  const updateFile = /* @__PURE__ */ __name((body, node, modal, confirmed = false) => {
    const selectRoot = body.querySelector(".fp-select") ?? body;
    const newFilename = requireElement(body, ".fp-saveas input").value.trim();
    const filenameChanged = Boolean(newFilename) && newFilename !== node.fullname;
    const targetPath = selectedValue(requireElement(body, ".fp-path select"));
    const filepathChanged = targetPath !== getParentFolderName(node);
    const newAuthor = requireElement(body, ".fp-author input").value.trim();
    const authorChanged = newAuthor !== (node.author ?? "").trim();
    const newLicense = selectedValue(requireElement(body, ".fp-license select"));
    const licenseChanged = newLicense !== node.license;
    const changed = filenameChanged || filepathChanged;
    const result = node.type === "folder" ? resolveFolderUpdate(body, node, modal, confirmed, newFilename, targetPath, changed) : resolveFileUpdate(body, node, modal, confirmed, {
      newFilename,
      targetPath,
      changed,
      otherChanged: licenseChanged || authorChanged,
      newLicense,
      newAuthor
    });
    if (result === "handled") {
      return;
    }
    if (!result) {
      modal.hide();
      return;
    }
    selectRoot.classList.add("loading");
    request(result.action, result.params).then((data) => {
      modal.hide();
      void refresh(data.filepath ?? "/", { action: result.action, newfilename: newFilename });
      FormChangeChecker.markFormChangedFromNode(root);
      return data;
    }).catch(() => {
      selectRoot.classList.remove("loading");
    });
  }, "updateFile");
  const setupDeleteButton = /* @__PURE__ */ __name((button, node, modal) => {
    button.addEventListener("click", (event) => {
      event.preventDefault();
      const parameters = { filepath: node.filepath ?? "" };
      let message;
      if (node.type === "folder") {
        parameters.filename = ".";
        message = preloadedString("confirmdeletefolder");
      } else {
        parameters.filename = node.fullname;
        message = hasCount(node.refcount) ? preloadedString("confirmdeletefilewithhref", node.refcount) : preloadedString("confirmdeletefile");
      }
      modal.hide();
      showConfirmDialog({
        message,
        onConfirm() {
          request("delete", parameters).then((data) => {
            fileCount--;
            void refresh(data.filepath, { action: "delete" });
            FormChangeChecker.markFormChangedFromNode(root);
            void FormEvent.notifyUploadChanged(root.id);
            return data;
          }).catch(() => {
          });
        }
      });
    });
  }, "setupDeleteButton");
  const setupRequestButton = /* @__PURE__ */ __name((button, selectRoot, modal, buildRequest, afterRequest = (data) => ({ path: data.filepath })) => {
    button?.addEventListener("click", (event) => {
      event.preventDefault();
      const requestDetails = buildRequest();
      if (!requestDetails) {
        return;
      }
      selectRoot.classList.add("loading");
      request(requestDetails.action, requestDetails.params).then((data) => {
        modal.hide();
        const { path, focus } = afterRequest(data);
        void refresh(path, focus);
        return data;
      }).catch(() => {
        selectRoot.classList.remove("loading");
      });
    });
  }, "setupRequestButton");
  const setupSelectButtons = /* @__PURE__ */ __name((body, node, modal) => {
    const selectRoot = body.querySelector(".fp-select") ?? body;
    body.querySelector(".fp-file-update")?.addEventListener("click", (event) => {
      event.preventDefault();
      updateFile(body, node, modal);
    });
    for (const input of body.querySelectorAll(":scope form input")) {
      input.addEventListener("keydown", (event) => {
        if (event.key !== "Enter") {
          return;
        }
        event.preventDefault();
        updateFile(body, node, modal);
      });
    }
    body.querySelector(".fp-file-download")?.addEventListener("click", (event) => {
      event.preventDefault();
      if (node.type !== "folder" && hasText(node.url)) {
        downloadViaIframe(node.url);
      }
    });
    const deletionButton = body.querySelector(".fp-file-delete");
    if (deletionButton) {
      setupDeleteButton(deletionButton, node, modal);
    }
    setupRequestButton(
      body.querySelector(".fp-file-zip"),
      selectRoot,
      modal,
      () => node.type === "folder" ? { action: "zip", params: { filepath: node.filepath ?? "", filename: "." } } : void 0
    );
    setupRequestButton(
      body.querySelector(".fp-file-unzip"),
      selectRoot,
      modal,
      () => node.type === "zip" ? {
        action: "unzip",
        params: {
          filepath: node.filepath ?? "",
          filename: node.fullname,
          // FILE_AREA_MAX_BYTES_UNLIMITED is -1.
          areamaxbytes: areaMaxBytes ?? -1
        }
      } : void 0
    );
    setupRequestButton(
      body.querySelector(".fp-file-setmain"),
      selectRoot,
      modal,
      () => !enableMainFile || node.type === "folder" ? void 0 : { action: "setmainfile", params: { filepath: node.filepath ?? "", filename: node.fullname } },
      () => ({ path: node.filepath, focus: { action: "setmainfile", newfilename: node.fullname } })
    );
    for (const button of body.querySelectorAll(".fp-file-cancel")) {
      button.addEventListener("click", (event) => {
        event.preventDefault();
        modal.hide();
      });
    }
  }, "setupSelectButtons");
  let selectModalPromise;
  const prepareSelectFileLayout = /* @__PURE__ */ __name((body, node) => {
    const selectRoot = body.querySelector(".fp-select") ?? body;
    selectRoot.classList.remove("fp-folder", "fp-file", "fp-zip", "fp-cansetmain", "loading");
    if (node.type === "folder" || node.type === "zip") {
      selectRoot.classList.add(`fp-${node.type}`);
    } else {
      selectRoot.classList.add("fp-file");
    }
    if (enableMainFile && node.sortorder !== 1 && node.type === "file") {
      selectRoot.classList.add("fp-cansetmain");
    }
    for (const group of body.querySelectorAll(".fp-saveas, .fp-path, .fp-author, .fp-license")) {
      const label = group.querySelector("label");
      const field = group.querySelector("input, select");
      if (label && field) {
        if (field.id === "") {
          field.id = uniqueId("fm-field-");
        }
        label.setAttribute("for", field.id);
      }
    }
  }, "prepareSelectFileLayout");
  const populateSelectFileFields = /* @__PURE__ */ __name((body, node) => {
    requireElement(body, ".fp-saveas input").value = node.fullname;
    const authorInput = requireElement(body, ".fp-author input");
    authorInput.value = node.author ?? "";
    const licenseSelect = body.querySelector(":scope .fp-license select");
    populateLicensesSelect(licenseSelect, node);
    const pathSelect = requireElement(body, ".fp-path select");
    pathSelect.textContent = "";
    const parentFolder = getParentFolderName(node);
    for (const path of availablePaths) {
      const option = document.createElement("option");
      option.value = path;
      option.textContent = path;
      if (path === parentFolder) {
        option.selected = true;
      }
      pathSelect.append(option);
    }
    const disable = node.type === "folder";
    authorInput.disabled = disable;
    if (licenseSelect) {
      licenseSelect.disabled = disable;
    }
  }, "populateSelectFileFields");
  const populateSelectFileStaticInfo = /* @__PURE__ */ __name((body, node) => {
    for (const attribute of ["datemodified", "datecreated", "size", "dimensions", "original", "reflist"]) {
      const element = body.querySelector(`.fp-${attribute}`);
      if (!element) {
        continue;
      }
      const raw = firstValue(node, [`${attribute}_f`, attribute]);
      element.classList.toggle("fp-unknown", raw === "");
      const valueElement = element.querySelector(".fp-value");
      if (valueElement) {
        if (attribute === "reflist") {
          valueElement.innerHTML = raw;
        } else {
          valueElement.textContent = raw;
        }
      }
    }
    const thumbnail = body.querySelector(".fp-thumbnail");
    if (thumbnail) {
      thumbnail.textContent = "";
      const image = document.createElement("img");
      image.src = node.realthumbnail ?? node.thumbnail ?? "";
      image.style.maxHeight = `${node.thumbnail_height ?? 90}px`;
      image.style.maxWidth = `${node.thumbnail_width ?? 90}px`;
      image.alt = "";
      thumbnail.append(image);
    }
    const referenceCount = body.querySelector(".fp-refcount");
    if (referenceCount) {
      referenceCount.textContent = hasCount(node.refcount) ? preloadedString("referencesexist", node.refcount) : "";
    }
  }, "populateSelectFileStaticInfo");
  const fetchSelectFileOriginal = /* @__PURE__ */ __name((body, node) => {
    if (node.isref !== true || hasText(node.original)) {
      return;
    }
    const originalElement = body.querySelector(".fp-original");
    originalElement?.classList.remove("fp-unknown");
    originalElement?.classList.add("fp-loading");
    request("getoriginal", { filepath: node.filepath ?? "", filename: node.fullname }).then((data) => {
      if (originalElement) {
        originalElement.classList.remove("fp-loading");
        const value = originalElement.querySelector(".fp-value");
        if (hasText(data.original)) {
          node.original = data.original;
          if (value) {
            value.textContent = data.original;
          }
        } else if (value) {
          value.textContent = preloadedString("unknownsource");
        }
      }
      return data;
    }).catch(() => {
    });
  }, "fetchSelectFileOriginal");
  const fetchSelectFileReferences = /* @__PURE__ */ __name((body, node) => {
    if (!hasCount(node.refcount) || hasText(node.reflist)) {
      return;
    }
    const referenceList = body.querySelector(".fp-reflist");
    referenceList?.classList.remove("fp-unknown");
    referenceList?.classList.add("fp-loading");
    request("getreferences", { filepath: node.filepath ?? "", filename: node.fullname }).then((data) => {
      if (referenceList) {
        referenceList.classList.remove("fp-loading");
        const value = referenceList.querySelector(".fp-value");
        if (value) {
          value.innerHTML = data.references ? data.references.map((reference) => `<li>${escapeHtml(reference)}</li>`).join("") : "";
        }
      }
      return data;
    }).catch(() => {
    });
  }, "fetchSelectFileReferences");
  const enhanceSelectFilePopovers = /* @__PURE__ */ __name((body) => {
    import("bootstrap").then(({ Popover }) => {
      for (const element of body.querySelectorAll('[data-bs-toggle="popover"]')) {
        Popover.getOrCreateInstance(element);
      }
      return void 0;
    }).catch(() => {
    });
  }, "enhanceSelectFilePopovers");
  async function selectFile(node) {
    if (isDisabled()) {
      return;
    }
    const pending = new Pending("core_form/filemanager:selectfile");
    selectModalPromise ??= Modal.create({ large: true });
    const modal = await selectModalPromise;
    modal.setTitle(preloadedString("edita", node.fullname));
    modal.setBody(templates.fileselectlayout);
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
  __name(selectFile, "selectFile");
  let mkdirOpening = false;
  const wireMkdirModal = /* @__PURE__ */ __name((mkdirModal) => {
    const dialog = mkdirModal.getBody()[0];
    const input = requireElement(dialog, "input");
    const label = dialog.querySelector("label");
    const newFolderButton = dialog.querySelector(".fp-dlg-butcreate");
    const inputId = uniqueId("fm-newname-");
    input.id = inputId;
    label?.setAttribute("for", inputId);
    const validate = /* @__PURE__ */ __name(() => {
      const valid = input.value.length > 0;
      if (newFolderButton) {
        newFolderButton.disabled = !valid;
      }
      return valid;
    }, "validate");
    const performAction = /* @__PURE__ */ __name(() => {
      const folderName = input.value;
      if (folderName === "") {
        mkdirModal.destroy();
        return;
      }
      request("mkdir", { filepath: currentPath, newdirname: folderName }).then((data) => {
        mkdirModal.destroy();
        void refresh(data.filepath);
        FormChangeChecker.markFormChangedFromNode(root);
        return data;
      }).catch(() => {
      });
    }, "performAction");
    newFolderButton?.addEventListener("click", (event) => {
      event.preventDefault();
      performAction();
    });
    input.addEventListener("keydown", (event) => {
      if (!(validate() && event.key === "Enter")) {
        return;
      }
      event.preventDefault();
      performAction();
    });
    input.addEventListener("keyup", () => {
      validate();
    });
    input.addEventListener("change", () => {
      validate();
    });
    for (const button of dialog.querySelectorAll(".fp-dlg-butcancel")) {
      button.addEventListener("click", (event) => {
        event.preventDefault();
        mkdirModal.destroy();
      });
    }
  }, "wireMkdirModal");
  const openMkdirDialog = /* @__PURE__ */ __name(async () => {
    if (isDisabled()) {
      return;
    }
    const pending = new Pending("core_form/filemanager:mkdir");
    if (mkdirOpening) {
      pending.resolve();
      return;
    }
    mkdirOpening = true;
    let mkdirModal;
    try {
      mkdirModal = await Modal.create({ body: templates.mkdir, removeOnClose: true });
    } finally {
      mkdirOpening = false;
    }
    wireMkdirModal(mkdirModal);
    const dialog = mkdirModal.getBody()[0];
    const input = requireElement(dialog, "input");
    const newFolderButton = dialog.querySelector(".fp-dlg-butcreate");
    let folderName = preloadedString("newfolder");
    while (hasFolder(folderName)) {
      folderName = incrementFilename(folderName, true);
    }
    input.value = folderName;
    if (input.value.length > 0 && newFolderButton) {
      newFolderButton.disabled = false;
    }
    for (const element of dialog.querySelectorAll(".fp-dlg-curpath")) {
      element.textContent = currentPath;
    }
    mkdirModal.show();
    mkdirModal.getRoot().one(ModalEvents.shown, () => {
      input.focus();
      input.select();
    });
    pending.resolve();
  }, "openMkdirDialog");
  const filepickerCallback = /* @__PURE__ */ __name(() => {
    fileCount++;
    checkButtons();
    void refresh(currentPath);
    FormChangeChecker.markFormChangedFromNode(root);
    void FormEvent.notifyUploadChanged(root.id);
  }, "filepickerCallback");
  const showProgress = /* @__PURE__ */ __name(() => {
    root.classList.add("fpupload-inprogress");
  }, "showProgress");
  const hideProgress = /* @__PURE__ */ __name(() => {
    if (progressBars.size === 0) {
      root.classList.remove("fpupload-inprogress");
    }
  }, "hideProgress");
  const clearProgress = /* @__PURE__ */ __name(() => {
    for (const progressBar of progressBars.values()) {
      progressBar.progressOuter.remove();
    }
    progressBars.clear();
  }, "clearProgress");
  const startProgress = /* @__PURE__ */ __name((name) => {
    if (progressBars.has(name)) {
      return;
    }
    let displayFileName = name;
    if (displayFileName.length > 50) {
      displayFileName = `${displayFileName.slice(0, 49)}\u2026`;
    }
    const progressOuter = document.createElement("div");
    progressOuter.textContent = displayFileName;
    const progress = document.createElement("div");
    progress.className = "progress";
    const progressInner = document.createElement("div");
    progressInner.className = "progress-bar";
    progressInner.setAttribute("role", "progressbar");
    progressInner.setAttribute("aria-valuenow", "0");
    progressInner.setAttribute("aria-valuemin", "0");
    progressInner.setAttribute("aria-valuemax", "100");
    const progressInnerText = document.createElement("span");
    progressInnerText.className = "visually-hidden";
    progressInner.append(progressInnerText);
    progress.append(progressInner);
    progressOuter.append(progress);
    const progressContainer = root.querySelector(".fpupload-progressbars");
    if (progressContainer) {
      progressContainer.textContent = "";
      progressContainer.append(progressOuter);
    }
    progressBars.set(name, { progressOuter, progressInner, progressInnerText });
  }, "startProgress");
  const updateProgress = /* @__PURE__ */ __name((name, percent) => {
    startProgress(name);
    const progressBar = progressBars.get(name);
    if (!progressBar) {
      return;
    }
    progressBar.progressInner.style.width = `${percent}%`;
    progressBar.progressInner.setAttribute("aria-valuenow", String(percent));
    progressBar.progressInnerText.textContent = `${percent}% ${preloadedString("complete")}`;
  }, "updateProgress");
  const startUpload = /* @__PURE__ */ __name(() => {
    clearProgress();
    showProgress();
    void FormEvent.notifyUploadStarted(root.id);
    const pickerButton = root.querySelector(":scope .fp-btn-add a");
    if (pickerButton) {
      pickerButton.style.display = "none";
    }
  }, "startUpload");
  const uploadFinished = /* @__PURE__ */ __name(() => {
    clearProgress();
    hideProgress();
    void FormEvent.notifyUploadCompleted(root.id);
    const pickerButton = root.querySelector(":scope .fp-btn-add a");
    if (pickerButton) {
      pickerButton.style.display = "";
    }
  }, "uploadFinished");
  const manager = {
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
      get: /* @__PURE__ */ __name((attribute) => attribute === "id" ? root.id : root.getAttribute(attribute), "get")
    },
    refresh,
    startUpload,
    uploadFinished,
    startProgress,
    updateProgress,
    showProgress,
    hideProgress,
    clearProgress
  };
  const showFilePicker = /* @__PURE__ */ __name((event) => {
    event.preventDefault();
    if (isDisabled()) {
      return;
    }
    const pickerOptions = filepickerOptions;
    pickerOptions.formcallback = filepickerCallback;
    pickerOptions.magicscope = manager;
    pickerOptions.savepath = currentPath;
    pickerOptions.previousActiveElement = event.target instanceof Element ? event.target.closest("a") : null;
    YUI().use("core_filepicker", (Y) => {
      M.core_filepicker.show(Y, pickerOptions);
    });
  }, "showFilePicker");
  const updateViewModeButtons = /* @__PURE__ */ __name(() => {
    const selectors = { 1: ".fp-vb-icons", 2: ".fp-vb-tree", 3: ".fp-vb-details" };
    for (const button of root.querySelectorAll(".fp-vb-icons, .fp-vb-tree, .fp-vb-details")) {
      button.classList.remove("checked");
      button.setAttribute("aria-pressed", "false");
    }
    const active = root.querySelector(selectors[viewMode]);
    if (active) {
      active.classList.add("checked");
      active.setAttribute("aria-pressed", "true");
    }
  }, "updateViewModeButtons");
  const setupDownloadButton = /* @__PURE__ */ __name((downloadButton) => {
    downloadButton.addEventListener("click", (event) => {
      event.preventDefault();
      if (isDisabled()) {
        return;
      }
      const spinner = root.querySelector(".fp-img-downloading");
      if (spinner?.style.display === "inline") {
        return;
      }
      if (spinner) {
        spinner.style.display = "inline";
      }
      const filenames = getSelectedFiles();
      request(
        "downloadselected",
        { selected: JSON.stringify(filenames) }
      ).then((data) => {
        if (spinner) {
          spinner.style.display = "none";
        }
        if (data) {
          void refresh(data.filepath);
          downloadViaIframe(data.fileurl);
        } else {
          printMessage(preloadedString("draftareanofiles"), "error");
        }
        return data;
      }).catch(() => {
        if (spinner) {
          spinner.style.display = "none";
        }
      });
    });
  }, "setupDownloadButton");
  const setupBulkDeleteButton = /* @__PURE__ */ __name((deletionButton) => {
    deletionButton.addEventListener("click", (event) => {
      event.preventDefault();
      const filenames = getSelectedFiles();
      if (filenames.length === 0) {
        printMessage(preloadedString("nofilesselected"), "error");
        return;
      }
      showConfirmDialog({
        message: preloadedString("confirmdeleteselectedfile", filenames.length),
        onConfirm() {
          request("deleteselected", { selected: JSON.stringify(filenames) }).then((data) => {
            fileCount -= filenames.length;
            if (Array.isArray(data) && data.length > 0) {
              void refresh(data[0], { action: "delete" });
            }
            FormChangeChecker.markFormChangedFromNode(root);
            void FormEvent.notifyUploadChanged(root.id);
            return data;
          }).catch(() => {
          });
        }
      });
    });
  }, "setupBulkDeleteButton");
  const setupViewModeButton = /* @__PURE__ */ __name((button) => {
    button.addEventListener("click", (event) => {
      event.preventDefault();
      const viewBar = root.querySelector(".fp-viewbar");
      if (isDisabled() || viewBar?.classList.contains("disabled")) {
        return;
      }
      if (button.classList.contains("fp-vb-tree")) {
        viewMode = 2;
      } else if (button.classList.contains("fp-vb-details")) {
        viewMode = 3;
      } else {
        viewMode = 1;
      }
      updateViewModeButtons();
      render();
      const content = root.querySelector(".fp-content");
      if (content) {
        content.setAttribute("tabindex", "0");
        content.focus();
      }
      setPreference("recentviewmode", viewMode);
    });
  }, "setupViewModeButton");
  const setupButtons = /* @__PURE__ */ __name(() => {
    root.querySelector(".fp-btn-add")?.addEventListener("click", showFilePicker);
    root.querySelector(".dndupload-arrow")?.addEventListener("click", showFilePicker);
    if (options.subdirs) {
      root.querySelector(".fp-btn-mkdir")?.addEventListener("click", (event) => {
        event.preventDefault();
        void openMkdirDialog();
      });
    } else {
      root.classList.add("fm-nomkdir");
    }
    const downloadButton = root.querySelector(".fp-btn-download");
    if (downloadButton) {
      setupDownloadButton(downloadButton);
    }
    const deletionButton = root.querySelector(".fp-btn-delete");
    if (deletionButton) {
      setupBulkDeleteButton(deletionButton);
    }
    for (const button of root.querySelectorAll(".fp-vb-icons, .fp-vb-tree, .fp-vb-details")) {
      setupViewModeButton(button);
    }
  }, "setupButtons");
  root.classList.remove("fm-loading");
  root.classList.add("fm-loaded");
  const recentViewMode = Number(getPreference("recentviewmode"));
  viewMode = recentViewMode === 2 || recentViewMode === 3 ? recentViewMode : 1;
  updateViewModeButtons();
  setupButtons();
  void refresh(currentPath);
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
    contextid: options.context ? options.context.id : 0
  };
  YUI().use("core_filepicker", "core_dndupload", (Y) => {
    M.form_dndupload.init(Y, dndOptions);
  });
}, "init");
export {
  init
};
//# sourceMappingURL=filemanager.dev.js.map
