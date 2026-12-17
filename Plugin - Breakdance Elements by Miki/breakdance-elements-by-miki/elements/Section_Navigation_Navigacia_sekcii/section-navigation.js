(function () {
  const PREFIX = 'sekcia-';
  // Constants copied 1:1 from the original "Navigation mobile bar" script (used below 1024 px).
  const ACTIVE_VIEWPORT_RATIO = 0.25;
  const MOBILE_MAX_WIDTH = 767;
  const CLICK_LOCK_MS = 1000;
  // Same breakpoint as the site header menu: hamburger below 1024 px, full menu (71 px high header) from 1024 px.
  const DESKTOP_QUERY = '(min-width: 1024px)';
  const REDUCED_MOTION_QUERY = '(prefers-reduced-motion: reduce)';
  const TOP_BUTTON_SCROLL = 300;
  const HIGHLIGHT_IDLE_MS = 150;
  const HIGHLIGHT_MAX_LOCK_MS = 2500;
  const ARROW_STEP = 0.6;
  const ROOT_CLASS = 'bde-miki-section-navigation';
  const BAR_CLASS = 'miki-section-navigation-bar';
  const INNER_CLASS = 'miki-section-navigation__inner';
  const LINK_CLASS = 'miki-section-navigation__link';
  const ARROW_CLASS = 'miki-section-navigation__arrow';
  const TOP_CLASS = 'miki-section-navigation__top';
  const EMPTY_CLASS = 'miki-section-navigation__empty';
  const desktopMedia = window.matchMedia(DESKTOP_QUERY);
  const reducedMotion = window.matchMedia(REDUCED_MOTION_QUERY);
  const initialized = new WeakSet();
  const editorSignatures = new WeakMap();
  let scheduled = false;

  function isEditorContext() {
    return (
      /[?&]breakdance(_iframe)?=/.test(window.location.search) ||
      window.self !== window.top ||
      (document.body && document.body.classList.contains('breakdance-builder'))
    );
  }

  // Same slug as the element builds for the editor fields (PHP: slugForId): lower case, other characters become "_".
  function slugForId(id) {
    return id.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
  }

  // Texts typed in the editor: the field of each section found on the page, by slug.
  function readTexts(nav) {
    const texts = new Map();

    nav.querySelectorAll('template[data-miki-label-slug]').forEach((item) => {
      const slug = (item.getAttribute('data-miki-label-slug') || '').trim();
      const label = (item.getAttribute('data-miki-label') || '').replace(/\s+/g, ' ').trim();

      if (slug && label && !texts.has(slug)) {
        texts.set(slug, label);
      }
    });

    return texts;
  }

  // sekcia-orientacne-dni -> "Orientacne dni"; used when no text is typed in the editor.
  function labelFromId(id) {
    const text = id.slice(PREFIX.length).replace(/-+/g, ' ').trim();

    return text.charAt(0).toUpperCase() + text.slice(1);
  }

  // The text typed for the section in the editor, otherwise the text made from the ID.
  function labelFor(section, texts) {
    return texts.get(slugForId(section.id)) || labelFromId(section.id);
  }

  // Page order, first element wins for a duplicate ID, sections without a layout box (display: none) are skipped.
  function findSections() {
    const seen = new Set();
    const sections = [];

    document.querySelectorAll('[id^="' + PREFIX + '"]').forEach((element) => {
      if (seen.has(element.id) || !element.getClientRects().length || !labelFromId(element.id)) {
        return;
      }

      seen.add(element.id);
      sections.push(element);
    });

    return sections;
  }

  function clearItems(root) {
    root.querySelectorAll('.' + LINK_CLASS + ', .' + EMPTY_CLASS).forEach((item) => item.remove());
  }

  function renderLinks(nav, sections, texts) {
    const links = sections.map((section) => {
      const link = document.createElement('a');
      link.className = LINK_CLASS;
      link.setAttribute('href', '#' + section.id);
      link.textContent = labelFor(section, texts);

      return link;
    });

    nav.append(...links);

    return links;
  }

  function initFrontend(nav) {
    const root = nav.closest('.' + ROOT_CLASS);
    const bar = nav.closest('.' + BAR_CLASS);
    const inner = nav.closest('.' + INNER_CLASS);

    if (!root || !bar || !inner) {
      return;
    }

    const sections = findSections();

    // Without sections the element disappears and the page gives back the space reserved for the bar.
    if (!sections.length) {
      root.classList.add('is-empty');

      return;
    }

    const texts = readTexts(nav);
    const links = renderLinks(nav, sections, texts);
    const prevArrow = inner.querySelector('.' + ARROW_CLASS + '--prev');
    const nextArrow = inner.querySelector('.' + ARROW_CLASS + '--next');
    const topButton = inner.querySelector('.' + TOP_CLASS);

    // -1 means no item is active yet; the first item is intentionally not highlighted on load.
    let activeIndex = -1;
    let isPreventingNavScroll = false;
    let savedNavScrollLeft = 0;
    let highlightLocked = false;
    let idleTimer = 0;
    let maxLockTimer = 0;
    let mobileAlignTimer = 0;

    function isDesktop() {
      return desktopMedia.matches;
    }

    function scrollOffset(section) {
      const header = document.querySelector('.bde-section.is-sticky');
      let offset = (header ? header.offsetHeight : 0) + bar.offsetHeight;

      if (!isDesktop() && section) {
        const heading = section.querySelector('h1, h2, h3, h4, h5, h6');

        if (heading) {
          offset -= heading.getBoundingClientRect().top - section.getBoundingClientRect().top;
        }
      }

      return offset;
    }

    function scrollBehavior() {
      return reducedMotion.matches ? 'instant' : 'smooth';
    }

    function scrollToMobileSection(section, behavior) {
      const top = section.getBoundingClientRect().top + window.scrollY - scrollOffset(section);
      const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
      const needsScrollRoom = top > maxScroll;

      if (needsScrollRoom) {
        const main = section.closest('main');

        if (main) {
          const paddingBottom = parseFloat(window.getComputedStyle(main).paddingBottom) || 0;

          main.style.paddingBottom = paddingBottom + top - maxScroll + 'px';
        }
      }

      window.scrollTo({ top: top, behavior: needsScrollRoom ? 'instant' : behavior });
    }

    function navOverflows() {
      return nav.scrollWidth > nav.clientWidth + 1;
    }

    // Scrolls only the menu itself; unlike scrollIntoView it can never move the page.
    function centerLink(link, isRetry) {
      const linkLeft = link.getBoundingClientRect().left - nav.getBoundingClientRect().left + nav.scrollLeft;
      const left = linkLeft - (nav.clientWidth - link.offsetWidth) / 2;
      const maxLeft = nav.scrollWidth - nav.clientWidth;

      nav.scrollTo({
        left: Math.max(0, Math.min(left, maxLeft)),
        behavior: isDesktop() ? scrollBehavior() : 'smooth',
      });

      // The active item gets bolder (and a few pixels wider) during the 0.2 s transition, so aim once more when it is over.
      if (isDesktop() && !isRetry) {
        window.setTimeout(() => {
          if (link.classList.contains('is-active')) {
            centerLink(link, true);
          }
        }, 260);
      }
    }

    function setActiveIndex(index, isClick) {
      if (index < 0 || index >= links.length || index === activeIndex) {
        return;
      }

      activeIndex = index;

      links.forEach((link, i) => {
        link.classList.toggle('is-active', i === activeIndex);

        if (i === activeIndex) {
          link.setAttribute('aria-current', 'true');
        } else {
          link.removeAttribute('aria-current');
        }
      });

      // Keep the active item visible, but not after a click (then only the page scrolls).
      if (!isClick && (window.innerWidth <= MOBILE_MAX_WIDTH || (isDesktop() && navOverflows()))) {
        centerLink(links[activeIndex]);
      }
    }

    function updateActiveSection() {
      const scrollPosition = window.scrollY + window.innerHeight * ACTIVE_VIEWPORT_RATIO;

      let newIndex = 0;

      sections.forEach((section, index) => {
        const sectionTop = section.getBoundingClientRect().top + window.scrollY;

        if (sectionTop <= scrollPosition) {
          newIndex = index;
        }
      });

      // Desktop: at the very end of the page the last section is the current one, even if it cannot scroll up to the top.
      if (isDesktop() && window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2) {
        newIndex = sections.length - 1;
      }

      setActiveIndex(newIndex);
    }

    /*
     * Below 1024 px: unchanged behaviour of the original script.
     */
    function goMobile(index) {
      isPreventingNavScroll = true;
      savedNavScrollLeft = nav.scrollLeft;

      setActiveIndex(index, true);

      const section = sections[index];

      scrollToMobileSection(section, 'smooth');

      // The menu keeps its horizontal position until the smooth page scroll is over.
      setTimeout(() => {
        isPreventingNavScroll = false;
      }, CLICK_LOCK_MS);

      window.clearTimeout(mobileAlignTimer);
      mobileAlignTimer = window.setTimeout(() => {
        scrollToMobileSection(section, 'instant');
      }, HIGHLIGHT_MAX_LOCK_MS);
    }

    function alignInitialHash() {
      if (isDesktop() || !window.location.hash) {
        return;
      }

      let sectionId;

      try {
        sectionId = decodeURIComponent(window.location.hash.slice(1));
      } catch (e) {
        return;
      }

      const section = sections.find((item) => item.id === sectionId);

      if (!section) {
        return;
      }

      scrollToMobileSection(section, 'instant');
    }

    // While the page scrolls to the clicked section the highlight stays on it instead of running through the others.
    function unlockHighlight() {
      highlightLocked = false;
      window.clearTimeout(idleTimer);
      window.clearTimeout(maxLockTimer);
      updateActiveSection();
    }

    function lockHighlight() {
      highlightLocked = true;
      window.clearTimeout(idleTimer);
      window.clearTimeout(maxLockTimer);
      idleTimer = window.setTimeout(unlockHighlight, HIGHLIGHT_IDLE_MS);
      maxLockTimer = window.setTimeout(unlockHighlight, HIGHLIGHT_MAX_LOCK_MS);
    }

    /*
     * From 1024 px: the section is placed right under the header and the bar, the address gets #section-id
     * so it can be shared, and the focus moves to the section for keyboard and screen reader users.
     */
    function goDesktop(index) {
      const section = sections[index];
      const offset = scrollOffset(section);
      const top = section.getBoundingClientRect().top + window.scrollY - offset;

      lockHighlight();
      setActiveIndex(index, true);

      if (navOverflows()) {
        centerLink(links[index]);
      }

      window.scrollTo({
        top: top,
        behavior: scrollBehavior(),
      });

      try {
        window.history.replaceState(window.history.state, '', '#' + section.id);
      } catch (e) {}

      if (!section.hasAttribute('tabindex')) {
        section.setAttribute('tabindex', '-1');
      }

      section.focus({ preventScroll: true });
    }

    links.forEach((link, index) => {
      link.addEventListener('click', (event) => {
        event.preventDefault();

        if (isDesktop()) {
          goDesktop(index);
        } else {
          goMobile(index);
        }
      });
    });

    topButton.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: scrollBehavior() });

      try {
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
      } catch (e) {}
    });

    function scrollNav(direction) {
      nav.scrollBy({ left: direction * nav.clientWidth * ARROW_STEP, behavior: scrollBehavior() });
    }

    prevArrow.addEventListener('click', () => scrollNav(-1));
    nextArrow.addEventListener('click', () => scrollNav(1));

    // The back-to-top button appears after a short scroll down (it exists from 1024 px only).
    function updateTopButton() {
      topButton.classList.toggle('is-visible', isDesktop() && window.scrollY > TOP_BUTTON_SCROLL);
    }

    // The bar lines up with the content column of the page.
    function alignBar() {
      const container = root.closest('.section-container') || root;
      const rect = container.getBoundingClientRect();
      const style = window.getComputedStyle(container);
      const paddingLeft = container === root ? 0 : parseFloat(style.paddingLeft) || 0;
      const paddingRight = container === root ? 0 : parseFloat(style.paddingRight) || 0;

      bar.style.setProperty('--miki-nav-left', rect.left + paddingLeft + 'px');
      bar.style.setProperty('--miki-nav-width', rect.width - paddingLeft - paddingRight + 'px');
    }

    // Mouse users cannot scroll a menu without scrollbar, so arrows appear when the items do not fit.
    function updateArrowState() {
      const overflow = inner.classList.contains('has-overflow');

      prevArrow.disabled = !overflow || nav.scrollLeft <= 1;
      nextArrow.disabled = !overflow || nav.scrollLeft + nav.clientWidth >= nav.scrollWidth - 1;
    }

    // Below 1024 px a soft fade on the edge shows that the menu scrolls: only on the side that still has items.
    function updateFade() {
      const mobile = !isDesktop();

      inner.classList.toggle('has-fade-right', mobile && nav.scrollLeft + nav.clientWidth < nav.scrollWidth - 1);
      inner.classList.toggle('has-fade-left', mobile && nav.scrollLeft > 1);
    }

    function measureOverflow() {
      // Measured without the arrows so showing them cannot change the result.
      inner.classList.remove('has-overflow');
      inner.classList.toggle('has-overflow', isDesktop() && navOverflows());
      updateArrowState();
      updateFade();
    }

    function refresh() {
      alignBar();
      measureOverflow();
      updateTopButton();
    }

    nav.addEventListener(
      'scroll',
      () => {
        updateArrowState();
        updateFade();
      },
      { passive: true }
    );

    function resetIdleTimer() {
      window.clearTimeout(idleTimer);
      idleTimer = window.setTimeout(unlockHighlight, HIGHLIGHT_IDLE_MS);
    }

    let ticking = false;

    window.addEventListener(
      'scroll',
      () => {
        if (isPreventingNavScroll) {
          nav.scrollLeft = savedNavScrollLeft;
        }

        if (highlightLocked) {
          resetIdleTimer();
        }

        if (!ticking) {
          window.requestAnimationFrame(() => {
            updateTopButton();

            if (!highlightLocked) {
              updateActiveSection();
            }

            ticking = false;
          });

          ticking = true;
        }
      },
      { passive: true }
    );

    window.addEventListener('resize', () => {
      refresh();
      updateActiveSection();
    });

    window.addEventListener('load', refresh);

    if (document.readyState === 'complete') {
      alignInitialHash();
    } else {
      window.addEventListener('load', alignInitialHash, { once: true });
    }

    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(refresh);
      document.fonts.ready.then(alignInitialHash);
    }

    bar.classList.add('is-ready');
    refresh();
  }

  // The editor shows the bar as a static preview of the links; it re-renders the markup after every change.
  function renderEditor(nav) {
    const root = nav.closest('.' + ROOT_CLASS);
    const bar = nav.closest('.' + BAR_CLASS);

    if (!root || !bar) {
      return;
    }

    const sections = findSections();
    const texts = readTexts(nav);
    const signature = sections.map((section) => section.id + '=' + labelFor(section, texts)).join('|');

    root.classList.remove('is-empty');
    root.classList.add('is-editor');
    bar.classList.add('is-ready');

    if (editorSignatures.get(nav) === signature) {
      return;
    }

    editorSignatures.set(nav, signature);
    clearItems(root);

    if (!sections.length) {
      const empty = document.createElement('span');
      empty.className = EMPTY_CLASS;
      empty.textContent = nav.getAttribute('data-empty-text') || '';
      nav.append(empty);

      return;
    }

    renderLinks(nav, sections, texts).forEach((link) => {
      link.addEventListener('click', (event) => event.preventDefault());
    });
  }

  function scan() {
    scheduled = false;
    const editor = isEditorContext();

    document.querySelectorAll('[data-miki-section-nav]').forEach((nav) => {
      if (editor) {
        renderEditor(nav);

        return;
      }

      if (initialized.has(nav)) {
        return;
      }

      initialized.add(nav);
      initFrontend(nav);
    });
  }

  function schedule() {
    if (!scheduled) {
      scheduled = true;
      window.requestAnimationFrame(scan);
    }
  }

  function boot() {
    scan();

    if (isEditorContext()) {
      // An ID may be changed in place without any added or removed node.
      new MutationObserver(schedule).observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['id'],
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
  } else {
    boot();
  }
})();
