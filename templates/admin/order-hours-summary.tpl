<aside class="admin__schedule-summary" aria-label="График приёма заказов">
<p class="admin__hint">Время кофейни: <time datetime="<?= e($orderSchedule['datetime']) ?>"><?= e($orderSchedule['time']) ?></time> (<?= e($orderSchedule['timezone']) ?>), на момент открытия страницы.</p>
<p><?= e($orderSchedule['opening']) ?></p>
<p><?= e($orderSchedule['accepting']) ?></p>
<p><strong><?= e($orderSchedule['state']) ?></strong></p>
<p class="admin__hint">Последний приём рассчитывается от закрытия с учётом особых дней. <a href="/admin/edit?section=hours">Часы работы</a> · <a href="/admin/edit?section=orders">Настройки приёма</a> · <a href="/admin/edit?section=exceptions">Особый график</a></p>
</aside>
