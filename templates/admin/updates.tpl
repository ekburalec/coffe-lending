<section class="admin__seo-panel" id="update-status" aria-labelledby="update-status-title">
<h1 class="admin__title" id="update-status-title">Обновления базы</h1>
<p>Обновления применяются автоматически при первом запросе к сайту. Здесь доступны результаты, защитные копии и повтор после устранения ошибки.</p>
<?php if ($error): ?><p class="admin__message" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="admin__message" role="status"><?= e($notice) ?></p><?php endif; ?>
<p>Текущая версия базы: <?= e($applied ? max($applied) : 0) ?>. Версия кода: <?= e($codeVersion ?: 'не определена') ?>.</p>
<?php if ($pending || (!migrationRequestReady() && $codeVersion > 0 && $codeVersion >= ($applied ? max($applied) : 0))): ?>
<p>Ожидает применения файлов: <?= e(count($pending)) ?>. Перед пакетом сохранится копия БД.</p>
<form class="admin__form" method="post" action="/admin/updates"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button class="admin__button" type="submit">Повторить обновление</button></form>
<?php elseif (!$error): ?><p>Все обновления применены.</p><?php endif; ?>
</section>
<section class="admin__seo-panel" id="update-history" aria-labelledby="update-history-title">
<h2 id="update-history-title">Журнал миграций</h2>
<p>Время Екатеринбурга. История не очищается. У старых импортированных записей могут отсутствовать длительность и фактические изменения.</p>
<?php if (!$history): ?><p>Попыток обновления пока нет. Изменения до появления журнала не восстанавливаются.</p><?php endif; ?>
<div class="admin__migration-history">
<?php foreach ($history as $event): ?>
<article class="admin__migration">
<header class="admin__migration-heading"><h3 class="admin__migration-date"><?= e($event['date']) ?></h3><strong class="admin__migration-status"><?= e($event['status_label']) ?></strong></header>
<p class="admin__migration-versions"><?= e($event['versions_label']) ?></p>
<p class="admin__hint">Запуск: <?= e($event['source']) ?>. Длительность: <?= isset($event['duration_ms']) ? e($event['duration_ms']) . ' мс' : 'неизвестна' ?>.</p>
<p class="admin__hint"><?= e($event['read_label']) ?></p>
<ul class="admin__migration-list"><?php foreach ($event['migrations'] as $migration): ?><li class="admin__migration-step">Версия <?= e($migration['version']) ?>: <strong><?= e($migration['title']) ?></strong>. <?= e($migration['description']) ?><?php if (!empty($migration['status']) && $event['status'] !== 'success'): ?> (<?= e(['rolled_back'=>'отменено','failed'=>'ошибка','skipped'=>'не выполнялось'][$migration['status']] ?? $migration['status']) ?>)<?php endif; ?>
<?php if (isset($migration['changes'])): ?><details class="admin__migration-details"><summary>Результат файла<?= isset($migration['duration_ms']) ? ': ' . e($migration['duration_ms']) . ' мс' : '' ?></summary><?php if ($migration['changes']): ?><ul class="admin__migration-list"><?php foreach ($migration['changes'] as $change): ?><li><?= e($change) ?></li><?php endforeach; ?></ul><?php else: ?><p><?= $event['status'] === 'failed' ? 'Изменения отменены или шаг не выполнялся.' : 'Структура не менялась.' ?></p><?php endif; ?></details><?php endif; ?>
</li><?php endforeach; ?></ul>
<h4 class="admin__migration-subtitle">Фактические изменения</h4>
<?php if (!empty($event['changes'])): ?><ul class="admin__migration-list"><?php foreach ($event['changes'] as $change): ?><li><?= e($change) ?></li><?php endforeach; ?></ul><?php else: ?><p><?= $event['status'] === 'failed' ? 'Изменения пакета отменены.' : (array_key_exists('changes', $event) ? 'Структура не менялась.' : 'Сведения отсутствуют в старой записи.') ?></p><?php endif; ?>
<?php if (!empty($event['error'])): ?><p class="admin__message" role="alert"><?= e($event['error']) ?></p><?php endif; ?>
<?php if ($event['backup']): ?><p>Копия: <?= e($event['backup']) ?></p><?php if ($event['backup_available']): ?><form method="post" action="/admin/backups"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="download"><input type="hidden" name="filename" value="<?= e($event['backup']) ?>"><button class="admin__button admin__button--quiet" type="submit">Скачать копию перед обновлением</button></form><?php else: ?><p class="admin__hint">Копия больше недоступна. Хранятся до пяти последних снимков.</p><?php endif; ?><?php endif; ?>
<p class="admin__hint">Письмо: <?= e(['sent'=>'принято SMTP-сервером','pending'=>'ожидает отправки','sending'=>'результат отправки неизвестен','failed'=>'не отправлено','not_configured'=>'почта не настроена','legacy'=>'старая запись'][$event['mail_status'] ?? 'legacy'] ?? 'неизвестно') ?><?php if (!empty($event['mail_error'])): ?>. <?= e($event['mail_error']) ?><?php endif; ?></p>
<?php if (empty($event['read_at'])): ?><form method="post" action="/admin/updates/read"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="run_id" value="<?= e($event['id']) ?>"><button class="admin__button admin__button--quiet" type="submit">Понятно</button></form><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<nav class="admin__actions" aria-label="Страницы журнала"><?php if ((int) ($_GET['page'] ?? 1) > 1): ?><a href="/admin/updates?page=<?= e(max(1, (int) $_GET['page'] - 1)) ?>">Новее</a><?php endif; ?><?php if (count($history) === 25): ?><a href="/admin/updates?page=<?= e(max(1, (int) ($_GET['page'] ?? 1)) + 1) ?>">Ранее</a><?php endif; ?></nav>
</section>
