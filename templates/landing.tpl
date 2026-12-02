<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require __DIR__ . '/partials/seo.tpl'; ?>

        <link rel="icon" href="/assets/icons/favicon.svg?v=f28072225d" type="image/svg+xml" sizes="any">
        <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png?v=7bb3af1282" sizes="180x180">
        <link rel="manifest" href="/manifest.webmanifest?v=9e01f8e11c">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="<?= e($contacts['name']) ?>">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <link rel="preload" href="/assets/fonts/cormorant-garamond-cyrillic.woff2" as="font" type="font/woff2" crossorigin>
        <link rel="preload" href="/assets/fonts/manrope-cyrillic.woff2" as="font" type="font/woff2" crossorigin>
        <link rel="stylesheet" href="<?= e(assetUrl('assets/css/main.css')) ?>">
        <script type="module" src="<?= e(assetUrl('assets/js/main.js')) ?>"></script>
    </head>
    <body id="top" <?= $visualPreview ? 'data-visual-preview' : '' ?>>
        <a class="skip-link" href="#main">Перейти к содержимому</a>
        <header class="site-header dark-mode" data-site-header>
            <?php if ($visualPreview): require __DIR__ . '/partials/visual-editor.tpl'; endif; ?>
            <?php require __DIR__ . '/partials/announcement.tpl'; ?>
            <div class="site-header__panel" data-header-panel>
                <div class="container">
                    <div class="site-header__inner" data-header-controls>
                        <a class="brand" href="#top">
                            <span <?= visualManagedAttributes('contacts', $visualPreview) ?> class="brand__name"><?= e($contacts['name']) ?></span>
                        </a>
                        <nav <?= visualManagedAttributes('navigation', $visualPreview) ?> class="site-header__nav" id="site-navigation" aria-label="Основная навигация" data-navigation>
                            <ul class="site-header__list"><?php foreach ($navigation as $link): ?><li><a class="site-header__link" href="<?= e($link['target']) ?>"><?= e($link['name']) ?></a></li><?php endforeach; ?></ul>
                        </nav>
                        <button class="site-header__order" type="button" data-order-open aria-haspopup="dialog" aria-controls="order" hidden>
