import { notify } from './notify.js';

/** Время проверяет сервер в часовом поясе кофейни. */
export function initOrderAvailability() {
    const root = document.querySelector('[data-order-preview]');
    const message = document.querySelector('[data-order-availability-message]');
    if (!root || !message) return;
    let timer;
    let busy = false;
    let failed = false;

    function apply(available, text) {
        root.dataset.orderAvailable = available ? '1' : '0';
        document.querySelectorAll('[data-order-add]').forEach(button => {
            if (!available && button === document.activeElement) {
                button.closest('[data-product]')?.querySelector('[data-product-focus]')?.focus({preventScroll: true});
            }
            button.hidden = !available;
        });
        message.textContent = text;
        message.hidden = !text;
    }

    async function refresh() {
        if (busy) return;
        busy = true;
        window.clearTimeout(timer);
        let delay = 30000;
        try {
            const response = await fetch('/orders/availability', {cache: 'no-store', headers: {Accept: 'application/json'}});
            if (!response.ok || response.redirected) throw new Error('Не удалось проверить время приёма заказов.');
            const state = await response.json();
            if (typeof state.available !== 'boolean' || typeof state.message !== 'string') throw new Error('Не удалось проверить время приёма заказов.');
            apply(state.available, state.message);
            delay = Math.max(250, Math.min(30000, Number(state.refresh_after) || 30000));
            failed = false;
        } catch (error) {
            apply(false, 'Не удалось проверить приём заказов. Повторяем проверку.');
            if (!failed) notify(error.message);
            failed = true;
        } finally {
            busy = false;
            timer = window.setTimeout(refresh, delay);
        }
    }
    refresh();
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
}
