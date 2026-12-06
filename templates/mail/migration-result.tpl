<?= $event['status'] === 'success' ? 'База данных обновлена.' : 'Обновление базы данных не выполнено. Изменения пакета отменены.' ?>

Версии: <?= $event['from_version'] ?? '?' ?> → <?= $event['to_version'] ?? '?' ?>
Дата: <?= $event['finished_at'] ?? $event['started_at'] ?>
Длительность: <?= isset($event['duration_ms']) ? $event['duration_ms'] . ' мс' : 'неизвестна' ?>

<?php foreach ($event['migrations'] as $migration): ?>
Версия <?= $migration['version'] ?>: <?= $migration['title'] ?>
<?= $migration['description'] ?>
<?php endforeach; ?>

Фактические изменения:
<?php foreach ($event['changes'] ?? [] as $change): ?>
* <?= $change ?>
<?php endforeach; ?>
<?php if (empty($event['changes'])): ?>
<?= $event['status'] === 'success' ? 'Структура не менялась.' : 'Изменения не применены.' ?>
<?php endif; ?>
<?php if (!empty($event['error'])): ?>
Ошибка: <?= $event['error'] ?>
<?php endif; ?>

Автокопия: <?= $event['backup'] ?: 'не создана' ?>
Журнал: <?= $journalUrl ?>
