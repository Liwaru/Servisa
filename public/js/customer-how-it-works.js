(() => {
    'use strict';
    const modal = document.getElementById('how-it-works-modal');
    const trigger = document.querySelector('[data-how-it-works-open]');
    if (!modal || !trigger) return;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let closeTimer;
    let returnFocus = true;

    const finishClose = () => {
        clearTimeout(closeTimer);
        modal.close();
    };
    const closeModal = () => {
        if (!modal.open || modal.classList.contains('is-closing')) return;
        modal.classList.add('is-closing');
        if (reducedMotion.matches) finishClose();
        else closeTimer = setTimeout(finishClose, 220);
    };
    trigger.addEventListener('click', () => {
        if (modal.open) return;
        clearTimeout(closeTimer);
        returnFocus = true;
        modal.classList.remove('is-closing');
        modal.showModal(); // Native top layer makes the dashboard inert and traps focus.
        modal.scrollTop = 0;
        document.body.classList.add('d-how-modal-open');
        modal.querySelector('[data-how-it-works-close]').focus();
    });
    modal.querySelectorAll('[data-how-it-works-close]').forEach(button => button.addEventListener('click', closeModal));
    modal.addEventListener('cancel', event => { event.preventDefault(); closeModal(); });
    let pointerStartedOutside = false;
    const isOutside = event => {
        const rect = modal.getBoundingClientRect();
        return event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom;
    };
    modal.addEventListener('pointerdown', event => { pointerStartedOutside = event.target === modal && isOutside(event); });
    modal.addEventListener('click', event => {
        if (pointerStartedOutside && event.target === modal && isOutside(event)) closeModal();
        pointerStartedOutside = false;
    });
    modal.addEventListener('close', () => {
        clearTimeout(closeTimer);
        modal.classList.remove('is-closing');
        document.body.classList.remove('d-how-modal-open');
        if (returnFocus) trigger.focus({ preventScroll: true });
    });
    modal.querySelector('[data-how-it-works-navigate]').addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        // Close the top-layer dialog immediately so the normal navigation loader is visible.
        returnFocus = false;
        finishClose();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted && modal.open) finishClose();
    });
})();
