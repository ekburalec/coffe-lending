<p class="admin__lead">Изменения в разделах появляются на сайте сразу после сохранения.</p>
<section class="admin__order-summary" aria-labelledby="summary-title">
    <div class="admin__summary-heading"><h2 class="admin__summary-title" id="summary-title">Заказы</h2><a href="/admin/orders?board=1">Открыть доску</a></div>
    <dl class="admin__stats">
        <div class="admin__stat admin__stat--new"><dt>Новые, ждут звонка</dt><dd class="admin__stat-value"><?= e($summary['new']) ?></dd></div>
        <div class="admin__stat"><dt>В работе</dt><dd class="admin__stat-value"><?= e($summary['active']) ?></dd></div>
        <div class="admin__stat"><dt>Сегодня</dt><dd class="admin__stat-value"><?= e($summary['today']['completed']) ?></dd><dd class="admin__stat-note">выполнено на <?= e(rubles($summary['today']['amount'])) ?></dd></div>
        <div class="admin__stat"><dt>За 7 дней</dt><dd class="admin__stat-value"><?= e($summary['week']['completed']) ?></dd><dd class="admin__stat-note">выполнено на <?= e(rubles($summary['week']['amount'])) ?>, отменено <?= e($summary['week']['cancelled']) ?></dd></div>
    </dl>
</section>
<div class="admin__dashboard-links"><a href="/" target="_blank" rel="noopener noreferrer">Открыть сайт<span class="sr-only"> (откроется в новой вкладке)</span></a><a href="/?tweaker=1" target="_blank" rel="noopener noreferrer">Твикер дизайна<span class="sr-only"> (откроется в новой вкладке)</span></a></div>
