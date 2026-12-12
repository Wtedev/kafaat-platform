// Rich text editor for email messages written in the staff UI (e.g. the
// program acceptance message). Writes clean HTML into a hidden textarea; the
// server sanitizes it again (App\Support\EmailRichText) before storing/sending.

const CHIP_CLASS = "sui-rte__chip";
const CHIP_LABEL = "زر الانضمام للمجموعة";
const PASTE_STYLES = ["font-weight", "font-style", "text-decoration", "text-align"];
const PASTE_TAGS = new Set([
    "P", "DIV", "BR", "HR", "STRONG", "B", "EM", "I", "U", "S", "STRIKE", "DEL",
    "SPAN", "H2", "H3", "UL", "OL", "LI", "BLOCKQUOTE", "A", "SUB", "SUP",
]);

function escapeHtml(text) {
    return text.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
}

function plainToHtml(text) {
    return text
        .replace(/\r\n?/g, "\n")
        .split(/\n\s*\n/)
        .filter((p) => p.trim() !== "")
        .map((p) => `<p>${escapeHtml(p).replace(/\n/g, "<br>")}</p>`)
        .join("");
}

function cleanPastedHtml(html) {
    const tpl = document.createElement("template");
    tpl.innerHTML = html;

    const walk = (node) => {
        [...node.children].forEach((el) => {
            walk(el);
            const tag = el.tagName;
            if (["SCRIPT", "STYLE", "META", "LINK", "TITLE", "XML"].includes(tag)) {
                el.remove();
                return;
            }
            if (tag === "H1") {
                const h = document.createElement("h2");
                h.append(...el.childNodes);
                el.replaceWith(h);
                return;
            }
            if (/^H[4-6]$/.test(tag)) {
                const h = document.createElement("h3");
                h.append(...el.childNodes);
                el.replaceWith(h);
                return;
            }
            if (!PASTE_TAGS.has(tag)) {
                el.replaceWith(...el.childNodes);
                return;
            }
            const keepStyle = PASTE_STYLES.map((prop) => {
                const v = el.style?.getPropertyValue(prop);
                return v ? `${prop}:${v}` : "";
            }).filter(Boolean).join(";");
            const href = tag === "A" ? el.getAttribute("href") : null;
            [...el.attributes].forEach((a) => el.removeAttribute(a.name));
            if (keepStyle) el.setAttribute("style", keepStyle);
            if (href && /^(https?:|mailto:|tel:)/i.test(href)) el.setAttribute("href", href);
        });
    };
    walk(tpl.content);

    return tpl.innerHTML;
}

