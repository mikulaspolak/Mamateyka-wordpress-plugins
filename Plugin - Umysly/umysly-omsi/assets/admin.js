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

  // Accepts 17:30, 7:30, 17.30, 1730 and 930; anything else is left for the validation to report.
  function normalizeTime(value) {
    var text = value.trim();
    var match =
      /^(\d{1,2})[:.](\d{2})$/.exec(text) || /^(\d{1,2})(\d{2})$/.exec(text);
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

  function showToast(message, isError) {
    window.clearTimeout(toastTimer);
    toast.textContent = "";
    toast.className = "umysly-admin__toast" + (isError ? " is-error" : "");
    toast.appendChild(el("span", { text: message }));

    toast.hidden = false;
    toastTimer = window.setTimeout(
      function () {
        toast.hidden = true;
      },
      isError ? 9000 : 5000,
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
    showToast(data.message, false);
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
      'input:not([type="hidden"]), textarea, select',
    );
    if (first) {
      first.focus();
    }
  }

  function timeField(value) {
    return {
      name: "time",
      label: "Čas",
      type: "text",
      value: value,
      required: true,
      inputMode: "numeric",
      maxLength: 5,
      placeholder: "HH:MM, napr. 17:30",
      pattern: "([01]?[0-9]|2[0-3]):[0-5][0-9]",
      patternTitle: "Čas v 24-hodinovom formáte, napr. 17:30",
      normalize: normalizeTime,
    };
  }

  function intentionAndDonationFields(source) {
    return [
      {
        name: "intention",
        label: "Úmysel",
        type: "textarea",
        value: source.intention,
        maxLength: 500,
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

          var date = formatDate(new Date(Date.UTC(year, monthIndex, dayNumber)));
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
      fields: [timeField("")],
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
    };

    openDialog({
      title: "Upraviť omšu",
      subtitle:
        day.getAttribute("data-date-label") + " · " + source.time,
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
      subtitle: "Odstránenie nemožno vrátiť späť.",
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

  var MONTH_NAMES = [
    "Január", "Február", "Marec", "Apríl", "Máj", "Jún",
    "Júl", "August", "September", "Október", "November", "December",
  ];
  var WEEKDAY_NAMES = [
    "nedeľa", "pondelok", "utorok", "streda", "štvrtok", "piatok", "sobota",
  ];
  var DAY_MS = 86400000;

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

  function shortDate(date) {
    return date.getUTCDate() + "." + (date.getUTCMonth() + 1) + ".";
  }

  function weekLabel(monday) {
    var sunday = new Date(monday.getTime() + 6 * DAY_MS);
    return shortDate(monday) + " – " + shortDate(sunday) + sunday.getUTCFullYear();
  }

  function mondayOf(date) {
    return new Date(date.getTime() - ((date.getUTCDay() + 6) % 7) * DAY_MS);
  }

  // Asks the server for the PDF of one week and saves it on the user's computer.
  function downloadWeek(monday) {
    var body = new FormData();
    body.append("action", "umysly_admin_print");
    body.append("nonce", root.getAttribute("data-nonce"));
    body.append("page_id", root.getAttribute("data-page-id"));
    body.append("week", monday);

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
              download:
                "umysly-" +
                monday +
                "-" +
                formatDate(new Date(parseDate(monday).getTime() + 6 * DAY_MS)) +
                ".pdf",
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
              : { success: false, message: "PDF sa nepodarilo vytvoriť. Obnovte stránku." };
          },
          function () {
            return { success: false, message: "PDF sa nepodarilo vytvoriť. Obnovte stránku." };
          },
        );
      })
      .catch(function () {
        return {
          success: false,
          message: "Spojenie so serverom zlyhalo. Skontrolujte pripojenie a skúste to znova.",
        };
      });
  }

  // A month calendar where a click on any day selects its whole Monday-Sunday week.
  function openPrintDialog() {
    var first = parseDate(root.getAttribute("data-print-from"));
    var last = parseDate(root.getAttribute("data-print-to"));
    var selected = root.getAttribute("data-print-default");
    var today = todayOnUserComputer();
    var firstMonth = first.getUTCFullYear() * 12 + first.getUTCMonth();
    var lastMonth = last.getUTCFullYear() * 12 + last.getUTCMonth();
    var shown = parseDate(selected);
    var month = shown.getUTCFullYear() * 12 + shown.getUTCMonth();

    dialog.textContent = "";
    var form = el("form", { className: "umysly-admin__form umysly-print" });
    form.appendChild(
      el("h3", {
        id: "umysly-dialog-title",
        className: "umysly-admin__dialog-title",
        text: "Vytlačiť týždeň",
      }),
    );
    form.appendChild(
      el("p", {
        className: "umysly-admin__dialog-subtitle",
        text: "Kliknutím vyberte týždeň (pondelok – nedeľa). Stiahne sa PDF vo formáte A4.",
      }),
    );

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
    var title = el("strong", {
      className: "umysly-print__month",
      "aria-live": "polite",
    });
    form.appendChild(
      el("div", { className: "umysly-print__head" }, [previous, title, next]),
    );

    var weekdays = el("div", {
      className: "umysly-print__weekdays",
      "aria-hidden": "true",
    });
    ["Po", "Ut", "St", "Št", "Pi", "So", "Ne"].forEach(function (name) {
      weekdays.appendChild(el("span", { text: name }));
    });
    form.appendChild(weekdays);

    var weeks = el("div", {
      className: "umysly-print__weeks",
      role: "group",
      "aria-label": "Týždne mesiaca",
    });
    form.appendChild(weeks);

    var summary = el("p", { className: "umysly-print__selected" });
    form.appendChild(summary);
    var general = el("p", {
      className: "umysly-admin__form-error",
      role: "alert",
      hidden: true,
    });
    form.appendChild(general);

    var cancel = el("button", {
      type: "button",
      className: "umysly-admin__button is-secondary",
      text: "Zrušiť",
    });
    var submit = el("button", {
      type: "submit",
      className: "umysly-admin__button is-primary",
      text: "Stiahnuť PDF",
    });
    form.appendChild(
      el("div", { className: "umysly-admin__dialog-actions" }, [cancel, submit]),
    );

    function select(monday) {
      selected = monday;
      summary.textContent = "Vybraný týždeň: " + weekLabel(parseDate(monday));
      Array.prototype.forEach.call(weeks.children, function (week) {
        week.setAttribute(
          "aria-pressed",
          week.getAttribute("data-week") === monday ? "true" : "false",
        );
      });
    }

    function render() {
      var year = Math.floor(month / 12);
      var index = month % 12;
      title.textContent = MONTH_NAMES[index] + " " + year;
      previous.disabled = month <= firstMonth;
      next.disabled = month >= lastMonth;
      weeks.textContent = "";

      var cursor = mondayOf(new Date(Date.UTC(year, index, 1)));
      var monthEnd = new Date(Date.UTC(year, index + 1, 0));
      while (cursor <= monthEnd) {
        var monday = cursor;
        var sunday = new Date(monday.getTime() + 6 * DAY_MS);
        var week = el("button", {
          type: "button",
          className: "umysly-print__week",
          "data-week": formatDate(monday),
          "aria-label": weekLabel(monday),
          "aria-pressed": formatDate(monday) === selected ? "true" : "false",
        });
        week.disabled = sunday < first || monday > last;

        for (var i = 0; i < 7; i++) {
          var day = new Date(monday.getTime() + i * DAY_MS);
          var outside = day.getUTCMonth() !== index;
          week.appendChild(
            el("span", {
              className:
                "umysly-print__day" +
                (outside ? " is-outside" : "") +
                (formatDate(day) === today ? " is-today" : ""),
              text: day.getUTCDate(),
            }),
          );
        }
        weeks.appendChild(week);
        cursor = new Date(monday.getTime() + 7 * DAY_MS);
      }
    }

    weeks.addEventListener("click", function (event) {
      var week = event.target.closest("[data-week]");
      if (week && !week.disabled) {
        select(week.getAttribute("data-week"));
      }
    });
    previous.addEventListener("click", function () {
      month -= 1;
      render();
    });
    next.addEventListener("click", function () {
      month += 1;
      render();
    });
    cancel.addEventListener("click", closeDialog);
    form.addEventListener("submit", function (event) {
      event.preventDefault();
      if (busy) {
        return;
      }
      busy = true;
      submit.disabled = true;
      submit.textContent = "Pripravujem…";
      general.hidden = true;

      downloadWeek(selected).then(function (result) {
        busy = false;
        submit.disabled = false;
        submit.textContent = "Stiahnuť PDF";
        if (result.success) {
          closeDialog();
          showToast("PDF týždňa " + weekLabel(parseDate(selected)) + " bolo stiahnuté.", false);
        } else {
          general.textContent = result.message;
          general.hidden = false;
        }
      });
    });

    render();
    select(selected);
    dialog.appendChild(form);
    if (typeof dialog.showModal === "function") {
      dialog.showModal();
    } else {
      dialog.setAttribute("open", "");
    }
    submit.focus();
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
    } else if (action === "print") {
      openPrintDialog();
    }
  });
})();