<svg width="24" height="24" viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M5 7h14l1 14H4L5 7Zm4 0V5a3 3 0 0 1 6 0v2"></path></svg>
                            <span class="site-header__order-label">Корзина</span><output class="site-header__count" data-order-counter aria-label="Позиций в заказе: 0">0</output>
                        </button>
                        <a class="btn btn--primary site-header__cta" href="#menu"><span <?= visualTextAttributes('header-cta', $visualPreview) ?>><?= $copyHtml['header-cta'] ?></span></a>
                        <button class="site-header__toggle" type="button" aria-label="Открыть меню" aria-expanded="false" aria-controls="site-navigation" data-navigation-toggle data-label-open="Открыть меню" data-label-close="Закрыть меню" hidden>
                            <svg width="24" height="24" viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                                <path d="M4 7h16M4 12h16M4 17h16"></path>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </header>
        <div class="site-header__spacer dark-mode" data-header-spacer aria-hidden="true" hidden></div>
        <main id="main" tabindex="-1">
            <section class="hero dark-mode" id="welcome" aria-labelledby="hero-title">
                <div class="container hero__inner">
                    <div class="hero__copy">
                        <p <?= visualManagedAttributes('contacts', $visualPreview) ?> class="section__eyebrow" data-content-key="copy-0" <?= visualTextAttributes('copy-0', $visualPreview) ?>><?= e($contacts['name'] . ' · кофейня · ' . $contacts['city']) ?></p>
                        <h1 class="hero__title" id="hero-title" data-content-key="copy-1" <?= visualTextAttributes('copy-1', $visualPreview) ?>><?= $copyHtml['copy-1'] ?></h1>
                        <p class="hero__lead" data-content-key="copy-2" <?= visualTextAttributes('copy-2', $visualPreview) ?>><?= $copyHtml['copy-2'] ?></p>
                        <div class="hero__actions">
                            <a class="btn btn--primary" href="#menu" data-content-key="copy-3" <?= visualTextAttributes('copy-3', $visualPreview) ?>><?= $copyHtml['copy-3'] ?></a><a class="text-link" href="#space" data-content-key="copy-4" <?= visualTextAttributes('copy-4', $visualPreview) ?>><?= $copyHtml['copy-4'] ?></a>
                        </div>
                    </div>
                    <figure class="hero__visual media-frame">
                        <img class="media-frame__image" src="<?= e(assetUrl($images['image-0']['image'])) ?>" srcset="<?= e(assetUrl($images['image-0']['image']) . ' 1x, ' . assetUrl(str_replace('.webp', '@2x.webp', $images['image-0']['image'])) . ' 2x') ?>" width="560" height="700" alt="<?= e($images['image-0']['alt']) ?>" loading="eager" fetchpriority="high" data-image-key="image-0" <?= visualImageAttributes('image-0', $visualPreview) ?>>
                    </figure>
                </div>
            </section>
            <section class="section menu" id="menu" aria-labelledby="menu-title" data-catalog>
                <div class="container">
                    <div class="menu__intro scroll-reveal" data-scroll-reveal>
                        <div>
                            <p class="section__eyebrow" data-content-key="copy-7" <?= visualTextAttributes('copy-7', $visualPreview) ?>><?= $copyHtml['copy-7'] ?></p>
                            <h2 class="section__title" id="menu-title" data-order-menu-focus tabindex="-1" data-content-key="copy-8" <?= visualTextAttributes('copy-8', $visualPreview) ?>><?= $copyHtml['copy-8'] ?></h2>
                            <p class="section__lead" data-content-key="copy-9" <?= visualTextAttributes('copy-9', $visualPreview) ?>><?= $copyHtml['copy-9'] ?></p>
                        </div>
                    </div>
                    <nav <?= visualManagedAttributes('categories', $visualPreview) ?> class="menu__categories" aria-label="Категории меню" data-catalog-links><?php foreach ($categories as $category): ?><a class="text-link" href="#<?= e($category['id']) ?>"><?= e($category['name']) ?></a><?php endforeach; ?></nav>
                    <p class="menu__note" data-content-key="copy-13" <?= visualTextAttributes('copy-13', $visualPreview) ?>><?= $copyHtml['copy-13'] ?></p>
                    <p class="menu__note" role="status" data-order-availability-message <?= $orderAvailability['available'] ? 'hidden' : '' ?>><?= e($orderAvailability['message']) ?></p>
                    <noscript><p class="menu__note"><a href="/checkout">Выбрать товары и оформить заказ</a>.
                            На странице оформления можно выбрать товары и без JavaScript.
                        </p></noscript>
                    <div class="menu__covers" data-catalog-covers hidden></div>
                    <?php require __DIR__ . '/partials/catalog.tpl'; ?>

                </div>
            </section>
            <section class="section space dark-mode" id="space" aria-labelledby="space-title">
                <div class="container space__inner scroll-reveal" data-scroll-reveal>
                    <div class="space__copy">
                        <p class="section__eyebrow" data-content-key="copy-30" <?= visualTextAttributes('copy-30', $visualPreview) ?>><?= $copyHtml['copy-30'] ?></p>
                        <h2 class="section__title" id="space-title" data-content-key="copy-31" <?= visualTextAttributes('copy-31', $visualPreview) ?>><?= $copyHtml['copy-31'] ?></h2>
                        <ul class="space__facts">
                            <li class="space__fact" <?= visualTextAttributes('space-fact-1', $visualPreview) ?>><?= $copyHtml['space-fact-1'] ?></li>
                            <li class="space__fact" <?= visualTextAttributes('space-fact-2', $visualPreview) ?>><?= $copyHtml['space-fact-2'] ?></li>
                            <li class="space__fact" <?= visualTextAttributes('space-fact-3', $visualPreview) ?>><?= $copyHtml['space-fact-3'] ?></li>
                        </ul>
                        <p class="section__lead" data-content-key="copy-32" <?= visualTextAttributes('copy-32', $visualPreview) ?>><?= $copyHtml['copy-32'] ?></p>
                        <p data-content-key="copy-33" <?= visualTextAttributes('copy-33', $visualPreview) ?>><?= $copyHtml['copy-33'] ?></p>
                        <a class="text-link" href="#location" data-content-key="copy-34" <?= visualTextAttributes('copy-34', $visualPreview) ?>><?= $copyHtml['copy-34'] ?></a>
                    </div>
                    <figure class="space__visual media-frame">
                        <img class="media-frame__image" src="<?= e(assetUrl($images['image-1']['image'])) ?>" srcset="<?= e(assetUrl($images['image-1']['image']) . ' 1x, ' . assetUrl(str_replace('.webp', '@2x.webp', $images['image-1']['image'])) . ' 2x') ?>" width="720" height="450" alt="<?= e($images['image-1']['alt']) ?>" loading="lazy" data-image-key="image-1" <?= visualImageAttributes('image-1', $visualPreview) ?>>
                    </figure>
                </div>
            </section>
            <?php require __DIR__ . '/partials/reviews.tpl'; ?>
            <section class="location" id="location" aria-labelledby="location-title">
                <div class="container">
                    <div class="location__card">
                        <div class="location__heading" <?= visualManagedAttributes('contacts', $visualPreview) ?>>
                            <h2 class="location__title" id="location-title">Как нас найти</h2>
                            <address class="location__address"><span class="location__city"><?= e($contacts['city']) ?></span><?= e($contacts['street']) ?></address>
                            <p class="location__today"><?= e($hours['today']) ?></p>
                            <dl class="location__schedule">
                            <?php foreach ($hours['groups'] as $day): ?>
                                <div class="location__day"><dt><?= e($day['days']) ?></dt><dd><?= e($day['time']) ?></dd></div>
                            <?php endforeach; ?>
                            </dl>
                            <a class="location__link" href="<?= e($map['link']) ?>" target="_blank" rel="noopener noreferrer">Открыть в Яндекс Картах <span aria-hidden="true">↗</span><span class="sr-only"> (откроется в новой вкладке)</span></a>
                        </div>
                        <figure class="location__visual">
                            <img class="location__map" src="<?= e(assetUrl('assets/icons/map-placeholder.svg')) ?>" width="840" height="720" alt="Декоративная схема кварталов с отметкой кофейни" loading="lazy">
                            <figcaption class="location__map-label"><?= e($contacts['name']) ?></figcaption>
                        </figure>
                    </div>
                    <p class="location__note">Декоративная схема, не точная карта местности.</p>
                </div>
            </section>
            <?php if ($faq): ?><section class="section faq" id="faq" aria-labelledby="faq-title">
                <div class="container faq__inner">
                    <div>
                        <p class="section__eyebrow"><span <?= visualTextAttributes('faq-eyebrow', $visualPreview) ?>><?= $copyHtml['faq-eyebrow'] ?></span></p>
                        <h2 class="section__title" id="faq-title">
                            <span <?= visualTextAttributes('faq-title', $visualPreview) ?>><?= $copyHtml['faq-title'] ?></span>
                        </h2>
                    </div>
                    <?php require __DIR__ . '/partials/faq.tpl'; ?>
