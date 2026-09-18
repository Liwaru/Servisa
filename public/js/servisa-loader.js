(() => {
    'use strict';
    const LOADER_MIN_VISIBLE_MS = 800;
    const LOADER_FADE_MS = 200;
    const now = () => performance.now();

    const overlay = document.querySelector('[data-servisa-loader-overlay]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let activeFetches = 0;
    const animations = new Map();
    let preloadPending = !!overlay?.hasAttribute('data-servisa-preload') && !overlay.hidden;
    let fadeTimer;
    let minimumTimer;
    let finishing = false;
    let shownAt = window.servisaLoaderShownAt ?? now();
    let navigating = false;
    let safetyTimer;
    const revealPage = () => {
        document.body.classList.remove('page-loading');
        document.body.classList.add('page-loaded');
        document.querySelectorAll('.reveal.is-pending').forEach((element) => {
            const bounds = element.getBoundingClientRect();
            if (bounds.top < window.innerHeight && bounds.bottom > 0) {
                element.classList.remove('is-pending');
            }
        });
    };

    const cancelPreload = () => {
        preloadPending = false;
        clearTimeout(fadeTimer);
        clearTimeout(minimumTimer);
        finishing = false;
        clearTimeout(window.servisaPreloadSafety);
        clearTimeout(safetyTimer);
        overlay?.classList.remove('is-leaving');
        overlay?.classList.remove('is-ready');
    };

    const initialiseAnimation = (root) => {
        if (!root || root.dataset.lottieReady === 'true' || !window.lottie) {
            return;
        }

        const container = root.querySelector('[data-servisa-lottie]');
        const path = root.dataset.animationPath;

        if (!container || !path) {
            return;
        }

        const animation = window.lottie.loadAnimation({
            container,
            renderer: 'svg',
            loop: !reducedMotion.matches,
            autoplay: !reducedMotion.matches,
            path,
            rendererSettings: {
                preserveAspectRatio: 'xMidYMid meet',
            },
        });

        if (reducedMotion.matches) {
            animation.addEventListener('DOMLoaded', () => animation.goToAndStop(0, true));
        }

        root.dataset.lottieReady = 'true';
        animations.set(root, animation);
    };

    const initialiseAnimations = () => {
        document.querySelectorAll('[data-servisa-loader-overlay], [data-servisa-loader-inline]')
            .forEach((root) => { if (!root.hidden) initialiseAnimation(root); });
    };

    const restoreForms = () => {
        document.querySelectorAll('form[data-servisa-submitting="true"]').forEach((form) => {
            delete form.dataset.servisaSubmitting;
        });

        document.querySelectorAll('[data-servisa-loader-disabled="true"]').forEach((button) => {
            button.disabled = false;
            delete button.dataset.servisaLoaderDisabled;
        });
    };

    window.showServisaLoader = (text = 'Memproses...') => {
        if (!overlay) {
            return;
        }

        if (overlay.hidden || finishing) shownAt = now();
        cancelPreload();
        safetyTimer = setTimeout(() => window.hideServisaLoader(true), 8000);
        overlay.style?.setProperty('--servisa-loader-fade', `${LOADER_FADE_MS}ms`);

        const status = overlay.querySelector('[data-servisa-loader-text]');
        if (status) {
            status.textContent = text;
        }

        initialiseAnimation(overlay);
        if (!reducedMotion.matches) animations.get(overlay)?.play();
        overlay.hidden = false;
        overlay.setAttribute('aria-hidden', 'false');
        document.body.classList.add('servisa-loader-active');
        document.body.classList.add('page-loading');
    };

    const hideImmediately = () => {
        navigating = false;
        revealPage();
        cancelPreload();
        if (overlay) {
            overlay.hidden = true;
            overlay.setAttribute('aria-hidden', 'true');
            // Keep one paused instance per page; navigation can resume it immediately.
            animations.get(overlay)?.pause();
        }

        document.body.classList.remove('servisa-loader-active');
        restoreForms();
    };

    window.hideServisaLoader = (force = false) => {
        if (force === true || reducedMotion.matches || !overlay || overlay.hidden) { hideImmediately(); return; }
        if (navigating || activeFetches > 0 || finishing) return;
        preloadPending = false;
        clearTimeout(window.servisaPreloadSafety);
        revealPage();
        document.body.classList.remove('servisa-loader-active');
        overlay.classList.add('is-ready'); // Minimum display is visual; release page interaction once ready.
        overlay.style?.setProperty('--servisa-loader-fade', `${LOADER_FADE_MS}ms`);
        finishing = true;
        const fade = () => {
            overlay.classList.add('is-leaving');
            fadeTimer = setTimeout(hideImmediately, LOADER_FADE_MS);
        };
        const remaining = Math.max(0, LOADER_MIN_VISIBLE_MS - (now() - shownAt));
        if (remaining === 0) fade();
        else minimumTimer = setTimeout(fade, remaining);
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.dataset.noServisaLoader !== undefined) {
            return;
        }

        const target = event.submitter?.formTarget || form.target;
        if ((target && target !== '_self') || form.method === 'dialog' ||
            (!form.noValidate && !event.submitter?.formNoValidate && !form.checkValidity())) {
            return;
        }

        if (form.dataset.servisaSubmitting === 'true') {
            event.preventDefault();
            return;
        }

        form.dataset.servisaSubmitting = 'true';
        // Do not disable the submitter: its name/value must remain in the request.
        navigating = true;
        window.showServisaLoader(form.dataset.servisaLoaderText || 'Memproses...');
    });

    document.addEventListener('click', (event) => {
        if (!overlay || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest?.('a[href]');
        if (!link || link.hasAttribute('download') || link.hasAttribute('data-no-servisa-loader') ||
            link.hasAttribute('onclick') || link.hasAttribute('data-bs-toggle') ||
            link.getAttribute('role') === 'button' || (link.target && link.target !== '_self')) return;
        const href = link.getAttribute('href').trim();
        if (!href || href.startsWith('#')) return;
        let url;
        try { url = new URL(href, window.location.href); } catch { return; }
        if (!['http:', 'https:'].includes(url.protocol) || url.origin !== window.location.origin ||
            (url.pathname === window.location.pathname && url.search === window.location.search && url.hash)) return;
        event.preventDefault();
        if (navigating) return;
        navigating = true;
        window.showServisaLoader('Memuat Servisa...');
        // Start navigation immediately. Only dismissal on the destination has a minimum duration.
        window.location.assign(url.href);
    });

    if (typeof window.fetch === 'function') {
        const nativeFetch = window.fetch.bind(window);

        window.fetch = async (resource, options = {}) => {
            const loaderText = options.servisaLoaderText || 'Memuat data...';
            const skipLoader = options.servisaLoader === false;
            const fetchOptions = { ...options };
            delete fetchOptions.servisaLoader;
            delete fetchOptions.servisaLoaderText;

            if (!skipLoader) {
                activeFetches += 1;
                window.showServisaLoader(loaderText);
            }

            try {
                return await nativeFetch(resource, fetchOptions);
            } finally {
                if (!skipLoader) {
                    activeFetches = Math.max(0, activeFetches - 1);
                    if (activeFetches === 0 && !navigating && !preloadPending) {
                        window.hideServisaLoader();
                    }
                }
            }
        };
    }

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) { activeFetches = 0; window.hideServisaLoader(true); return; }
        if (!event.persisted && (activeFetches > 0 || navigating)) return;
        activeFetches = 0;
        window.hideServisaLoader();
    });

    window.addEventListener('pagehide', () => {
        // Lightweight only: no animation initialization or async work during unload.
        if (!overlay) return;
        overlay.hidden = false;
        overlay.classList.remove('is-leaving');
        overlay.setAttribute('aria-hidden', 'false');
        document.body.classList.add('page-loading');
    });

    const finishPreload = () => {
        if (!preloadPending) return;
        // DOM readiness starts only the remaining visual duration; no network/image wait.
        window.hideServisaLoader();
    };
    window.addEventListener('servisa:lottie-ready', initialiseAnimations);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { initialiseAnimations(); finishPreload(); }, { once: true });
    } else {
        initialiseAnimations();
        finishPreload();
    }
})();
