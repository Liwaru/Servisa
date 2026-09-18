(() => {
    'use strict';
    const sidebar = document.querySelector('.d-sidebar');
    const toggle = document.querySelector('.d-menu-button');
    const close = document.querySelector('.d-drawer-close');
    const scrim = document.querySelector('.d-scrim');
    const mobile = window.matchMedia('(max-width: 1050px)');
    const bell = document.querySelector('.account-bell');
    const profile = document.querySelector('.d-profile');
    function setDrawer(open, restoreFocus = true) {
        sidebar.classList.toggle('is-open', open);
        document.body.classList.toggle('d-drawer-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        sidebar.inert = mobile.matches && !open;
        scrim.hidden = !open;
        if (open) close.focus();
        else if (restoreFocus) toggle.focus();
    }
    toggle.addEventListener('click', () => setDrawer(true));
    close.addEventListener('click', () => setDrawer(false));
    scrim.addEventListener('click', () => setDrawer(false));
    mobile.addEventListener('change', () => setDrawer(false, false));
    setDrawer(false, false);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            if (bell?.open) { bell.open = false; bell.querySelector('summary').focus(); }
            if (sidebar.classList.contains('is-open')) setDrawer(false);
            if (profile.open) { profile.open = false; profile.querySelector('summary').focus(); }
        }
        if (event.key !== 'Tab' || !sidebar.classList.contains('is-open')) return;
        const items = [...sidebar.querySelectorAll('a[href],button')].filter(el => el.getClientRects().length);
        const first = items[0], last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    document.addEventListener('click', event => {
        if (bell && !bell.contains(event.target)) bell.open = false;
        if (!profile.contains(event.target)) profile.open = false;
    });
})();
