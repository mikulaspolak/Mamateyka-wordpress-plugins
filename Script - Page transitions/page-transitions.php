<?php

/**
 * MAMATEYKA – Mobile Hierarchical Page Transitions
 *
 * MOBILE ONLY
 *
 * Page parent -> child: slide from right
 * Page child -> parent: slide from left
 *
 * Aktuality -> Article: slide from right
 * Article -> Aktuality: slide from left
 *
 * The viewport content slides while the site header remains static.
 *
 * Desktop: no animations.
 *
 * Requires:
 * - WordPress hierarchical Pages
 * - Standard WordPress Posts for articles
 * - Pretty permalinks
 */

$mam_page_transition_cache_key = 'mam_page_transition_map_v1';

$mam_clear_page_transition_cache = static function () use ($mam_page_transition_cache_key) {
    delete_transient($mam_page_transition_cache_key);
};

add_action('save_post_page', $mam_clear_page_transition_cache, 10, 3);
add_action('save_post_post', $mam_clear_page_transition_cache, 10, 3);
add_action('deleted_post', $mam_clear_page_transition_cache, 10, 2);
add_action('trashed_post', $mam_clear_page_transition_cache);
add_action('untrashed_post', $mam_clear_page_transition_cache);
add_action('created_term', $mam_clear_page_transition_cache);
add_action('edited_term', $mam_clear_page_transition_cache);
add_action('delete_term', $mam_clear_page_transition_cache);
add_action('set_object_terms', static function ($object_id) use ($mam_clear_page_transition_cache) {
    if (in_array(get_post_type($object_id), ['page', 'post'], true)) {
        $mam_clear_page_transition_cache();
    }
}, 10, 1);

$mam_clear_page_transition_cache_for_option = static function ($option_name) use ($mam_clear_page_transition_cache) {
    if (in_array($option_name, [
        'permalink_structure',
        'category_base',
        'tag_base',
        'home',
        'siteurl',
        'page_on_front',
        'show_on_front',
    ], true)) {
        $mam_clear_page_transition_cache();
    }
};

add_action('added_option', $mam_clear_page_transition_cache_for_option);
add_action('updated_option', $mam_clear_page_transition_cache_for_option);
add_action('deleted_option', $mam_clear_page_transition_cache_for_option);

