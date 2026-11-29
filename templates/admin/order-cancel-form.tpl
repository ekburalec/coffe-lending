<form method="post" class="checkout__form" action="/admin/orders?id=<?= e($order['id']) ?>">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="version" value="<?= e($order['version']) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="cancel_confirm" value="1">
<label for="<?= e($cancelPrefix) ?>-reason">Причина отмены</label><textarea class="admin__input" id="<?= e($cancelPrefix) ?>-reason" name="reason" maxlength="1000" required></textarea>
<button class="admin__button" type="submit">Подтвердить отмену</button>
</form>
