<?php foreach ($errors as $error): ?><p class="admin__message" id="smtp-error" role="alert"><?= e($error) ?></p><?php endforeach; ?>
<?php if ($notice): ?><p class="admin__success" role="status"><?= e($notice) ?></p><?php endif; ?>
<section class="admin__seo-panel" id="mail-settings" aria-labelledby="mail-title">
<h1 class="admin__title" id="mail-title">Почта</h1>
<p class="admin__lead">Письма о новых заказах менеджеру и клиенту, если клиент указал e-mail. Пароль хранится отдельно на сервере и не входит в резервную копию.</p>
<form method="post" class="admin__form admin__mail-form" data-mail-form <?= $errors ? 'aria-describedby="smtp-error"' : '' ?>>
<input type="hidden" name="csrf" value="<?= e($csrf) ?>">
<label class="admin__mail-toggle" for="mail-enabled"><input type="checkbox" id="mail-enabled" name="enabled" value="1" <?= $config['enabled'] ? 'checked' : '' ?>> Отправлять письма о заказах</label>
<section class="admin__mail-section" id="mail-server" aria-labelledby="mail-server-title">
<h2 class="admin__mail-heading" id="mail-server-title">Почтовый сервер</h2>
<div class="admin__field"><label for="preset">Почтовый сервис</label>
<select class="admin__input" id="preset" name="preset" aria-describedby="mail-preset-hint" data-mail-preset>
<?php foreach ($presets as $key => $option): ?><option value="<?= e($key) ?>" <?= $preset === $key ? 'selected' : '' ?> data-host="<?= e($option['settings']['host'] ?? '') ?>" data-port="<?= e($option['settings']['port'] ?? '') ?>" data-security="<?= e($option['settings']['security'] ?? '') ?>"><?= e($option['title']) ?></option><?php endforeach; ?>
</select>
<?php foreach ($presets as $key => $option): ?><p class="admin__hint" <?= $preset !== $key ? 'hidden' : '' ?> data-mail-hint="<?= e($key) ?>" <?= $preset === $key ? 'id="mail-preset-hint"' : '' ?>><?= e($option['hint']) ?></p><?php endforeach; ?>
<button class="admin__button admin__button--quiet" type="submit" name="action" value="preset" formnovalidate data-mail-apply>Подставить параметры сервиса</button></div>
<div class="admin__field"><label for="smtp-host">SMTP-сервер</label><input class="admin__input" id="smtp-host" name="host" value="<?= e($config['host']) ?>" maxlength="253" autocomplete="off" required data-mail-host></div>
<div class="admin__mail-columns">
<div class="admin__field"><label for="smtp-port">Порт</label><input class="admin__input" type="number" id="smtp-port" name="port" value="<?= e($config['port']) ?>" min="1" max="65535" required data-mail-port></div>
<div class="admin__field"><label for="security">Шифрование</label><select class="admin__input" id="security" name="security" data-mail-security><?php foreach (['none' => 'Без шифрования (только локально)', 'tls' => 'SSL/TLS (обычно порт 465)', 'starttls' => 'STARTTLS (обычно порт 587)'] as $key => $label): ?><option value="<?= e($key) ?>" <?= $key === $config['security'] ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
</div>
<div class="admin__field"><label for="smtp-username">Логин</label><input class="admin__input" id="smtp-username" name="username" value="<?= e($config['username']) ?>" maxlength="254" autocomplete="username" aria-describedby="smtp-login-hint"><p class="admin__hint" id="smtp-login-hint">Обычно полный адрес почты. Для Mailpit оставьте пустым.</p></div>
<div class="admin__field"><label for="smtp-password">Пароль приложения</label><input class="admin__input" type="password" id="smtp-password" name="password" autocomplete="new-password" maxlength="500" aria-describedby="smtp-password-hint"><p class="admin__hint" id="smtp-password-hint"><?= $passwordSaved ? 'Пароль сохранён. Оставьте поле пустым, чтобы сохранить прежний.' : 'Пароль не сохранён. Для Mailpit не нужен.' ?></p></div>
</section>
<section class="admin__mail-section" id="mail-addresses" aria-labelledby="mail-addresses-title">
<h2 class="admin__mail-heading" id="mail-addresses-title">Адреса</h2>
<div class="admin__field"><label for="smtp-from">Адрес отправителя</label><input class="admin__input" type="email" id="smtp-from" name="from" value="<?= e($config['from']) ?>" maxlength="254" autocomplete="email" required aria-describedby="smtp-from-hint"><p class="admin__hint" id="smtp-from-hint">Для Яндекса и Gmail укажите тот же адрес, что и в поле «Логин».</p></div>
<div class="admin__field"><label for="smtp-from-name">Имя отправителя</label><input class="admin__input" id="smtp-from-name" name="from_name" value="<?= e($config['from_name']) ?>" maxlength="100" autocomplete="organization" aria-describedby="smtp-name-hint"><p class="admin__hint" id="smtp-name-hint">Клиент видит его в списке писем.</p></div>
<div class="admin__field"><label for="smtp-manager">E-mail менеджера</label><input class="admin__input" type="email" id="smtp-manager" name="manager" value="<?= e($config['manager']) ?>" maxlength="254" autocomplete="email" required aria-describedby="smtp-manager-hint"><p class="admin__hint" id="smtp-manager-hint">Сюда приходят письма о новых заказах.</p></div>
</section>
<button class="admin__button" type="submit" name="action" value="save">Сохранить</button>
</form>
</section>
<section class="admin__seo-panel" id="mail-test" aria-labelledby="mail-test-title">
<h2 class="admin__title" id="mail-test-title">Тестовое письмо</h2>
<p class="admin__lead" id="mail-test-hint">Отправляется по сохранённым настройкам, даже если письма о заказах выключены. В режиме Mailpit письмо останется в тестовой почте.</p>
<form method="post" class="admin__form" data-mail-test aria-describedby="mail-test-hint<?= $errors ? ' smtp-error' : '' ?>">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>">
<div class="admin__field"><label for="mail-recipient">Куда отправить</label><input class="admin__input" type="email" id="mail-recipient" name="recipient" value="<?= e($testRecipient) ?>" autocomplete="email" maxlength="254" required></div>
<button class="admin__button admin__button--quiet" type="submit" name="action" value="test">Отправить тестовое письмо</button>
</form>
</section>
