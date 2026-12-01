<form class="checkout__form" method="post" action="/order-success/cancel">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="order_id" value="<?= e($order['id']) ?>">
    <input type="hidden" name="version" value="<?= e($order['version']) ?>">
    <input type="hidden" name="cancel_confirm" value="1">
    <label for="<?= e($cancelPrefix) ?>-reason">Причина отмены</label>
    <textarea class="admin__input" id="<?= e($cancelPrefix) ?>-reason" name="reason" maxlength="1000" required aria-describedby="<?= e($cancelPrefix) ?>-help" <?= $cancelPrefix === 'customer-cancel-dialog' ? 'autofocus' : '' ?>><?= e($cancelReason) ?></textarea>
    <p id="<?= e($cancelPrefix) ?>-help"><?= e($cancelError ?: 'От 1 до 1000 символов. Причина сохранится в истории заказа.') ?></p>
    <button class="btn btn--primary" type="submit">Подтвердить отмену</button>
</form>
