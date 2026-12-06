<!DOCTYPE html>
<html lang="ru"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="description" content="Восстановление работы сайта"><title><?= e($title) ?> | Панель управления</title><link rel="stylesheet" href="<?= e(assetUrl('assets/css/main.css')) ?>"><link rel="icon" href="/assets/icons/favicon.svg" type="image/svg+xml"></head>
<body class="admin"><a class="skip-link" href="#admin-main">К содержимому</a>
<header class="admin__header"><div class="admin__header-inner"><a class="admin__brand" href="/admin/updates">Панель управления<span class="admin__caption">Безопасный режим</span></a>
<?php if ($hasAdmin): ?><nav class="admin__top-nav" aria-label="Восстановление сайта"><a class="admin__top-link" href="/admin/updates">Обновления базы</a><a class="admin__top-link" href="/admin/backups">Резервные копии</a></nav><form method="post" action="/admin/logout"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button class="admin__button" type="submit">Выйти</button></form><?php endif; ?>
</div></header><main class="admin__workspace admin__workspace--login" id="admin-main">
<?php require __DIR__ . '/migration-notice.tpl'; ?>
<?php if (!in_array($view, ['updates','backups'], true)): ?><h1 class="admin__title"><?= e($title) ?></h1><?php endif; ?>
<?php require __DIR__ . '/' . $view . '.tpl'; ?>
</main></body></html>