</div>
            </section><?php endif; ?>

</main>
        <footer class="site-footer dark-mode" id="contacts">
            <div class="container">
                <div class="site-footer__inner">
                    <div class="site-footer__about">
                        <a class="brand" href="#top"><span <?= visualManagedAttributes('contacts', $visualPreview) ?> class="brand__name"><?= e($contacts['name']) ?></span></a>
                        <p class="site-footer__caption"><span <?= visualTextAttributes('footer-caption', $visualPreview) ?>><?= $copyHtml['footer-caption'] ?></span></p>
                        <?php if ($socialLinks): ?><nav <?= visualManagedAttributes('social', $visualPreview) ?> class="site-footer__social" aria-label="Социальные сети"><h2 class="site-footer__title">Мы в соцсетях</h2><ul class="site-footer__social-list">
                        <?php foreach ($socialLinks as $social): ?><li><a class="site-footer__social-link" title="<?= e($social['name']) ?>" href="<?= e($social['url']) ?>" <?php if ($social['placeholder']): ?>data-social-placeholder data-message="<?= e('Ссылка «' . $social['name'] . '» пока не добавлена.') ?>"<?php else: ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>><svg class="site-footer__social-icon" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="<?= e($social['icon']) ?>"></use></svg><span class="sr-only"><?= e($social['name']) ?><?= $social['placeholder'] ? ' (ссылка пока не добавлена)' : ' (откроется в новой вкладке)' ?></span></a></li><?php endforeach; ?>
                        </ul></nav><?php endif; ?>
                    </div>
                    <div class="site-footer__address" <?= visualManagedAttributes('contacts', $visualPreview) ?>>
                        <h2 class="site-footer__title">Наш адрес</h2>
                        <address><?= e($contacts['city']) ?>,<br><?= e($contacts['street']) ?></address>
                    </div>
                    <div class="site-footer__contacts">
                        <div <?= visualManagedAttributes('hours', $visualPreview) ?>><h2 class="site-footer__title">Часы работы</h2>
                            <dl class="site-footer__schedule">
                            <?php foreach ($hours['groups'] as $group): ?>
                                <div class="site-footer__schedule-row"><dt><?= e($group['days']) ?></dt><dd><?= e($group['time']) ?></dd></div>
                            <?php endforeach; ?>
                            </dl>
                            <?php if ($hours['special']): ?><p class="site-footer__schedule-note"><?= e($hours['today']) ?></p><?php endif; ?></div>
                        <div <?= visualManagedAttributes('contacts', $visualPreview) ?>><h2 class="site-footer__title">Телефон</h2><p><?= e($contacts['phone']) ?></p></div>
                    </div>
                </div>
                <div class="site-footer__bottom">
                    <p>&copy; <?= e($contacts['name']) ?></p>
                    <a class="text-link" href="#top">Наверх</a>
                </div>
            </div>
        </footer>
        <dialog class="order-preview" id="order" aria-labelledby="order-title" data-order-preview data-order-available="<?= $orderAvailability['available'] ? '1' : '0' ?>" data-label-open-cart="Открыть корзину" data-label-delivery="Доставка" data-label-pickup="Самовывоз" data-hint-pickup="Самовывоз без доплаты." data-hint-empty="Добавьте позиции, чтобы рассчитать доставку." data-hint-paid="<?= e($delivery['zone'] . ': ' . rubles((int) $delivery['fee']) . '.') ?>" data-hint-free="<?= e('Доставка бесплатная: сумма товаров от ' . rubles((int) $delivery['threshold']) . '.') ?>" data-counter-label="Позиций в заказе: {количество}" data-message-added="Добавлено: {название}" data-message-changed="Количество изменено: {название}, {количество}" data-message-removed="Удалено: {название}" data-delivery-fee="<?= e($delivery['fee']) ?>" data-free-delivery-from="<?= e($delivery['threshold']) ?>" data-order-drawer>
            <div class="order-preview__header">
                <div class="order-preview__heading">
                    <p class="order-preview__eyebrow"><?= e($contacts['name']) ?></p>
                    <h2 class="order-preview__title" id="order-title">Ваша корзина</h2>
                </div>
                <button class="order-preview__close" type="button" aria-label="Закрыть корзину" data-order-close autofocus>
                    <svg width="24" height="24" viewbox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                        <path d="m6 6 12 12M6 18 18 6"></path>
                    </svg>
                </button>
            </div>
            <div class="order-preview__content">
                <div class="order-preview__empty" data-order-empty>
                    <h3>Здесь появится ваш вкусный повод</h3>
                    <p>Добавьте напиток или десерт из меню, чтобы посмотреть состав и сумму.</p>
                    <a class="btn btn--primary" href="#menu" data-order-empty-link data-order-dismiss>Перейти к меню</a>
                </div>
                <ul class="order-preview__items" aria-label="Выбранные позиции" data-order-items><?php require __DIR__ . '/partials/cart-items.tpl'; ?></ul>
                <div class="order-preview__summary" data-order-summary hidden>
                    <div class="order-preview__summary-inner">
                        <fieldset class="order-preview__fieldset" data-order-controls hidden aria-describedby="delivery-hint">
                            <legend class="order-preview__legend">Способ получения</legend>
                            <div class="order-preview__choices">
