import { notify } from './notify.js';

export function initAdminOrders() {
    const count = document.querySelector('[data-orders-count]');
    const board = document.querySelector('[data-order-board]');
    const print = document.querySelector('[data-order-print]');
    const cancel = document.querySelector('[data-order-cancel]');
    if (!count && !board && !print && !cancel) return;
    if (print) print.addEventListener('click', () => window.print());
    if (cancel) {
        const open = document.querySelector('[data-order-cancel-open]');
        const close = cancel.querySelector('[data-order-cancel-close]');
        const fallback = document.querySelector('[data-order-cancel-fallback]');
        open.hidden = false; fallback.hidden = true;
        open.addEventListener('click', () => cancel.showModal());
        close.addEventListener('click', () => cancel.close());
        cancel.addEventListener('close', () => open.focus());
    }
    let dragged = null;
    let busy = false;
    const baseTitle = document.title.replace(/^\([0-9]+\) /, '');
    async function refreshBoard(revision) {
        if (!board || dragged || busy || revision === board.dataset.revision) return;
        const response = await fetch(window.location.href, {headers: {Accept: 'text/html'}});
        if (!response.ok || response.redirected) throw new Error('Не удалось обновить доску. Проверьте вход.');
        const documentCopy = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fresh = documentCopy.querySelector('[data-order-board]');
        if (!fresh) throw new Error('Доска недоступна. Обновите страницу.');
        if (dragged || busy) return;
        const focusedHref = board.contains(document.activeElement) ? document.activeElement.getAttribute('href') : null;
        board.replaceChildren(...fresh.childNodes);
        board.dataset.revision = fresh.dataset.revision;
        board.dataset.csrf = fresh.dataset.csrf;
        board.querySelectorAll('[data-order-card]').forEach(card => { card.draggable = Boolean(card.dataset.nextStatus); });
        if (focusedHref) [...board.querySelectorAll('a')].find(link => link.getAttribute('href') === focusedHref)?.focus();
    }
    if (count) {
        let previousId = Number(count.dataset.latest);
        let refreshing = false;
        async function refresh() {
            if (refreshing) return;
            refreshing = true;
            try {
                const response = await fetch('/admin/orders/count', {headers: {Accept: 'application/json'}});
                if (!response.ok || response.redirected) throw new Error('Не удалось обновить заказы. Проверьте вход и соединение.');
                const data = await response.json();
                if (data.latest > previousId) notify('Поступил новый заказ.');
                previousId = data.latest;
                document.querySelectorAll('[data-orders-badge]').forEach(badge => { badge.textContent = data.count; });
                document.title = data.count ? `(${data.count}) ${baseTitle}` : baseTitle;
                count.textContent = `Новых заказов: ${data.count}. Проверено в ${data.time} (${data.timezone})`;
                await refreshBoard(data.revision);
            } catch (error) { count.textContent = error.message; }
            finally { refreshing = false; }
        }
        refresh();
        window.setInterval(refresh, 30000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    }
    if (!board) return;
    board.querySelectorAll('[data-order-card]').forEach(card => { card.draggable = Boolean(card.dataset.nextStatus); });
    board.addEventListener('dragstart', event => {
        dragged = event.target.closest('[data-order-card]');
        if (!dragged?.dataset.nextStatus) { dragged = null; event.preventDefault(); return; }
        event.dataTransfer.setData('text/plain', dragged.dataset.orderCard);
    });
    board.addEventListener('dragend', () => { dragged = null; });
    board.addEventListener('dragover', event => {
        if (dragged && event.target.closest('[data-order-column]')?.dataset.orderColumn === dragged.dataset.nextStatus) event.preventDefault();
    });
    board.addEventListener('drop', event => {
        event.preventDefault();
        const column = event.target.closest('[data-order-column]');
        const card = dragged;
        if (!card || !column || card.parentElement === column || busy) return;
        if (column.dataset.orderColumn !== card.dataset.nextStatus) return;
        moveCard(card, column.dataset.orderColumn);
    });
    board.addEventListener('submit', event => {
        if (!event.target.matches('[data-order-advance]')) return;
        event.preventDefault();
        const card = event.target.closest('[data-order-card]');
        if (card?.dataset.nextStatus && !busy) moveCard(card, card.dataset.nextStatus);
    });
    async function moveCard(card, status) {
        const form = new FormData();
        form.set('csrf', board.dataset.csrf); form.set('id', card.dataset.orderCard);
        form.set('version', card.dataset.version); form.set('status', status);
        busy = true; board.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch('/admin/orders/move', {method: 'POST', body: form});
            if (response.redirected) throw new Error('Сеанс завершён. Войдите в админку.');
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Не удалось изменить статус.');
            window.location.reload();
        } catch (error) { notify(error.message); }
        finally { busy = false; dragged = null; board.setAttribute('aria-busy', 'false'); }
    }
}
