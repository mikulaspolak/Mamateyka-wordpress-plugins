(function () {
  "use strict";

  var root = document.querySelector("[data-umysly-admin]");
  if (!root) {
    return;
  }

  var widget = root.querySelector("[data-umysly-intentions]");
  var dialog = root.querySelector("[data-umysly-dialog]");
  var toast = root.querySelector("[data-umysly-toast]");
  var toastTimer = null;
  var lastTrigger = null;
  var busy = false;

  // The four celebration types are fixed; an ordinary day has the empty value.
  var TYPE_OPTIONS = [
    { value: "slávnosť", label: "Slávnosť" },
    { value: "sviatok", label: "Sviatok" },
    { value: "spomienka", label: "Spomienka" },
    { value: "", label: "Bežný deň" },
  ];

  var PENCIL_ICON =
    '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M3 14.5V17h2.5L15 7.5 12.5 5 3 14.5zM16.7 5.8a.9.9 0 0 0 0-1.3l-1.2-1.2a.9.9 0 0 0-1.3 0l-1 1 2.5 2.5 1-1z" fill="currentColor"/></svg>';

  function el(tag, attributes, children) {
    var node = document.createElement(tag);
    Object.keys(attributes || {}).forEach(function (key) {
      var value = attributes[key];
      if (value === null || value === undefined || value === false) {
        return;
      }
      if (key === "text") {
        node.textContent = value;
      } else if (key === "className") {
        node.className = value;
      } else if (key === "htmlFor") {
        node.htmlFor = value;
      } else if (key === "value") {
        node.value = value;
      } else if (value === true) {
        node.setAttribute(key, "");
      } else {
        node.setAttribute(key, String(value));
      }
    });
    (children || []).forEach(function (child) {
      node.appendChild(child);
    });
    return node;
  }

  function request(action, params) {
    var body = new FormData();
    body.append("action", action);
    body.append("nonce", root.getAttribute("data-nonce"));
    body.append("page_id", root.getAttribute("data-page-id"));
    Object.keys(params || {}).forEach(function (key) {
      body.append(key, params[key]);
    });

    return fetch(root.getAttribute("data-ajax-url"), {
      method: "POST",
      credentials: "same-origin",
      body: body,
    })
      .then(function (response) {
        return response.json().then(
          function (json) {
            if (json && typeof json === "object") {
              return json;
            }
            return failure(
              "Server odpovedal neočakávane (" +
                response.status +
                "). Obnovte stránku.",
            );
          },
          function () {
            return failure(
              "Server odpovedal neočakávane (" +
                response.status +
                "). Obnovte stránku.",
            );
          },
        );
      })
      .catch(function () {
        return failure(
          "Spojenie so serverom zlyhalo. Skontrolujte pripojenie a skúste to znova.",
        );
      });
  }

  function failure(message) {
    return { success: false, data: { message: message, fields: {} } };
  }

  // An undo is {action, params}: the toast gets a "Vrátiť" button for 10 seconds.
  function showToast(message, isError, undo) {
    window.clearTimeout(toastTimer);
    toast.textContent = "";
    toast.className = "umysly-admin__toast" + (isError ? " is-error" : "");
    toast.appendChild(el("span", { text: message }));

    if (undo) {
      var undoButton = el("button", {
        type: "button",
        className: "umysly-admin__toast-action",
        text: "Vrátiť",
      });
      undoButton.addEventListener("click", function () {
        undoButton.disabled = true;
        request(undo.action, undo.params).then(function (json) {
          if (json.success) {
            applyResult(json.data);
          } else {
            showToast(json.data.message, true);
          }
        });
      });
      toast.appendChild(undoButton);
    }

    toast.hidden = false;
    toastTimer = window.setTimeout(
      function () {
        toast.hidden = true;
      },
      undo ? 10000 : isError ? 9000 : 5000,
    );
  }

  // Month arrows next to the month picker: they click the neighbouring option of the picker.
  function monthOptions() {
    return Array.prototype.slice.call(
      widget.querySelectorAll("[data-umysly-intentions-month-option]"),
    );
  }

  function syncMonthNav() {
    var options = monthOptions();
    var index = options.findIndex(function (option) {
      return option.getAttribute("aria-selected") === "true";
    });
    var prev = widget.querySelector('[data-umysly-action="month-prev"]');
    var next = widget.querySelector('[data-umysly-action="month-next"]');
    if (prev) {
      prev.disabled = index <= 0;
    }
    if (next) {
      next.disabled = index < 0 || index >= options.length - 1;
    }
  }

  function stepMonth(delta) {
    var options = monthOptions();
    var index = options.findIndex(function (option) {
      return option.getAttribute("aria-selected") === "true";
    });
    if (options[index + delta]) {
      options[index + delta].click();
    }
    window.setTimeout(syncMonthNav, 0);
  }

  // "Show only Masses without an intention" is a view setting that survives month changes.
  var onlyMissing = false;

  function syncMissingToggle() {
    widget.classList.toggle("is-only-missing", onlyMissing);
    Array.prototype.forEach.call(
      widget.querySelectorAll('[data-umysly-action="toggle-missing"]'),
      function (button) {
        button.setAttribute("aria-pressed", onlyMissing ? "true" : "false");
        button.textContent = onlyMissing
          ? "Zobraziť všetky"
          : "Zobraziť len neobsadené";
      },
    );
  }

  widget.addEventListener("click", function () {
    window.setTimeout(syncMonthNav, 0);
  });
  widget.addEventListener("keyup", function () {
    window.setTimeout(syncMonthNav, 0);
  });
  window.setTimeout(syncMonthNav, 0);

  function replacePanel(month, html) {
    var current = widget.querySelector(
      '[data-umysly-intentions-panel="' + month + '"]',
    );
    var holder = document.createElement("div");
    holder.innerHTML = html;
    var fresh = holder.firstElementChild;

    if (!current || !fresh) {
      window.location.reload();
      return;
    }

    fresh.hidden = current.hidden;
    fresh.classList.toggle(
      "is-active",
      current.classList.contains("is-active"),
    );
    current.parentNode.replaceChild(fresh, current);
    syncMissingToggle();
    widget.dispatchEvent(new CustomEvent("umysly:refresh"));
  }

  function highlightDay(date) {
    var day =
      date &&
      widget.querySelector('.umysly-intentions__day[data-date="' + date + '"]');
    if (!day) {
      return;
    }
    day.setAttribute("tabindex", "-1");
    day.focus({ preventScroll: true });
    day.classList.add("is-flash");
    window.setTimeout(function () {
      day.classList.remove("is-flash");
    }, 1800);
  }

  function applyResult(data) {
    if (data.stats) {
      updateStats(data.stats);
    }
    if (data.panel_html) {
      replacePanel(data.month, data.panel_html);
      highlightDay(data.date);
    }
    if (data.general_html !== undefined) {
      replaceGeneral(data);
    }
    showToast(data.message, false, data.undo);
  }

  function buildRadioField(spec) {
    var fieldset = el("fieldset", {
      className: "umysly-admin__field umysly-admin__radios",
    });
    fieldset.appendChild(el("legend", { text: spec.label }));

    spec.options.forEach(function (option, index) {
      var id = "umysly-field-" + spec.name + "-" + index;
      var radio = el("input", { type: "radio", id: id, name: spec.name });
      radio.value = option.value;
      radio.checked = option.value === (spec.value || "");
      fieldset.appendChild(
        el("label", { className: "umysly-admin__radio", htmlFor: id }, [
          radio,
          el("span", { text: option.label }),
        ]),
      );
    });

    if (spec.hint) {
      fieldset.appendChild(
        el("small", { className: "umysly-admin__hint", text: spec.hint }),
      );
    }
    fieldset.appendChild(
      el("span", {
        className: "umysly-admin__field-error",
        "data-error-for": spec.name,
        hidden: true,
      }),
    );
    return fieldset;
  }

  var TIME_LIMITS = { hour: 23, minute: 59 };

  function pad2(number) {
    return ("0" + number).slice(-2);
  }

  // 24-hour time made of two segments (HH, MM) that take digits straight from the keyboard.
  // The segments are borderless inputs only so that touch devices show a numeric keypad.
  // options: onChange(value) with "HH:MM" or "" while incomplete, onEnter, steppers (arrow buttons).
  function buildTimeSegments(initial, options) {
    var parts = /^(\d{2}):(\d{2})$/.exec(initial || "");
    var values = { hour: parts ? parts[1] : "", minute: parts ? parts[2] : "" };
    // First digit of a two-digit entry that still waits for its second digit.
    var pending = { hour: "", minute: "" };
    var inputs = {};

    function value() {
      return values.hour && values.minute ? values.hour + ":" + values.minute : "";
    }

    function render() {
      Object.keys(inputs).forEach(function (kind) {
        var input = inputs[kind];
        input.value = values[kind];
        if (values[kind] === "") {
          input.removeAttribute("aria-valuenow");
        } else {
          input.setAttribute("aria-valuenow", String(+values[kind]));
        }
      });
    }

    function changed() {
      render();
      if (options.onChange) {
        options.onChange(value());
      }
    }

    function focusSegment(kind) {
      inputs[kind].focus();
    }

    function type(kind, digit) {
      var max = TIME_LIMITS[kind];
      if (pending[kind] === "") {
        values[kind] = pad2(digit);
        // A digit that cannot start a valid number is the whole entry (7 -> 07).
        if (digit > Math.floor(max / 10)) {
          changed();
          if (kind === "hour") {
            focusSegment("minute");
          }
          return;
        }
        pending[kind] = String(digit);
        changed();
        return;
      }

      values[kind] = pad2(Math.min(max, +(pending[kind] + digit)));
      pending[kind] = "";
      changed();
      if (kind === "hour") {
        focusSegment("minute");
      }
    }

    function step(kind, delta) {
      var max = TIME_LIMITS[kind];
      var current = values[kind] === "" ? (delta > 0 ? -1 : max + 1) : +values[kind];
      values[kind] = pad2((current + delta + max + 1) % (max + 1));
      pending[kind] = "";
      changed();
    }

    function clear(kind) {
      values[kind] = "";
      pending[kind] = "";
      changed();
    }

    function setAll(text) {
      var match =
        /^\s*(\d{1,2})\s*[:.,\s]\s*(\d{1,2})\s*$/.exec(text) ||
        /^\s*(\d{2})(\d{2})\s*$/.exec(text);
      if (!match || +match[1] > TIME_LIMITS.hour || +match[2] > TIME_LIMITS.minute) {
        return;
      }
      values.hour = pad2(+match[1]);
      values.minute = pad2(+match[2]);
      pending.hour = "";
      pending.minute = "";
      changed();
    }

    function segment(kind, label) {
      var input = el("input", {
        type: "text",
        className: "umysly-time-segment",
        role: "spinbutton",
        inputmode: "numeric",
        autocomplete: "off",
        spellcheck: "false",
        placeholder: "––",
        "aria-label": label,
        "aria-valuemin": "0",
        "aria-valuemax": String(TIME_LIMITS[kind]),
        "data-no-autofocus": true,
      });
      inputs[kind] = input;

      input.addEventListener("focus", function () {
        pending[kind] = "";
        input.select();
      });
      input.addEventListener("mouseup", function (event) {
        event.preventDefault();
      });
      input.addEventListener("keydown", function (event) {
        var key = event.key;
        if (event.ctrlKey || event.metaKey || event.altKey) {
          return;
        }
        if (/^\d$/.test(key)) {
          event.preventDefault();
          type(kind, +key);
        } else if (key === "ArrowUp" || key === "ArrowDown") {
          event.preventDefault();
          step(kind, key === "ArrowUp" ? 1 : -1);
        } else if (key === "Backspace" || key === "Delete") {
          event.preventDefault();
          if (key === "Backspace" && kind === "minute" && values.minute === "") {
            focusSegment("hour");
          } else {
            clear(kind);
          }
        } else if (key === "ArrowLeft" && kind === "minute") {
          event.preventDefault();
          focusSegment("hour");
        } else if (key === "ArrowRight" && kind === "hour") {
          event.preventDefault();
          focusSegment("minute");
        } else if ([":", ".", ",", " "].indexOf(key) !== -1) {
          event.preventDefault();
          if (kind === "hour") {
            focusSegment("minute");
          }
        } else if (key === "Enter") {
          event.preventDefault();
          event.stopPropagation();
          if (options.onEnter) {
            options.onEnter();
          }
        } else if (key.length === 1) {
          event.preventDefault();
        }
      });
      // Soft keyboards often report no usable key on keydown.
      input.addEventListener("input", function (event) {
        String(event.data || "")
          .replace(/\D/g, "")
          .split("")
          .forEach(function (digit) {
            type(kind, +digit);
          });
        render();
      });
      input.addEventListener("paste", function (event) {
        event.preventDefault();
        setAll(
          (event.clipboardData && event.clipboardData.getData("text")) || "",
        );
      });
      return input;
    }

    function column(kind, label) {
      var input = segment(kind, label);
      if (!options.steppers) {
        return input;
      }

      function arrow(delta, text, name) {
        var button = el("button", {
          type: "button",
          className: "umysly-time-stepper",
          tabindex: "-1",
          "aria-label": name + " – " + label.toLowerCase(),
          text: text,
        });
        button.addEventListener("mousedown", function (event) {
          event.preventDefault();
        });
        button.addEventListener("click", function () {
          step(kind, delta);
          input.focus();
        });
        return button;
      }

      return el("span", { className: "umysly-time-column" }, [
        arrow(1, "▲", "Zvýšiť"),
        input,
        arrow(-1, "▼", "Znížiť"),
      ]);
    }

    var node = el(
      "span",
      {
        className:
          "umysly-time-segments" + (options.steppers ? " has-steppers" : ""),
        role: "group",
        "aria-label": "Čas (24-hodinový formát)",
      },
      [
        column("hour", "Hodiny"),
        el("span", {
          className: "umysly-time-segments__colon",
          text: ":",
          "aria-hidden": "true",
        }),
        column("minute", "Minúty"),
      ],
    );
    render();

    return {
      node: node,
      inputs: inputs,
      value: value,
      focus: function () {
        focusSegment(values.hour === "" ? "hour" : "minute");
      },
    };
  }

  // Inline time entry (new mass): always visible, typed straight into the segments.
  function buildTimeField(spec) {
    var labelId = "umysly-field-" + spec.name + "-label";
    var hidden = el("input", { type: "hidden", name: spec.name });
    var segments = buildTimeSegments(spec.value, {
      onChange: function (time) {
        hidden.value = time;
      },
    });
    hidden.value = segments.value();
    // Lets showErrors() focus the field through its hidden input.
    hidden.focus = function () {
      segments.inputs.hour.focus();
    };

    return el(
      "div",
      {
        className: "umysly-admin__field umysly-time-picker",
        role: "group",
        "aria-labelledby": labelId,
      },
      [
        el("span", {
          id: labelId,
          className: "umysly-time-picker__label",
          text: spec.label,
        }),
        hidden,
        segments.node,
        el("span", {
          className: "umysly-admin__field-error",
          "data-error-for": spec.name,
          hidden: true,
        }),
      ],
    );
  }

  // Dialog header of an existing mass: "date · time ✎". The pencil opens a small time picker
  // above the dialog; changes apply immediately and Enter, Esc or a click outside close it.
  function buildTimeHeader(dateLabel, time) {
    var hidden = el("input", { type: "hidden", name: "time" });
    hidden.value = time;
    var shown = el("span", { className: "umysly-time-edit__value", text: time });
    var pencil = el("button", {
      type: "button",
      className: "umysly-admin__icon-button is-small",
      "aria-label": "Zmeniť čas omše",
      title: "Zmeniť čas omše",
      "aria-haspopup": "dialog",
      "aria-expanded": "false",
    });
    pencil.innerHTML = PENCIL_ICON;

    var line = el(
      "p",
      { className: "umysly-admin__dialog-subtitle umysly-time-edit" },
      [
        document.createTextNode(dateLabel + " · "),
        shown,
        pencil,
        hidden,
      ],
    );
    var header = el("div", { className: "umysly-time-edit__wrap" }, [
      line,
      el("span", {
        className: "umysly-admin__field-error",
        "data-error-for": "time",
        hidden: true,
      }),
    ]);
    var overlay = null;

    function close() {
      if (!overlay) {
        return;
      }
      overlay.remove();
      overlay = null;
      pencil.setAttribute("aria-expanded", "false");
      pencil.focus();
    }

    function open() {
      var segments = buildTimeSegments(hidden.value, {
        steppers: true,
        onChange: function (next) {
          // An unfinished entry keeps the last complete time.
          if (next) {
            hidden.value = next;
            shown.textContent = next;
          }
        },
        onEnter: close,
      });
      var box = el(
        "div",
        {
          className: "umysly-time-popup__box",
          role: "dialog",
          "aria-label": "Zmeniť čas omše",
        },
        [
          segments.node,
          el("small", {
            className: "umysly-admin__hint",
            text: "Píšte číslice alebo použite šípky ↑ ↓. Enter potvrdí.",
          }),
        ],
      );
      overlay = el("div", { className: "umysly-time-popup" }, [box]);
      overlay.addEventListener("click", function (event) {
        if (event.target === overlay) {
          close();
        }
      });
      overlay.addEventListener("keydown", function (event) {
        var target = event.target;
        if (event.key === "Escape") {
          event.preventDefault();
          event.stopPropagation();
          close();
        } else if (event.key === "Tab") {
          event.preventDefault();
          if (
            event.shiftKey
              ? target === segments.inputs.hour
              : target === segments.inputs.minute
          ) {
            close();
          } else {
            (event.shiftKey ? segments.inputs.hour : segments.inputs.minute).focus();
          }
        }
      });
      header.appendChild(overlay);
      pencil.setAttribute("aria-expanded", "true");
      segments.inputs.hour.focus();
    }

    pencil.addEventListener("click", function () {
      if (overlay) {
        close();
      } else {
        open();
      }
    });

    return header;
  }

  function buildField(spec) {
    if (spec.type === "radio") {
      return buildRadioField(spec);
    }
    if (spec.type === "time") {
      return buildTimeField(spec);
    }

    var id = "umysly-field-" + spec.name;
    var input;
    if (spec.type === "textarea") {
      input = el("textarea", { rows: spec.rows || 3 });
    } else if (spec.type === "select") {
      input = el(
        "select",
        {},
        spec.options.map(function (option) {
          return el("option", { value: option.value, text: option.label });
        }),
      );
    } else {
      input = el("input", { type: spec.type || "text" });
    }

    input.id = id;
    input.name = spec.name;
    input.value = spec.value || "";
    if (spec.type !== "select") {
      input.setAttribute("autocomplete", "off");
    }
    if (spec.required) {
      input.required = true;
    }
    if (spec.maxLength) {
      input.maxLength = spec.maxLength;
    }
    if (spec.inputMode) {
      input.setAttribute("inputmode", spec.inputMode);
    }
    if (spec.placeholder) {
      input.placeholder = spec.placeholder;
    }
    var wrapper = el("div", { className: "umysly-admin__field" }, [
      el("label", { htmlFor: id, text: spec.label }),
      input,
    ]);
    if (spec.suggestions && spec.suggestions.length) {
      var listId = id + "-list";
      input.setAttribute("list", listId);
      wrapper.appendChild(
        el(
          "datalist",
          { id: listId },
          spec.suggestions.map(function (name) {
            return el("option", { value: name });
          }),
        ),
      );
    }
    if (spec.hint) {
      wrapper.appendChild(
        el("small", { className: "umysly-admin__hint", text: spec.hint }),
      );
    }
    wrapper.appendChild(
      el("span", {
        className: "umysly-admin__field-error",
        "data-error-for": spec.name,
        hidden: true,
      }),
    );
    return wrapper;
  }

  function clearErrors(form) {
    Array.prototype.forEach.call(
      form.querySelectorAll("[data-error-for]"),
      function (node) {
        node.hidden = true;
        node.textContent = "";
      },
    );
    Array.prototype.forEach.call(
      form.querySelectorAll("[aria-invalid]"),
      function (node) {
        node.removeAttribute("aria-invalid");
      },
    );
    var general = form.querySelector(".umysly-admin__form-error");
    general.hidden = true;
    general.textContent = "";
  }

  function showErrors(form, data) {
    var focused = false;
    Object.keys(data.fields || {}).forEach(function (name) {
      var holder = form.querySelector('[data-error-for="' + name + '"]');
      var input = form.querySelector('[name="' + name + '"]');
      if (holder) {
        holder.textContent = data.fields[name];
        holder.hidden = false;
      }
      if (input) {
        input.setAttribute("aria-invalid", "true");
        if (!focused) {
          input.focus();
          focused = true;
        }
      }
    });

    var general = form.querySelector(".umysly-admin__form-error");
    general.textContent = data.message;
    general.hidden = false;
  }

  // Esc closes the time popup first, not the dialog behind it.
  dialog.addEventListener("cancel", function (event) {
    if (dialog.querySelector(".umysly-time-popup")) {
      event.preventDefault();
    }
  });

  function closeDialog() {
    if (typeof dialog.close === "function") {
      dialog.close();
    } else {
      dialog.removeAttribute("open");
    }
    if (lastTrigger && document.body.contains(lastTrigger)) {
      lastTrigger.focus();
    }
  }

  // options: title, subtitle, body (node), fields, submitLabel, danger, action, params, secondary {label, onClick}
  function openDialog(options) {
    dialog.textContent = "";

    var form = el("form", { className: "umysly-admin__form" });
    form.appendChild(
      el("h3", {
        id: "umysly-dialog-title",
        className: "umysly-admin__dialog-title",
        text: options.title,
      }),
    );
    if (options.header) {
      form.appendChild(options.header);
    } else if (options.subtitle) {
      form.appendChild(
        el("p", {
          className: "umysly-admin__dialog-subtitle",
          text: options.subtitle,
        }),
      );
    }
    if (options.body) {
      form.appendChild(options.body);
    }
    (options.fields || []).forEach(function (spec) {
      form.appendChild(buildField(spec));
    });
    form.appendChild(
      el("p", {
        className: "umysly-admin__form-error",
        role: "alert",
        hidden: true,
      }),
    );

    var cancel = el("button", {
      type: "button",
      className: "umysly-admin__button is-secondary",
      text: "Zrušiť",
    });
    var submit = el("button", {
      type: "submit",
      className:
        "umysly-admin__button " +
        (options.danger ? "is-danger-solid" : "is-primary"),
      text: options.submitLabel,
    });
    var actions = el("div", { className: "umysly-admin__dialog-actions" });
    if (options.secondary) {
      var secondary = el("button", {
        type: "button",
        className:
          "umysly-admin__button is-danger umysly-admin__dialog-secondary",
      });
      secondary.appendChild(
        el("span", {
          className: "umysly-admin__dialog-label--desktop",
          text: options.secondary.label,
        }),
      );
      secondary.appendChild(
        el("span", {
          className: "umysly-admin__dialog-label--mobile",
          text: options.secondary.mobileLabel || options.secondary.label,
        }),
      );
      secondary.addEventListener("click", options.secondary.onClick);
      actions.appendChild(secondary);
    }
    actions.appendChild(cancel);
    actions.appendChild(submit);
    form.appendChild(actions);

    cancel.addEventListener("click", closeDialog);
    form.addEventListener("submit", function (event) {
      event.preventDefault();
      if (busy) {
        return;
      }

      var params = {};
      Object.keys(options.params || {}).forEach(function (key) {
        params[key] = options.params[key];
      });
      Array.prototype.forEach.call(form.elements, function (field) {
        if (!field.name || (field.type === "radio" && !field.checked)) {
          return;
        }
        params[field.name] = field.value;
      });

      clearErrors(form);
      if (options.validate && !options.validate(form)) {
        return;
      }
      busy = true;
      submit.disabled = true;
      submit.textContent = "Ukladám…";

      request(options.action, params).then(function (json) {
        busy = false;
        submit.disabled = false;
        submit.textContent = options.submitLabel;
        if (json.success) {
          closeDialog();
          applyResult(json.data);
        } else {
          showErrors(form, json.data);
        }
      });
    });

    dialog.appendChild(form);
    if (dialog.open || dialog.hasAttribute("open")) {
      // The delete confirmation replaces the edit form inside the already open dialog.
    } else if (typeof dialog.showModal === "function") {
      dialog.showModal();
    } else {
      dialog.setAttribute("open", "");
    }

    var first = form.querySelector(
      'input:not([type="hidden"]):not([data-no-autofocus]), textarea, select',
    );
    if (first) {
      first.focus();
    }
  }

  function intentionAndDonationFields(source) {
    return [
      {
        name: "intention",
        label: "Úmysel",
        type: "textarea",
        value: source.intention,
        maxLength: 500,
        hint: "Napr.: ZBP, BP, †",
      },
      {
        name: "donation",
        label: "Milodar (€)",
        value: source.donation,
        inputMode: "decimal",
        placeholder: "napr. 10 alebo 12,50",
        hint: "Zobrazuje sa iba tu, verejne sa nezverejňuje.",
      },
      {
        name: "note",
        label: "Poznámka",
        type: "textarea",
        rows: 2,
        value: source.note,
        maxLength: 300,
        hint: "Zobrazuje sa iba tu, verejne sa nezverejňuje.",
      },
    ];
  }

  function formatDonation(value) {
    if (!value) {
      return "";
    }
    var number = parseFloat(value);
    var text = Number.isInteger(number)
      ? String(number)
      : number.toFixed(2).replace(".", ",");
    return text + " €";
  }

  function todayOnUserComputer() {
    var now = new Date();
    return [
      now.getFullYear(),
      String(now.getMonth() + 1).padStart(2, "0"),
      String(now.getDate()).padStart(2, "0"),
    ].join("-");
  }

  // The month that is currently shown in the month picker.
  function selectedMonth() {
    var option = widget.querySelector(
      '[data-umysly-intentions-month-option][aria-selected="true"]',
    );
    if (option) {
      return option.getAttribute("data-month");
    }
    var panel = widget.querySelector("[data-umysly-intentions-panel]");
    return panel ? panel.getAttribute("data-umysly-intentions-panel") : null;
  }

  function openAddDialog() {
    var days = Array.prototype.map.call(
      widget.querySelectorAll(".umysly-intentions__day[data-date]"),
      function (day) {
        return {
          value: day.getAttribute("data-date"),
          label: day.getAttribute("data-date-label"),
        };
      },
    );
    if (!days.length) {
      return;
    }

    var availableDates = {};
    days.forEach(function (day) {
      availableDates[day.value] = day.label || day.value;
    });
    days.sort(function (a, b) {
      return a.value.localeCompare(b.value);
    });

    var minimum = days[0].value;
    var maximum = days[days.length - 1].value;
    var minimumDate = parseDate(minimum);
    var maximumDate = parseDate(maximum);
    var minMonth =
      minimumDate.getUTCFullYear() * 12 + minimumDate.getUTCMonth();
    var maxMonth =
      maximumDate.getUTCFullYear() * 12 + maximumDate.getUTCMonth();
    var activeMonth = selectedMonth() || minimum.slice(0, 7);
    var initial = parseDate(activeMonth + "-01");
    var month = initial.getUTCFullYear() * 12 + initial.getUTCMonth();
    month = Math.max(minMonth, Math.min(maxMonth, month));
    var today = todayOnUserComputer();

    var dateInput = el("input", { type: "hidden", name: "date" });
    var calendar = el("div", {
      className: "umysly-date-picker",
      "data-umysly-date-picker": true,
    });
    var previous = el("button", {
      type: "button",
      className: "umysly-print__nav",
      "aria-label": "Predchádzajúci mesiac",
      text: "‹",
    });
    var next = el("button", {
      type: "button",
      className: "umysly-print__nav",
      "aria-label": "Nasledujúci mesiac",
      text: "›",
    });
    var title = el("strong", { className: "umysly-print__month" });
    var weeks = el("div", {
      className: "umysly-date-picker__weeks",
      role: "group",
      "aria-label": "Dni v mesiaci",
    });
    var selectedLabel = el("p", {
      className: "umysly-date-picker__selected",
      text: "Vyberte deň.",
      "aria-live": "polite",
    });
    var dateError = el("span", {
      className: "umysly-admin__field-error",
      "data-error-for": "date",
      hidden: true,
    });

    calendar.appendChild(
      el("span", { className: "umysly-date-picker__label", text: "Deň" }),
    );
    calendar.appendChild(dateInput);
    calendar.appendChild(
      el("div", { className: "umysly-print__head" }, [previous, title, next]),
    );

    var weekdays = el("div", {
      className: "umysly-print__weekdays",
      "aria-hidden": "true",
    });
    ["Po", "Ut", "St", "Št", "Pi", "So", "Ne"].forEach(function (name) {
      weekdays.appendChild(el("span", { text: name }));
    });
    calendar.appendChild(weekdays);
    calendar.appendChild(weeks);
    calendar.appendChild(selectedLabel);
    calendar.appendChild(dateError);

    function renderCalendar() {
      var year = Math.floor(month / 12);
      var monthIndex = month % 12;
      title.textContent = MONTH_NAMES[monthIndex] + " " + year;
      previous.disabled = month <= minMonth;
      next.disabled = month >= maxMonth;
      weeks.textContent = "";

      var firstDay = new Date(Date.UTC(year, monthIndex, 1));
      var leading = (firstDay.getUTCDay() + 6) % 7;
      var dayCount = new Date(Date.UTC(year, monthIndex + 1, 0)).getUTCDate();
      var rowCount = Math.ceil((leading + dayCount) / 7);

      for (var rowIndex = 0; rowIndex < rowCount; rowIndex += 1) {
        var row = el("div", {
          className: "umysly-date-picker__week",
          role: "group",
          "aria-label": "Týždeň " + (rowIndex + 1),
        });

        for (var column = 0; column < 7; column += 1) {
          var dayNumber = rowIndex * 7 + column - leading + 1;
          if (dayNumber < 1 || dayNumber > dayCount) {
            row.appendChild(
              el("span", {
                className: "umysly-date-picker__blank",
                "aria-hidden": "true",
              }),
            );
            continue;
          }

          var date = formatDate(
            new Date(Date.UTC(year, monthIndex, dayNumber)),
          );
          var dateObject = parseDate(date);
          var weekday = dateObject.getUTCDay();
          var classes = "umysly-date-picker__day";
          if (date === today) {
            classes += " is-today";
          }
          var dayButton = el("button", {
            type: "button",
            className: classes,
            text: dayNumber,
            "data-date": date,
            "aria-label":
              WEEKDAY_NAMES[weekday] +
              " " +
              dateObject.getUTCDate() +
              "." +
              (dateObject.getUTCMonth() + 1) +
              "." +
              year,
            "aria-pressed": date === dateInput.value ? "true" : "false",
            disabled: !availableDates[date],
          });
          row.appendChild(dayButton);
        }

        weeks.appendChild(row);
      }
    }

    function selectDate(date) {
      dateInput.value = date;
      selectedLabel.textContent = "Vybraný deň: " + availableDates[date];
      dateError.hidden = true;
      renderCalendar();
    }

    previous.addEventListener("click", function () {
      if (month > minMonth) {
        month -= 1;
        renderCalendar();
      }
    });
    next.addEventListener("click", function () {
      if (month < maxMonth) {
        month += 1;
        renderCalendar();
      }
    });
    weeks.addEventListener("click", function (event) {
      var button = event.target.closest("[data-date]");
      if (button && !button.disabled) {
        selectDate(button.getAttribute("data-date"));
      }
    });
    renderCalendar();

    openDialog({
      title: "Pridať omšu",
      subtitle: "Vyberte deň v kalendári a zadajte čas omše.",
      body: calendar,
      fields: [{ name: "time", label: "Čas", type: "time", value: "" }],
      submitLabel: "Pridať omšu",
      action: "umysly_admin_save_mass",
      params: { mass_id: 0 },
      validate: function () {
        if (dateInput.value) {
          return true;
        }

        dateError.textContent = "Vyberte deň.";
        dateError.hidden = false;
        var firstAvailable = weeks.querySelector(
          ".umysly-date-picker__day:not(:disabled)",
        );
        if (firstAvailable) {
          firstAvailable.focus();
        }

        return false;
      },
    });
  }

  function openEditDialog(day, row) {
    var source = {
      time: row.getAttribute("data-time"),
      intention: row.getAttribute("data-intention"),
      donation: (row.getAttribute("data-donation") || "")
        .replace(/\.00$/, "")
        .replace(".", ","),
      note: row.getAttribute("data-note") || "",
    };

    openDialog({
      title: "Upraviť omšu",
      header: buildTimeHeader(day.getAttribute("data-date-label"), source.time),
      fields: intentionAndDonationFields(source),
      submitLabel: "Uložiť",
      action: "umysly_admin_save_mass",
      params: {
        mass_id: row.getAttribute("data-mass-id"),
        rev: row.getAttribute("data-rev"),
      },
      secondary: {
        label: "Odstrániť omšu",
        mobileLabel: "Odstrániť",
        onClick: function () {
          deleteWithUndo("umysly_admin_delete_mass", {
            mass_id: row.getAttribute("data-mass-id"),
            rev: row.getAttribute("data-rev"),
          });
        },
      },
    });
  }

  function openDayDialog(day) {
    openDialog({
      title: "Upraviť deň",
      subtitle: day.getAttribute("data-date-label"),
      fields: [
        {
          name: "type",
          label: "Typ slávenia",
          type: "radio",
          options: TYPE_OPTIONS,
          value: day.getAttribute("data-type"),
        },
        {
          name: "name",
          label: "Názov slávenia",
          value: day.getAttribute("data-celebration"),
          maxLength: 190,
          hint: "Napr. Sv. Vojtech, Zjavenie Pána.",
        },
      ],
      submitLabel: "Uložiť",
      action: "umysly_admin_save_day",
      params: {
        date: day.getAttribute("data-date"),
        rev: day.getAttribute("data-rev"),
      },
    });
  }

  var MONTH_NAMES = [
    "Január",
    "Február",
    "Marec",
    "Apríl",
    "Máj",
    "Jún",
    "Júl",
    "August",
    "September",
    "Október",
    "November",
    "December",
  ];
  var WEEKDAY_NAMES = [
    "nedeľa",
    "pondelok",
    "utorok",
    "streda",
    "štvrtok",
    "piatok",
    "sobota",
  ];
  function parseDate(value) {
    var part = value.split("-");
    return new Date(Date.UTC(+part[0], +part[1] - 1, +part[2]));
  }

  function formatDate(date) {
    return [
      date.getUTCFullYear(),
      String(date.getUTCMonth() + 1).padStart(2, "0"),
      String(date.getUTCDate()).padStart(2, "0"),
    ].join("-");
  }

  function monthLabel(month) {
    var part = month.split("-");
    return MONTH_NAMES[+part[1] - 1] + " " + part[0];
  }

  function monthFilename(month, prefix) {
    var part = month.split("-");
    return (
      prefix + MONTH_NAMES[+part[1] - 1].toLowerCase() + "_" + part[0] + ".pdf"
    );
  }

  // Asks the server for a PDF of one month (YYYY-MM) and saves it on the user's computer.
  function downloadMonth(action, month, prefix) {
    var body = new FormData();
    body.append("action", action);
    body.append("nonce", root.getAttribute("data-nonce"));
    body.append("page_id", root.getAttribute("data-page-id"));
    body.append("month", month);

    return fetch(root.getAttribute("data-ajax-url"), {
      method: "POST",
      credentials: "same-origin",
      body: body,
    })
      .then(function (response) {
        var type = response.headers.get("Content-Type") || "";
        if (response.ok && type.indexOf("application/pdf") === 0) {
          return response.blob().then(function (blob) {
            var link = el("a", {
              href: URL.createObjectURL(blob),
              download: monthFilename(month, prefix),
            });
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            window.setTimeout(function () {
              URL.revokeObjectURL(link.href);
            }, 10000);
            return { success: true };
          });
        }
        return response.json().then(
          function (json) {
            return json && json.data && json.data.message
              ? { success: false, message: json.data.message }
              : {
                  success: false,
                  message: "PDF sa nepodarilo vytvoriť. Obnovte stránku.",
                };
          },
          function () {
            return {
              success: false,
              message: "PDF sa nepodarilo vytvoriť. Obnovte stránku.",
            };
          },
        );
      })
      .catch(function () {
        return {
          success: false,
          message:
            "Spojenie so serverom zlyhalo. Skontrolujte pripojenie a skúste to znova.",
        };
      });
  }

  // Section "Tlač": each form downloads the PDF of one chosen month.
  var printSection = root.querySelector('[data-umysly-section="tlac"]');
  if (printSection) {
    printSection.addEventListener("submit", function (event) {
      var printForm = event.target.closest("[data-umysly-print-form]");
      if (!printForm) {
        return;
      }
      event.preventDefault();

      var printSubmit = printForm.querySelector('button[type="submit"]');
      var printError = printForm.querySelector("[data-umysly-print-error]");
      if (busy || !printSubmit) {
        return;
      }
      var submitLabel = printSubmit.textContent;
      busy = true;
      printSubmit.disabled = true;
      printSubmit.textContent = "Pripravujem…";
      printError.hidden = true;

      var month = printForm.elements.month.value;
      downloadMonth(
        printForm.getAttribute("data-action"),
        month,
        printForm.getAttribute("data-file-prefix"),
      ).then(function (result) {
        busy = false;
        printSubmit.disabled = false;
        printSubmit.textContent = submitLabel;
        if (result.success) {
          showToast("PDF mesiaca " + monthLabel(month) + " bolo stiahnuté.", false);
        } else {
          printError.textContent = result.message;
          printError.hidden = false;
        }
      });
    });
  }

  // Section "Všeobecné úmysly": filter and search run in the browser, every change comes back from the
  // server as the refreshed section.
  var generalSection = root.querySelector('[data-umysly-section="vseobecne"]');
  var generalFilter = "all";
  var generalQuery = "";
  var generalSort = "newest";
  var GENERAL_PAGE = 50;
  var generalLimit = GENERAL_PAGE;

  // Orders the cards by the day the intention was received; the server sends them newest first.
  function sortGeneralList() {
    var list = generalSection.querySelector(".umysly-general__list");
    var select = generalSection.querySelector("[data-umysly-general-sort]");
    if (select) {
      select.value = generalSort;
    }
    if (!list) {
      return;
    }
    var direction = generalSort === "oldest" ? 1 : -1;
    Array.prototype.slice
      .call(list.children)
      .sort(function (a, b) {
        var byDate = a
          .getAttribute("data-received")
          .localeCompare(b.getAttribute("data-received"));
        return (
          direction *
          (byDate ||
            +a.getAttribute("data-general-id") - +b.getAttribute("data-general-id"))
        );
      })
      .forEach(function (item) {
        list.appendChild(item);
      });
  }

  function foldText(value) {
    return String(value || "")
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLowerCase();
  }

  // The first generalLimit matching intentions are shown; a button reveals 50 more.
  function applyGeneralFilter() {
    if (!generalSection) {
      return;
    }

    sortGeneralList();
    var query = foldText(generalQuery).trim();
    var matching = 0;
    var shown = 0;
    Array.prototype.forEach.call(
      generalSection.querySelectorAll("[data-umysly-general-item]"),
      function (item) {
        var matchesFilter =
          generalFilter === "all" ||
          item.getAttribute("data-status") === generalFilter;
        var haystack = foldText(
          [
            item.getAttribute("data-intention"),
            item.getAttribute("data-note"),
            item.getAttribute("data-served-by"),
          ].join(" "),
        );
        var matches = matchesFilter && (!query || haystack.indexOf(query) !== -1);
        if (matches) {
          matching += 1;
        }
        var visible = matches && matching <= generalLimit;
        item.hidden = !visible;
        if (visible) {
          shown += 1;
        }
      },
    );

    var more = generalSection.querySelector("[data-umysly-general-more]");
    if (more) {
      more.hidden = matching <= generalLimit;
      more.textContent =
        "Načítať ďalších " +
        Math.min(GENERAL_PAGE, matching - generalLimit) +
        " (zostáva " +
        (matching - generalLimit) +
        ")";
    }

    Array.prototype.forEach.call(
      generalSection.querySelectorAll('[data-umysly-action="general-filter"]'),
      function (tab) {
        tab.setAttribute(
          "aria-pressed",
          tab.getAttribute("data-filter") === generalFilter ? "true" : "false",
        );
      },
    );

    var empty = generalSection.querySelector("[data-umysly-general-empty]");
    if (empty) {
      var messages = {
        pending: "Žiadne čakajúce úmysly.",
        served: "Zatiaľ nie sú žiadne odslúžené úmysly.",
        all: "Zatiaľ nie sú zadané žiadne úmysly.",
      };
      empty.textContent = query
        ? "Pre tento text sa nenašli žiadne úmysly."
        : messages[generalFilter];
      empty.hidden = shown > 0;
    }
  }

  function updateBadges(badges) {
    Array.prototype.forEach.call(
      root.querySelectorAll("[data-umysly-badge]"),
      function (badge) {
        var text = (badges || {})[badge.getAttribute("data-umysly-badge")];
        badge.textContent = text || "";
        badge.hidden = !text;
      },
    );
  }

  function replaceGeneral(data) {
    if (!generalSection) {
      return;
    }

    generalSection.innerHTML = data.general_html;
    if (data.print_html && printSection) {
      printSection.innerHTML = data.print_html;
    }
    var search = generalSection.querySelector("[data-umysly-general-search]");
    if (search) {
      search.value = generalQuery;
    }
    applyGeneralFilter();
    updateBadges(data.badges);

    var item =
      data.general_id &&
      generalSection.querySelector(
        '[data-general-id="' + data.general_id + '"]',
      );
    if (item && !item.hidden) {
      item.classList.add("is-flash");
      window.setTimeout(function () {
        item.classList.remove("is-flash");
      }, 1800);
    }
  }

  if (generalSection) {
    generalSection.addEventListener("input", function (event) {
      if (event.target.hasAttribute("data-umysly-general-search")) {
        generalQuery = event.target.value;
        generalLimit = GENERAL_PAGE;
        applyGeneralFilter();
      }
    });
    generalSection.addEventListener("change", function (event) {
      if (event.target.hasAttribute("data-umysly-general-sort")) {
        generalSort = event.target.value;
        generalLimit = GENERAL_PAGE;
        applyGeneralFilter();
      }
    });
    applyGeneralFilter();
  }

  function generalNames() {
    var holder = generalSection.querySelector("[data-served-names]");
    try {
      return JSON.parse(holder.getAttribute("data-served-names")) || [];
    } catch (error) {
      return [];
    }
  }

  function openGeneralDialog(item) {
    var source = item
      ? {
          intention: item.getAttribute("data-intention"),
          donation: (item.getAttribute("data-donation") || "")
            .replace(/\.00$/, "")
            .replace(".", ","),
          note: item.getAttribute("data-note") || "",
          received: item.getAttribute("data-received"),
        }
      : { intention: "", donation: "", note: "", received: todayOnUserComputer() };

    var fields = intentionAndDonationFields(source);
    fields[0].hint = "Napr.: ZBP, BP, †";
    fields.push({
      name: "received_date",
      label: "Dátum zadania",
      type: "date",
      value: source.received,
      hint: "Kedy bol úmysel prijatý.",
    });

    openDialog({
      title: item ? "Upraviť všeobecný úmysel" : "Pridať všeobecný úmysel",
      subtitle: item
        ? ""
        : "Úmysel nemá dátum ani čas. Čaká, kým ho niekto odslúži.",
      fields: fields,
      submitLabel: item ? "Uložiť" : "Pridať úmysel",
      action: "umysly_admin_save_general",
      params: item
        ? {
            general_id: item.getAttribute("data-general-id"),
            rev: item.getAttribute("data-rev"),
          }
        : { general_id: 0 },
      secondary: item
        ? {
            label: "Odstrániť úmysel",
            mobileLabel: "Odstrániť",
            onClick: function () {
              deleteWithUndo("umysly_admin_delete_general", {
                general_id: item.getAttribute("data-general-id"),
                rev: item.getAttribute("data-rev"),
              });
            },
          }
        : null,
    });
  }

  function generalSummary(item, withServed) {
    var details = el("dl", { className: "umysly-admin__summary" });
    function line(label, value) {
      if (!value) {
        return;
      }
      details.appendChild(el("dt", { text: label }));
      details.appendChild(el("dd", { text: value }));
    }
    line("Úmysel", item.getAttribute("data-intention"));
    line("Milodar", formatDonation(item.getAttribute("data-donation")));
    line("Poznámka", item.getAttribute("data-note"));
    if (withServed) {
      line("Odslúžil", item.getAttribute("data-served-by"));
      line("Dátum odslúženia", displayDate(item.getAttribute("data-served-date")));
    }
    return details;
  }

  function displayDate(iso) {
    var part = (iso || "").split("-");
    return part.length === 3 ? +part[2] + "." + +part[1] + "." + part[0] : "";
  }

  // Deleting needs no confirmation: the toast offers "Vrátiť" for a few seconds instead.
  function deleteWithUndo(action, params) {
    if (busy) {
      return;
    }
    busy = true;
    request(action, params).then(function (json) {
      busy = false;
      closeDialog();
      if (json.success) {
        applyResult(json.data);
      } else {
        showToast(json.data.message, true);
      }
    });
  }

  function openServeDialog(item) {
    openDialog({
      title: "Označiť ako odslúžený",
      body: generalSummary(item, false),
      fields: [
        {
          name: "served_by",
          label: "Kto odslúžil",
          maxLength: 120,
          suggestions: generalNames(),
          placeholder: "napr. P. Jozef",
        },
        {
          name: "served_date",
          label: "Kedy odslúžil",
          type: "date",
          value: todayOnUserComputer(),
        },
      ],
      submitLabel: "Označiť ako odslúžený",
      action: "umysly_admin_serve_general",
      params: {
        general_id: item.getAttribute("data-general-id"),
        rev: item.getAttribute("data-rev"),
      },
    });
  }

  function openUnserveDialog(item) {
    openDialog({
      title: "Vrátiť úmysel späť?",
      subtitle: "Úmysel sa vráti medzi čakajúce a údaje o odslúžení sa zmažú.",
      body: generalSummary(item, true),
      submitLabel: "Vrátiť späť",
      action: "umysly_admin_unserve_general",
      params: {
        general_id: item.getAttribute("data-general-id"),
        rev: item.getAttribute("data-rev"),
      },
    });
  }

  // Section "Štatistiky": cards, charts and tables built from the figures in data-stats. Every change
  // of the data sends fresh figures (see applyResult), so the section never shows old numbers.
  var statsRoot = root.querySelector("[data-umysly-stats]");
  var statsData = statsRoot ? JSON.parse(statsRoot.getAttribute("data-stats")) : null;
  var statsReady = false;
  var statsRender = null;
  var statsCharts = {};

  function updateStats(data) {
    statsData = data;
    if (statsRender) {
      statsRender();
    }
  }

  function loadChartLibrary(src) {
    if (window.Chart) {
      return Promise.resolve();
    }
    return new Promise(function (resolve, reject) {
      var script = el("script", { src: src });
      script.addEventListener("load", resolve);
      script.addEventListener("error", reject);
      document.head.appendChild(script);
    });
  }

  function formatNumber(value) {
    return Number(value).toLocaleString("sk-SK", { maximumFractionDigits: 2 });
  }

  function formatEuro(value) {
    return formatNumber(value) + " €";
  }

  function shortMonth(month) {
    var part = month.split("-");
    return MONTH_NAMES[+part[1] - 1].slice(0, 3) + " " + part[0].slice(2);
  }

  function initStats() {
    if (!statsRoot || statsReady) {
      return;
    }
    statsReady = true;

    var picker = statsRoot.querySelector("[data-umysly-stats-period]");
    var palette = { dark: "#2c4a64", mid: "#537891", light: "#a9c4d4", gold: "#d9a441", green: "#4d8f68" };

    function selectedMonths() {
      var year = picker.value;
      return statsData.months.filter(function (row) {
        return year === "all" || row.month.indexOf(year + "-") === 0;
      });
    }

    function sum(rows, key) {
      return rows.reduce(function (total, row) {
        return total + row[key];
      }, 0);
    }

    function setText(selector, text) {
      var node = statsRoot.querySelector(selector);
      if (node) {
        node.textContent = text;
      }
    }

    function percent(part, whole) {
      return whole ? Math.round((part / whole) * 100) : 0;
    }

    function days(value) {
      if (value === null || value === undefined) {
        return "";
      }
      return value === 1 ? "1 deň" : value + (value >= 2 && value <= 4 ? " dni" : " dní");
    }

    function fillTable(body, rows, cells) {
      body.textContent = "";
      rows.forEach(function (row) {
        var tr = el("tr");
        cells(row).forEach(function (text) {
          tr.appendChild(el("td", { text: text }));
        });
        body.appendChild(tr);
      });
    }

    function renderFigures(rows) {
      var masses = sum(rows, "masses");
      var filled = sum(rows, "filled");
      var incomplete = rows.filter(function (row) {
        return !row.complete;
      });
      var general = statsData.general;
      var served = sum(rows, "general_served");

      setText('[data-stat="masses"]', formatNumber(masses));
      setText('[data-stat-note="masses"]', "v " + rows.length + " mesiacoch");
      setText('[data-stat="fill"]', masses ? percent(filled, masses) + " %" : "–");
      setText('[data-stat-note="fill"]', formatNumber(filled) + " z " + formatNumber(masses) + " omší má úmysel");
      setText('[data-stat="donations"]', formatEuro(sum(rows, "donations")));
      setText(
        '[data-stat-note="donations"]',
        masses ? "priemer " + formatEuro(sum(rows, "donations") / rows.length) + " mesačne" : "",
      );
      setText('[data-stat="incomplete"]', formatNumber(incomplete.length));
      setText('[data-stat-note="incomplete"]', "z " + rows.length + " mesiacov");
      setText('[data-stat="pending"]', formatNumber(general.pending));
      setText(
        '[data-stat-note="pending"]',
        general.pending ? "čakajú v priemere " + days(general.avg_pending_days) : "nič nečaká",
      );
      setText('[data-stat="served"]', formatNumber(served));
      setText(
        '[data-stat-note="served"]',
        general.avg_served_days === null
          ? ""
          : "odslúženie trvalo v priemere " + days(general.avg_served_days),
      );

      fillTable(statsRoot.querySelector("[data-umysly-stats-rows]"), rows, function (row) {
        return [
          monthLabel(row.month),
          formatNumber(row.masses),
          formatNumber(row.filled),
          row.masses ? percent(row.filled, row.masses) + " %" : "–",
          formatEuro(row.donations),
          formatNumber(row.general_served),
        ];
      });

      var foot = statsRoot.querySelector("[data-umysly-stats-total]");
      foot.textContent = "";
      var total = el("tr");
      [
        "Spolu",
        formatNumber(masses),
        formatNumber(filled),
        masses ? percent(filled, masses) + " %" : "–",
        formatEuro(sum(rows, "donations")),
        formatNumber(served),
      ].forEach(function (text) {
        total.appendChild(el("th", { text: text }));
      });
      foot.appendChild(total);

      var top = rows
        .filter(function (row) {
          return row.donations > 0;
        })
        .sort(function (a, b) {
          return b.donations - a.donations;
        })
        .slice(0, 10);
      var topBody = statsRoot.querySelector("[data-umysly-stats-top]");
      fillTable(topBody, top, function (row) {
        return [String(top.indexOf(row) + 1), monthLabel(row.month), formatEuro(row.donations)];
      });
      if (!top.length) {
        topBody.appendChild(el("tr", {}, [el("td", { text: "Zatiaľ nie sú zadané milodary.", colspan: 3 })]));
      }

      var list = statsRoot.querySelector("[data-umysly-stats-incomplete]");
      list.textContent = "";
      incomplete.forEach(function (row) {
        var missing = row.masses - row.filled;
        var link = el("a", {
          href: "#kalendar",
          "data-umysly-open-month": row.month,
          text: monthLabel(row.month),
        });
        list.appendChild(
          el("li", {}, [
            link,
            el("span", {
              text: row.masses ? " – chýba " + missing + " z " + row.masses + " úmyslov" : " – žiadne omše",
            }),
          ]),
        );
      });
      if (!incomplete.length) {
        list.appendChild(el("li", { text: "Všetky mesiace majú zadané úmysly." }));
      }
    }

    function drawChart(name, type, labels, datasets, yMax, yUnit) {
      var canvas = statsRoot.querySelector('[data-chart="' + name + '"]');
      if (statsCharts[name]) {
        statsCharts[name].destroy();
      }
      var reduce =
        window.matchMedia &&
        window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      var yScale = { beginAtZero: true, ticks: { precision: 0 } };
      if (yMax) {
        yScale.max = yMax;
      }
      statsCharts[name] = new window.Chart(canvas, {
        type: type,
        data: { labels: labels, datasets: datasets },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: reduce ? false : undefined,
          plugins: {
            legend: { display: datasets.length > 1 },
            tooltip: {
              callbacks: {
                label: function (item) {
                  return item.dataset.label + ": " + formatNumber(item.parsed.y) + (yUnit || "");
                },
              },
            },
          },
          scales: { y: yScale },
        },
      });
    }

    function renderCharts(rows) {
      var labels = rows.map(function (row) {
        return shortMonth(row.month);
      });
      function column(key) {
        return rows.map(function (row) {
          return row[key];
        });
      }
      drawChart("masses", "bar", labels, [
        { label: "Omše", data: column("masses"), backgroundColor: palette.light },
        { label: "S úmyslom", data: column("filled"), backgroundColor: palette.mid },
      ]);
      drawChart(
        "fill",
        "line",
        labels,
        [
          {
            label: "Obsadenosť",
            data: rows.map(function (row) {
              return percent(row.filled, row.masses);
            }),
            borderColor: palette.green,
            backgroundColor: palette.green,
            tension: 0.3,
          },
        ],
        100,
        " %",
      );
      drawChart(
        "donations",
        "line",
        labels,
        [
          {
            label: "Milodary (€)",
            data: column("donations"),
            borderColor: palette.dark,
            backgroundColor: palette.gold,
            tension: 0.3,
          },
        ],
        0,
        " €",
      );
      drawChart("general", "bar", labels, [
        {
          label: "Odslúžené všeobecné",
          data: column("general_served"),
          backgroundColor: palette.gold,
        },
      ]);
    }

    function render() {
      var rows = selectedMonths();
      renderFigures(rows);
      if (window.Chart) {
        renderCharts(rows);
      }
    }

    statsRender = render;
    statsRoot.addEventListener("click", function (event) {
      var link = event.target.closest("[data-umysly-open-month]");
      if (!link) {
        return;
      }
      event.preventDefault();
      var month = link.getAttribute("data-umysly-open-month");
      window.location.hash = "#kalendar";
      var option = widget.querySelector('[data-umysly-intentions-month-option][data-month="' + month + '"]');
      if (option) {
        option.click();
      }
    });
    picker.addEventListener("change", render);
    render();
    loadChartLibrary(statsRoot.getAttribute("data-chart-src")).then(
      render,
      function () {
        statsRoot
          .querySelectorAll(".umysly-stats__canvas")
          .forEach(function (box) {
            box.textContent = "Grafy sa nepodarilo načítať.";
          });
      },
    );
  }

  root.addEventListener("umysly:section", function (event) {
    if (event.detail.section === "statistiky") {
      initStats();
    }
  });

  // Sections of the console. The URL hash (#kalendar, #vseobecne, ...) selects one, so the browser's
  // back button, bookmarks and shared links work without reloading the page.
  var app = root.querySelector("[data-umysly-app]");
  if (app) {
    var scroller = app.querySelector("[data-umysly-scroll]");

    // The console fills the whole screen. It moves to <body> so that no transform or overflow of the
    // theme can break its fixed position, and the page behind it is made inert.
    document.body.appendChild(root);
    document.documentElement.classList.add("umysly-app-open");
    Array.prototype.forEach.call(document.body.children, function (child) {
      if (
        child !== root &&
        child.id !== "wpadminbar" &&
        !/^(SCRIPT|STYLE|LINK|NOSCRIPT)$/.test(child.tagName)
      ) {
        child.setAttribute("inert", "");
      }
    });

    var sections = Array.prototype.slice.call(
      app.querySelectorAll("[data-umysly-section]"),
    );
    var links = Array.prototype.slice.call(
      app.querySelectorAll("[data-umysly-nav]"),
    );
    var currentSection = "";

    var sectionFromHash = function () {
      var key = window.location.hash.replace(/^#/, "");
      var known = sections.some(function (section) {
        return section.getAttribute("data-umysly-section") === key;
      });
      return known ? key : app.getAttribute("data-default-section");
    };

    var showSection = function (key, moveFocus) {
      if (key === currentSection) {
        return;
      }
      currentSection = key;

      sections.forEach(function (section) {
        section.hidden = section.getAttribute("data-umysly-section") !== key;
      });
      links.forEach(function (link) {
        if (link.getAttribute("data-umysly-nav") === key) {
          link.setAttribute("aria-current", "page");
        } else {
          link.removeAttribute("aria-current");
        }
      });

      app.dispatchEvent(
        new CustomEvent("umysly:section", {
          bubbles: true,
          detail: { section: key },
        }),
      );

      if (moveFocus) {
        var active = sections.filter(function (section) {
          return !section.hidden;
        })[0];
        scroller.scrollTop = 0;
        if (active) {
          active.focus({ preventScroll: true });
        }
      }
    };

    window.addEventListener("hashchange", function () {
      showSection(sectionFromHash(), true);
    });
    showSection(sectionFromHash(), false);
  }

  // Touch devices have no hover: a tap on the note icon shows or hides its tooltip.
  function closeNotes(except) {
    Array.prototype.forEach.call(
      root.querySelectorAll(".umysly-admin__note-cell.is-open"),
      function (cell) {
        if (cell !== except) {
          cell.classList.remove("is-open");
        }
      },
    );
  }

  document.addEventListener("click", function (event) {
    var noteButton = event.target.closest
      ? event.target.closest(".umysly-admin__note-button")
      : null;
    var cell =
      noteButton && root.contains(noteButton)
        ? noteButton.closest(".umysly-admin__note-cell")
        : null;
    closeNotes(cell);
    if (cell) {
      cell.classList.toggle("is-open");
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
      closeNotes(null);
    }
  });

  root.addEventListener("click", function (event) {
    var button = event.target.closest("[data-umysly-action]");
    if (!button || !root.contains(button)) {
      return;
    }

    var action = button.getAttribute("data-umysly-action");
    var day = button.closest(".umysly-intentions__day");
    var row = button.closest(".umysly-admin__mass");
    var generalItem = button.closest("[data-umysly-general-item]");
    lastTrigger = button;

    if (action === "edit-mass" && day && row) {
      openEditDialog(day, row);
    } else if (action === "add-mass") {
      openAddDialog();
    } else if (action === "edit-day" && day) {
      openDayDialog(day);
    } else if (action === "month-prev") {
      stepMonth(-1);
    } else if (action === "month-next") {
      stepMonth(1);
    } else if (action === "toggle-missing") {
      onlyMissing = !onlyMissing;
      syncMissingToggle();
    } else if (action === "add-general") {
      openGeneralDialog(null);
    } else if (action === "edit-general" && generalItem) {
      openGeneralDialog(generalItem);
    } else if (action === "serve-general" && generalItem) {
      openServeDialog(generalItem);
    } else if (action === "unserve-general" && generalItem) {
      openUnserveDialog(generalItem);
    } else if (action === "general-filter") {
      generalFilter = button.getAttribute("data-filter");
      generalLimit = GENERAL_PAGE;
      applyGeneralFilter();
    } else if (action === "general-more") {
      generalLimit += GENERAL_PAGE;
      applyGeneralFilter();
    }
  });
})();
