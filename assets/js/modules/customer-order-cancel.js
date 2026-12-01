/** Подтверждение отмены; без JS остаётся серверная форма. */
export function initCustomerOrderCancel() {
    const dialog = document.querySelector('[data-customer-cancel]');
    const open = document.querySelector('[data-customer-cancel-open]');
    const fallback = document.querySelector('[data-customer-cancel-fallback]');
    if (!dialog || !open || !fallback || typeof dialog.showModal !== 'function') return;
    open.hidden = false;
    fallback.hidden = true;
    open.addEventListener('click', () => dialog.showModal());
    dialog.querySelector('[data-customer-cancel-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => open.focus());
    if (dialog.dataset.cancelError === '1') dialog.showModal();
}
