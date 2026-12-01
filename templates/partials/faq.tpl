<div class="faq__list">
<?php foreach ($faq as $item): ?><details class="faq__item" data-faq-item <?= visualManagedAttributes('faq', $visualPreview, $item['id']) ?>><summary class="faq__question"><?= e($item['question']) ?></summary><div class="faq__content" data-faq-content><p class="faq__answer"><?= e($item['answer']) ?></p></div></details><?php endforeach; ?>
</div>
