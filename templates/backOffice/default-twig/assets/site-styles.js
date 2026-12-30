/*
 * The screen of the styles of the site: what is tried shows at once on the page in the frame, and nowhere else until
 * it is published.
 *
 * The state is the choice of each setting, in the form the server stores: "" is the value of the theme. Everything the
 * screen shows is drawn again from it. The page in the frame is on the same address as this one, so the variables of the
 * theme are set on its root element, above any stylesheet.
 *
 * A line height is shown as a ratio to its size, and stored as the length that goes with it: a theme that writes it as
 * a length would keep the one of the former size, and the lines of a heading made larger would overlap.
 */
(function () {
    "use strict";

    var root = document.querySelector("[data-cms-styles]");

    if (!root) {
        return;
    }

    var BASE = 16;
    var EXPECTED_CONTRAST = 4.5;
    var MOBILE_BELOW = 768;

    var frame = root.querySelector("[data-cms-styles-frame]");
    var stage = root.querySelector("[data-cms-styles-stage]");
    var pages = root.querySelector("[data-cms-styles-page]");
    var publishForm = document.querySelector("[data-cms-styles-publish]");
    var widths = Array.prototype.slice.call(root.querySelectorAll('[name="cms-styles-width"]'));
    var screens = Array.prototype.slice.call(root.querySelectorAll('[name="cms-styles-screen"]'));
    var settings = {};
    var leaving = false;

    function each(list, act) {
        Array.prototype.forEach.call(list, act);
    }

    function rounded(number, decimals) {
        return Number(number.toFixed(decimals));
    }

    /** A length in rem; a bare number is a ratio, left as it is. */
    function rem(length) {
        return /px$/.test(length) ? parseFloat(length) / BASE : parseFloat(length);
    }

    function sizeOf(setting) {
        return settings[setting.variable.replace("--line-height-", "--font-size-")] || null;
    }

    function currentSize(setting) {
        var size = sizeOf(setting);

        return size ? rem(size.choice || size.value) : 1;
    }

    function ratioOf(length, size) {
        return /(rem|px)$/.test(length) ? rem(length) / size : parseFloat(length);
    }

    function themeRatio(setting) {
        var size = sizeOf(setting);

        return ratioOf(setting.value, size ? rem(size.value) : 1);
    }

    /** The setting this one follows as long as it has no choice of its own (`var(--color-dark)`). */
    function followed(setting) {
        var match = /^var\(\s*(--[a-z0-9-]+)\s*\)$/.exec(setting.written);

        return match && settings[match[1]] ? settings[match[1]] : null;
    }

    function colorOf(setting) {
        var source = followed(setting);

        return setting.choice || (source ? colorOf(source) : setting.value);
    }

    /** What the server would store for this setting, "" for the value of the theme. */
    function choiceOf(setting) {
        if (setting.kind !== "line-height") {
            return setting.choice;
        }

        var size = sizeOf(setting);

        if (setting.ratio === null && !(size && size.choice)) {
            return "";
        }

        return rounded((setting.ratio === null ? themeRatio(setting) : setting.ratio) * currentSize(setting), 4) + "rem";
    }

    function choices() {
        var values = {};

        Object.keys(settings).sort().forEach(function (variable) {
            var choice = choiceOf(settings[variable]);

            if (choice) {
                values[variable] = choice;
            }
        });

        return values;
    }

    /* ---- The settings ------------------------------------------------ */

    each(root.querySelectorAll("[data-cms-style]"), function (row) {
        settings[row.dataset.cmsStyle] = {
            variable: row.dataset.cmsStyle,
            kind: row.dataset.kind,
            written: row.dataset.written,
            value: row.dataset.value,
            published: row.dataset.choice,
            choice: row.dataset.choice,
            ratio: null,
            row: row,
            input: row.querySelector("[data-cms-style-input]"),
            code: row.querySelector("[data-cms-style-code]"),
            reset: row.querySelector("[data-cms-style-reset]")
        };
    });

    function everySetting(act) {
        Object.keys(settings).forEach(function (variable) {
            act(settings[variable]);
        });
    }

    function backToPublished() {
        everySetting(function (setting) {
            setting.choice = setting.published;
        });
        everySetting(function (setting) {
            if (setting.kind === "line-height") {
                var ratio = setting.published ? ratioOf(setting.published, currentSize(setting)) : null;
                setting.ratio = ratio === null || Math.abs(ratio - themeRatio(setting)) < 0.005 ? null : rounded(ratio, 2);
            }
        });
    }

    function backToTheme(setting) {
        setting.choice = "";
        setting.ratio = null;
    }

    function take(setting, value) {
        if (setting.kind === "color") {
            setting.choice = !followed(setting) && value === setting.value ? "" : value;
        } else if (setting.kind === "size") {
            var size = rounded(parseFloat(value) / BASE, 4);
            setting.choice = Math.abs(size - rem(setting.value)) < 0.0005 ? "" : size + "rem";
        } else if (setting.kind === "line-height") {
            var ratio = parseFloat(value);
            setting.ratio = Math.abs(ratio - themeRatio(setting)) < 0.005 ? null : ratio;
        } else {
            setting.choice = value === setting.value ? "" : value;
        }
    }

    function usable(setting) {
        var input = setting.input;

        return input.type !== "number" || (input.value !== "" && parseFloat(input.value) >= parseFloat(input.min) && parseFloat(input.value) <= parseFloat(input.max));
    }

    function draw(setting) {
        var value = setting.choice || setting.value;

        if (setting.kind === "color") {
            value = colorOf(setting);
        } else if (setting.kind === "font") {
            value = setting.choice;
        } else if (setting.kind === "size") {
            value = String(rounded(rem(value) * BASE, 2));
        } else if (setting.kind === "line-height") {
            value = String(rounded(setting.ratio === null ? themeRatio(setting) : setting.ratio, 2));
        }

        // Not under the hand that types: "1." is on its way to "1.4".
        if (document.activeElement !== setting.input || setting.input.type !== "number") {
            setting.input.value = value;
            setting.input.classList.remove("is-invalid");
        }

        if (setting.code && document.activeElement !== setting.code) {
            setting.code.value = value;
            setting.code.classList.remove("is-invalid");
        }

        setting.reset.hidden = !(setting.kind === "line-height" ? setting.ratio !== null : setting.choice);
    }

    /* ---- The page in the frame --------------------------------------- */

    function pageDocument() {
        try {
            return frame.contentDocument;
        } catch (error) {
            return null;
        }
    }

    function cssOf(setting) {
        var choice = choiceOf(setting);

        if (!choice) {
            // The published stylesheet holds another value: the one of the theme is set over it.
            return setting.published ? (followed(setting) ? setting.written : setting.value) : "";
        }

        if (setting.kind !== "font") {
            return choice;
        }

        var option = Array.prototype.find.call(setting.input.options, function (one) { return one.value === choice; });

        return option ? option.dataset.css : "";
    }

    function loadFonts(page) {
        var loaded = frame.contentWindow.cmsStylesFonts = frame.contentWindow.cmsStylesFonts || {};

        each(root.querySelectorAll("[data-cms-font-list] [data-file]"), function (font) {
            if (!loaded[font.dataset.file]) {
                loaded[font.dataset.file] = true;
                page.fonts.add(new frame.contentWindow.FontFace(font.dataset.family, 'url("' + font.dataset.url + '")'));
            }
        });
    }

    function show() {
        var page = pageDocument();

        root.querySelector("[data-cms-styles-unreachable]").hidden = page !== null;

        if (!page || !page.documentElement) {
            return;
        }

        loadFonts(page);
        everySetting(function (setting) {
            var css = cssOf(setting);

            if (css) {
                page.documentElement.style.setProperty(setting.variable, css);
            } else {
                page.documentElement.style.removeProperty(setting.variable);
            }
        });
    }

    function fit() {
        var checked = widths.filter(function (one) { return one.checked; })[0];
        var width = checked ? parseInt(checked.value, 10) : stage.clientWidth;
        var scale = Math.min(1, stage.clientWidth / width);

        frame.style.width = width + "px";
        frame.style.height = stage.clientHeight / scale + "px";
        frame.style.transform = "scale(" + scale + ")";
        frame.style.marginLeft = Math.max(0, (stage.clientWidth - width * scale) / 2) + "px";
    }

    /** The settings of the headings for this screen, and their names at its sizes. */
    function showScreen(screen) {
        screens.forEach(function (one) {
            one.checked = one.value === screen;
        });
        each(root.querySelectorAll("[data-cms-styles-screen]"), function (group) {
            group.hidden = group.dataset.cmsStylesScreen !== screen;
        });
        drawSpecimens();
    }

    /** The name of each heading, in its weight and at a size in proportion to its own. */
    function drawSpecimens() {
        var mobile = screens.some(function (one) { return one.checked && one.value === "mobile"; });

        each(root.querySelectorAll("[data-cms-styles-heading]"), function (heading) {
            var level = "h" + heading.dataset.cmsStylesHeading;
            var specimen = heading.querySelector("[data-cms-styles-specimen]");
            var size = settings["--font-size-" + level + (mobile ? "-m" : "-d")];
            var weight = settings["--font-weight-" + level];

            if (size) {
                specimen.style.fontSize = Math.max(14, Math.min(36, rem(size.choice || size.value) * BASE * 0.7)) + "px";
            }

            if (weight) {
                specimen.style.fontWeight = weight.choice || weight.value;
            }
        });
    }

    function followTheFrame() {
        var page = pageDocument();

        if (page && page.location) {
            var path = page.location.pathname;
            pages.value = Array.prototype.some.call(pages.options, function (one) { return one.value === path; }) ? path : "";
        }

        show();
    }

    /* ---- The contrasts ----------------------------------------------- */

    function luminance(color) {
        var parts = [1, 3, 5].map(function (start) {
            var part = parseInt(color.substr(start, 2), 16) / 255;

            return part <= 0.04045 ? part / 12.92 : Math.pow((part + 0.055) / 1.055, 2.4);
        });

        return 0.2126 * parts[0] + 0.7152 * parts[1] + 0.0722 * parts[2];
    }

    function contrast(one, other) {
        var lights = [luminance(one), luminance(other)].sort(function (a, b) { return b - a; });

        return (lights[0] + 0.05) / (lights[1] + 0.05);
    }

    function watchContrasts() {
        var box = root.querySelector("[data-cms-styles-contrasts]");

        if (!box) {
            return;
        }

        var low = 0;

        each(box.querySelectorAll("[data-text]"), function (item) {
            var ratio = contrast(colorOf(settings[item.dataset.text]), colorOf(settings[item.dataset.background]));
            item.hidden = ratio >= EXPECTED_CONTRAST;
            // Rounded down: 4.49 is not 4.5.
            item.querySelector("[data-ratio]").textContent = (Math.floor(ratio * 10) / 10).toLocaleString(document.documentElement.lang || undefined);
            low += item.hidden ? 0 : 1;
        });

        box.hidden = low === 0;
    }

    /* ---- All of it ---------------------------------------------------- */

    var online = "";

    function dirty() {
        return JSON.stringify(choices()) !== online;
    }

    function refresh() {
        var changed = dirty();

        everySetting(draw);
        drawSpecimens();
        show();
        watchContrasts();
        root.querySelector("[data-cms-styles-dirty]").hidden = !changed;
        root.querySelector("[data-cms-styles-discard]").hidden = !changed;
        root.querySelector("[data-cms-styles-theme]").hidden = Object.keys(choices()).length === 0;

        if (publishForm) {
            publishForm.querySelector("button").setAttribute("aria-disabled", changed ? "false" : "true");
        }
    }

    everySetting(function (setting) {
        setting.input.addEventListener(setting.input.tagName === "SELECT" ? "change" : "input", function () {
            var valid = usable(setting);
            setting.input.classList.toggle("is-invalid", !valid);

            if (valid) {
                take(setting, setting.input.value);
                refresh();
            }
        });
        // A value out of bounds was never taken: the field says again what is on trial.
        setting.input.addEventListener("blur", function () {
            window.setTimeout(refresh, 0);
        });

        if (setting.code) {
            setting.code.addEventListener("input", function () {
                var code = setting.code.value.trim().toLowerCase().replace(/^#?/, "#").replace(/^#([0-9a-f])([0-9a-f])([0-9a-f])$/, "#$1$1$2$2$3$3");
                var valid = /^#[0-9a-f]{6}$/.test(code);
                setting.code.classList.toggle("is-invalid", !valid);

                if (valid) {
                    take(setting, code);
                    refresh();
                }
            });
            setting.code.addEventListener("blur", function () {
                window.setTimeout(refresh, 0);
            });
        }

        setting.reset.addEventListener("click", function () {
            backToTheme(setting);
            refresh();
            setting.input.focus();
        });
    });

    root.querySelector("[data-cms-styles-discard]").addEventListener("click", function () {
        backToPublished();
        refresh();
    });

    root.querySelector("[data-cms-styles-theme]").addEventListener("click", function () {
        everySetting(backToTheme);
        refresh();
    });

    screens.forEach(function (one) {
        one.addEventListener("change", function () {
            var mobile = one.value === "mobile";
            var suited = widths.filter(function (width) { return parseInt(width.value, 10) < MOBILE_BELOW === mobile; });

            // The size of a heading on a mobile is seen on a mobile.
            if (suited.length) {
                suited[suited.length - 1].checked = true;
            }

            showScreen(one.value);
            fit();
        });
    });

    widths.forEach(function (one) {
        one.addEventListener("change", function () {
            showScreen(parseInt(one.value, 10) < MOBILE_BELOW ? "mobile" : "desktop");
            fit();
        });
    });

    pages.addEventListener("change", function () {
        if (pages.value) {
            frame.src = pages.value;
        }
    });

    frame.addEventListener("load", followTheFrame);

    if (publishForm) {
        publishForm.addEventListener("submit", function (event) {
            if (!dirty()) {
                event.preventDefault();

                return;
            }

            publishForm.querySelector('[name="values"]').value = JSON.stringify(choices());
            leaving = true;
        });
    }

    window.addEventListener("beforeunload", function (event) {
        if (!leaving && dirty()) {
            event.preventDefault();
            event.returnValue = "";
        }
    });

    /* ---- The fonts of the site ---------------------------------------- */

    var fontFile = root.querySelector("[data-cms-font-file]");
    var fontError = root.querySelector("[data-cms-font-error]");
    var fontList = root.querySelector("[data-cms-font-list]");

    function say(message) {
        fontError.textContent = message;
        fontError.hidden = !message;
    }

    function send(url, data) {
        data.append("_token", document.querySelector('meta[name="bo-token"]').content);

        return fetch(url, { method: "POST", body: data, headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" }, credentials: "same-origin" }).then(function (response) {
            return response.json().then(function (answer) {
                if (!response.ok) {
                    throw new Error(answer.message || fontFile.dataset.failed);
                }

                return answer;
            }, function () {
                throw new Error(fontFile.dataset.failed);
            });
        });
    }

    function addFont(font) {
        var item = root.querySelector("[data-cms-font-template]").content.firstElementChild.cloneNode(true);
        item.dataset.file = font.file;
        item.dataset.url = font.url;
        item.dataset.family = font.label;
        item.querySelector("span").textContent = font.label;
        fontList.appendChild(item);

        each(root.querySelectorAll("[data-cms-style-files]"), function (group) {
            var option = document.createElement("option");
            option.value = font.choice;
            option.textContent = font.label;
            option.dataset.css = font.css;
            group.appendChild(option);
        });
    }

    function removeFont(item) {
        var choice = "file:" + item.dataset.file;

        everySetting(function (setting) {
            if (setting.choice === choice) {
                backToTheme(setting);
            }
        });
        each(root.querySelectorAll("[data-cms-style-files] option"), function (option) {
            if (option.value === choice) {
                option.remove();
            }
        });
        item.remove();
    }

    if (fontFile) {
        fontFile.addEventListener("change", function () {
            var file = fontFile.files[0];
            say("");

            if (!file) {
                return;
            }

            if (file.size > parseInt(root.dataset.fontBytes, 10)) {
                say(fontFile.dataset.tooLarge);
                fontFile.value = "";

                return;
            }

            var data = new FormData();
            data.append("font", file);
            fontFile.disabled = true;
            send(root.dataset.fontAdd, data).then(function (font) {
                addFont(font);
                refresh();
            }).catch(function (error) {
                say(error.message);
            }).then(function () {
                fontFile.disabled = false;
                fontFile.value = "";
            });
        });

        fontList.addEventListener("click", function (event) {
            var button = event.target.closest("[data-cms-font-delete]");

            if (!button) {
                return;
            }

            var item = button.closest("[data-file]");
            var data = new FormData();
            data.append("file", item.dataset.file);
            say("");
            button.disabled = true;
            send(root.dataset.fontDelete, data).then(function () {
                removeFont(item);
                refresh();
            }).catch(function (error) {
                button.disabled = false;
                say(error.message);
            });
        });
    }

    backToPublished();
    online = JSON.stringify(choices());
    fit();
    refresh();

    if (window.ResizeObserver) {
        new ResizeObserver(fit).observe(stage);
    }

    // Loaded before this script ran: its `load` is gone.
    if (pageDocument() && pageDocument().readyState === "complete") {
        followTheFrame();
    }
})();
