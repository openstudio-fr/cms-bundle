/*
 * Content screen of the Thelia CMS back office.
 *
 * Two jobs, both progressive enhancement: the forms that ask the generator
 * to write are posted in the background, the progress of the call is shown
 * as it runs instead of a blank half minute, and the screen is drawn again
 * in place when the call ends, so the editor keeps their scroll and their
 * open panels; and the notices over the stage can be closed and dismiss
 * themselves.
 *
 * A plain script rather than a Stimulus controller: a module cannot register
 * a controller in the application of the theme.
 */
(function () {
    "use strict";

    var first = document.querySelector("[data-cms-content]");

    if (!first) {
        return;
    }

    var labels = JSON.parse(first.getAttribute("data-cms-content-labels") || "{}");
    var running = false;
    // Set when a section is added: the preview drawn next is scrolled to the
    // last section, the one just added, rather than left at the top.
    var revealLast = false;
    // Set when the screen is drawn again: where the preview stood, so the
    // preview drawn next shows the same place rather than the top of the page.
    var keptPosition = null;
    // Set while a text of the preview is edited where it stands: tells
    // whether what is typed there differs from the text it started from.
    var inlineChanged = null;
    // The tab of the panel the editor last opened: the screen drawn again
    // opens on it rather than on the one the server picked.
    var openedTab = null;
    // Set when the input of the thread was sent: the screen drawn next shows
    // the new turn at the foot of the thread.
    var threadSent = false;

    // The colour of the back office, for what the screen writes into the
    // preview: the theme of the site has its own.
    function accent() {
        return getComputedStyle(document.documentElement).getPropertyValue("--bs-primary").trim() || "#0d6efd";
    }

    /* ---- Notices --------------------------------------------------- */

    // Shown and closed by toasts.js, loaded before this script, shared with
    // the pages of a component; the help of a field is section-form.js's.
    function arm(toast) {
        if (window.CmsToasts) {
            window.CmsToasts.arm(toast);
        }
    }

    function notify(type, message) {
        var root = document.querySelector("[data-cms-content]");
        var container = root.querySelector(".cms-toasts");

        if (!container) {
            container = document.createElement("div");
            container.className = "cms-toasts";
            root.appendChild(container);
        }

        var toast = document.createElement("div");
        toast.className = "cms-toast cms-toast--" + type;
        toast.setAttribute("role", type === "danger" ? "alert" : "status");
        toast.setAttribute("data-cms-toast-permanent-value", type === "danger" ? "true" : "false");

        var icon = document.createElement("i");
        icon.className = "bi cms-toast__icon " + (type === "danger" ? "bi-exclamation-octagon-fill" : "bi-info-circle-fill");
        icon.setAttribute("aria-hidden", "true");

        var text = document.createElement("p");
        text.className = "cms-toast__message";
        text.textContent = message;

        var close = document.createElement("button");
        close.type = "button";
        close.className = "cms-toast__close";
        close.setAttribute("aria-label", labels.close || "Close");
        close.textContent = "×";

        toast.append(icon, text, close);
        container.appendChild(toast);
        requestAnimationFrame(function () { arm(toast); });
    }

    /**
     * The draft version of the screen on show. Every form that writes the
     * draft posts it; the server refuses a write made on an older one.
     */
    function draftVersion() {
        var screen = document.querySelector("[data-cms-content]");

        return screen ? screen.getAttribute("data-cms-draft-version") || "" : "";
    }

    // Forms outside the swapped region (header, undo and redo) would keep
    // posting the version they were drawn with and be refused.
    function syncDraftVersion(screen) {
        var version = screen.getAttribute("data-cms-draft-version");

        if (version === null) {
            return;
        }

        document.querySelectorAll("input[name=draft_version]").forEach(function (input) {
            input.value = version;
        });
    }

    // The danger message of a screen the server refused a write with (409).
    function conflictMessage(html) {
        var flash = new DOMParser().parseFromString(html, "text/html").querySelector(".cms-toast--danger .cms-toast__message p");

        return flash && flash.textContent ? flash.textContent : labels.failed.replace("%status%", "409");
    }

    /**
     * Puts the screen the server answered in place of the one on show, with
     * what the reader had: the panels they opened, the scroll of the side
     * panel. The outcome of the call takes the focus, so it is read out.
     */
    function swap(html, target) {
        var next = new DOMParser().parseFromString(html, "text/html").querySelector("[data-cms-content]");
        var current = document.querySelector("[data-cms-content]");

        if (!next || !current) {
            throw new Error("no screen in the answer");
        }

        // The frame is drawn again with the screen and loads at the top: what
        // it showed is read now, and given back once the new one has loaded.
        // A section just added is shown by revealLastSection() instead.
        keptPosition = revealLast ? null : previewPosition(current, target);

        var opened = [];
        current.querySelectorAll("details[open]").forEach(function (panel) {
            opened.push(panelKey(panel));
        });
        var side = current.querySelector("[data-cms-panel-body]") || current.querySelector(".cms-content__panel");
        var scrolled = side ? side.scrollTop : 0;
        // What the editor is writing in the thread stays: what was sent left
        // the input as it was sent.
        var writing = current.cmsThreadInput ? current.cmsThreadInput.read() : null;

        applyPreviewChoices(next);

        // Fields typed and not saved stay through a change made elsewhere on
        // the screen; the values they are compared with are the new ones.
        var typedFields = current.querySelector("form[data-cms-fields]");
        var nextFields = next.querySelector("form[data-cms-fields]");

        if (nextFields && fieldsChanged(typedFields)) {
            nextFields.cmsBaseline = fieldsState(nextFields);
            typedFields.querySelectorAll("input:not([type=hidden]), select, textarea").forEach(function (input) {
                var same = nextFields.elements[input.name];

                if (same && input.type === "checkbox") {
                    same.checked = input.checked;
                } else if (same) {
                    same.value = input.value;
                }
            });
        }

        current.replaceWith(next);
        syncDraftVersion(next);
        running = false;
        inlineChanged = null;
        enhance(next);

        if (writing && next.cmsThreadInput) {
            next.cmsThreadInput.write(writing);
        }

        next.querySelectorAll("details").forEach(function (panel) {
            if (opened.indexOf(panelKey(panel)) !== -1) {
                panel.open = true;
            }
        });
        side = next.querySelector("[data-cms-panel-body]") || next.querySelector(".cms-content__panel");

        if (side) {
            side.scrollTop = threadSent ? side.scrollHeight : scrolled;
        }

        threadSent = false;

        var outcome = next.querySelector(".cms-toast");

        if (outcome) {
            outcome.setAttribute("tabindex", "-1");
        }

        // The caret is not taken from an editor in the middle of a sentence.
        if (writing && writing.focused && writing.text !== "" && next.cmsThreadInput) {
            next.cmsThreadInput.focus(writing);
        } else if (outcome) {
            outcome.focus();
        }
    }

    function frameDocument(frame) {
        try {
            var inner = frame && frame.contentDocument;

            return inner && inner.body && inner.defaultView ? inner : null;
        } catch (error) {
            return null;
        }
    }

    /**
     * Where the preview of `root` stands: the sections on show, each with its
     * distance to the top of the frame, the one the call is about first, and
     * the scroll of the frame for when none of them is drawn again. A section
     * out of sight is not one to keep in place: the call then keeps what the
     * reader was looking at.
     */
    function previewPosition(root, target) {
        var inner = frameDocument(root.querySelector("[data-cms-frame]"));

        if (!inner) {
            return null;
        }

        var height = inner.defaultView.innerHeight;
        var anchors = [];

        inner.querySelectorAll("[data-cms-section]").forEach(function (section) {
            var box = section.getBoundingClientRect();

            if (box.bottom <= 0 || box.top >= height) {
                return;
            }

            var anchor = { id: section.getAttribute("data-cms-section"), top: box.top };

            if (anchor.id === target) {
                anchors.unshift(anchor);
            } else {
                anchors.push(anchor);
            }
        });

        return { anchors: anchors, scroll: inner.defaultView.scrollY };
    }

    /**
     * Scrolls the preview so that the first section of `position` still drawn
     * stands where it stood: a section changed by hand keeps its top under
     * the eye, whatever its new height, and a section removed hands over to
     * the next one on show.
     *
     * The page of the theme moves once scrolled (a header that shrinks when
     * it sticks, an image that loads): the section is put back in place each
     * time the page changes size for a moment, until the reader scrolls.
     */
    function restorePreviewPosition(frame, position) {
        var inner = frameDocument(frame);

        if (!inner) {
            return;
        }

        var view = inner.defaultView;
        var anchor = null;
        var section = null;

        for (var index = 0; index < position.anchors.length && !section; index++) {
            anchor = position.anchors[index];
            section = inner.querySelector('[data-cms-section="' + CSS.escape(anchor.id) + '"]');
        }

        if (!section) {
            view.scrollTo({ top: position.scroll, behavior: "instant" });

            return;
        }

        function place() {
            view.scrollTo({ top: view.scrollY + section.getBoundingClientRect().top - anchor.top, behavior: "instant" });
        }

        place();

        if (!view.ResizeObserver) {
            return;
        }

        var watcher = new view.ResizeObserver(place);
        var events = ["wheel", "touchstart", "keydown", "mousedown"];

        function stop() {
            watcher.disconnect();
            events.forEach(function (name) { view.removeEventListener(name, stop); });
        }

        watcher.observe(inner.body);
        events.forEach(function (name) { view.addEventListener(name, stop, { passive: true }); });
        view.setTimeout(stop, 1500);
    }

    // A panel is told apart by its section and its rank in it, which a
    // section kept by the call keeps too.
    function panelKey(panel) {
        var item = panel.closest("[data-section]");

        return item
            ? item.getAttribute("data-section") + ":" + Array.prototype.indexOf.call(item.querySelectorAll("details"), panel)
            : "";
    }

    /**
     * Draws the screen again from what the server answers for `url`: the
     * outcome of the call, the new sections, the history. The address bar
     * keeps the address of the screen, so a reload by hand does not show the
     * outcome a second time. When the answer cannot be read, the browser
     * goes there instead, which is what the screen does without its script.
     */
    function refresh(url) {
        fetch(url, {
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" }
        }).then(function (response) {
            if (!response.ok) {
                throw new Error(String(response.status));
            }

            return response.text();
        }).then(swap).catch(function () {
            window.location.assign(url);
        });
    }

    /* ---- Unsent input ---------------------------------------------- */

    // What the forms of a dialog hold, read the same way each time: every
    // entry in order, a file by its name and size. The rich-text editor
    // writes its text back to its textarea as it changes, so it is read too.
    function formState(dialog) {
        var parts = [];

        dialog.querySelectorAll("form:not([method=dialog])").forEach(function (form) {
            new FormData(form).forEach(function (value, name) {
                parts.push([name, typeof value === "string" ? value : value.name + ":" + value.size]);
            });
        });

        return JSON.stringify(parts);
    }

    // Read when the dialog opens, once its editor is mounted: what it held
    // before the editor typed anything.
    function remember(dialog) {
        if (dialog.cmsBaseline === undefined) {
            dialog.cmsBaseline = formState(dialog);
        }
    }

    // A form being sent is no longer unsent.
    function changed(dialog) {
        return dialog.cmsBaseline !== undefined && !dialog.cmsSent && formState(dialog) !== dialog.cmsBaseline;
    }

    function fieldsState(form) {
        return JSON.stringify(Array.from(new FormData(form).entries()));
    }

    // The fields of the template, typed and not saved yet.
    function fieldsChanged(form) {
        return !!form && form.cmsBaseline !== undefined && !form.cmsSent && fieldsState(form) !== form.cmsBaseline;
    }

    function unsent() {
        if (inlineChanged && inlineChanged()) {
            return true;
        }

        if (fieldsChanged(document.querySelector("[data-cms-content] form[data-cms-fields]"))) {
            return true;
        }

        return Array.prototype.some.call(document.querySelectorAll("[data-cms-content] dialog.cms-content__edit"), changed);
    }

    // A dialog whose form was changed is closed only when the editor says
    // so; the screen is then drawn again from the draft, so the form shows
    // what is saved, not what was typed and dropped.
    function closeGuarded(dialog) {
        if (!changed(dialog)) {
            dialog.close();

            return;
        }

        if (!window.confirm(labels.discard)) {
            return;
        }

        dialog.close();
        refresh(window.location.href);
    }

    /**
     * Reads a stream of server-sent events and calls back for each one.
     * Written by hand: EventSource only sends GET requests, and the call is
     * a POST carrying the brief and the token.
     */
    function readEvents(response, onEvent) {
        var reader = response.body.getReader();
        var decoder = new TextDecoder();
        var buffer = "";

        function handle(chunk) {
            var lines = chunk.split("\n");
            var name = "message";
            var data = "";

            lines.forEach(function (line) {
                if (line.indexOf("event:") === 0) {
                    name = line.slice(6).trim();
                } else if (line.indexOf("data:") === 0) {
                    data += line.slice(5).trim();
                }
            });

            if (data !== "") {
                onEvent(name, JSON.parse(data));
            }
        }

        return reader.read().then(function step(result) {
            if (result.done) {
                if (buffer.trim() !== "") {
                    handle(buffer);
                }

                return;
            }

            buffer += decoder.decode(result.value, { stream: true });
            var parts = buffer.split("\n\n");
            buffer = parts.pop();
            parts.forEach(handle);

            return reader.read().then(step);
        });
    }

    /* ---- What the preview shows, and at which width ------------------ */

    // Shared with the pages of a component: preview-choices.js, loaded before
    // this script.
    function applyPreviewChoices(root) {
        if (window.CmsPreviewChoices) {
            window.CmsPreviewChoices.apply(root);
        }
    }

    function bindPreviewChoices(root) {
        if (window.CmsPreviewChoices) {
            window.CmsPreviewChoices.bind(root);
        }
    }

    /**
     * Binds the behaviour of the screen to one copy of its markup: the one
     * the page was loaded with, then each one `refresh()` puts in its place.
     */
    function enhance(root) {
        var progress = root.querySelector("[data-cms-progress]");
        var steps = root.querySelector("[data-cms-progress-steps]");

        root.querySelectorAll(".cms-toast").forEach(arm);
        bindPreviewChoices(root);

        /* ---- The tabs of the panel ------------------------------------- */

        // The thread, the sections and the drafts are three panes of one
        // panel; the input of the thread stays at its foot with it. Arrows,
        // Home and End move between the tabs, as a tab list does.
        var tabs = Array.prototype.slice.call(root.querySelectorAll("[data-cms-tab]"));
        var panelBody = root.querySelector("[data-cms-panel-body]");

        function showTab(name, focus) {
            var known = tabs.some(function (tab) { return tab.getAttribute("data-cms-tab") === name; });

            if (!known) {
                return;
            }

            openedTab = name;
            tabs.forEach(function (tab) {
                var on = tab.getAttribute("data-cms-tab") === name;
                tab.setAttribute("aria-selected", on ? "true" : "false");
                tab.tabIndex = on ? 0 : -1;

                if (on && focus) {
                    tab.focus();
                }
            });
            root.querySelectorAll("[data-cms-pane]").forEach(function (pane) {
                pane.hidden = pane.getAttribute("data-cms-pane") !== name;
            });
            root.querySelectorAll("[data-cms-pane-foot]").forEach(function (foot) {
                foot.hidden = foot.getAttribute("data-cms-pane-foot") !== name;
            });
        }

        // A tab opened by the editor shows its top; the thread, its latest turn.
        function openTab(name, focus) {
            showTab(name, focus);

            if (panelBody) {
                panelBody.scrollTop = name === "thread" ? panelBody.scrollHeight : 0;
            }
        }

        tabs.forEach(function (tab, index) {
            tab.addEventListener("click", function () {
                openTab(tab.getAttribute("data-cms-tab"), false);
            });
            tab.addEventListener("keydown", function (event) {
                var to = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 }[event.key];

                if (to === undefined) {
                    return;
                }

                event.preventDefault();
                openTab(tabs[(to + tabs.length) % tabs.length].getAttribute("data-cms-tab"), true);
            });
        });

        // A link to another tab, from inside a pane.
        root.querySelectorAll("[data-cms-tab-open]").forEach(function (link) {
            link.addEventListener("click", function (event) {
                event.preventDefault();
                openTab(link.getAttribute("data-cms-tab-open"), true);
            });
        });

        if (openedTab) {
            showTab(openedTab, false);
        }

        // The thread opens on its latest turn.
        var shownTab = root.querySelector("[data-cms-tab][aria-selected=true]");

        if (panelBody && shownTab && shownTab.getAttribute("data-cms-tab") === "thread" && !root.cmsThreadShown) {
            root.cmsThreadShown = true;
            panelBody.scrollTop = panelBody.scrollHeight;
        }

        /* ---- The input of the thread ----------------------------------- */

        var threadForm = root.querySelector("form[data-cms-thread-form]");
        var threadText = threadForm ? threadForm.querySelector("[data-cms-thread-text]") : null;
        var threadTitle = threadForm ? threadForm.querySelector("[data-cms-thread-title]") : null;
        var threadSend = threadForm ? threadForm.querySelector("button[type=submit]") : null;
        var aimMark = threadForm ? threadForm.querySelector("[data-cms-aim]") : null;
        var aimHint = threadForm ? threadForm.querySelector("[data-cms-aim-hint]") : null;
        var aimClear = threadForm ? threadForm.querySelector("[data-cms-aim-clear]") : null;
        var aimField = threadForm ? threadForm.querySelector("[data-cms-aim-section]") : null;
        var joinField = threadForm ? threadForm.querySelector("[data-cms-join]") : null;
        var joinedBox = threadForm ? threadForm.querySelector("[data-cms-joined]") : null;
        var wholePageAction = threadForm ? threadForm.getAttribute("action") : null;
        var wholePageTitle = threadTitle ? threadTitle.textContent : "";
        var threadPlaceholder = threadText ? threadText.placeholder : "";
        var aimedName = "";

        function aimedAt() {
            return aimField && !aimField.disabled ? aimField.value : null;
        }

        // The title of the input names what is sent: the section aimed at,
        // the whole page, or the message kept for when the answer is there.
        function drawInput() {
            var aimed = aimedAt() !== null;

            threadTitle.textContent = aimed
                ? (labels.aimTitle || 'Change the section "%section%"').replace("%section%", function () { return aimedName; })
                : (running && labels.nextTitle ? labels.nextTitle : wholePageTitle);
            threadTitle.title = aimed ? aimedName : "";
            threadText.placeholder = running && labels.nextHint ? labels.nextHint : threadPlaceholder;

            if (aimField) {
                aimMark.hidden = !aimed;
                aimClear.hidden = !aimed;
                aimHint.hidden = aimed || running;
            }

            // Greyed rather than disabled while an answer is awaited: it
            // stays in the tab order, and the submission is refused.
            if (!threadSend.hasAttribute("data-cms-disabled")) {
                threadSend.setAttribute("aria-disabled", running ? "true" : "false");
            }
        }

        function drawJoined() {
            var file = joinField && joinField.files ? joinField.files[0] : null;

            joinedBox.hidden = !file;
            joinedBox.querySelector("[data-cms-joined-name]").textContent = file ? file.name : "";
        }

        // Aiming at a section makes the next message a request on it alone:
        // the form posts to the route of a section, with its id.
        function setAim(id, name) {
            if (!aimField) {
                return;
            }

            aimField.disabled = id === null;
            aimField.value = id === null ? "" : id;
            aimedName = name || "";
            threadForm.setAttribute("action", id === null ? wholePageAction : threadForm.getAttribute("data-cms-section-action"));
            markAimed(id);
            drawInput();
        }

        function aim(id, name) {
            setAim(id, name);

            if (openedTab !== "thread") {
                openTab("thread", false);
            }

            threadText.focus();
        }

        // The fields of the brief beside its text: the tone and the audience.
        function threadFields() {
            return Array.prototype.slice.call(threadForm.querySelectorAll("input[type=text]"));
        }

        function readInput() {
            var fields = {};

            threadFields().forEach(function (field) { fields[field.name] = field.value; });

            return {
                text: threadText.value,
                start: threadText.selectionStart,
                end: threadText.selectionEnd,
                focused: document.activeElement === threadText,
                section: aimedAt(),
                sectionName: aimedName,
                file: joinField && joinField.files ? joinField.files[0] || null : null,
                fields: fields
            };
        }

        function writeInput(message) {
            threadText.value = message.text;
            threadFields().forEach(function (field) {
                if (message.fields[field.name] !== undefined) {
                    field.value = message.fields[field.name];
                }
            });

            if (joinField) {
                var files = new DataTransfer();

                if (message.file) {
                    files.items.add(message.file);
                }

                joinField.files = files.files;
                drawJoined();
            }

            // A section taken out meanwhile is no longer aimed at.
            var item = message.section === null ? null : Array.prototype.find.call(root.querySelectorAll("[data-cms-section-item]"), function (candidate) {
                return candidate.getAttribute("data-section") === message.section;
            });

            setAim(item ? message.section : null, item ? item.getAttribute("data-cms-section-name") || message.section : "");
        }

        function emptyInput() {
            var fields = {};

            threadFields().forEach(function (field) { fields[field.name] = ""; });
            writeInput({ text: "", section: null, file: null, fields: fields });
        }

        // A message that was not taken comes back, before what was written
        // since: neither is lost.
        function giveBack(sent) {
            var since = readInput();
            var fields = {};

            Object.keys(sent.fields).forEach(function (name) { fields[name] = since.fields[name] || sent.fields[name]; });
            writeInput({
                text: since.text === "" ? sent.text : sent.text + "\n\n" + since.text,
                section: sent.section,
                file: since.file || sent.file,
                fields: fields
            });
        }

        if (threadForm) {
            root.cmsThreadInput = {
                read: readInput,
                write: writeInput,
                focus: function (message) {
                    threadText.focus({ preventScroll: true });
                    threadText.setSelectionRange(message.start, message.end);
                }
            };

            // Ctrl+Enter (Cmd+Enter) sends, as the hint of the input says.
            threadText.addEventListener("keydown", function (event) {
                if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
                    event.preventDefault();

                    if (!running) {
                        threadForm.requestSubmit();
                    }
                }
            });

            if (aimClear) {
                aimClear.addEventListener("click", function () {
                    setAim(null, "");
                    threadText.focus();
                });
            }

            if (joinField) {
                joinField.addEventListener("change", drawJoined);
                joinedBox.querySelector("[data-cms-joined-remove]").addEventListener("click", function () {
                    joinField.value = "";
                    drawJoined();
                    joinField.focus();
                });
                // Kept by the browser through a reload.
                drawJoined();
            }
        }

        /* ---- Generation ------------------------------------------------ */

        function addStep(message, warning) {
            var item = document.createElement("li");
            item.textContent = message;

            if (warning) {
                item.classList.add("is-warning");
            }

            steps.appendChild(item);

            sayPending(message);
        }

        function setBusy(busy) {
            running = busy;

            if (!busy && pending) {
                // The call ended without drawing the screen again: the turn
                // shown was never taken, its message goes back to the input.
                pending.undo();
                giveBack(pending.sent);
                pending = null;
                threadSent = false;
            }

            root.querySelectorAll("form[data-cms-generate] button[type=submit]").forEach(function (button) {
                if (button !== threadSend) {
                    button.disabled = busy || button.hasAttribute("data-cms-disabled");
                }
            });

            if (threadForm) {
                drawInput();
            }

            progress.hidden = !busy;

            if (busy) {
                steps.replaceChildren();
            }
        }

        root.querySelectorAll("form[data-cms-generate] button[type=submit][disabled]").forEach(function (button) {
            button.setAttribute("data-cms-disabled", "");
        });

        // The message just sent, at the foot of the thread, and under it the
        // progress of the call, until the screen is drawn again with the turn.
        var pending = null;

        function sayPending(message) {
            if (pending) {
                pending.progress.textContent = message;
            }
        }

        function element(tag, className, text) {
            var made = document.createElement(tag);
            made.className = className;

            if (text !== undefined) {
                made.textContent = text;
            }

            return made;
        }

        function pendingChip(icon, text) {
            var chip = element("span", "cms-thread__chip");
            var mark = element("i", "bi bi-" + icon);
            mark.setAttribute("aria-hidden", "true");
            chip.append(mark, element("span", "cms-thread__joined-name", text));

            return chip;
        }

        function showPending(sent) {
            var thread = root.querySelector("[data-cms-thread]");
            var empty = root.querySelector(".cms-thread__empty");
            var brief = threadFields().length > 0;
            var opened = null;

            // The first message of a thread takes the place of its advice.
            if (!thread) {
                thread = opened = element("ol", "cms-thread");
                empty.after(thread);
                empty.hidden = true;
            }

            var ask = element("li", "cms-thread__ask" + (brief ? " cms-thread__ask--brief" : ""));
            var meta = element("div", "cms-thread__meta");

            if (labels.author) {
                meta.append(element("strong", "", labels.author));
            }

            meta.append(element("span", "", labels.now || "just now"));

            if (sent.section !== null) {
                meta.append(pendingChip("bullseye", (labels.aimed || "Section: %section%").replace("%section%", function () { return sent.sectionName; })));
            }

            if (sent.file) {
                meta.append(pendingChip("paperclip", sent.file.name));
            }

            ask.append(meta, element("p", "cms-thread__text", sent.text));

            var reply = element("li", "cms-thread__reply cms-thread__reply--pending");
            var spinner = element("span", "cms-thread__spinner");
            var progressText = element("span", "", labels.reading || "The generator is reading the request.");
            spinner.setAttribute("aria-hidden", "true");
            reply.setAttribute("role", "status");
            reply.append(spinner, progressText);
            thread.append(ask, reply);

            pending = {
                sent: sent,
                progress: progressText,
                undo: function () {
                    ask.remove();
                    reply.remove();

                    if (opened) {
                        opened.remove();
                        empty.hidden = false;
                    }
                }
            };
        }

        function generate(form) {
            // Read before the input is emptied for the message that follows.
            var address = form.action;
            var body = new FormData(form);
            var finished = false;

            if (form === threadForm) {
                threadSent = true;
                showPending(readInput());
                emptyInput();
            }

            setBusy(true);

            if (form === threadForm && panelBody) {
                panelBody.scrollTop = panelBody.scrollHeight;
            }

            fetch(address, {
                method: "POST",
                body: body,
                credentials: "same-origin",
                headers: {
                    "Accept": "text/event-stream",
                    "X-Requested-With": "XMLHttpRequest"
                }
            }).then(function (response) {
                if (!response.ok || (response.headers.get("Content-Type") || "").indexOf("text/event-stream") === -1) {
                    throw new Error(labels.failed.replace("%status%", response.status));
                }

                return readEvents(response, function (name, event) {
                    if (name === "start" || name === "turn") {
                        addStep(event.message, false);
                    } else if (name === "delta") {
                        // The same step, updated: one line that counts up rather
                        // than a list that scrolls.
                        var last = steps.lastElementChild;

                        if (last && last.hasAttribute("data-cms-delta")) {
                            last.textContent = event.message;

                            sayPending(event.message);
                        } else {
                            addStep(event.message, false);
                            steps.lastElementChild.setAttribute("data-cms-delta", "");
                        }
                    } else if (name === "correction" || name === "cut") {
                        addStep(event.message, true);
                    } else if (name === "done") {
                        finished = true;
                        refresh(event.redirect);
                    } else if (name === "error") {
                        finished = true;

                        if (event.redirect) {
                            refresh(event.redirect);
                        } else {
                            setBusy(false);
                            notify("danger", event.message);
                        }
                    }
                });
            }).then(function () {
                if (!finished) {
                    setBusy(false);
                    notify("danger", labels.network);
                }
            }).catch(function (error) {
                setBusy(false);
                notify("danger", error.message || labels.network);
            });
        }

        function fileAboveCeiling(form) {
            var inputs = form.querySelectorAll("input[type=file][data-max-size]");

            for (var i = 0; i < inputs.length; i++) {
                var ceiling = parseInt(inputs[i].getAttribute("data-max-size") || "0", 10);
                var files = inputs[i].files || [];

                for (var j = 0; j < files.length; j++) {
                    if (ceiling > 0 && files[j].size > ceiling) {
                        return inputs[i].getAttribute("data-max-size-message") || labels.failed.replace("%status%", "413");
                    }
                }
            }

            return null;
        }

        root.querySelectorAll("form[data-cms-generate]").forEach(function (form) {
            form.addEventListener("submit", function (event) {
                // One answer at a time: the message waits in its input.
                if (running) {
                    event.preventDefault();

                    return;
                }

                // A brief that replaces a draft holding sections asks first,
                // with or without the script's own sending.
                var warning = form.getAttribute("data-cms-confirm");

                if (warning && !window.confirm(warning)) {
                    event.preventDefault();

                    return;
                }

                // A file above the ceiling is refused before it is sent, with
                // the limit that stops it, the module's or the server's.
                var tooLarge = fileAboveCeiling(form);

                if (tooLarge) {
                    event.preventDefault();
                    notify("danger", tooLarge);

                    return;
                }

                if (!window.fetch || !window.ReadableStream) {
                    return;
                }

                if (!form.reportValidity()) {
                    event.preventDefault();

                    return;
                }

                event.preventDefault();

                // A section rewritten from its dialog: the dialog gives way to
                // the progress of the generation.
                var dialog = form.closest("dialog");

                if (dialog) {
                    dialog.close();
                }

                generate(form);
            });
        });

        /* ---- The list and the preview ---------------------------------- */

        // Each section of the list is numbered, and so is its rendering in
        // the preview: hovering one shows the other, clicking the label
        // scrolls the preview to it. The preview is a page of the same site
        // in a frame; a frame from elsewhere stays silent.
        var frame = root.querySelector("[data-cms-frame]");
        var items = root.querySelectorAll("[data-cms-section-item]");

        function previewDocument() {
            try {
                var inner = frame && frame.contentDocument;

                return inner && inner.body && inner.readyState !== "loading" ? inner : null;
            } catch (error) {
                return null;
            }
        }

        function previewSection(id) {
            var inner = previewDocument();

            return inner ? inner.querySelector('[data-cms-section="' + id.replace(/"/g, '\\"') + '"]') : null;
        }

        // A section of free text is edited where it stands: a double click
        // mounts the editor of the back office on its text, in the frame,
        // and Save posts the form of the section with what the editor
        // holds, the appearance and the token included. Without the Tiptap
        // module, the text is edited as it is.
        function editableInPlace(item) {
            return item.getAttribute("data-component") === "cms:richtext"
                && item.querySelector("form[data-cms-section-form] textarea[data-cms-html]") !== null;
        }

        // The editor of the back office, loaded once into the frame from the
        // files of the screen; null when the module is not there.
        function withEditor(inner, then) {
            var frameWindow = inner.defaultView;

            if (frameWindow.TiptapEditor) {
                then(frameWindow.TiptapEditor);

                return;
            }

            var script = document.querySelector('script[src*="tiptap-editor.js"]');

            if (!script || inner.cmsEditorFailed) {
                then(null);

                return;
            }

            if (!inner.cmsEditorLoading) {
                inner.cmsEditorLoading = [];
                var link = document.querySelector('link[href*="tiptap-editor.css"]');
                var config = document.getElementById("tiptap-editor-config");

                if (link) {
                    var css = inner.createElement("link");
                    css.rel = "stylesheet";
                    css.href = link.href;
                    inner.head.appendChild(css);
                }

                // The settings of the editor, with a toolbar of plain buttons:
                // its menus need the scripts of the back office, which the
                // frame of the theme does not load.
                var settings = {};

                try {
                    settings = JSON.parse(config ? config.textContent || "{}" : "{}");
                } catch (error) {
                    settings = {};
                }

                settings.toolbarItems = "undo,redo,|,bold,italic,underline,|,bulletlist,orderedlist,|,link,unlink";
                var json = inner.createElement("script");
                json.id = "tiptap-editor-config";
                json.type = "application/json";
                json.textContent = JSON.stringify(settings);
                inner.head.appendChild(json);

                var loader = inner.createElement("script");
                loader.src = script.src;
                loader.onload = function () {
                    var api = frameWindow.TiptapEditor || null;
                    var waiting = inner.cmsEditorLoading || [];
                    inner.cmsEditorLoading = null;
                    waiting.forEach(function (callback) { callback(api); });
                };
                loader.onerror = function () {
                    inner.cmsEditorFailed = true;
                    var waiting = inner.cmsEditorLoading || [];
                    inner.cmsEditorLoading = null;
                    waiting.forEach(function (callback) { callback(null); });
                };
                inner.head.appendChild(loader);
            }

            inner.cmsEditorLoading.push(then);
        }

        function frameButton(inner, className, label) {
            var button = inner.createElement("button");
            button.type = "button";
            button.className = className;
            button.textContent = label;

            return button;
        }

        function editInPlace(item, section) {
            var inner = section.ownerDocument;
            var text = section.matches(".cms-richtext") ? section : section.querySelector(".cms-richtext");

            if (!text || text.querySelector("[data-cms-inline]")) {
                return;
            }

            // The text of the section, the buttons of the preview left out.
            var kept = Array.prototype.filter.call(text.childNodes, function (node) {
                return !(node.nodeType === 1 && node.classList.contains("cms-content-tools"));
            });
            var holder = inner.createElement("div");
            kept.forEach(function (node) { holder.appendChild(node); });
            var html = holder.innerHTML;

            var box = inner.createElement("div");
            box.className = "cms-inline";
            box.setAttribute("data-cms-inline", "");
            box.setAttribute("data-testid", "cms-inline-" + item.getAttribute("data-section"));
            var field = inner.createElement("textarea");
            field.className = "wysiwyg";
            field.value = html;
            box.appendChild(field);
            var bar = inner.createElement("div");
            bar.className = "cms-inline__bar";
            var save = frameButton(inner, "cms-inline__save", labels.save || "Save");
            var cancel = frameButton(inner, "cms-inline__cancel", labels.cancel || "Cancel");
            bar.appendChild(save);
            bar.appendChild(cancel);
            box.appendChild(bar);
            text.insertBefore(box, text.firstChild);
            section.classList.add("cms-section--editing");

            var plain = null;
            // The text as the editor found it, read once the editor is in place.
            var start = null;

            function edited() {
                return null !== start && box.isConnected && value() !== start;
            }

            function leave() {
                if (inlineChanged === edited) {
                    inlineChanged = null;
                }

                box.remove();
                var tools = text.querySelector(".cms-content-tools");
                kept.forEach(function (node) { text.insertBefore(node, tools); });
                section.classList.remove("cms-section--editing");
            }

            function value() {
                return plain ? plain.innerHTML : field.value;
            }

            function send() {
                var form = item.querySelector("form[data-cms-section-form]");
                var textarea = form.querySelector("textarea[data-cms-html]");
                var data = new FormData(form);
                data.set(textarea.name, value());
                save.disabled = true;

                fetch(form.action, {
                    method: "POST",
                    body: data,
                    credentials: "same-origin",
                    redirect: "follow",
                    headers: { "X-Requested-With": "XMLHttpRequest" }
                }).then(function (response) {
                    if (response.status === 409) {
                        // Someone else changed the draft: keep the dialog and what was
                        // typed, and leave the version alone so the reload is deliberate.
                        return response.text().then(function (html) {
                            save.disabled = false;
                            notify("danger", conflictMessage(html));

                            return null;
                        });
                    }

                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.text();
                }).then(function (html) {
                    if (html !== null) {
                        swap(html, item.getAttribute("data-section"));
                    }
                }).catch(function () {
                    save.disabled = false;
                    notify("danger", labels.network);
                });
            }

            // Leaving drops what was typed: asked first when there is some.
            function giveUp() {
                if (edited() && !window.confirm(labels.discard)) {
                    return;
                }

                leave();
            }

            inlineChanged = edited;

            cancel.addEventListener("click", function (event) {
                event.preventDefault();
                giveUp();
            });
            save.addEventListener("click", function (event) {
                event.preventDefault();
                send();
            });
            box.addEventListener("keydown", function (event) {
                if (event.key === "Escape") {
                    event.preventDefault();
                    event.stopPropagation();
                    giveUp();
                } else if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
                    event.preventDefault();
                    send();
                }
            });

            withEditor(inner, function (editor) {
                if (editor && !box.isConnected) {
                    return;
                }

                if (editor) {
                    // The editor keeps the textarea up to date as the text changes.
                    editor.mount(field);
                    start = value();
                    var prose = box.querySelector(".ProseMirror");

                    if (prose) {
                        prose.focus();
                    }
                } else {
                    plain = inner.createElement("div");
                    plain.className = "cms-inline__plain";
                    plain.contentEditable = "true";
                    plain.innerHTML = html;
                    box.insertBefore(plain, bar);
                    field.hidden = true;
                    start = value();
                    plain.focus();
                }
            });
        }

        // A section that draws nothing (an image without its picture, an empty
        // text) leaves no element in the preview, so the list would have
        // nothing to number, hover, scroll to or click. The frame, and only
        // the frame, gets a placeholder carrying the same attribute; the
        // draft and the published page are left as they are.
        function addPlaceholders(inner) {
            // The theme may wrap the document in a container of the same class:
            // the innermost one is the module's own.
            var containers = inner.querySelectorAll(".cms-page-content");
            var container = containers.length ? containers[containers.length - 1] : inner.body;
            var list = Array.prototype.slice.call(items);

            list.forEach(function (item, index) {
                var id = item.getAttribute("data-section");

                if (previewSection(id)) {
                    return;
                }

                var label = item.querySelector(".cms-content__item-label");
                var placeholder = inner.createElement("div");
                var title = inner.createElement("p");
                var sentence = inner.createElement("p");

                placeholder.className = "cms-section-placeholder";
                placeholder.setAttribute("data-cms-section", id);
                placeholder.setAttribute("data-cms-placeholder", "");
                title.className = "cms-section-placeholder__title";
                title.textContent = label ? label.textContent.trim() : item.getAttribute("data-component");
                sentence.textContent = item.getAttribute("data-component") === "cms:image"
                    ? labels.emptyImage || "No picture chosen yet"
                    : labels.emptySection || "Nothing to show yet";
                placeholder.appendChild(title);
                placeholder.appendChild(sentence);

                var next = null;
                var previous = null;

                for (var after = index + 1; after < list.length && !next; after++) {
                    next = previewSection(list[after].getAttribute("data-section"));
                }

                for (var before = index - 1; before >= 0 && !previous; before--) {
                    previous = previewSection(list[before].getAttribute("data-section"));
                }

                if (next && next.parentNode) {
                    next.parentNode.insertBefore(placeholder, next);
                } else if (previous && previous.parentNode) {
                    previous.parentNode.insertBefore(placeholder, previous.nextSibling);
                } else {
                    container.appendChild(placeholder);
                }
            });
        }

        function markPreview() {
            var inner = previewDocument();

            if (!inner || inner.getElementById("cms-content-marks")) {
                return;
            }

            var style = inner.createElement("style");
            style.id = "cms-content-marks";
            style.textContent = "[data-cms-section]{position:relative;scroll-margin-top:1rem}" +
                "[data-cms-section][data-cms-rank]::before{content:attr(data-cms-rank);position:absolute;top:0.25rem;left:0.25rem;z-index:10;min-width:1.5rem;padding:0 0.4rem;border-radius:1rem;background:#0d6efd;color:#fff;font:600 0.75rem/1.5rem system-ui,sans-serif;text-align:center;opacity:0;transition:opacity .15s}" +
                "[data-cms-section].cms-section--hover{outline:2px solid #0d6efd;outline-offset:2px}" +
                "[data-cms-section].cms-section--hover::before{opacity:1}" +
                ".cms-content-tools{position:absolute;top:0.25rem;right:0.25rem;z-index:11;display:flex;gap:0.25rem;opacity:0;transition:opacity .15s}" +
                ".cms-content-tools button{padding:0.25rem 0.75rem;border:0;border-radius:0.375rem;font:600 0.8125rem/1.5 system-ui,sans-serif;cursor:pointer}" +
                ".cms-content-edit{background:" + accent() + ";color:#fff}" +
                ".cms-content-ask{background:#fff;color:" + accent() + ";box-shadow:inset 0 0 0 1px " + accent() + "}" +
                ".cms-content-ask:hover,.cms-content-ask:focus-visible{background:" + accent() + ";color:#fff}" +
                "[data-cms-section].cms-section--aimed{outline:2px solid " + accent() + ";outline-offset:2px}" +
                ".cms-content-delete{background:#fff;color:#b02a37;box-shadow:inset 0 0 0 1px #b02a37}" +
                ".cms-content-delete:hover,.cms-content-delete:focus-visible{background:#b02a37;color:#fff}" +
                "[data-cms-section]:hover>.cms-content-tools,.cms-section--hover>.cms-content-tools,.cms-content-tools:focus-within{opacity:1}" +
                "[data-cms-section]:has(>.cms-content-tools):hover{outline:2px solid " + accent() + ";outline-offset:2px}" +
                ".cms-section--editing>.cms-content-tools{display:none}" +
                ".cms-inline{position:relative;outline:2px solid " + accent() + ";outline-offset:4px;border-radius:.25rem}" +
                ".cms-inline__plain{min-height:3rem;outline:0}" +
                ".cms-inline .tiptap-toolbar{display:flex;flex-wrap:wrap;gap:.25rem;margin-bottom:.5rem}" +
                ".cms-inline .tiptap-toolbar button{padding:.25rem .5rem;border:1px solid #ccc;border-radius:.25rem;background:#fff;color:#1c1f22;font:.8125rem/1.5 system-ui,sans-serif;cursor:pointer}" +
                ".cms-inline .tiptap-toolbar button.is-active{background:#e9ecef}" +
                ".cms-inline .tiptap-toolbar .bi::before{font-style:normal}" +
                ".cms-inline .bi-arrow-counterclockwise::before{content:'\\21B6'}.cms-inline .bi-arrow-clockwise::before{content:'\\21B7'}" +
                ".cms-inline .bi-type-bold::before{content:'B';font-weight:700}.cms-inline .bi-type-italic::before{content:'I';font-style:italic}.cms-inline .bi-type-underline::before{content:'U';text-decoration:underline}" +
                ".cms-inline .bi-list-ul::before{content:'\\2022 \\2261'}.cms-inline .bi-list-ol::before{content:'1.'}" +
                ".cms-inline .bi-link-45deg::before{content:'a';text-decoration:underline}.cms-inline [data-tiptap-action=unlink] .bi::before{content:'\\2298'}" +
                ".cms-inline .tiptap-content{min-height:3rem}" +
                ".cms-inline__bar{display:flex;gap:.5rem;justify-content:flex-end;margin-top:.5rem}" +
                ".cms-inline__bar button{padding:.25rem .75rem;border:1px solid " + accent() + ";border-radius:.375rem;background:#fff;color:" + accent() + ";font:600 .8125rem/1.5 system-ui,sans-serif;cursor:pointer}" +
                ".cms-inline__save{background:" + accent() + " !important;color:#fff !important}";
            style.textContent += ".cms-section-placeholder{box-sizing:border-box;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.25rem;width:min(75rem,100% - 2rem);min-height:8rem;margin:1rem auto;padding:1rem;border:2px dashed #adb5bd;border-radius:.5rem;background:#f1f3f5;color:#495057;font:.875rem/1.5 system-ui,sans-serif;text-align:center}" +
                ".cms-section-placeholder p{margin:0;font:inherit;color:inherit}.cms-section-placeholder__title{font-weight:600}";
            inner.head.appendChild(style);
            addPlaceholders(inner);

            items.forEach(function (item) {
                var section = previewSection(item.getAttribute("data-section"));
                var rank = item.querySelector(".cms-content__item-rank");

                if (section && rank) {
                    section.setAttribute("data-cms-rank", rank.textContent.trim());
                    section.addEventListener("mouseenter", function () { item.classList.add("is-hover"); });
                    section.addEventListener("mouseleave", function () { item.classList.remove("is-hover"); });

                    // Hovering a section of the preview offers to edit it, which
                    // opens its form in the list, and to delete it, which sends
                    // the remove form of the list, confirmation included.
                    var tools = inner.createElement("div");
                    tools.className = "cms-content-tools";

                    if (item.querySelector("[data-cms-edit]")) {
                        var button = inner.createElement("button");
                        button.type = "button";
                        button.className = "cms-content-edit";
                        button.setAttribute("data-testid", "cms-content-edit-" + item.getAttribute("data-section"));
                        button.textContent = labels.edit || "Edit";
                        button.addEventListener("click", function (event) {
                            event.preventDefault();
                            event.stopPropagation();
                            editSection(item);
                        });
                        tools.appendChild(button);
                    }

                    // Hovering a section also offers to aim the next message
                    // of the thread at it.
                    if (aimField) {
                        var askButton = inner.createElement("button");
                        askButton.type = "button";
                        askButton.className = "cms-content-ask";
                        askButton.setAttribute("data-testid", "cms-content-ask-" + item.getAttribute("data-section"));
                        askButton.textContent = labels.ask || "Ask about it";
                        askButton.addEventListener("click", function (event) {
                            event.preventDefault();
                            event.stopPropagation();
                            aim(item.getAttribute("data-section"), item.getAttribute("data-cms-section-name") || item.getAttribute("data-section"));
                        });
                        tools.appendChild(askButton);
                    }

                    var remove = item.querySelector("form[data-cms-remove]");

                    if (remove) {
                        var deleteButton = inner.createElement("button");
                        deleteButton.type = "button";
                        deleteButton.className = "cms-content-delete";
                        deleteButton.setAttribute("data-testid", "cms-content-delete-" + item.getAttribute("data-section"));
                        deleteButton.textContent = labels.delete || "Delete";
                        deleteButton.addEventListener("click", function (event) {
                            event.preventDefault();
                            event.stopPropagation();
                            remove.requestSubmit();
                        });
                        tools.appendChild(deleteButton);
                    }

                    if (tools.firstChild) {
                        section.appendChild(tools);
                    }

                    if (editableInPlace(item)) {
                        section.setAttribute("data-cms-inline-editable", "");
                        section.title = labels.inline || "Double-click to edit this text where it stands";
                        section.addEventListener("dblclick", function (event) {
                            if (section.querySelector("[data-cms-inline]") || event.target.closest(".cms-content-tools")) {
                                return;
                            }

                            event.preventDefault();
                            editInPlace(item, section);
                        });
                    }
                }
            });
        }

        // The form of a section opened from the preview: its dialog opens and
        // its first field takes the focus. The dialog lives in the pane of the
        // sections: opened while that pane is hidden, it would block the
        // screen without being drawn.
        function editSection(item) {
            var dialog = item.querySelector("[data-cms-edit]");

            if (dialog) {
                showTab("sections", false);
                openEditDialog(dialog);
            }
        }

        // The rich-text editor is mounted when the panel opens, a moment
        // later: the first field is looked for until it shows.
        function focusFirstField(panel, tries) {
            // The inputs of the editor's toolbar are not fields of the section.
            var fields = Array.prototype.filter.call(
                panel.querySelectorAll(".ProseMirror, input:not([type=hidden]), textarea, select"),
                function (field) { return !field.closest(".tiptap-toolbar"); }
            );

            for (var index = 0; index < fields.length; index++) {
                if (fields[index].offsetParent !== null) {
                    fields[index].focus({ preventScroll: true });

                    return;
                }
            }

            if (tries > 0) {
                setTimeout(function () { focusFirstField(panel, tries - 1); }, 100);
            }
        }

        // Adding a section happens where it lands: a button written into the
        // preview right after the last section, in the flow of the page. It
        // only exists in this frame: the page itself, and its preview opened
        // on its own, never carry it.
        var addDialog = root.querySelector("[data-cms-add-dialog]");

        function openAddDialog() {
            if (addDialog && !addDialog.open && !running) {
                addDialog.showModal();
            }
        }

        root.querySelectorAll("[data-cms-add-open]").forEach(function (button) {
            button.addEventListener("click", openAddDialog);
        });

        function addSlot() {
            var inner = previewDocument();
            var sections = inner ? inner.querySelectorAll("[data-cms-section]") : [];

            if (!addDialog || !sections.length || inner.getElementById("cms-content-add-slot")) {
                return;
            }

            var color = accent();
            var style = inner.createElement("style");
            style.textContent = "#cms-content-add-slot{display:flex;justify-content:center;width:min(75rem,100% - 2rem);margin:2rem auto;padding:1.25rem;border:2px dashed " + color + ";border-radius:.5rem;box-sizing:border-box}" +
                "#cms-content-add-slot button{display:inline-flex;align-items:center;gap:.5rem;padding:.5rem 1rem;border:1px solid " + color + ";border-radius:.375rem;background:#fff;color:" + color + ";font:600 .875rem/1.5 system-ui,sans-serif;cursor:pointer}" +
                "#cms-content-add-slot button:hover,#cms-content-add-slot button:focus-visible{background:" + color + ";color:#fff}";
            inner.head.appendChild(style);

            var slot = inner.createElement("div");
            slot.id = "cms-content-add-slot";
            var button = inner.createElement("button");
            button.type = "button";
            button.setAttribute("data-testid", "cms-content-add-slot");
            button.textContent = "+ " + (labels.add || "Add a section");
            button.addEventListener("click", openAddDialog);
            slot.appendChild(button);

            var last = sections[sections.length - 1];
            last.parentNode.insertBefore(slot, last.nextSibling);
        }

        function revealLastSection() {
            var inner = previewDocument();
            var sections = inner ? inner.querySelectorAll("[data-cms-section]") : [];

            if (revealLast && sections.length) {
                revealLast = false;
                sections[sections.length - 1].scrollIntoView({ block: "start" });
            }
        }

        /* ---- The list follows the preview ------------------------------- */

        // The section at the top of the preview is marked in the list, and
        // the list scrolls to it. Only the scroll of the preview by the
        // reader drives this: a scroll the list asked for (locate, a section
        // added, the place kept after a call) is waited out first. The list
        // stays where it is while a section is being edited or dragged, and
        // only the panel scrolls, never the page, and the focus stays put.
        var followed = null;
        var followFrame = 0;
        var quietUntil = 0;
        var currentItem = null;
        var listDragging = false;

        function stillFor(milliseconds) {
            quietUntil = Math.max(quietUntil, Date.now() + milliseconds);
        }

        function listBusy() {
            // The <details> of a section form are open from the start (fields
            // in use, a fold to fill in) inside a closed dialog: only an open
            // dialog means a section is being edited.
            return running || listDragging || root.querySelector("dialog[open]") !== null;
        }

        function setCurrent(item, scroll) {
            if (item === currentItem) {
                return;
            }

            if (currentItem) {
                currentItem.classList.remove("is-current");
                currentItem.removeAttribute("aria-current");
            }

            currentItem = item;
            item.classList.add("is-current");
            item.setAttribute("aria-current", "true");

            var panel = item.closest(".cms-content__panel");

            if (!scroll || !panel || listBusy()) {
                return;
            }

            var box = item.getBoundingClientRect();
            var area = panel.getBoundingClientRect();

            if (box.top >= area.top && box.bottom <= area.bottom) {
                return;
            }

            var reduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
            var top = panel.scrollTop + box.top - area.top - Math.max(0, (area.height - box.height) / 2);

            panel.scrollTo({ top: Math.max(0, top), behavior: reduced ? "instant" : "smooth" });
        }

        // The section on the top of what the frame shows: the last one whose
        // top has reached the upper part of the window.
        function currentSection(inner) {
            var sections = inner.querySelectorAll("[data-cms-section]");
            var line = inner.defaultView.innerHeight * 0.2;
            var found = null;

            for (var index = 0; index < sections.length; index++) {
                if (sections[index].getBoundingClientRect().top <= line) {
                    found = sections[index];
                }
            }

            return found || sections[0] || null;
        }

        function followNow() {
            followFrame = 0;
            var inner = previewDocument();

            if (!inner || inner !== followed) {
                return;
            }

            var section = currentSection(inner);
            var id = section ? section.getAttribute("data-cms-section") : null;
            var item = null;

            items.forEach(function (candidate) {
                if (candidate.getAttribute("data-section") === id) {
                    item = candidate;
                }
            });

            if (item) {
                setCurrent(item, Date.now() >= quietUntil);
            }
        }

        function followPreview() {
            var inner = previewDocument();

            // The program that loads a frame scrolls it (revealLastSection,
            // restorePreviewPosition): let it finish before following.
            stillFor(900);

            if (!inner || inner === followed) {
                return;
            }

            followed = inner;
            inner.defaultView.addEventListener("scroll", function () {
                if (Date.now() < quietUntil) {
                    // Each scroll of a list-driven move pushes the end back.
                    stillFor(150);

                    return;
                }

                if (!followFrame) {
                    followFrame = requestAnimationFrame(followNow);
                }
            }, { passive: true });

            // Marked from the first render, the list left where it is.
            stillFor(900);
            followNow();
        }

        // A component prototyped from this screen is drawn in the frame in
        // place of the draft: it has no section to mark or to add after.
        if (frame && !frame.hasAttribute("data-cms-frame-prototype")) {
            frame.addEventListener("load", markPreview);
            frame.addEventListener("load", followPreview);
            frame.addEventListener("load", addSlot);
            frame.addEventListener("load", revealLastSection);
            frame.addEventListener("load", function () { markAimed(aimedAt()); });
            frame.addEventListener("load", function () {
                var position = keptPosition;
                keptPosition = null;

                if (position) {
                    restorePreviewPosition(frame, position);
                }
            });
            markPreview();
            followPreview();
            addSlot();
        }

        items.forEach(function (item) {
            var id = item.getAttribute("data-section");

            function light(on) {
                var section = previewSection(id);

                if (section) {
                    section.classList.toggle("cms-section--hover", on);
                }
            }

            item.addEventListener("mouseenter", function () { light(true); });
            item.addEventListener("mouseleave", function () { light(false); });
            item.addEventListener("focusin", function () { light(true); });
            item.addEventListener("focusout", function () { light(false); });

            var locate = item.querySelector("[data-cms-locate]");

            if (locate) {
                locate.addEventListener("click", function () {
                    var section = previewSection(id);

                    if (section) {
                        // The list drove this scroll: it must not answer it.
                        stillFor(900);
                        setCurrent(item, false);
                        section.scrollIntoView({ behavior: "smooth", block: "start" });
                    }
                });
            }
        });

        /* ---- The thread and the preview ---------------------------------- */

        // The section the next message aims at stays outlined in the preview.
        function markAimed(id) {
            var inner = previewDocument();

            if (!inner) {
                return;
            }

            inner.querySelectorAll(".cms-section--aimed").forEach(function (section) {
                section.classList.remove("cms-section--aimed");
            });

            var section = id === null ? null : previewSection(id);

            if (section) {
                section.classList.add("cms-section--aimed");
            }
        }

        // A section a turn changed is shown in the preview from the thread.
        root.querySelectorAll("[data-cms-show-section]").forEach(function (button) {
            button.addEventListener("click", function () {
                var section = previewSection(button.getAttribute("data-cms-show-section"));

                if (!section) {
                    return;
                }

                section.scrollIntoView({ behavior: "smooth", block: "start" });
                section.classList.add("cms-section--hover");
                window.setTimeout(function () { section.classList.remove("cms-section--hover"); }, 1500);
            });
        });

        /* ---- Reordering by drag and drop -------------------------------- */

        // A section is dragged by its handle only: the whole item draggable
        // would steal the selection of its text and the clicks of its forms.
        // It moves in the list while it is dragged, and its new rank is
        // posted when it is dropped; the arrows stay the way to do it from
        // the keyboard.
        root.querySelectorAll("[data-cms-reorder]").forEach(function (list) {
            var dragged = null;
            var from = -1;

            function items() {
                return Array.prototype.slice.call(list.querySelectorAll(":scope > [data-cms-section-item]"));
            }

            list.querySelectorAll("[data-cms-grip]").forEach(function (grip) {
                var item = grip.closest("[data-cms-section-item]");

                grip.addEventListener("pointerdown", function () { item.draggable = true; });
                grip.addEventListener("pointerup", function () { item.draggable = false; });
            });

            list.addEventListener("dragstart", function (event) {
                var item = event.target.closest && event.target.closest("[data-cms-section-item]");

                if (!item || !item.draggable || running) {
                    event.preventDefault();

                    return;
                }

                dragged = item;
                listDragging = true;
                from = items().indexOf(item);
                event.dataTransfer.effectAllowed = "move";
                event.dataTransfer.setData("text/plain", item.getAttribute("data-section"));
                item.classList.add("cms-content__item--dragged");
            });

            list.addEventListener("dragover", function (event) {
                if (!dragged) {
                    return;
                }

                event.preventDefault();
                var over = event.target.closest && event.target.closest("[data-cms-section-item]");

                if (!over || over === dragged) {
                    return;
                }

                var box = over.getBoundingClientRect();
                list.insertBefore(dragged, event.clientY < box.top + box.height / 2 ? over : over.nextSibling);
            });

            list.addEventListener("drop", function (event) {
                if (dragged) {
                    event.preventDefault();
                }
            });

            list.addEventListener("dragend", function () {
                if (!dragged) {
                    return;
                }

                var item = dragged;
                var to = items().indexOf(item);
                dragged = null;
                listDragging = false;
                item.draggable = false;
                item.classList.remove("cms-content__item--dragged");

                if (to === from) {
                    return;
                }

                var body = new FormData();
                body.append("_token", list.getAttribute("data-cms-reorder-token"));
                body.append("section", item.getAttribute("data-section"));
                body.append("position", String(to));
                body.append("draft_version", draftVersion());
                running = true;

                fetch(list.getAttribute("data-cms-reorder"), {
                    method: "POST",
                    body: body,
                    credentials: "same-origin",
                    redirect: "follow",
                    headers: { "X-Requested-With": "XMLHttpRequest" }
                }).then(function (response) {
                    if (response.status === 409) {
                        // The answer holds the current order: show it, say why.
                        return response.text().then(function (html) {
                            // The answer carries the refusal as its own toast.
                            swap(html, item.getAttribute("data-section"));

                            return null;
                        });
                    }

                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.text();
                }).then(function (html) {
                    if (html !== null) {
                        swap(html, item.getAttribute("data-section"));
                    }
                }).catch(function () {
                    window.location.reload();
                });
            });
        });

        // Publish stays in the tab order when there is nothing to publish, and
        // says so; the click is refused here, and by the server if the script is absent.
        root.querySelectorAll("form[data-cms-publish]").forEach(function (form) {
            form.addEventListener("submit", function (event) {
                var button = form.querySelector("button[aria-disabled='true']");

                if (button) {
                    event.preventDefault();
                }
            });
        });

        /* ---- Editing by hand ------------------------------------------- */

        // A section saved by hand comes back with the screen the server
        // redirects to, drawn in place like the end of a generation. When
        // the answer cannot be read, the form is sent the plain way.
        root.querySelectorAll("form[data-cms-section-form], form[data-cms-remove], form[data-cms-restore], form[data-cms-move], form[data-cms-duplicate], form[data-cms-add], form[data-cms-keep], form[data-cms-step], form[data-cms-fields], form[data-cms-template], form[data-cms-model]").forEach(function (form) {
            form.addEventListener("submit", function (event) {
                if (form.hasAttribute("data-cms-remove") && !window.confirm(labels.remove)) {
                    event.preventDefault();

                    return;
                }

                if (form.hasAttribute("data-cms-restore") && !window.confirm(labels.restore)) {
                    event.preventDefault();

                    return;
                }

                if (form.hasAttribute("data-cms-model") && form.hasAttribute("data-cms-confirm") && !window.confirm(form.getAttribute("data-cms-confirm"))) {
                    event.preventDefault();

                    return;
                }

                var dialog = form.closest("dialog");

                if (!window.fetch || running) {
                    if (dialog) {
                        dialog.cmsSent = true;
                    }

                    return;
                }

                if (!form.reportValidity()) {
                    event.preventDefault();

                    return;
                }

                event.preventDefault();

                if (dialog) {
                    dialog.cmsSent = true;
                }

                if (form.hasAttribute("data-cms-fields")) {
                    form.cmsSent = true;
                }

                var button = form.querySelector("button[type=submit]");

                if (form.hasAttribute("data-cms-add")) {
                    form.closest("dialog").close();
                    revealLast = true;
                }

                if (button) {
                    button.disabled = true;
                }

                fetch(form.action, {
                    method: "POST",
                    body: new FormData(form),
                    credentials: "same-origin",
                    redirect: "follow",
                    headers: { "X-Requested-With": "XMLHttpRequest" }
                }).then(function (response) {
                    if (response.status === 409) {
                        // Never fall back to form.submit(): it would post the same stale write.
                        return response.text().then(function (html) {
                            // A section edited in its dialog stays open with what
                            // was typed: drawing the screen again would drop it.
                            if (dialog && form.hasAttribute("data-cms-section-form")) {
                                dialog.cmsSent = false;

                                if (button) {
                                    button.disabled = false;
                                }

                                notify("danger", conflictMessage(html));

                                return null;
                            }

                            // The answer carries the refusal as its own toast.
                            swap(html, null);

                            return null;
                        });
                    }

                    // A field refused its value: the answer is the screen, with
                    // the form as it was sent and what to correct in it.
                    var refused = response.status === 422 && form.hasAttribute("data-cms-fields");

                    if (!response.ok && !refused) {
                        throw new Error(String(response.status));
                    }

                    return response.text();
                }).then(function (html) {
                    if (html === null) {
                        return;
                    }

                    // The section the form is about, when it is one of the
                    // list: its edit dialog, its buttons to move, duplicate
                    // or remove it. Undo and Redo name the section of their step.
                    var item = form.closest("[data-cms-section-item]");

                    swap(html, item ? item.getAttribute("data-section") : form.getAttribute("data-cms-step-section"));

                    // What a field refused is read out, and shown above the form.
                    var problem = document.querySelector("form[data-cms-fields=refused] .alert, form[data-cms-fields=refused] .invalid-feedback");

                    if (problem) {
                        problem.setAttribute("tabindex", "-1");
                        problem.focus();
                    }
                }).catch(function () {
                    form.submit();
                });
            });
        });

        root.querySelectorAll("form[data-cms-fields]").forEach(function (form) {
            if (form.cmsBaseline === undefined) {
                // What a field refused is not saved: it is still to send.
                form.cmsBaseline = form.getAttribute("data-cms-fields") === "refused" ? null : fieldsState(form);
            }
        });

        // The form of a section by hand opens in its dialog. The button opens
        // it by itself; the script opens it in its place to mount the editor.
        root.querySelectorAll("[data-cms-edit-open]").forEach(function (button) {
            var dialog = root.querySelector("#" + CSS.escape(button.getAttribute("commandfor")));

            button.addEventListener("click", function (event) {
                event.preventDefault();

                if (dialog) {
                    openEditDialog(dialog);
                }
            });
        });

        // The rewrite of a section opens in its dialog too, its text field
        // focused.
        root.querySelectorAll("[data-cms-dialog-open]").forEach(function (button) {
            var dialog = root.querySelector("#" + CSS.escape(button.getAttribute("commandfor")));

            button.addEventListener("click", function (event) {
                event.preventDefault();

                if (dialog && !dialog.open) {
                    dialog.showModal();
                    remember(dialog);
                    focusFirstField(dialog, 0);
                }
            });
        });

        // The rich-text editor is mounted when a dialog opens, not twenty times
        // at once; a module that is not there leaves the textarea as it is.
        function openEditDialog(dialog) {
            if (!dialog.open) {
                dialog.showModal();
            }

            if (!dialog.cmsMounted) {
                dialog.cmsMounted = true;

                if (window.TiptapEditor && typeof window.TiptapEditor.mount === "function") {
                    dialog.querySelectorAll("textarea[data-cms-html]").forEach(function (textarea) {
                        window.TiptapEditor.mount(textarea);
                        nameTheEditor(textarea, 10);
                    });
                }
            }

            remember(dialog);
            focusFirstField(dialog, 10);
            adoptOverlays(dialog);
        }

        // Escape closes a dialog of the screen even from inside the rich-text
        // editor, which keeps the key for itself: heard first, on the way
        // down. A window of the editor open in the dialog closes first.
        root.querySelectorAll("dialog.cms-content__edit, dialog.cms-content__add").forEach(function (dialog) {
            dialog.addEventListener("keydown", function (event) {
                if (event.key !== "Escape" || !dialog.open || dialog.querySelector(".modal.show")) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();
                closeGuarded(dialog);
            }, true);

            // Any other way the browser asks to close it.
            dialog.addEventListener("cancel", function (event) {
                event.preventDefault();
                closeGuarded(dialog);
            });

            dialog.querySelectorAll("form[method=dialog]").forEach(function (form) {
                form.addEventListener("submit", function (event) {
                    event.preventDefault();
                    closeGuarded(dialog);
                });
            });
        });

        // The editor opens its special characters and its preview in windows
        // it adds to the body, which an open dialog leaves inert behind it:
        // they are moved into the dialog while it is open.
        function adoptOverlays(dialog) {
            function adopt(node) {
                if (node.nodeType === 1 && node.parentNode !== dialog && node.matches(".modal[id^='tiptap-'], .modal-backdrop")) {
                    dialog.appendChild(node);
                }
            }

            document.querySelectorAll(".modal[id^='tiptap-']").forEach(adopt);

            // A dialog drawn over by a save never closes: it is let go of then.
            var observer = new MutationObserver(function (mutations) {
                if (!dialog.isConnected || !dialog.open) {
                    observer.disconnect();

                    return;
                }

                mutations.forEach(function (mutation) {
                    mutation.addedNodes.forEach(adopt);
                });
            });
            observer.observe(document.body, { childList: true });
            dialog.addEventListener("close", function () { observer.disconnect(); }, { once: true });
        }

        // The editor replaces the textarea with an editable area the label of the
        // field no longer points at: it is named after that label once mounted.
        function nameTheEditor(textarea, tries) {
            var label = textarea.labels && textarea.labels[0] ? textarea.labels[0].textContent.trim() : "";
            var holder = textarea.closest(".mb-3") || textarea.parentElement;
            var area = holder ? holder.querySelector(".ProseMirror") : null;

            if (area) {
                if (label && !area.hasAttribute("aria-label")) {
                    area.setAttribute("aria-label", label);
                }

                return;
            }

            if (tries > 0) {
                setTimeout(function () { nameTheEditor(textarea, tries - 1); }, 300);
            }
        }

        // What the form of a section does, shared with the other screens that
        // show one: the rows of its lists, the framing of its pictures, its
        // colour, image, record and icon fields.
        window.CmsSectionForm.bind(root, { labels: labels });
    }

    enhance(first);

    // Ctrl+Z (Cmd+Z) undoes the latest change of the draft, Ctrl+Shift+Z or
    // Ctrl+Y plays it again: outside a field, which keeps its own, and never
    // while a dialog is open or an answer is awaited.
    document.addEventListener("keydown", function (event) {
        if (!(event.ctrlKey || event.metaKey) || event.altKey || event.defaultPrevented || running) {
            return;
        }

        var key = event.key.toLowerCase();
        var move = key === "z" ? (event.shiftKey ? "redo" : "undo") : (key === "y" && !event.shiftKey ? "redo" : null);
        var target = event.target;

        if (!move || document.querySelector("[data-cms-content] dialog[open]")
            || (target instanceof Element && target.closest("input, textarea, select, [contenteditable]:not([contenteditable=false])"))) {
            return;
        }

        var form = document.querySelector("[data-cms-content] form[data-cms-step=" + move + "]");
        var button = form ? form.querySelector("button[type=submit]") : null;

        if (!button || button.disabled) {
            return;
        }

        event.preventDefault();
        form.requestSubmit(button);
    });

    window.addEventListener("beforeunload", function (event) {
        if (running) {
            event.preventDefault();
            event.returnValue = labels.leaving;
        } else if (unsent()) {
            event.preventDefault();
            event.returnValue = labels.unsent;
        }
    });
})();