<?php if (!empty($delivery['pickup_enabled'])): ?><div class="order-preview__choice"><input id="pickup" type="radio" name="receiving" value="pickup" checked data-receiving><label for="pickup">Самовывоз</label></div><?php endif; ?>
<?php if (!empty($delivery['delivery_enabled'])): ?><div class="order-preview__choice"><input id="courier" type="radio" name="receiving" value="delivery" <?= empty($delivery['pickup_enabled']) ? 'checked' : '' ?> data-receiving><label for="courier">Доставка</label></div><?php endif; ?>
</div><p class="order-preview__note" id="delivery-hint"><?= e(deliveryDescription($delivery)) ?></p>
                        </fieldset>
                        <dl class="order-preview__calculation">
                            <div class="order-preview__calculation-row">
                                <dt>Товары</dt>
                                <dd data-order-subtotal>0 ₽</dd>
                            </div>
                            <div class="order-preview__calculation-row">
                                <dt data-order-delivery-label>Самовывоз</dt>
                                <dd data-order-delivery>0 ₽</dd>
                            </div>
                            <div class="order-preview__calculation-row order-preview__calculation-row--total">
                                <dt>Итого</dt>
                                <dd>
                                    <output data-order-total aria-live="polite" aria-atomic="true">0 ₽</output>
                                </dd>
                            </div>
                        </dl>
                        <p class="order-preview__note" data-order-delivery-hint>
                            Самовывоз без доплаты.
                        </p>
                    </div>
                </div>
                <div class="order-preview__more" data-order-more hidden>
                    <form method="post" action="/checkout" data-order-checkout><input type="hidden" name="csrf" value="<?= e($orderCsrf) ?>"><input type="hidden" name="action" value="cart"><span data-checkout-inputs hidden></span><button class="btn btn--primary" type="submit">Оформить заказ</button></form>
                    <a class="text-link" href="#menu" data-order-dismiss>Добавить ещё что-нибудь</a>
                </div>
                <p class="order-preview__notice">
                    Состав и получение подтвердит менеджер. Онлайн-оплаты нет.
                </p>
            </div>
        </dialog>
        <?php if (!empty($designTweaker)): require __DIR__ . '/partials/design-tweaker.tpl'; endif; ?>
    </body>
</html>
