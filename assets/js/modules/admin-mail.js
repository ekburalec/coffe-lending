/** Настройки почты: пресеты и состояние тестовой отправки. */
export function initAdminMail() {
    const form = document.querySelector('[data-mail-form]');
    if (!form) return;
    const preset = form.querySelector('[data-mail-preset]');
    const host = form.querySelector('[data-mail-host]');
    const port = form.querySelector('[data-mail-port]');
    const security = form.querySelector('[data-mail-security]');
    const hints = form.querySelectorAll('[data-mail-hint]');
    form.querySelector('[data-mail-apply]').hidden = true;
    preset.addEventListener('change', () => {
        const option = preset.selectedOptions[0];
        if (option.value !== 'custom') {
            host.value = option.dataset.host;
            port.value = option.dataset.port;
            security.value = option.dataset.security;
        }
        hints.forEach((hint) => {
            hint.hidden = hint.dataset.mailHint !== preset.value;
            hint.removeAttribute('id');
            if (!hint.hidden) hint.id = 'mail-preset-hint';
        });
    });
    const testForm = document.querySelector('[data-mail-test]');
    testForm?.addEventListener('submit', (event) => {
        const button = event.submitter;
        if (!button) return;
        // Имя/value кнопки должны попасть в обычный POST.
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Отправляем…';
    });
}
