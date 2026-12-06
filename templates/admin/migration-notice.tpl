<?php if ($migrationNotice): ?>
<aside class="admin__migration-notice" aria-label="Результат обновления базы" data-migration-notice>
<p role="status"><?php if ($migrationNotice['status'] === 'success'): ?>База обновлена до версии <?= e($migrationNotice['to_version'] ?? end($migrationNotice['migrations'])['version']) ?>: <?= e(end($migrationNotice['migrations'])['title']) ?><?php else: ?>База не обновлена. Подробности доступны в журнале.<?php endif; ?></p>
<div class="admin__actions"><a href="/admin/updates">Журнал обновлений</a><form method="post" action="/admin/updates/read"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="run_id" value="<?= e($migrationNotice['id']) ?>"><input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/updates') ?>"><button class="admin__button admin__button--quiet" type="submit">Понятно</button></form></div>
</aside>
<?php endif; ?>