function initRichText(box) {
    const editor = box.querySelector(".sui-rte__editor");
    const source = box.querySelector(".sui-rte__source");
    const toolbar = box.querySelector(".sui-rte__toolbar");
    const marker = box.dataset.groupMarker || "<!--KAFAAT_GROUP_BUTTON-->";
    const form = source.form;
    const chipHtml = `<span class="${CHIP_CLASS}" contenteditable="false" data-group-chip>${CHIP_LABEL}</span>`;
    let savedRange = null;
    let sourceMode = false;

    const toEditor = (html) => (html || "").split(marker).join(chipHtml);

    const isEmpty = () => editor.textContent.replace(/ /g, " ").trim() === ""
        && !editor.querySelector("[data-group-chip], hr, li");

    // Chrome wraps lists made from a <p> as <p><ul>…</ul></p>, which breaks
    // Enter and produces invalid HTML. Lift such lists out of their block.
    const fixListNesting = () => {
        const blocks = new Set([...editor.querySelectorAll(":scope p > ul, :scope p > ol, :scope h2 > ul, :scope h2 > ol, :scope h3 > ul, :scope h3 > ol")].map((l) => l.parentElement));
        if (!blocks.size) return;
        const sel = window.getSelection();
        const caret = sel && sel.rangeCount ? [sel.anchorNode, sel.anchorOffset] : null;
        blocks.forEach((block) => {
            const parts = [];
            let run = null;
            [...block.childNodes].forEach((child) => {
                if (child.nodeType === 1 && /^(UL|OL)$/.test(child.tagName)) {
                    run = null;
                    parts.push(child);
                    return;
                }
                if (!run) {
                    run = document.createElement(block.tagName.toLowerCase());
                    if (block.getAttribute("style")) run.setAttribute("style", block.getAttribute("style"));
                    parts.push(run);
                }
                run.appendChild(child);
            });
            block.replaceWith(...parts.filter((part) => !(part.tagName === block.tagName && part.textContent.trim() === "" && !part.querySelector("br, hr, [data-group-chip]"))));
        });
        if (caret && caret[0] && caret[0].isConnected) {
            try {
                sel.collapse(caret[0], Math.min(caret[1], caret[0].nodeType === 3 ? caret[0].length : caret[0].childNodes.length));
            } catch (e) { /* noop */ }
        }
    };

    const sync = () => {
        if (sourceMode) return;
        if (isEmpty()) {
            source.value = "";
            editor.classList.add("is-empty");
            return;
        }
        editor.classList.remove("is-empty");
        const clone = editor.cloneNode(true);
        clone.querySelectorAll("[data-group-chip]").forEach((chip) => chip.replaceWith(document.createComment("KAFAAT_GROUP_BUTTON")));
        source.value = clone.innerHTML.replace(/<!--KAFAAT_GROUP_BUTTON-->/g, marker);
        source.dispatchEvent(new Event("input", { bubbles: true }));
    };

    const saveSelection = () => {
        const sel = window.getSelection();
        if (sel && sel.rangeCount && editor.contains(sel.anchorNode)) {
            savedRange = sel.getRangeAt(0).cloneRange();
        }
    };

    const restoreSelection = () => {
        editor.focus();
        if (!savedRange) return;
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(savedRange);
    };

    const exec = (cmd, value = null, css = false) => {
        restoreSelection();
        try {
            document.execCommand("styleWithCSS", false, css);
        } catch (e) { /* older browsers */ }
        const isList = cmd === "insertUnorderedList" || cmd === "insertOrderedList";
        const charOffset = isList ? caretOffsetInBlock() : null;
        document.execCommand(cmd, false, value);
        if (isList) {
            fixListNesting();
            // Chrome drops the caret to the start of the item; put it back.
            if (charOffset !== null) placeCaretInBlock(charOffset);
        }
        saveSelection();
        sync();
        refreshState();
    };

    const currentBlock = () => {
        const sel = window.getSelection();
        let node = sel && sel.anchorNode;
        while (node && node !== editor) {
            if (node.nodeType === 1 && /^(P|H2|H3|BLOCKQUOTE|LI|DIV)$/.test(node.tagName)) return node;
            node = node.parentNode;
        }
        return null;
    };

    const caretOffsetInBlock = () => {
        const sel = window.getSelection();
        const block = currentBlock();
        if (!block || !sel.rangeCount || !sel.isCollapsed) return null;
        const range = document.createRange();
        range.selectNodeContents(block);
        range.setEnd(sel.anchorNode, sel.anchorOffset);
        return range.toString().length;
    };

    const placeCaretInBlock = (offset) => {
        const block = currentBlock();
        if (!block) return;
        const walker = document.createTreeWalker(block, NodeFilter.SHOW_TEXT);
        let remaining = offset;
        let node = walker.nextNode();
        while (node) {
            if (remaining <= node.length) {
                window.getSelection().collapse(node, remaining);
                return;
            }
            remaining -= node.length;
            node = walker.nextNode();
        }
    };

    const refreshState = () => {
        if (sourceMode) return;
        toolbar.querySelectorAll("[data-cmd]").forEach((btn) => {
            const cmd = btn.dataset.cmd;
            if (["undo", "redo", "unlink", "insertHorizontalRule", "removeFormat"].includes(cmd)) return;
            let on = false;
            try { on = document.queryCommandState(cmd); } catch (e) { on = false; }
            btn.classList.toggle("is-active", on);
        });
        const block = currentBlock();
        const tag = block ? block.tagName.toLowerCase() : "p";
        const select = toolbar.querySelector("[data-block]");
        if (select) select.value = ["h2", "h3"].includes(tag) ? tag : "p";
        toolbar.querySelector("[data-quote]")?.classList.toggle("is-active", !!block?.closest("blockquote"));
    };

    // ---- init ----
    try { document.execCommand("defaultParagraphSeparator", false, "p"); } catch (e) { /* noop */ }
    editor.innerHTML = toEditor(source.value);
    sync();

    // Keep the selection inside the editor when clicking toolbar buttons.
    toolbar.addEventListener("mousedown", (event) => {
        if (event.target.closest("button")) event.preventDefault();
    });

    toolbar.querySelectorAll("[data-cmd]").forEach((btn) => {
        btn.addEventListener("click", () => {
            const cmd = btn.dataset.cmd;
            if (cmd === "insertHorizontalRule") {
                exec("insertHTML", "<hr><p><br></p>");
                return;
            }
            const css = ["justifyRight", "justifyCenter", "justifyLeft"].includes(cmd);
            exec(cmd, null, css);
        });
    });

    toolbar.querySelector("[data-block]")?.addEventListener("change", (event) => {
        exec("formatBlock", `<${event.target.value}>`);
    });

    toolbar.querySelector("[data-size]")?.addEventListener("change", (event) => {
        if (event.target.value) exec("fontSize", event.target.value, true);
        event.target.value = "";
    });

    toolbar.querySelectorAll("[data-color]").forEach((input) => {
        const apply = () => {
            const cmd = input.dataset.color;
            const swatch = input.parentElement.querySelector(".sui-rte__swatch");
            if (swatch) swatch.style.background = input.value;
            if (cmd === "hiliteColor") {
                restoreSelection();
                try { document.execCommand("styleWithCSS", false, true); } catch (e) { /* noop */ }
                if (!document.execCommand("hiliteColor", false, input.value)) {
                    document.execCommand("backColor", false, input.value);
                }
                saveSelection();
                sync();
            } else {
                exec("foreColor", input.value, true);
            }
        };
        input.addEventListener("change", apply);
    });

    toolbar.querySelector("[data-quote]")?.addEventListener("click", () => {
        const inQuote = !!currentBlock()?.closest("blockquote");
        exec("formatBlock", inQuote ? "<p>" : "<blockquote>");
    });

    toolbar.querySelector("[data-link]")?.addEventListener("click", () => {
        saveSelection();
        const existing = window.getSelection()?.anchorNode?.parentElement?.closest("a");
        // eslint-disable-next-line no-alert
        let url = window.prompt("أدخل الرابط (يبدأ بـ https://)", existing?.getAttribute("href") || "https://");
        if (url === null) return;
        url = url.trim();
        if (url === "" || url === "https://") {
            exec("unlink");
            return;
        }
        if (!/^(https?:|mailto:|tel:)/i.test(url)) url = `https://${url}`;
        const sel = (() => { restoreSelection(); return window.getSelection(); })();
        if (sel && sel.isCollapsed && !existing) {
            exec("insertHTML", `<a href="${escapeHtml(url)}">${escapeHtml(url)}</a>`);
        } else {
            exec("createLink", url);
        }
    });

    toolbar.querySelector("[data-group-insert]")?.addEventListener("click", () => {
        restoreSelection();
        editor.querySelectorAll("[data-group-chip]").forEach((chip) => chip.remove());
        const sel = window.getSelection();
        let range = sel && sel.rangeCount && editor.contains(sel.anchorNode) ? sel.getRangeAt(0) : null;
        if (!range) {
            range = document.createRange();
            range.selectNodeContents(editor);
            range.collapse(false);
        }
        const holder = document.createElement("template");
        holder.innerHTML = chipHtml;
        const chip = holder.content.firstElementChild;
        range.deleteContents();
        range.insertNode(chip);
        const space = document.createTextNode(" ");
        chip.after(space);
        range.setStartAfter(space);
        range.collapse(true);
        sel.removeAllRanges();
        sel.addRange(range);
        saveSelection();
        sync();
    });

    toolbar.querySelector("[data-source]")?.addEventListener("click", (event) => {
        const btn = event.currentTarget;
        if (!sourceMode) {
            sync();
            sourceMode = true;
            source.hidden = false;
            editor.hidden = true;
            btn.classList.add("is-active");
            toolbar.classList.add("is-source");
            source.focus();
        } else {
            sourceMode = false;
            editor.innerHTML = toEditor(source.value);
            source.hidden = true;
            editor.hidden = false;
            btn.classList.remove("is-active");
            toolbar.classList.remove("is-source");
            sync();
            editor.focus();
        }
    });

    editor.addEventListener("input", sync);
    editor.addEventListener("keyup", () => { saveSelection(); refreshState(); });
    editor.addEventListener("mouseup", () => { saveSelection(); refreshState(); });
    editor.addEventListener("blur", saveSelection);
    document.addEventListener("selectionchange", () => {
        if (document.activeElement === editor) { saveSelection(); refreshState(); }
    });

    editor.addEventListener("paste", (event) => {
        const data = event.clipboardData;
        if (!data) return;
        event.preventDefault();
        const html = data.getData("text/html");
        const text = data.getData("text/plain");
        const clean = html ? cleanPastedHtml(html) : plainToHtml(text);
        document.execCommand("insertHTML", false, clean || escapeHtml(text));
        sync();
    });

    editor.addEventListener("keydown", (event) => {
        if (!(event.ctrlKey || event.metaKey)) return;
        const key = event.key.toLowerCase();
        if (key === "k") {
            event.preventDefault();
            toolbar.querySelector("[data-link]")?.click();
        }
    });

    form?.addEventListener("submit", sync);
    form?.addEventListener("formdata", sync);
}

document.querySelectorAll("[data-sui-rte]").forEach(initRichText);
