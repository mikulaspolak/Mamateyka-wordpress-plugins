(function () {
  "use strict";

  var root = document.querySelector("[data-umysly-admin]");
  if (!root) {
    return;
  }

  var widget = root.querySelector("[data-umysly-intentions]");
  var dialog = root.querySelector("[data-umysly-dialog]");
  var toast = root.querySelector("[data-umysly-toast]");
  var changes = root.querySelector("[data-umysly-changes]");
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

  // Accepts 17:30, 7:30, 17.30, 1730 and 930; anything else is left for the validation to report.
  function normalizeTime(value) {
    var text = value.trim();
    var match = /^(\d{1,2})[:.](\d{2})$/.exec(text) || /^(\d{1,2})(\d{2})$/.exec(text);
    if (!match) {
      return value;
    }
    return ("0" + match[1]).slice(-2) + ":" + match[2];
  }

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

  function showToast(message, undoId, isError) {
    window.clearTimeout(toastTimer);
    toast.textContent = "";
    toast.className = "umysly-admin__toast" + (isError ? " is-error" : "");
    toast.appendChild(el("span", { text: message }));

    if (undoId) {
      var undo = el("button", {
        type: "button",
        className: "umysly-admin__toast-button",
        text: "Vrátiť späť",
      });
      undo.addEventListener("click", function () {
        undo.disabled = true;
        undoChange(undoId);
      });
      toast.appendChild(undo);
    }

    toast.hidden = false;
    toastTimer = window.setTimeout(
      function () {
        toast.hidden = true;
      },
      undoId ? 15000 : isError ? 9000 : 5000,
    );
  }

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
    if (data.panel_html) {
      replacePanel(data.month, data.panel_html);
      highlightDay(data.date);
    }
    if (data.changes_html && changes) {
      changes.innerHTML = data.changes_html;
    }
    showToast(data.message, data.undo_id, false);
  }

  function undoChange(changeId) {
    request("umysly_admin_undo", { change_id: changeId }).then(function (json) {
      if (json.success) {
        applyResult(json.data);
      } else {
        showToast(json.data.message, 0, true);
      }
    });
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

  function buildField(spec) {
    if (spec.type === "radio") {
      return buildRadioField(spec);
    }

    var id = "umysly-field-" + spec.name;
    var input;
    if (spec.type === "textarea") {
      input = el("textarea", { rows: 3 });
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
    if (spec.pattern) {
      input.setAttribute("pattern", spec.pattern);
      input.title = spec.patternTitle || "";
    }
    if (spec.normalize) {
      var normalize = function () {
        input.value = spec.normalize(input.value);
      };
      input.addEventListener("blur", normalize);
      input.addEventListener("keydown", function (event) {
        if (event.key === "Enter") {
          normalize();
        }
      });
    }

    var wrapper = el("div", { className: "umysly-admin__field" }, [
      el("label", { htmlFor: id, text: spec.label }),
      input,
    ]);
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
    if (options.subtitle) {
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
        text: options.secondary.label,
      });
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

    var first = form.querySelector("input, textarea, select");
    if (first) {
      first.focus();
    }
  }

  function massFields(source) {
    return [
      {
        name: "time",
        label: "Čas",
        type: "text",
        value: source.time,
        required: true,
        inputMode: "numeric",
        maxLength: 5,
        placeholder: "HH:MM, napr. 17:30",
        pattern: "([01]?[0-9]|2[0-3]):[0-5][0-9]",
        patternTitle: "Čas v 24-hodinovom formáte, napr. 17:30",
        normalize: normalizeTime,
        hint: "24-hodinový formát.",
      },
      {
        name: "intention",
        label: "Úmysel",
        type: "textarea",
        value: source.intention,
        maxLength: 500,
        hint: "Môže ostať prázdny, kým úmysel nie je známy.",
      },
      {
        name: "donation",
        label: "Milodar (€)",
        value: source.donation,
        inputMode: "decimal",
        placeholder: "napr. 10 alebo 12,50",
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
    var month = selectedMonth();
    var panel =
      month &&
      widget.querySelector('[data-umysly-intentions-panel="' + month + '"]');
    if (!panel) {
      return;
    }

    var options = Array.prototype.map.call(
      panel.querySelectorAll(".umysly-intentions__day"),
      function (day) {
        var number = day.querySelector(".umysly-intentions__day-number");
        var weekday = day.querySelector(".umysly-intentions__weekday");
        return {
          value: day.getAttribute("data-date"),
          label:
            (number ? number.textContent : "") +
            " " +
            (weekday ? weekday.textContent : ""),
        };
      },
    );
    var today = todayOnUserComputer();
    var selected = options.some(function (option) {
      return option.value === today;
    })
      ? today
      : options[0].value;

    openDialog({
      title: "Pridať omšu",
      fields: [
        {
          name: "date",
          label: "Deň",
          type: "select",
          options: options,
          value: selected,
        },
      ].concat(massFields({ time: "", intention: "", donation: "" })),
      submitLabel: "Uložiť",
      action: "umysly_admin_save_mass",
      params: { mass_id: 0 },
    });
  }

  function openEditDialog(day, row) {
    var source = {
      time: row.getAttribute("data-time"),
      intention: row.getAttribute("data-intention"),
      donation: (row.getAttribute("data-donation") || "")
        .replace(/\.00$/, "")
        .replace(".", ","),
    };

    openDialog({
      title: "Upraviť omšu",
      subtitle: day.getAttribute("data-date-label"),
      fields: massFields(source),
      submitLabel: "Uložiť",
      action: "umysly_admin_save_mass",
      params: {
        mass_id: row.getAttribute("data-mass-id"),
        rev: row.getAttribute("data-rev"),
      },
      secondary: {
        label: "Odstrániť omšu",
        onClick: function () {
          openDeleteDialog(day, row);
        },
      },
    });
  }

  function openDeleteDialog(day, row) {
    var details = el("dl", { className: "umysly-admin__summary" });
    function line(label, value) {
      if (!value) {
        return;
      }
      details.appendChild(el("dt", { text: label }));
      details.appendChild(el("dd", { text: value }));
    }
    line("Dátum", day.getAttribute("data-date-label"));
    line("Čas", row.getAttribute("data-time"));
    line("Úmysel", row.getAttribute("data-intention") || "(bez úmyslu)");
    line("Milodar", formatDonation(row.getAttribute("data-donation")));

    openDialog({
      title: "Naozaj odstrániť túto omšu?",
      subtitle: "Odstránenie môžete hneď po ňom vrátiť späť.",
      body: details,
      submitLabel: "Odstrániť omšu",
      danger: true,
      action: "umysly_admin_delete_mass",
      params: {
        mass_id: row.getAttribute("data-mass-id"),
        rev: row.getAttribute("data-rev"),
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

  root.addEventListener("click", function (event) {
    var button = event.target.closest("[data-umysly-action]");
    if (!button || !root.contains(button)) {
      return;
    }

    var action = button.getAttribute("data-umysly-action");
    var day = button.closest(".umysly-intentions__day");
    var row = button.closest(".umysly-admin__mass");
    lastTrigger = button;

    if (action === "edit-mass" && day && row) {
      openEditDialog(day, row);
    } else if (action === "add-mass") {
      openAddDialog();
    } else if (action === "edit-day" && day) {
      openDayDialog(day);
    } else if (action === "undo") {
      button.disabled = true;
      undoChange(button.getAttribute("data-change-id"));
    }
  });
})();
