(function () {
  "use strict";

  var config = window.RozpisOmsiBreakdanceConfig || {};
  var embedUrl = config.embedUrl;
  var shortcodePattern = /^\s*\[rozpis(?:\s+typ\s*=\s*(["'])(.*?)\1)?\s*\]\s*$/i;

  if (!embedUrl) {
    return;
  }

  function executeScripts(container) {
    var scripts = Array.from(container.querySelectorAll("script"));
    scripts.forEach(function (oldScript) {
      var script = document.createElement("script");
      Array.from(oldScript.attributes).forEach(function (attribute) {
        script.setAttribute(attribute.name, attribute.value);
      });
      script.textContent = oldScript.textContent;
      oldScript.replaceWith(script);
    });
  }

  function renderShortcode(element) {
    if (element.dataset.rozpisOmsiBound === "true") {
      return;
    }

    var match = element.textContent.match(shortcodePattern);
    if (!match) {
      return;
    }
    element.dataset.rozpisOmsiBound = "true";

    var type = match[2] || "horizontal";
    fetch(embedUrl + "?typ=" + encodeURIComponent(type), {
      cache: "no-store",
      credentials: "same-origin",
      headers: { Accept: "application/json" },
    })
      .then(function (response) {
        if (!response.ok) {
          throw new Error("Rozpis embed returned HTTP " + response.status);
        }
        return response.json();
      })
      .then(function (data) {
        if (!data || typeof data.html !== "string") {
          throw new Error("Rozpis embed returned invalid data");
        }
        element.innerHTML = data.html;
        executeScripts(element);
      })
      .catch(function (error) {
        console.error("Nepodarilo sa načítať rozpis:", error);
        element.innerHTML =
          '<div class="rozpis-omsi-error">Rozpis sa nepodarilo načítať.</div>';
      });
  }

  function scan() {
    document.querySelectorAll(".bde-shortcode").forEach(renderShortcode);
  }

  function start() {
    scan();

    if (!("MutationObserver" in window)) {
      return;
    }

    var observer = new MutationObserver(function () {
      scan();
    });
    observer.observe(document.documentElement, {
      childList: true,
      subtree: true,
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", start, { once: true });
  } else {
    start();
  }
})();
