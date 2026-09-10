export function initCancel(dialog, trigger, body, lifecycle = globalThis) {
    if (!dialog || !trigger) return;
    const close = () => dialog.close();
    trigger.addEventListener('click', () => {
        if (dialog.open) return;
        dialog.showModal();
        body.classList.add('orders-modal-open');
        dialog.querySelector('[data-cancel-close]').focus();
    });
    dialog.querySelector('[data-cancel-close]').addEventListener('click', close);
    dialog.addEventListener('close', () => {
        body.classList.remove('orders-modal-open');
        trigger.focus({ preventScroll: true });
    });
    // Native dialog handles Escape, focus trapping and an inert background.
    dialog.querySelector('[data-cancel-form]').addEventListener('submit', () => {
        // Close the top layer so the existing navigation loader stays visible.
        close();
    });
    lifecycle.addEventListener('pageshow', () => {
        if (dialog.open) close();
        body.classList.remove('orders-modal-open');
    });
}
if (typeof document !== 'undefined') initCancel(document.getElementById('cancel-order-modal'), document.querySelector('[data-cancel-open]'), document.body);
