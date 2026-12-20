/*
 * Statistics section of the admin console. The server calculates every figure for the chosen period
 * (Umysly_Stats::build()); this file only draws cards, charts and tables and asks for new figures when the
 * period changes. All text is written with textContent, because feast names come from the database.
 */
(function () {
  "use strict";

  var MONTHS = ["Január", "Február", "Marec", "Apríl", "Máj", "Jún", "Júl", "August", "September", "Október", "November", "December"];
  var MONTHS_SHORT = ["jan", "feb", "mar", "apr", "máj", "jún", "júl", "aug", "sep", "okt", "nov", "dec"];
  var WEEKDAYS_SHORT = ["Po", "Ut", "St", "Št", "Pi", "So", "Ne"];
  var WEEKDAYS = ["Pondelok", "Utorok", "Streda", "Štvrtok", "Piatok", "Sobota", "Nedeľa"];

  var C = {
    navy: "#2c4a64",
    blue: "#537891",
    sky: "#8fb4c9",
    pale: "#d4e3ec",
    gold: "#d9a441",
    goldSoft: "#f1d18f",
    green: "#4d8f68",
    greenSoft: "#a5d3b8",
    ink: "#123653",
    grid: "#e3ebf0",
    muted: "#536270",
  };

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
      } else {
        node.setAttribute(key, value === true ? "" : String(value));
      }
    });
    (children || []).forEach(function (child) {
      if (child) {
        node.appendChild(child);
      }
    });
    return node;
  }

  function num(value, digits) {
    return Number(value).toLocaleString("sk-SK", {
      minimumFractionDigits: digits || 0,
      maximumFractionDigits: digits === undefined ? 0 : digits,
    });
  }

  function euro(value) {
    if (value === null || value === undefined) {
      return "–";
    }
    var whole = Math.abs(value - Math.round(value)) < 0.005;
    return (
      Number(value).toLocaleString("sk-SK", {
        minimumFractionDigits: whole ? 0 : 2,
        maximumFractionDigits: 2,
      }) + "\u00a0€"
    );
  }

  function plural(count, one, few, many) {
    return count === 1 ? one : count >= 2 && count <= 4 ? few : many;
  }

  function dayText(count) {
    return count === null || count === undefined ? "–" : count + " " + plural(count, "deň", "dni", "dní");
  }

  function dateText(iso) {
    var part = iso.split("-");
    return +part[2] + ". " + +part[1] + ". " + part[0];
  }

  function monthName(month) {
    var part = month.split("-");
    return MONTHS[+part[1] - 1] + " " + part[0];
  }

  function monthShort(month) {
    var part = month.split("-");
    return MONTHS_SHORT[+part[1] - 1] + " " + part[0].slice(2);
  }

  function addDays(iso, days) {
    var date = new Date(iso + "T00:00:00Z");
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
  }

  function percent(part, whole) {
    return whole ? Math.round((part / whole) * 100) : 0;
  }

  function tag(text, kind) {
    return el("span", { className: "umysly-stats__tag" + (kind ? " is-" + kind : ""), text: text });
  }

  function clear(node) {
    while (node && node.firstChild) {
      node.removeChild(node.firstChild);
    }
    return node;
  }

  function addRow(parent, cells, rowClass) {
    var tr = el("tr", { className: rowClass || "" });
    cells.forEach(function (cell) {
      var spec = cell !== null && typeof cell === "object" && !cell.nodeType ? cell : { content: cell };
      var content = spec.content;
      var td = el(spec.header ? "th" : "td", { className: spec.className || "", scope: spec.header ? "row" : null });
      if (content !== null && content !== undefined) {
        td.appendChild(content.nodeType ? content : document.createTextNode(String(content)));
      }
      tr.appendChild(td);
    });
    parent.appendChild(tr);
    return tr;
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

  function gradient(top, bottom, horizontal) {
    return function (context) {
      var area = context.chart.chartArea;
      if (!area) {
        return top;
      }
      var fill = horizontal
        ? context.chart.ctx.createLinearGradient(area.left, 0, area.right, 0)
        : context.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
      fill.addColorStop(0, top);
      fill.addColorStop(1, bottom);
      return fill;
    };
  }

  function mount(root, config) {
    var state = {
      kind: "365",
      year: "",
      data: JSON.parse(root.getAttribute("data-stats")),
      seq: 0,
      charts: {},
      chartsReady: false,
      dimension: "weekday",
      metric: "masses",
      heat: "masses",
      years: "donations",
    };

    function q(selector) {
      return root.querySelector(selector);
    }
    function qa(selector) {
      return Array.prototype.slice.call(root.querySelectorAll(selector));
    }

    var yearSelect = q("[data-stats-year]");
    var fromInput = q("[data-stats-from]");
    var toInput = q("[data-stats-to]");
    var errorBox = q("[data-stats-error]");
    var reduceMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    // ---- period -----------------------------------------------------------------------------

    function periodParams() {
      var today = state.data.meta.today;
      if (state.kind === "year") {
        return { from: state.year + "-01-01", to: state.year + "-12-31" };
      }
      if (state.kind === "all") {
        return { from: "", to: "" };
      }
      if (state.kind === "custom") {
        if (!fromInput.value || !toInput.value) {
          return null;
        }
        if (fromInput.value > toInput.value) {
          showError("Dátum „Od“ musí byť skôr ako dátum „Do“.");
          return null;
        }
        return { from: fromInput.value, to: toInput.value };
      }
      return { from: addDays(today, -364), to: today };
    }

    function showError(message) {
      errorBox.textContent = message;
      errorBox.hidden = false;
    }

    function load() {
      var params = periodParams();
      if (!params) {
        return;
      }
      var seq = ++state.seq;
      errorBox.hidden = true;
      root.classList.add("is-loading");
      config.fetch(params).then(
        function (data) {
          if (seq !== state.seq) {
            return;
          }
          root.classList.remove("is-loading");
          state.data = data;
          render();
        },
        function (error) {
          if (seq !== state.seq) {
            return;
          }
          root.classList.remove("is-loading");
          showError((error && error.message) || "Štatistiky sa nepodarilo načítať. Skúste to znova.");
        },
      );
    }

    function fillYears() {
      var years = state.data.meta.years.slice().reverse();
      if (!state.year || years.indexOf(state.year) === -1) {
        state.year = years[0];
      }
      clear(yearSelect);
      years.forEach(function (year) {
        var option = el("option", { value: year, text: year });
        option.selected = year === state.year;
        yearSelect.appendChild(option);
      });
    }

    function syncToolbar() {
      qa("[data-stats-period]").forEach(function (button) {
        button.setAttribute("aria-pressed", button.getAttribute("data-stats-period") === state.kind ? "true" : "false");
      });
      q("[data-stats-year-field]").hidden = state.kind !== "year";
      q("[data-stats-custom]").hidden = state.kind !== "custom";
    }

    qa("[data-stats-period]").forEach(function (button) {
      button.addEventListener("click", function () {
        state.kind = button.getAttribute("data-stats-period");
        if (state.kind === "custom" && !fromInput.value) {
          fromInput.value = state.data.meta.from;
          toInput.value = state.data.meta.to;
        }
        fromInput.max = toInput.max = state.data.meta.today;
        syncToolbar();
        load();
      });
    });
    yearSelect.addEventListener("change", function () {
      state.year = yearSelect.value;
      load();
    });
    [fromInput, toInput].forEach(function (input) {
      input.addEventListener("change", load);
    });

    // Toggles and dropdowns that only change how the loaded figures are shown.
    function bindToggle(attribute, key, redraw) {
      qa("[" + attribute + "]").forEach(function (button) {
        button.addEventListener("click", function () {
          state[key] = button.getAttribute(attribute);
          qa("[" + attribute + "]").forEach(function (other) {
            other.setAttribute("aria-pressed", other === button ? "true" : "false");
          });
          redraw();
        });
      });
    }
    bindToggle("data-heatmap-metric", "heat", function () {
      renderHeatmap();
    });
    bindToggle("data-years-metric", "years", function () {
      renderYearsChart();
    });
    q("[data-compare-dimension]").addEventListener("change", function (event) {
      state.dimension = event.target.value;
      renderCompare();
    });
    q("[data-compare-metric]").addEventListener("change", function (event) {
      state.metric = event.target.value;
      renderCompare();
    });

    // ---- text parts -------------------------------------------------------------------------

    function renderRange() {
      var meta = state.data.meta;
      var months = state.data.period.months;
      var text = dateText(meta.from) + " – " + dateText(meta.to) + " · " + months.length + " " + plural(months.length, "mesiac", "mesiace", "mesiacov");
      var last = months[months.length - 1];
      if (last && last.month === meta.today.slice(0, 7)) {
        text += " (vrátane rozpracovaného mesiaca)";
      }
      q("[data-stats-range]").textContent = text;
    }

    function setCard(name, values) {
      var card = q('[data-card="' + name + '"]');
      Object.keys(values).forEach(function (key) {
        var node = card.querySelector('[data-v="' + key + '"]');
        if (!node) {
          return;
        }
        clear(node);
        var value = values[key];
        if (Array.isArray(value)) {
          value.forEach(function (child) {
            node.appendChild(child);
          });
        } else {
          node.textContent = value;
        }
      });
    }

    function renderCards() {
      var cards = state.data.period.cards;
      var intentions = cards.intentions;
      setCard("intentions", {
        total: num(intentions.total),
        note: "Prijatých všeobecných úmyslov: " + num(intentions.received_general),
        calendar: num(intentions.calendar),
        general: num(intentions.general),
        tags: [],
      });

      var tags = [];
      if (cards.unknown.total > 0) {
        tags.push(tag(num(cards.unknown.total) + " bez zadaného milodaru", "warn"));
      }
      if (cards.unknown.zero > 0) {
        tags.push(tag(num(cards.unknown.zero) + "× nulový milodar", ""));
      }
      setCard("donations", {
        total: euro(cards.donations.total),
        note: "Iba známe milodary",
        calendar: euro(cards.donations.calendar),
        general: euro(cards.donations.general),
        tags: tags,
      });

      setCard("average", {
        total: euro(cards.average.total),
        note: cards.average.known ? "Priemer zo " + num(cards.average.known) + " známych milodarov" : "Zatiaľ žiadny známy milodar",
        calendar: euro(cards.average.calendar),
        general: euro(cards.average.general),
        tags: [],
      });
    }

    // ---- charts -----------------------------------------------------------------------------

    function draw(name, chartConfig) {
      var canvas = q('[data-chart="' + name + '"]');
      if (!canvas) {
        return;
      }
      if (state.charts[name]) {
        state.charts[name].destroy();
      }
      state.charts[name] = new window.Chart(canvas, chartConfig);
    }

    function common(extra) {
      var options = {
        responsive: true,
        maintainAspectRatio: false,
        locale: "sk-SK",
        animation: reduceMotion ? false : { duration: 450 },
        interaction: { mode: "index", intersect: false },
        plugins: {
          legend: { position: "bottom", labels: { usePointStyle: true, pointStyle: "rectRounded", boxWidth: 10, boxHeight: 10, padding: 16 } },
          tooltip: {
            backgroundColor: "#123653",
            padding: 10,
            cornerRadius: 8,
            titleFont: { weight: "700" },
          },
        },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true, grid: { color: C.grid }, border: { display: false } },
        },
      };
      Object.keys(extra || {}).forEach(function (key) {
        options[key] = extra[key];
      });
      return options;
    }

    function monthTitle(rows) {
      return function (items) {
        var row = rows[items[0].dataIndex];
        return monthName(row.month) + (row.partial ? " · neúplný mesiac" : "");
      };
    }

    function renderMonthlyCharts() {
      var rows = state.data.period.months;
      var labels = rows.map(function (row) {
        return monthShort(row.month);
      });
      var column = function (key) {
        return rows.map(function (row) {
          return row[key];
        });
      };

      var donations = common();
      donations.scales.x.stacked = true;
      donations.scales.y.stacked = true;
      donations.scales.y.ticks = {
        callback: function (value) {
          return num(value) + " €";
        },
      };
      donations.plugins.tooltip.callbacks = {
        title: monthTitle(rows),
        label: function (item) {
          return item.dataset.label + ": " + euro(item.parsed.y);
        },
        footer: function (items) {
          var row = rows[items[0].dataIndex];
          var unknown = row.masses - row.known + row.g_served - row.g_known;
          var lines = ["Spolu: " + euro(row.donations + row.g_donations)];
          if (unknown > 0) {
            lines.push("Bez zadaného milodaru: " + unknown);
          }
          return lines;
        },
      };
      draw("donations", {
        type: "bar",
        data: {
          labels: labels,
          datasets: [
            { label: "Kalendárne omše", data: column("donations"), backgroundColor: gradient(C.sky, C.navy), borderRadius: 5, borderSkipped: false },
            { label: "Všeobecné úmysly", data: column("g_donations"), backgroundColor: gradient(C.goldSoft, C.gold), borderRadius: 5, borderSkipped: false },
          ],
        },
        options: donations,
      });

      var intentions = common();
      intentions.scales.x.stacked = true;
      intentions.scales.y.stacked = true;
      intentions.scales.y.ticks = { precision: 0 };
      intentions.plugins.tooltip.callbacks = {
        title: monthTitle(rows),
        footer: function (items) {
          var row = rows[items[0].dataIndex];
          return "Spolu: " + (row.masses + row.g_served);
        },
      };
      draw("intentions", {
        type: "bar",
        data: {
          labels: labels,
          datasets: [
            { label: "Kalendárne omše", data: column("masses"), backgroundColor: gradient(C.sky, C.navy), borderRadius: 5, borderSkipped: false },
            { label: "Všeobecné úmysly", data: column("g_served"), backgroundColor: gradient(C.greenSoft, C.green), borderRadius: 5, borderSkipped: false },
          ],
        },
        options: intentions,
      });

      var general = common();
      general.scales.y.ticks = { precision: 0 };
      general.plugins.tooltip.callbacks = { title: monthTitle(rows) };
      draw("general", {
        type: "bar",
        data: {
          labels: labels,
          datasets: [
            { type: "bar", label: "Prijaté", data: column("g_received"), backgroundColor: gradient(C.pale, C.sky), borderRadius: 5, borderSkipped: false, order: 2 },
            { type: "bar", label: "Odslúžené", data: column("g_served"), backgroundColor: gradient(C.greenSoft, C.green), borderRadius: 5, borderSkipped: false, order: 2 },
            {
              type: "line",
              label: "Čakajúce na konci mesiaca",
              data: column("g_waiting"),
              borderColor: C.gold,
              backgroundColor: C.gold,
              borderWidth: 3,
              pointRadius: 3,
              tension: 0.3,
              order: 1,
            },
          ],
        },
        options: general,
      });
    }

    // ---- comparison -------------------------------------------------------------------------

    var METRICS = {
      masses: { column: 1, value: function (r) { return r.masses; }, text: function (v) { return num(v); }, label: "omší" },
      donations: { column: 3, value: function (r) { return r.donations; }, text: euro, label: "milodarov" },
      average: { column: 4, value: function (r) { return r.average; }, text: euro, label: "priemerný milodar" },
      general: { column: 5, value: function (r) { return r.g_served; }, text: function (v) { return num(v); }, label: "všeobecných úmyslov" },
    };

    function compareRows() {
      var metric = METRICS[state.metric];
      var rows = state.data.period.compare[state.dimension].slice();
      var shown = rows.length;
      if (state.dimension === "feast") {
        rows = rows.filter(function (row) {
          return metric.value(row) !== null;
        });
        rows.sort(function (a, b) {
          return metric.value(b) - metric.value(a);
        });
        shown = rows.length;
        rows = rows.slice(0, 12);
      }
      return { rows: rows, total: shown, metric: metric };
    }

    function renderCompare() {
      var found = compareRows();
      var rows = found.rows;
      var metric = found.metric;
      var sum = rows.reduce(function (total, row) {
        return total + (metric.value(row) || 0);
      }, 0);

      var best = null;
      rows.forEach(function (row) {
        var value = metric.value(row);
        if (value !== null && value > 0 && (best === null || value > metric.value(best))) {
          best = row;
        }
      });

      var summary = q("[data-compare-summary]");
      clear(summary);
      if (best) {
        var share = state.metric === "average" ? "" : " · " + percent(metric.value(best), sum) + " % zo zobrazených";
        summary.appendChild(el("span", { className: "umysly-stats__callout-label", text: state.metric === "average" ? "Najvyšší priemer" : "Najviac" }));
        summary.appendChild(el("strong", { text: best.label }));
        summary.appendChild(el("span", { text: metric.text(metric.value(best)) + (state.metric === "average" ? "" : " " + metric.label) + share }));
        if (state.dimension === "feast") {
          summary.appendChild(tag("Zobrazených " + rows.length + " z " + found.total + " sviatkov", ""));
        }
      } else {
        summary.appendChild(el("span", { text: "V tomto období nie sú pre túto voľbu žiadne údaje." }));
      }

      var head = clear(q("[data-compare-table] thead"));
      var headRow = el("tr");
      ["Skupina", "Omše", "Na deň", "Milodary", "Priemer", "Všeobecné"].forEach(function (text, index) {
        headRow.appendChild(el("th", { scope: "col", className: index === metric.column ? "is-active" : "", text: text }));
      });
      head.appendChild(headRow);

      var body = clear(q("[data-compare-table] tbody"));
      rows.forEach(function (row) {
        var cells = [
          { content: row.label, header: true },
          num(row.masses),
          row.days ? num(row.masses / row.days, 1) : "–",
          euro(row.donations),
          euro(row.average),
          num(row.g_served),
        ].map(function (cell, index) {
          var spec = cell !== null && typeof cell === "object" ? cell : { content: cell };
          spec.className = index === metric.column ? "is-active" : "";
          return spec;
        });
        addRow(body, cells, best && row.key === best.key ? "is-best" : "");
      });

      var box = q('[data-canvas="compare"]');
      box.style.height = Math.max(190, rows.length * 38 + 56) + "px";
      if (!state.chartsReady) {
        return;
      }
      var options = common({ indexAxis: "y" });
      options.interaction = { mode: "nearest", axis: "y", intersect: false };
      options.plugins.legend = { display: false };
      options.scales = {
        x: { beginAtZero: true, grid: { color: C.grid }, border: { display: false }, ticks: { callback: function (value) { return state.metric === "donations" || state.metric === "average" ? num(value) + " €" : num(value); } } },
        y: { grid: { display: false } },
      };
      options.plugins.tooltip.callbacks = {
        label: function (item) {
          return metric.text(item.parsed.x);
        },
      };
      draw("compare", {
        type: "bar",
        data: {
          labels: rows.map(function (row) {
            return row.label;
          }),
          datasets: [
            {
              data: rows.map(function (row) {
                return metric.value(row) || 0;
              }),
              backgroundColor: (function () {
                var best_fill = gradient(C.goldSoft, C.gold, true);
                var normal_fill = gradient(C.sky, C.navy, true);
                return function (context) {
                  var row = rows[context.dataIndex];
                  return best && row && row.key === best.key ? best_fill(context) : normal_fill(context);
                };
              })(),
              borderRadius: 6,
              borderSkipped: false,
              barPercentage: 0.7,
            },
          ],
        },
        options: options,
      });
    }

    // ---- donation amounts, heatmap, waiting ---------------------------------------------------

    function renderAmounts() {
      var amounts = state.data.period.donations;
      var facts = clear(q("[data-amount-facts]"));
      [
        ["Medián", amounts.median === null ? "–" : euro(amounts.median)],
        ["Najčastejšia suma", amounts.mode === null ? "–" : euro(amounts.mode) + " (" + num(amounts.mode_count) + "×)"],
        ["Najvyšší milodar", amounts.max === null ? "–" : euro(amounts.max)],
        ["Známych milodarov", num(amounts.known)],
        ["Bez zadaného milodaru", num(amounts.unknown)],
        ["Nulových milodarov", num(amounts.zero)],
      ].forEach(function (pair) {
        facts.appendChild(el("li", {}, [el("span", { text: pair[0] }), el("strong", { text: pair[1] })]));
      });

      if (!state.chartsReady) {
        return;
      }
      var options = common();
      options.scales.x.stacked = true;
      options.scales.y.stacked = true;
      options.scales.y.ticks = { precision: 0 };
      options.plugins.tooltip.callbacks = {
        footer: function (items) {
          var range = amounts.ranges[items[0].dataIndex];
          return "Spolu: " + (range.calendar + range.general);
        },
      };
      draw("amounts", {
        type: "bar",
        data: {
          labels: amounts.ranges.map(function (range) {
            return range.label;
          }),
          datasets: [
            { label: "Kalendárne omše", data: amounts.ranges.map(function (r) { return r.calendar; }), backgroundColor: gradient(C.sky, C.navy), borderRadius: 5, borderSkipped: false },
            { label: "Všeobecné úmysly", data: amounts.ranges.map(function (r) { return r.general; }), backgroundColor: gradient(C.goldSoft, C.gold), borderRadius: 5, borderSkipped: false },
          ],
        },
        options: options,
      });
    }

    function heatValue(cell) {
      if (state.heat === "donations") {
        return cell.donations;
      }
      if (state.heat === "average") {
        return cell.known ? cell.donations / cell.known : 0;
      }
      return cell.masses;
    }

    function heatText(value) {
      if (!value) {
        return "·";
      }
      return state.heat === "masses" ? num(value) : state.heat === "average" ? euro(Math.round(value * 100) / 100) : num(Math.round(value)) + " €";
    }

    function renderHeatmap() {
      var grid = state.data.period.heatmap;
      var max = 0;
      grid.forEach(function (cells) {
        cells.forEach(function (cell) {
          max = Math.max(max, heatValue(cell));
        });
      });

      var table = el("table", { className: "umysly-stats__heat" });
      var headRow = el("tr", {}, [el("td")]);
      MONTHS_SHORT.forEach(function (name) {
        headRow.appendChild(el("th", { scope: "col", text: name }));
      });
      table.appendChild(el("thead", {}, [headRow]));
      var body = el("tbody");
      grid.forEach(function (cells, weekday) {
        var tr = el("tr", {}, [el("th", { scope: "row", title: WEEKDAYS[weekday], text: WEEKDAYS_SHORT[weekday] })]);
        cells.forEach(function (cell, month) {
          var value = heatValue(cell);
          var strength = max ? value / max : 0;
          var td = el("td", {
            className: value ? "" : "is-empty",
            title: WEEKDAYS[weekday] + ", " + MONTHS[month].toLowerCase() + ": " + num(cell.masses) + " omší · " + euro(cell.donations),
            text: heatText(value),
          });
          if (value) {
            td.style.backgroundColor = "rgba(44, 74, 100, " + (0.08 + strength * 0.82).toFixed(2) + ")";
            td.style.color = strength > 0.45 ? "#fff" : C.ink;
          }
          tr.appendChild(td);
        });
        body.appendChild(tr);
      });
      table.appendChild(body);
      clear(q("[data-heatmap]")).appendChild(el("div", { className: "umysly-stats__table-wrap" }, [table]));
    }

    function renderWaiting() {
      var waiting = state.data.period.waiting;
      var holder = clear(q("[data-waiting]"));
      if (!waiting.served) {
        holder.appendChild(el("p", { className: "umysly-stats__empty", text: "V tomto období nebol odslúžený žiadny všeobecný úmysel." }));
      } else {
        holder.appendChild(
          el("div", { className: "umysly-stats__big" }, [
            el("strong", { text: dayText(waiting.average) }),
            el("span", { text: "priemerná doba od prijatia po odslúženie · medián " + dayText(waiting.median) + " · najdlhšie " + dayText(waiting.max) }),
          ]),
        );
        var max = Math.max.apply(null, waiting.ranges.map(function (range) { return range.count; }));
        var list = el("ul", { className: "umysly-stats__bars" });
        waiting.ranges.forEach(function (range) {
          var fill = el("i");
          fill.style.width = (max ? (range.count / max) * 100 : 0) + "%";
          list.appendChild(
            el("li", {}, [
              el("span", { text: range.label }),
              el("div", { className: "umysly-stats__bar" }, [fill]),
              el("strong", { text: num(range.count) + " · " + percent(range.count, waiting.served) + " %" }),
            ]),
          );
        });
        holder.appendChild(list);
      }

      var now = waiting.now;
      holder.appendChild(
        el("div", { className: "umysly-stats__now" }, [
          el("span", { className: "umysly-stats__callout-label", text: "Teraz čaká" }),
          el("strong", { text: num(now.count) + " " + plural(now.count, "úmysel", "úmysly", "úmyslov") }),
          el("span", {
            text: now.count ? "v priemere " + dayText(now.average) + " · najstarší " + dayText(now.oldest) : "Nič nečaká.",
          }),
        ]),
      );
    }

    // ---- tables -----------------------------------------------------------------------------

    function renderMonthTable() {
      var rows = state.data.period.months.slice().reverse();
      var thisMonth = state.data.meta.today.slice(0, 7);
      var body = clear(q("[data-month-table] tbody"));
      var foot = clear(q("[data-month-table] tfoot"));
      var total = { masses: 0, donations: 0, served: 0, gDonations: 0, known: 0, cents: 0, unknown: 0 };

      rows.forEach(function (row) {
        var unknown = row.masses - row.known + row.g_served - row.g_known;
        var knownCount = row.known + row.g_known;
        var status = row.month === thisMonth ? tag("prebieha", "gold") : row.partial ? tag("časť mesiaca", "") : tag("uzavretý", "good");
        addRow(body, [
          { content: monthName(row.month), header: true },
          num(row.masses),
          euro(row.donations),
          num(row.g_served),
          euro(row.g_donations),
          knownCount ? euro((row.donations + row.g_donations) / knownCount) : "–",
          unknown > 0 ? tag(String(unknown), "warn") : "–",
          status,
        ]);
        total.masses += row.masses;
        total.donations += row.donations;
        total.served += row.g_served;
        total.gDonations += row.g_donations;
        total.known += knownCount;
        total.unknown += unknown;
      });

      addRow(foot, [
        { content: "Spolu", header: true },
        num(total.masses),
        euro(Math.round(total.donations * 100) / 100),
        num(total.served),
        euro(Math.round(total.gDonations * 100) / 100),
        total.known ? euro((total.donations + total.gDonations) / total.known) : "–",
        total.unknown ? num(total.unknown) : "–",
        "",
      ]);
    }

    function renderYearsTable() {
      var meta = state.data.meta;
      var body = clear(q("[data-year-table] tbody"));
      state.data.history.years
        .slice()
        .reverse()
        .forEach(function (year) {
          var label = el("span", { text: year.year });
          var parts = [label];
          if (year.current) {
            parts.push(tag("prebieha", "gold"));
          } else if (year.year === meta.first.slice(0, 4) && meta.first.slice(5) !== "01-01") {
            parts.push(tag("od " + dateText(meta.first).replace(/ \d{4}$/, ""), ""));
          }
          addRow(body, [
            { content: el("span", { className: "umysly-stats__year" }, parts), header: true },
            num(year.intentions),
            num(year.masses),
            num(year.g_served),
            euro(year.donations),
            euro(year.average),
            year.unknown > 0 ? tag(num(year.unknown), "warn") : "–",
            year.wait === null ? "–" : dayText(year.wait),
          ]);
        });
    }

    function renderRecords() {
      var records = state.data.history.records;
      var cards = [
        ["Najlepší mesiac", "milodary", records.month_donations, function (r) { return euro(r.value); }, monthName],
        ["Najlepší mesiac", "úmysly", records.month_intentions, function (r) { return num(r.value) + " úmyslov"; }, monthName],
        ["Najlepší rok", "milodary", records.year_donations, function (r) { return euro(r.value); }, String],
        ["Najlepší rok", "úmysly", records.year_intentions, function (r) { return num(r.value) + " úmyslov"; }, String],
        ["Najrušnejší deň v týždni", "omší na deň", records.busiest_weekday, function (r) { return num(r.value, 1) + " omše/deň"; }, String],
        ["Najštedrejší deň v týždni", "priemerný milodar", records.generous_weekday, function (r) { return euro(r.value); }, String],
        ["Najštedrejší sviatok", "priemerný milodar", records.generous_feast, function (r) { return euro(r.value); }, String],
      ];
      var holder = clear(q("[data-records]"));
      var shown = 0;
      cards.forEach(function (card) {
        if (!card[2]) {
          return;
        }
        shown++;
        holder.appendChild(
          el("article", { className: "umysly-stats__record" }, [
            el("span", { className: "umysly-stats__record-title", text: card[0] }),
            el("strong", { text: card[3](card[2]) }),
            el("span", { className: "umysly-stats__record-label", text: card[4](card[2].label) }),
            el("span", { className: "umysly-stats__record-hint", text: card[1] }),
          ]),
        );
      });
      if (!shown) {
        holder.appendChild(el("p", { className: "umysly-stats__empty", text: "Zatiaľ nie je dosť dokončených mesiacov a rokov." }));
      }
    }

    function renderQuality() {
      var quality = state.data.quality;
      var body = clear(q("[data-quality-table] tbody"));
      var rows = [
        [quality.unknown_calendar > 0 ? ["Skontrolovať", "warn"] : ["V poriadku", "good"], "Odslúžené omše bez zadaného milodaru", quality.unknown_calendar, "Prázdne pole znamená neznámy milodar, nie nulu. Takéto omše sa nezapočítavajú do priemeru."],
        [quality.unknown_general > 0 ? ["Skontrolovať", "warn"] : ["V poriadku", "good"], "Odslúžené všeobecné úmysly bez milodaru", quality.unknown_general, "Rovnako ako pri omšiach: neznámy milodar sa nepočíta ako nula."],
        [quality.empty_past > 0 ? ["Skontrolovať", "warn"] : ["V poriadku", "good"], "Minulé omše bez úmyslu", quality.empty_past, "V histórii by sa nemali vyskytovať; do štatistík sa nepočítajú."],
        [["Vynechané", ""], "Budúce omše", quality.future_masses, "Do štatistík sa započítajú až po čase omše."],
        [["Čakajú", ""], "Všeobecné úmysly, ktoré čakajú na odslúženie", quality.waiting, "Nie sú v počte odslúžených úmyslov."],
        [["Informácia", ""], "Prvý záznam v databáze", dateText(state.data.meta.first), "Staršie údaje v databáze nie sú, takže prvý rok môže byť neúplný."],
      ];
      rows.forEach(function (row) {
        addRow(body, [
          tag(row[0][0], row[0][1]),
          { content: row[1], header: true },
          { content: typeof row[2] === "number" ? num(row[2]) : row[2], className: "is-number" },
          row[3],
        ]);
      });
    }

    var YEAR_COLORS = ["#a5b8c4", "#78a9c3", "#4d8f68", "#8b6bb0", "#537891", "#b55b55"];

    function renderYearsChart() {
      if (!state.chartsReady) {
        return;
      }
      var perYear = {};
      state.data.history.months.forEach(function (row) {
        var year = row.month.slice(0, 4);
        perYear[year] = perYear[year] || { values: [], partial: [] };
        var month = +row.month.slice(5) - 1;
        perYear[year].values[month] = state.years === "donations" ? row.donations + row.g_donations : row.masses + row.g_served;
        perYear[year].partial[month] = row.partial;
      });
      var years = Object.keys(perYear).sort();
      var datasets = years.map(function (year, index) {
        var latest = index === years.length - 1;
        var color = latest ? C.gold : YEAR_COLORS[index % YEAR_COLORS.length];
        var values = [];
        for (var month = 0; month < 12; month++) {
          values.push(perYear[year].values[month] === undefined ? null : perYear[year].values[month]);
        }
        return {
          label: year,
          data: values,
          borderColor: color,
          backgroundColor: color,
          borderWidth: latest ? 4 : 2.5,
          pointRadius: latest ? 4 : 3,
          pointHoverRadius: 6,
          tension: 0.3,
          spanGaps: false,
          // The unfinished month is drawn as a hollow point.
          pointBackgroundColor: values.map(function (value, month) {
            return perYear[year].partial[month] ? "#fff" : color;
          }),
          order: latest ? 0 : 1,
        };
      });
      var options = common();
      options.plugins.legend.labels.sort = function (a, b) {
        return a.datasetIndex - b.datasetIndex;
      };
      options.scales.y.beginAtZero = false;
      options.scales.y.grace = "8%";
      options.scales.y.ticks = {
        callback: function (value) {
          return state.years === "donations" ? num(value) + " €" : num(value);
        },
      };
      options.plugins.tooltip.callbacks = {
        label: function (item) {
          var partial = perYear[item.dataset.label].partial[item.dataIndex];
          return item.dataset.label + ": " + (state.years === "donations" ? euro(item.parsed.y) : num(item.parsed.y)) + (partial ? " (neúplný mesiac)" : "");
        },
      };
      draw("years", {
        type: "line",
        data: { labels: MONTHS_SHORT, datasets: datasets },
        options: options,
      });
    }

    // ---- everything -------------------------------------------------------------------------

    function renderCharts() {
      if (!state.chartsReady) {
        return;
      }
      renderMonthlyCharts();
      renderYearsChart();
    }

    function render() {
      fillYears();
      syncToolbar();
      renderRange();
      renderCards();
      renderHeatmap();
      renderWaiting();
      renderMonthTable();
      renderYearsTable();
      renderRecords();
      renderQuality();
      renderCompare();
      renderAmounts();
      renderCharts();
    }

    render();
    loadChartLibrary(config.chartSrc).then(
      function () {
        window.Chart.defaults.font.family = window.getComputedStyle(root).fontFamily;
        window.Chart.defaults.font.size = 12;
        window.Chart.defaults.color = C.muted;
        state.chartsReady = true;
        render();
      },
      function () {
        qa("[data-canvas]").forEach(function (box) {
          box.textContent = "Grafy sa nepodarilo načítať.";
          box.classList.add("is-failed");
        });
      },
    );

    return { refresh: load };
  }

  window.UmyslyStats = { mount: mount };
})();
