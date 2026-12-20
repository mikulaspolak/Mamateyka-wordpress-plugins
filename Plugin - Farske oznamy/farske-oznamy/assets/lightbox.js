(function () {
  "use strict";

  if (window.OznamyLightbox) {
    return;
  }
  window.OznamyLightbox = true;

  var ITEM_SELECTOR = ".oznamy-img-item";
  var SWIPE_MIN_PX = 50;

  var root = null;
  var imageEl = null;
  var fullImageEl = null;
  var imageWrapEl = null;
  var closeBtn = null;
  var prevBtn = null;
  var nextBtn = null;
  var counterEl = null;
  var pdfEl = null;
  var pdfMetaEl = null;
  var items = [];
  var index = -1;
  var opener = null;
  var savedBodyOverflow = "";
  var loadToken = 0;
  var touchStartX = null;
  var touchStartY = null;

  function createButton(id, className, label, text) {
    var button = document.createElement("button");
    button.type = "button";
    button.id = id;
    if (className) {
      button.className = className;
    }
    button.setAttribute("aria-label", label);
    button.textContent = text;
    return button;
  }

  function build() {
    // Starý HTML z cache mohol obsahovať vlastný lightbox; dva naraz by sa rušili.
    var legacy = document.getElementById("oznamy-lightbox");
    if (legacy) {
      legacy.parentNode.removeChild(legacy);
    }

    root = document.createElement("div");
    root.id = "oznamy-lightbox";
    root.setAttribute("role", "dialog");
    root.setAttribute("aria-modal", "true");
    root.setAttribute("aria-label", "Prehliadač príloh");
    root.tabIndex = -1;
    root.hidden = true;

    closeBtn = createButton("oznamy-lightbox-close", "", "Zavrieť", "\u00d7");
    prevBtn = createButton(
      "oznamy-lightbox-prev",
      "oznamy-lightbox-nav oznamy-lightbox-nav-prev",
      "Predchádzajúci obrázok",
      "\u2039"
    );
    nextBtn = createButton(
      "oznamy-lightbox-next",
      "oznamy-lightbox-nav oznamy-lightbox-nav-next",
      "Nasledujúci obrázok",
      "\u203a"
    );

    imageWrapEl = document.createElement("div");
    imageWrapEl.id = "oznamy-lightbox-image-wrap";

    imageEl = document.createElement("img");
    imageEl.id = "oznamy-lightbox-img";
    imageEl.alt = "";
    imageEl.decoding = "async";
    imageEl.draggable = false;

    fullImageEl = document.createElement("img");
    fullImageEl.id = "oznamy-lightbox-img-full";
    fullImageEl.alt = "";
    fullImageEl.setAttribute("aria-hidden", "true");
    fullImageEl.decoding = "async";
    fullImageEl.draggable = false;

    imageWrapEl.appendChild(imageEl);
    imageWrapEl.appendChild(fullImageEl);

    counterEl = document.createElement("div");
    counterEl.id = "oznamy-lightbox-counter";
    counterEl.setAttribute("aria-live", "polite");

    root.appendChild(closeBtn);
    root.appendChild(prevBtn);
    root.appendChild(imageWrapEl);
    root.appendChild(nextBtn);
    root.appendChild(counterEl);
    root.appendChild(buildPdfLink());
    document.body.appendChild(root);

    closeBtn.addEventListener("click", close);
    prevBtn.addEventListener("click", function () {
      step(-1);
    });
    nextBtn.addEventListener("click", function () {
      step(1);
    });
    root.addEventListener("click", function (event) {
      if (event.target === root) {
        close();
      }
    });
    root.addEventListener(
      "touchstart",
      function (event) {
        if (event.touches.length !== 1) {
          touchStartX = null;
          return;
        }
        touchStartX = event.touches[0].clientX;
        touchStartY = event.touches[0].clientY;
      },
      { passive: true }
    );
    root.addEventListener(
      "touchend",
      function (event) {
        if (touchStartX === null || !event.changedTouches.length) {
          return;
        }
        var dx = event.changedTouches[0].clientX - touchStartX;
        var dy = event.changedTouches[0].clientY - touchStartY;
        touchStartX = null;
        if (Math.abs(dx) >= SWIPE_MIN_PX && Math.abs(dx) > Math.abs(dy) * 1.5) {
          step(dx < 0 ? 1 : -1);
        }
      },
      { passive: true }
    );
  }

  function buildPdfLink() {
    var svgNs = "http://www.w3.org/2000/svg";
    var icon = document.createElementNS(svgNs, "svg");
    icon.setAttribute("viewBox", "0 0 24 24");
    icon.setAttribute("aria-hidden", "true");
    icon.setAttribute("focusable", "false");
    // Dokument s ohnutým rohom a šípkou „otvoriť v novom okne“.
    var path = document.createElementNS(svgNs, "path");
    path.setAttribute(
      "d",
      "M6 2h8l6 6v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm7 1.5V9h5.5L13 3.5zM8 13h8v1.8H8V13zm0 3.4h8v1.8H8v-1.8z"
    );
    icon.appendChild(path);

    var label = document.createElement("span");
    label.textContent = "Otvoriť celé PDF";

    pdfMetaEl = document.createElement("small");

    pdfEl = document.createElement("a");
    pdfEl.id = "oznamy-lightbox-pdf";
    pdfEl.target = "_blank";
    pdfEl.rel = "noopener";
    pdfEl.hidden = true;
    pdfEl.appendChild(icon);
    pdfEl.appendChild(label);
    pdfEl.appendChild(pdfMetaEl);
    return pdfEl;
  }

  function pagesLabel(pages) {
    if (pages < 2) {
      return "";
    }
    return pages + (pages < 5 ? " strany" : " strán");
  }

  // Tlačidlo sa ukáže len pri viacstranových PDF (figure má vtedy data-pdf).
  function updatePdfLink(item) {
    var url = item.getAttribute("data-pdf") || "";
    var pages = parseInt(item.getAttribute("data-pdf-pages"), 10) || 0;

    pdfEl.hidden = !url;
    root.classList.toggle("has-pdf", !!url);
    if (url) {
      pdfEl.href = url;
      pdfMetaEl.textContent = pagesLabel(pages);
      pdfMetaEl.hidden = pages < 2;
      pdfEl.setAttribute(
        "aria-label",
        "Otvoriť celé PDF" + (pages > 1 ? " (" + pagesLabel(pages) + ")" : "") + " v novom okne"
      );
    } else {
      pdfEl.removeAttribute("href");
    }
  }

  // Listuje sa len v rámci jednej galérie, aby šípky neskákali do inej sekcie stránky.
  function collectItems(item) {
    var scope = item.closest(".oznamy-images") || document;
    return Array.prototype.slice.call(scope.querySelectorAll(ITEM_SELECTOR));
  }

  function show(newIndex) {
    index = newIndex;
    var item = items[index];
    var fullSrc = item.getAttribute("data-src") || "";
    var thumb = item.querySelector("img");
    var placeholder = thumb ? thumb.currentSrc || thumb.getAttribute("src") || "" : "";
    var token = ++loadToken;

    imageEl.alt = item.getAttribute("data-alt") || "";
    imageEl.style.width = "";
    fullImageEl.classList.remove("is-visible");
    fullImageEl.onload = null;
    fullImageEl.onerror = null;
    fullImageEl.removeAttribute("src");
    updatePdfLink(item);
    var heightLimit = item.getAttribute("data-pdf") ? "(100vh - 140px)" : "90vh";
    if (placeholder && placeholder !== fullSrc) {
      // Miniatúra sa zobrazí hneď a originál (až niekoľko MB) ju vymení po načítaní.
      // Pomer strán z miniatúry (alebo z jej width/height), aby sa pri výmene za originál nemenila veľkosť.
      var thumbW = thumb.naturalWidth || parseInt(thumb.getAttribute("width"), 10) || 0;
      var thumbH = thumb.naturalHeight || parseInt(thumb.getAttribute("height"), 10) || 0;
      if (thumbW > 0 && thumbH > 0) {
        imageEl.style.width = "min(100%, calc(" + heightLimit + " * " + (thumbW / thumbH).toFixed(4) + "))";
      }
      imageEl.classList.add("is-loading");
      imageEl.src = placeholder;

      fullImageEl.onload = function () {
        if (token !== loadToken) {
          return;
        }

        var reveal = function () {
          if (token !== loadToken) {
            return;
          }
          imageEl.classList.remove("is-loading");
          fullImageEl.classList.add("is-visible");
        };

        if (typeof fullImageEl.decode === "function") {
          fullImageEl.decode().then(reveal, reveal);
        } else {
          reveal();
        }
      };
      fullImageEl.onerror = function () {
        if (token === loadToken) {
          imageEl.classList.remove("is-loading");
        }
      };
      fullImageEl.src = fullSrc;
    } else {
      imageEl.classList.remove("is-loading");
      imageEl.src = fullSrc;
    }

    var multiple = items.length > 1;
    prevBtn.hidden = !multiple;
    nextBtn.hidden = !multiple;
    prevBtn.disabled = index <= 0;
    nextBtn.disabled = index >= items.length - 1;
    counterEl.hidden = !multiple;
    counterEl.textContent = multiple ? index + 1 + " / " + items.length : "";
  }

  function step(delta) {
    var target = index + delta;
    if (!root || root.hidden || target < 0 || target >= items.length) {
      return;
    }
    show(target);
  }

  function open(item) {
    if (!root) {
      build();
    }

    var list = collectItems(item);
    var position = list.indexOf(item);
    if (position < 0) {
      return;
    }

    items = list;
    opener = item;
    savedBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    root.hidden = false;
    document.addEventListener("keydown", onLightboxKeydown, true);
    show(position);
    closeBtn.focus();
  }

  function close() {
    if (!root || root.hidden) {
      return;
    }

    loadToken++;
    root.hidden = true;
    root.classList.remove("has-pdf");
    imageEl.removeAttribute("src");
    imageEl.style.width = "";
    fullImageEl.classList.remove("is-visible");
    fullImageEl.onload = null;
    fullImageEl.onerror = null;
    fullImageEl.removeAttribute("src");
    document.body.style.overflow = savedBodyOverflow;
    document.removeEventListener("keydown", onLightboxKeydown, true);

    if (opener && document.contains(opener)) {
      opener.focus();
    }
    opener = null;
    items = [];
    index = -1;
  }

  function trapTab(event) {
    var focusable = [closeBtn, prevBtn, nextBtn, pdfEl].filter(function (el) {
      return !el.hidden && !el.disabled;
    });
    if (!focusable.length) {
      event.preventDefault();
      return;
    }

    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    var active = document.activeElement;
    if (focusable.indexOf(active) === -1) {
      event.preventDefault();
      first.focus();
    } else if (event.shiftKey && active === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && active === last) {
      event.preventDefault();
      first.focus();
    }
  }

  function onLightboxKeydown(event) {
    if (event.key === "Escape") {
      event.preventDefault();
      close();
    } else if (event.key === "ArrowRight") {
      step(1);
    } else if (event.key === "ArrowLeft") {
      step(-1);
    } else if (event.key === "Tab") {
      trapTab(event);
    }
  }

  function findItem(target) {
    return target && target.closest ? target.closest(ITEM_SELECTOR) : null;
  }

  document.addEventListener("click", function (event) {
    var item = findItem(event.target);
    if (item && !(root && root.contains(item))) {
      open(item);
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key !== "Enter" && event.key !== " ") {
      return;
    }
    if (root && !root.hidden) {
      return;
    }
    var item = findItem(event.target);
    if (item) {
      event.preventDefault();
      open(item);
    }
  });
})();
