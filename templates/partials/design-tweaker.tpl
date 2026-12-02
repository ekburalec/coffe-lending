<button class="design-tweaker__launcher" type="button" data-tweaker-open aria-controls="design-tweaker" aria-expanded="false" hidden>Tweaker</button>
<aside class="design-tweaker" id="design-tweaker" aria-labelledby="tweaker-title" data-tweaker hidden>
    <header class="design-tweaker__header"><h2 class="design-tweaker__title" id="tweaker-title">Tweaker</h2><button class="design-tweaker__close" type="button" data-tweaker-close aria-label="Закрыть твикер">×</button></header>
    <form class="design-tweaker__body" data-tweaker-form>
        <fieldset class="design-tweaker__group"><legend>Шрифты</legend>
            <label class="design-tweaker__field" for="tweaker-pair">Пара шрифтов<select id="tweaker-pair" name="pair"><option value="original">Кофейная (текущая)</option><option value="sans">Без засечек</option><option value="serif">Классическая</option><option value="custom">Своя пара</option></select></label>
            <?php foreach (['heading' => 'Заголовки', 'hero' => 'Заголовок первого экрана', 'body' => 'Текст'] as $key => $label): ?>
            <label class="design-tweaker__field" for="tweaker-<?= e($key) ?>"><?= e($label) ?><select id="tweaker-<?= e($key) ?>" name="<?= e($key) ?>">
                <?php if ($key === 'hero'): ?><option value="inherit">Как у заголовков</option><?php endif; ?>
                <optgroup label="С засечками"><option value="cormorant">Cormorant Garamond</option><option value="georgia">Georgia (системный)</option></optgroup>
                <optgroup label="Без засечек"><option value="manrope">Manrope</option><option value="arial">Arial (системный)</option><option value="system">Системный</option></optgroup>
            </select></label>
            <?php endforeach; ?>
            <label class="design-tweaker__field" for="tweaker-weight">Насыщенность заголовков <output data-tweaker-value="weight"></output><input id="tweaker-weight" name="weight" type="range" min="400" max="700" step="100" value="500"></label>
            <label class="design-tweaker__field" for="tweaker-tracking">Интервал заголовков <output data-tweaker-value="tracking"></output><input id="tweaker-tracking" name="tracking" type="range" min="-0.06" max="0.04" step="0.01" value="-0.02"></label>
            <label class="design-tweaker__field" for="tweaker-scale">Масштаб текста <output data-tweaker-value="scale"></output><input id="tweaker-scale" name="scale" type="range" min="0.85" max="1.2" step="0.01" value="1"></label>
        </fieldset>
        <fieldset class="design-tweaker__group"><legend>Цветовая гамма</legend><p class="design-tweaker__hint">Выберите цвет для предпросмотра. «Сбросить» вернёт исходную кофейную палитру.</p><div class="design-tweaker__palette">
        <?php foreach (['bg' => ['Фон', '#f7f1e8'], 'surface' => ['Поверхность', '#eee3d5'], 'accent' => ['Акцент действия', '#8b442d'], 'heading' => ['Заголовки', '#241b16'], 'text' => ['Текст', '#493b32']] as $key => [$label, $color]): ?>
            <label class="design-tweaker__color" for="tweaker-color-<?= e($key) ?>"><input id="tweaker-color-<?= e($key) ?>" type="color" name="color-<?= e($key) ?>" value="<?= e($color) ?>"><span><?= e($label) ?><output class="design-tweaker__hex" data-tweaker-value="color-<?= e($key) ?>"><?= e(strtoupper($color)) ?></output></span></label>
        <?php endforeach; ?>
        </div></fieldset>
        <fieldset class="design-tweaker__group"><legend>Форма и ритм</legend>
            <label class="design-tweaker__field" for="tweaker-radius">Скругления<select id="tweaker-radius" name="radius"><option value="original">Мягкие (текущие)</option><option value="square">Прямые</option><option value="round">Округлые</option></select></label>
            <label class="design-tweaker__field" for="tweaker-density">Плотность (отступы секций) <output data-tweaker-value="density"></output><input id="tweaker-density" name="density" type="range" min="0.7" max="1.3" step="0.05" value="1"></label>
            <label class="design-tweaker__field" for="tweaker-width">Ширина контейнера <output data-tweaker-value="width"></output><input id="tweaker-width" name="width" type="range" min="960" max="1440" step="20" value="1200"></label>
        </fieldset>
        <fieldset class="design-tweaker__group"><legend>Атмосфера</legend>
            <label class="design-tweaker__check" for="tweaker-noise"><input id="tweaker-noise" name="noise" type="checkbox">Шумовая фактура</label>
            <label class="design-tweaker__field" for="tweaker-opacity">Прозрачность фактуры <output data-tweaker-value="opacity"></output><input id="tweaker-opacity" name="opacity" type="range" min="0" max="10" step="1" value="3"></label>
            <label class="design-tweaker__check" for="tweaker-motion"><input id="tweaker-motion" name="motion" type="checkbox" checked>Анимации</label>
        </fieldset>
    </form>
    <footer class="design-tweaker__footer"><button type="button" class="design-tweaker__button design-tweaker__button--primary" data-tweaker-copy>Скопировать CSS</button><button type="button" class="design-tweaker__button" data-tweaker-export>Экспорт</button><button type="button" class="design-tweaker__button" data-tweaker-import>Импорт</button><button type="button" class="design-tweaker__button" data-tweaker-reset>Сбросить</button><input type="file" accept=".json,application/json" aria-label="Импорт настроек твикера" data-tweaker-file hidden></footer>
</aside>
