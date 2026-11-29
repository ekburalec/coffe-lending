<?php foreach ($categories as $category): ?>
<section class="menu__category" id="<?= e($category['id']) ?>" aria-labelledby="category-<?= e($category['id']) ?>">
    <h3 class="menu__category-title" id="category-<?= e($category['id']) ?>"><?= e($category['name']) ?></h3>
    <div class="menu__category-body">
        <ul class="menu__products">
        <?php foreach ($category['products'] as $product): ?>
            <li <?= visualManagedAttributes('products', $visualPreview, $product['id']) ?> class="menu-item" data-product="<?= e($product['id']) ?>">
                <details class="menu-item__info">
                    <summary class="menu-item__line" title="Описание и состав">
                        <span class="menu-item__name" data-product-name><?= e($product['name']) ?></span>
                        <?php if ($product['show_portion']): ?><span class="menu-item__portion"><?= e($product['portion']) ?></span><?php endif; ?>
                        <span class="menu-item__leader" aria-hidden="true"></span>
                        <data class="menu-item__price" value="<?= e($product['price']) ?>" data-unit-price><?= e(rubles((int) $product['price'])) ?></data>
                        <svg class="menu-item__disclosure" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="m3 4.5 3 3 3-3" fill="none" stroke="currentColor" stroke-width="1.5"></path></svg>
                    </summary>
                    <div class="menu-item__description"><p><?= e($product['description']) ?></p><p>Состав: <?= e($product['ingredients']) ?></p></div>
                </details>
                <?php if (!empty($product['available'])): ?><button class="menu-item__add" type="button" data-order-add="<?= e($product['id']) ?>" aria-label="Добавить в заказ: <?= e($product['name']) ?>" hidden>+</button><?php else: ?><span class="menu-item__unavailable">Нет в наличии</span><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php if ($category['display_image']): ?><figure class="menu__visual"><img class="menu__image" src="<?= e(assetUrl($category['display_image']['image'])) ?>" srcset="<?= e(assetUrl($category['display_image']['image'])) ?> 1x, <?= e(assetUrl(str_replace('.webp', '@2x.webp', $category['display_image']['image']))) ?> 2x" width="480" height="360" alt="<?= e($category['display_image']['alt']) ?>" loading="lazy"></figure><?php endif; ?>
    </div>
    <?php if (!$category['products']): ?><p class="menu__note">В этой категории пока нет позиций.</p><?php endif; ?>
</section>
<?php endforeach; ?>
<?php if (!$categories): ?><p class="menu__note">Меню обновляется. Загляните позже.</p><?php endif; ?>