add_action('wp_head', function () use ($mam_page_transition_cache_key) {

    if (is_admin()) {
        return;
    }

    $page_map = get_transient($mam_page_transition_cache_key);

    if (!is_array($page_map)) {
    /* -----------------------------------------
       1. BUILD WORDPRESS PAGE HIERARCHY
    ----------------------------------------- */

    $pages = get_pages([
        'post_status' => 'publish',
    ]);

    $page_map = [];

    foreach ($pages as $page) {

        $permalink = get_permalink($page->ID);
        $path = wp_parse_url($permalink, PHP_URL_PATH);

        $path = rawurldecode($path ?: '/');
        $path = untrailingslashit($path);

        if ($path === '') {
            $path = '/';
        }

        $page_map[$path] = [
            'id' => (int) $page->ID,
            'ancestors' => array_map(
                'intval',
                get_post_ancestors($page->ID)
            ),
        ];
    }


    /* -----------------------------------------
       2. ADD ARTICLES AS CHILDREN OF AKTUALITY
    ----------------------------------------- */

    $aktuality_page = get_page_by_path(
        'aktuality',
        OBJECT,
        'page'
    );

    if ($aktuality_page) {

        $articles = get_posts([
            'post_type' => 'post',
            'post_status' => 'publish',
            'numberposts' => -1,
            'fields' => 'ids',
        ]);

        // Aktuality page and its ancestors.
        $article_ancestors = array_merge(
            [(int) $aktuality_page->ID],
            array_map(
                'intval',
                get_post_ancestors($aktuality_page->ID)
            )
        );

        foreach ($articles as $article_id) {

            $permalink = get_permalink($article_id);
            $path = wp_parse_url($permalink, PHP_URL_PATH);

            $path = rawurldecode($path ?: '/');
            $path = untrailingslashit($path);

            if ($path === '') {
                $path = '/';
            }

            // Treat every published article as a child
            // of the Aktuality page.
            $page_map[$path] = [
                'id' => (int) $article_id,
                'ancestors' => $article_ancestors,
            ];
        }
    }

        set_transient(
            $mam_page_transition_cache_key,
            $page_map,
            12 * HOUR_IN_SECONDS
        );
    }

    /* -----------------------------------------
       3. PREPARE PAGE MAP
    ----------------------------------------- */

    $page_map_json = wp_json_encode(
        $page_map,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_AMP |
        JSON_HEX_QUOT
    );

    if (!$page_map_json) {
        return;
    }

    ?>


    <style id="mam-page-transitions">

    @view-transition {
        navigation: auto;
    }

    :root {
        view-transition-name: none;
    }


    /* =====================================
       MOBILE ONLY
       ===================================== */

    @media
        (max-width: 767px)
        and (prefers-reduced-motion: no-preference) {

        html.mam-page-transitions-enabled {
            view-transition-name: root;
            overflow-x: clip;
        }

        html.mam-page-transitions-enabled .mam-page-transition-header {
            view-transition-name: mam-page-header;
        }

        html.mam-page-transitions-enabled .mam-page-loading-overlay {
            position: fixed !important;
            z-index: 6;
            display: grid;
            align-content: start;
            gap: 16px;
            box-sizing: border-box;
            padding: 24px clamp(20px, 6vw, 32px);
            overflow: hidden;
            pointer-events: auto;
        }

        .mam-page-loading-skeleton {
            display: grid;
            gap: 16px;
            width: 100%;
        }

        .mam-page-loading-skeleton__block {
            display: block;
            border-radius: 6px;
            background: rgba(30, 45, 50, .09);
        }

        .mam-page-loading-skeleton__title {
            width: 68%;
            height: 26px;
        }

        .mam-page-loading-skeleton__image {
            width: 100%;
            height: clamp(140px, 44vw, 190px);
        }

        .mam-page-loading-skeleton__heading {
            width: 46%;
            height: 18px;
        }

        .mam-page-loading-skeleton__line {
            width: 100%;
            height: 12px;
        }

        .mam-page-loading-skeleton__line--short {
            width: 74%;
        }

        .mam-page-loading-status {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        ::view-transition-group(root),
        ::view-transition-old(root),
        ::view-transition-new(root) {
            animation-duration: 480ms;
            animation-timing-function: cubic-bezier(.22, .61, .36, 1);
            animation-fill-mode: both;
            mix-blend-mode: normal;
        }

        ::view-transition-group(mam-page-header) {
            z-index: 10;
            animation: none;
        }

        ::view-transition-old(mam-page-header) {
            display: none;
        }

        ::view-transition-new(mam-page-header) {
            animation: none;
        }

        html:active-view-transition-type(mam-deeper)::view-transition-old(root) {
            z-index: 1;
            animation-name: mam-mobile-deeper-out;
        }

        html:active-view-transition-type(mam-deeper)::view-transition-new(root) {
            z-index: 2;
            animation-name: mam-mobile-deeper-in;
        }

        html:active-view-transition-type(mam-higher)::view-transition-old(root) {
            z-index: 2;
            animation-name: mam-mobile-higher-out;
        }

        html:active-view-transition-type(mam-higher)::view-transition-new(root) {
            z-index: 1;
            animation-name: mam-mobile-higher-in;
        }

        html:active-view-transition-type(mam-click-fade)::view-transition-group(root),
        html:active-view-transition-type(mam-click-fade)::view-transition-old(root),
        html:active-view-transition-type(mam-click-fade)::view-transition-new(root) {
            animation-duration: 160ms;
        }

        html:active-view-transition-type(mam-click-fade)::view-transition-old(root) {
            animation-name: mam-mobile-click-fade-out;
        }

        html:active-view-transition-type(mam-click-fade)::view-transition-new(root) {
            animation-name: mam-mobile-click-fade-in;
        }

        html:active-view-transition-type(mam-click-finish-deeper)::view-transition-group(root),
        html:active-view-transition-type(mam-click-finish-higher)::view-transition-group(root) {
            animation-duration: calc(var(--mam-click-slide-remaining) + 160ms);
        }

        html:active-view-transition-type(mam-click-finish-deeper)::view-transition-old(root),
        html:active-view-transition-type(mam-click-finish-higher)::view-transition-old(root) {
            z-index: 2;
            animation:
                mam-mobile-click-continue var(--mam-click-slide-remaining) cubic-bezier(.22, .61, .36, 1) both,
                mam-mobile-click-fade-out 160ms ease var(--mam-click-slide-remaining) both;
        }

        html:active-view-transition-type(mam-click-finish-deeper)::view-transition-new(root),
        html:active-view-transition-type(mam-click-finish-higher)::view-transition-new(root) {
            z-index: 1;
            animation: mam-mobile-click-reveal 160ms ease var(--mam-click-slide-remaining) both;
        }

        html.mam-page-transition-click-deeper #bde-main,
        html.mam-page-transition-click-deeper #bde-main ~ *:not(.mam-page-loading-overlay) {
            animation: mam-mobile-click-deeper-out 480ms cubic-bezier(.22, .61, .36, 1) both;
        }

        html.mam-page-transition-click-higher #bde-main,
        html.mam-page-transition-click-higher #bde-main ~ *:not(.mam-page-loading-overlay) {
            animation: mam-mobile-click-higher-out 480ms cubic-bezier(.22, .61, .36, 1) both;
        }

        @keyframes mam-mobile-deeper-out {
            from {
                transform: translateX(0);
            }

            to {
                transform: translateX(-18%);
            }
        }

        @keyframes mam-mobile-deeper-in {
            from {
                transform: translateX(100%);
            }

            to {
                transform: translateX(0);
            }
        }

        @keyframes mam-mobile-higher-out {
            from {
                transform: translateX(0);
            }

            to {
                transform: translateX(100%);
            }
        }

        @keyframes mam-mobile-higher-in {
            from {
                transform: translateX(-18%);
            }

            to {
                transform: translateX(0);
            }
        }

        @keyframes mam-mobile-click-fade-out {
            from {
                opacity: 1;
            }

            to {
                opacity: 0;
            }
        }

        @keyframes mam-mobile-click-fade-in {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        @keyframes mam-mobile-click-reveal {
            from {
                opacity: .25;
            }

            to {
                opacity: 1;
            }
        }

        @keyframes mam-mobile-click-deeper-out {
            from {
                transform: translateX(0);
            }

            to {
                transform: translateX(-100%);
            }
        }

        @keyframes mam-mobile-click-higher-out {
            from {
                transform: translateX(0);
            }

            to {
                transform: translateX(100%);
            }
        }

        @keyframes mam-mobile-click-continue {
            from {
                transform: translateX(0);
            }

            to {
                transform: var(--mam-click-slide-distance);
            }
        }

    }


    </style>


    <script id="mam-page-transitions-js">

    (function () {

        'use strict';


        /* =====================================
           4. DEVICE CHECK
           ===================================== */

        const mobileQuery = window.matchMedia(
            '(max-width: 767px)'
        );

        const reducedMotionQuery = window.matchMedia(
            '(prefers-reduced-motion: reduce)'
        );

        if (
            !mobileQuery.matches ||
            reducedMotionQuery.matches ||
            !window.navigation ||
            !('onpageswap' in window) ||
            !('onpagereveal' in window) ||
            !window.CSS ||
            typeof window.CSS.supports !== 'function' ||
            !window.CSS.supports('view-transition-name: root')
        ) {
            return;
        }

        document.documentElement.classList.add(
            'mam-page-transitions-enabled'
        );

        function prepareTransitionHeader() {

            const navigation = document.querySelector('nav');
            const headerSection = navigation
                ? navigation.closest('.section-container')?.closest('section')
                : null;

            if (headerSection) {
                headerSection.classList.add(
                    'mam-page-transition-header'
                );
            }
        }

        document.addEventListener(
            'DOMContentLoaded',
            prepareTransitionHeader,
            { once: true }
        );

        const pendingClickNavigationKey =
            'mam-page-transition-click-navigation';
        const clickSlideDurationMs = 480;
        let pendingLoadingTimer = null;


        /* =====================================
           5. PAGE RELATIONSHIP DETECTION
           ===================================== */

        const pages = <?php echo $page_map_json; ?>;


        function getPage(url) {

            try {

                const parsed = new URL(url, location.origin);

                if (parsed.origin !== location.origin) {
                    return null;
                }

                let path;

                try {
                    path = decodeURIComponent(parsed.pathname);
                } catch (e) {
                    path = parsed.pathname;
                }

                path = path.replace(/\/+$/, '') || '/';

                if (pages[path]) {
                    return pages[path];
                }

                const slug = path.slice(path.lastIndexOf('/') + 1);

                if (!slug) {
                    return null;
                }

                let matchingPage = null;

                for (const pagePath in pages) {
                    const pageSlug = pagePath.slice(
                        pagePath.lastIndexOf('/') + 1
                    );

                    if (pageSlug !== slug) {
                        continue;
                    }

                    const candidate = pages[pagePath];

                    if (matchingPage && matchingPage.id !== candidate.id) {
                        return null;
                    }

                    matchingPage = candidate;
                }

                return matchingPage;

            } catch (e) {

                return null;

            }
        }


        function getTransitionType(fromUrl, toUrl) {

            const fromPage = getPage(fromUrl);
            const toPage = getPage(toUrl);

            if (!fromPage || !toPage) {
                return null;
            }


            // Parent -> descendant
            // Includes Aktuality -> article.

            if (toPage.ancestors.includes(fromPage.id)) {
                return 'mam-deeper';
            }


            // Descendant -> parent
            // Includes article -> Aktuality.

            if (fromPage.ancestors.includes(toPage.id)) {
                return 'mam-higher';
            }


            // Siblings or unrelated pages.

            return null;
        }

        let pendingLoadingOverlay = null;
        let navigationPending = false;

        function clearPageLoadingOverlay() {

            if (pendingLoadingTimer !== null) {
                window.clearTimeout(pendingLoadingTimer);
                pendingLoadingTimer = null;
            }

            if (pendingLoadingOverlay) {
                pendingLoadingOverlay.remove();
                pendingLoadingOverlay = null;
            }

            navigationPending = false;
            document.documentElement.classList.remove(
                'mam-page-transition-click-deeper',
                'mam-page-transition-click-higher'
            );

            clearPendingClickNavigation();
        }


        function clearPendingClickNavigation() {

            try {
                sessionStorage.removeItem(pendingClickNavigationKey);
            } catch (error) {
                console.error(
                    'Could not clear the pending page transition marker.',
                    error
                );
            }
        }


        function getPagePairKey(fromUrl, toUrl) {

            const fromPage = getPage(fromUrl);
            const toPage = getPage(toUrl);

            if (!fromPage || !toPage) {
                return null;
            }

            return fromPage.id + ':' + toPage.id;
        }


        function setPendingClickNavigation(fromUrl, toUrl, direction) {

            const pagePair = getPagePairKey(fromUrl, toUrl);

            if (!pagePair) {
                return false;
            }

            try {
                sessionStorage.setItem(
                    pendingClickNavigationKey,
                    JSON.stringify({
                        pagePair: pagePair,
                        direction: direction,
                        startedAt: Date.now(),
                        mode: null,
                        slideElapsedMs: null,
                    })
                );

                return true;
            } catch (error) {
                console.error(
                    'Could not store the pending page transition marker.',
                    error
                );

                return false;
            }
        }

        function cubicBezierCoordinate(progress, control1, control2) {

            const inverse = 1 - progress;

            return 3 * inverse * inverse * progress * control1 +
                3 * inverse * progress * progress * control2 +
                progress * progress * progress;
        }


        function getClickSlideProgress(elapsedMs) {

            const targetX = Math.min(
                1,
                Math.max(0, elapsedMs / clickSlideDurationMs)
            );
            let lower = 0;
            let upper = 1;

            for (let iteration = 0; iteration < 16; iteration++) {
                const midpoint = (lower + upper) / 2;
                const x = cubicBezierCoordinate(midpoint, .22, .36);

                if (x < targetX) {
                    lower = midpoint;
                } else {
                    upper = midpoint;
                }
            }

            return cubicBezierCoordinate(
                (lower + upper) / 2,
                .61,
                1
            );
        }


        function getPendingClickNavigation(fromUrl, toUrl, consume) {

            let pendingClickNavigation;

            try {
                pendingClickNavigation = sessionStorage.getItem(
                    pendingClickNavigationKey
                );
            } catch (error) {
                console.error(
                    'Could not read the pending page transition marker.',
                    error
                );

                return false;
            }

            if (!pendingClickNavigation) {
                return null;
            }

            let marker;

            try {
                marker = JSON.parse(pendingClickNavigation);
            } catch (error) {
                console.error(
                    'Could not parse the pending page transition marker.',
                    error
                );
                clearPendingClickNavigation();
                return null;
            }

            const matchesNavigation =
                marker &&
                marker.pagePair === getPagePairKey(fromUrl, toUrl) &&
                marker.direction === getTransitionType(fromUrl, toUrl) &&
                Number.isFinite(marker.startedAt) &&
                (marker.slideElapsedMs === null ||
                    Number.isFinite(marker.slideElapsedMs)) &&
                (marker.mode === null ||
                    marker.mode === 'finish' ||
                    marker.mode === 'fade');

            if (!matchesNavigation) {
                clearPendingClickNavigation();
                return null;
            }

            const elapsedMs = Math.max(
                0,
                Date.now() - marker.startedAt
            );

            if (marker.mode === null) {
                marker.mode = elapsedMs < clickSlideDurationMs
                    ? 'finish'
                    : 'fade';
                marker.slideElapsedMs = elapsedMs;

                if (!consume) {
                    try {
                        sessionStorage.setItem(
                            pendingClickNavigationKey,
                            JSON.stringify(marker)
                        );
                    } catch (error) {
                        console.error(
                            'Could not update the pending page transition marker.',
                            error
                        );
                    }
                }
            }

            if (consume) {
                clearPendingClickNavigation();
            }

            const slideElapsedMs = Number.isFinite(marker.slideElapsedMs)
                ? marker.slideElapsedMs
                : elapsedMs;

            return {
                direction: marker.direction,
                mode: marker.mode,
                remainingMs: marker.mode === 'finish'
                    ? Math.max(0, clickSlideDurationMs - slideElapsedMs)
                    : 0,
                elapsedMs: slideElapsedMs,
            };
        }


        function getPinnedNavigationBottom() {

            const navigation = document.querySelector('nav');
            let bottom = 0;

            for (
                let element = navigation;
                element && element !== document.body;
                element = element.parentElement
            ) {
                const position = getComputedStyle(element).position;

                if (position !== 'fixed' && position !== 'sticky') {
                    continue;
                }

                const rect = element.getBoundingClientRect();

                if (rect.bottom > 0 && rect.top < window.innerHeight) {
                    bottom = Math.max(
                        bottom,
                        Math.min(rect.bottom, window.innerHeight)
                    );
                }
            }

            return bottom;
        }


        function getPageLoadingOverlayBounds(main) {

            const rect = main.getBoundingClientRect();
            const top = Math.max(
                0,
                rect.top,
                getPinnedNavigationBottom()
            );
            const left = Math.max(0, rect.left);
            const right = Math.min(window.innerWidth, rect.right);
            const bottom = Math.min(window.innerHeight, rect.bottom);

            if (right <= left || bottom <= top) {
                return null;
            }

            const mainBackground = getComputedStyle(main).backgroundColor;
            const bodyBackground = getComputedStyle(document.body).backgroundColor;
            const transparentBackground =
                mainBackground === 'rgba(0, 0, 0, 0)' ||
                mainBackground === 'transparent';
            const transparentBodyBackground =
                bodyBackground === 'rgba(0, 0, 0, 0)' ||
                bodyBackground === 'transparent';

            return {
                top: top,
                left: left,
                width: right - left,
                height: bottom - top,
                backgroundColor: transparentBackground
                    ? (transparentBodyBackground ? '#fff' : bodyBackground)
                    : mainBackground,
            };
        }


        function showPageLoadingOverlay(bounds) {

            if (!bounds) {
                return false;
            }

            const overlay = document.createElement('div');
            overlay.className = 'mam-page-loading-overlay';
            overlay.setAttribute('role', 'status');

            const status = document.createElement('span');
            status.className = 'mam-page-loading-status';
            status.textContent = 'Načítava sa stránka...';
            overlay.appendChild(status);

            const skeleton = document.createElement('div');
            skeleton.className = 'mam-page-loading-skeleton';
            skeleton.setAttribute('aria-hidden', 'true');

            [
                ['title'],
                ['image'],
                ['heading'],
                ['line'],
                ['line', 'line--short'],
            ].forEach(function (blockTypes) {
                const block = document.createElement('span');
                block.className =
                    'mam-page-loading-skeleton__block ' +
                    blockTypes.map(function (type) {
                        return 'mam-page-loading-skeleton__' + type;
                    }).join(' ');
                skeleton.appendChild(block);
            });

            overlay.appendChild(skeleton);
            overlay.style.top = bounds.top + 'px';
            overlay.style.left = bounds.left + 'px';
            overlay.style.width = bounds.width + 'px';
            overlay.style.height = bounds.height + 'px';
            overlay.style.backgroundColor = bounds.backgroundColor;

            pendingLoadingOverlay = overlay;
            navigationPending = true;
            document.body.appendChild(overlay);

            return true;
        }

        function handleDocumentClick(event) {

            if (
                navigationPending ||
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey ||
                !mobileQuery.matches ||
                reducedMotionQuery.matches
            ) {
                return;
            }

            const clickedElement = event.target instanceof Element
                ? event.target
                : null;
            const link = clickedElement
                ? clickedElement.closest('a[href]')
                : null;

            if (
                !link ||
                link.hasAttribute('download') ||
                (link.target && link.target.toLowerCase() !== '_self')
            ) {
                return;
            }

            let destination;

            try {
                destination = new URL(link.href, location.href);
            } catch (e) {
                return;
            }

            if (destination.origin !== location.origin) {
                return;
            }

            const transitionType = getTransitionType(
                location.href,
                destination.href
            );

            if (!transitionType) {
                return;
            }

            const main = document.getElementById('bde-main');
            const fromPage = getPage(location.href);
            const toPage = getPage(destination.href);
            const loadingBounds = main
                ? getPageLoadingOverlayBounds(main)
                : null;

            if (
                !main ||
                !fromPage ||
                !toPage ||
                !loadingBounds
            ) {
                return;
            }

            if (!setPendingClickNavigation(
                location.href,
                destination.href,
                transitionType
            )) {
                return;
            }

            navigationPending = true;
            document.documentElement.classList.add(
                transitionType === 'mam-deeper'
                    ? 'mam-page-transition-click-deeper'
                    : 'mam-page-transition-click-higher'
            );

            pendingLoadingTimer = window.setTimeout(function () {
                pendingLoadingTimer = null;

                if (!navigationPending || pendingLoadingOverlay) {
                    return;
                }

                if (!showPageLoadingOverlay(loadingBounds)) {
                    clearPageLoadingOverlay();
                }
            }, clickSlideDurationMs);

            Promise.resolve().then(function () {
                if (event.defaultPrevented) {
                    clearPageLoadingOverlay();
                }
            });
        }

        document.addEventListener('click', handleDocumentClick);
        window.addEventListener('pageshow', clearPageLoadingOverlay);

        if (typeof window.navigation.addEventListener === 'function') {
            window.navigation.addEventListener(
                'navigateerror',
                clearPageLoadingOverlay
            );
        }


        function applyNavigationTransition(
            event,
            fromUrl,
            toUrl,
            consumeClickNavigation
        ) {

            const viewTransition = event.viewTransition;

            if (!viewTransition) {
                return;
            }

            if (
                !mobileQuery.matches ||
                reducedMotionQuery.matches ||
                !viewTransition.types ||
                typeof viewTransition.types.add !== 'function'
            ) {
                if (typeof viewTransition.skipTransition === 'function') {
                    viewTransition.skipTransition();
                }

                return;
            }

            const pendingClickNavigation = getPendingClickNavigation(
                fromUrl,
                toUrl,
                consumeClickNavigation
            );
            let type = getTransitionType(fromUrl, toUrl);

            if (pendingClickNavigation) {
                if (pendingClickNavigation.mode === 'finish') {
                    const remainingPercent = 100 * (
                        1 - getClickSlideProgress(
                            pendingClickNavigation.elapsedMs
                        )
                    );
                    const slideDistance =
                        pendingClickNavigation.direction === 'mam-deeper'
                            ? -remainingPercent
                            : remainingPercent;

                    document.documentElement.style.setProperty(
                        '--mam-click-slide-remaining',
                        pendingClickNavigation.remainingMs + 'ms'
                    );
                    document.documentElement.style.setProperty(
                        '--mam-click-slide-distance',
                        'translateX(' + slideDistance + '%)'
                    );

                    type =
                        pendingClickNavigation.direction === 'mam-deeper'
                            ? 'mam-click-finish-deeper'
                            : 'mam-click-finish-higher';
                } else {
                    type = 'mam-click-fade';
                }
            }

            if (type) {
                viewTransition.types.add(type);
            } else if (typeof viewTransition.skipTransition === 'function') {
                viewTransition.skipTransition();
            }
        }


        /* =====================================
           OUTGOING PAGE
           ===================================== */

        window.addEventListener('pageswap', function (event) {

            if (pendingLoadingTimer !== null) {
                window.clearTimeout(pendingLoadingTimer);
                pendingLoadingTimer = null;
            }

            const activation = event.activation;

            if (
                !activation ||
                !activation.from ||
                !activation.entry
            ) {
                return;
            }

            prepareTransitionHeader();
            applyNavigationTransition(
                event,
                activation.from.url,
                activation.entry.url,
                false
            );

        });


        /* =====================================
           INCOMING PAGE
           ===================================== */

        window.addEventListener('pagereveal', function (event) {

            if (
                !window.navigation ||
                !window.navigation.activation
            ) {
                return;
            }

            const activation = window.navigation.activation;

            if (
                !activation.from ||
                !activation.entry
            ) {
                return;
            }

            prepareTransitionHeader();
            applyNavigationTransition(
                event,
                activation.from.url,
                activation.entry.url,
                true
            );

        });


    })();

    </script>


    <?php

}, 1);
