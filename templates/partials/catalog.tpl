<?php foreach ($categories as $category): ?>
<section class="menu__category" id="<?= e($category['id']) ?>" aria-labelledby="category-<?= e($category['id']) ?>" data-catalog-category>
    <h3 class="menu__category-title" id="category-<?= e($category['id']) ?>" data-catalog-title tabindex="-1">
        <span class="menu__category-heading" data-catalog-heading><?= e($category['name']) ?></span>
        <button class="menu__category-toggle" type="button" aria-expanded="true" aria-controls="catalog-panel-<?= e($category['id']) ?>" data-catalog-toggle hidden>
            <?php if ($category['cover_image']): ?><img class="menu__cover-image" src="<?= e(assetUrl($category['cover_image']['image'])) ?>" srcset="<?= e(assetUrl($category['cover_image']['image'])) ?> 1x, <?= e(assetUrl(str_replace('.webp', '@2x.webp', $category['cover_image']['image']))) ?> 2x" width="<?= $category['cover_image']['width'] ?>" height="<?= $category['cover_image']['height'] ?>" alt="" aria-hidden="true" loading="lazy"><?php endif; ?>
            <span class="menu__category-label"><?= e($category['name']) ?></span>
            <span class="menu__category-meta"><span class="menu__category-count"><span class="sr-only">Позиций: </span><?= count($category['products']) ?></span><svg class="menu__category-chevron" width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="m5 7.5 5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.5"></path></svg></span>
        </button>
    </h3>
    <div class="menu__category-panel" id="catalog-panel-<?= e($category['id']) ?>" data-catalog-panel>
    <p class="menu__selection-title" data-catalog-selection-title hidden><?= e($category['name']) ?></p>
    <div class="menu__category-body">
        <ul class="menu__products">
        <?php foreach ($category['products'] as $product): ?>
            <li <?= visualManagedAttributes('products', $visualPreview, $product['id']) ?> class="menu-item" data-product="<?= e($product['id']) ?>">
                <div class="menu-item__info">
                    <div class="menu-item__line" data-product-focus tabindex="-1">
                        <span class="menu-item__name" data-product-name><?= e($product['name']) ?></span>
                        <?php if ($product['show_portion']): ?><span class="menu-item__portion"><?= e($product['portion']) ?></span><?php endif; ?>
                        <span class="menu-item__leader" aria-hidden="true"></span>
                        <data class="menu-item__price" value="<?= e($product['price']) ?>" data-unit-price><?= e(rubles((int) $product['price'])) ?></data>
                    </div>
                <details class="menu-item__details" data-product-details open>
                    <summary class="menu-item__more" data-product-more>Подробнее<span class="sr-only"> о товаре «<?= e($product['name']) ?>»</span></summary>
                    <div class="menu-item__description"><p><?= e($product['description']) ?></p><?php if (!$product['short_ingredients']): ?><p>Состав: <?= e($product['ingredients']) ?></p><?php endif; ?></div>
                </details>
                <?php if ($product['short_ingredients']): ?><p class="menu-item__ingredients">Состав: <?= e($product['ingredients']) ?></p><?php endif; ?>
                </div>
                <?php if (!empty($product['available'])): ?><button class="menu-item__add" type="button" data-order-add="<?= e($product['id']) ?>" aria-label="Добавить в заказ: <?= e($product['name']) ?>" hidden>+</button><?php else: ?><span class="menu-item__unavailable">Нет в наличии</span><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php if ($category['display_image']): ?><figure class="menu__visual"><img class="menu__image" src="<?= e(assetUrl($category['display_image']['image'])) ?>" srcset="<?= e(assetUrl($category['display_image']['image'])) ?> 1x, <?= e(assetUrl(str_replace('.webp', '@2x.webp', $category['display_image']['image']))) ?> 2x" width="480" height="360" alt="<?= e($category['display_image']['alt']) ?>" loading="lazy"></figure><?php endif; ?>
    </div>
    <?php if (!$category['products']): ?><p class="menu__note">В этой категории пока нет позиций.</p><?php endif; ?>
    </div>
</section>
<?php endforeach; ?>
<?php if (!$categories): ?><p class="menu__note">Меню обновляется. Загляните позже.</p><?php endif; ?>
