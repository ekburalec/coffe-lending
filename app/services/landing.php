<?php
declare(strict_types=1);

function rubles(int $amount): string
{
    return number_format($amount, 0, '.', ' ') . ' ₽';
}

function deliveryDescription(array $delivery): string
{
    $parts = [];
    if (!empty($delivery['pickup_enabled'])) $parts[] = 'Самовывоз без доплаты';
    if (!empty($delivery['delivery_enabled'])) {
        $parts[] = $delivery['zone'] . '. Доставка ' . rubles((int) $delivery['fee'])
            . ', бесплатно от ' . rubles((int) $delivery['threshold']);
    }
    return implode('. ', $parts) . '.';
}

function activeAnnouncements(?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now', new DateTimeZone(appConfig('timezone')));
    $minute = $now->setTimezone(new DateTimeZone(appConfig('timezone')))->format('Y-m-d\TH:i');
    return array_values(array_filter(listRecords('announcements', true), fn (array $row): bool =>
        (empty($row['starts']) || $row['starts'] <= $minute) && (empty($row['ends']) || $row['ends'] >= $minute)));
}

function landingFaq(array $delivery, array $hours): array
{
    $faq = listRecords('faq', true);
    foreach ($faq as &$row) $row['answer'] = faqAnswer($row, $delivery, $hours);
    unset($row);
    return $faq;
}

function faqAnswer(array $row, array $delivery, array $hours): string
{
    $answer = match ($row['mode'] ?? 'manual') {
        'hours' => $hours['weekly'] . '. ' . $hours['today'] . '.',
        'delivery' => deliveryDescription($delivery),
        'timing' => (!empty($delivery['pickup_enabled']) ? 'Самовывоз: ' . $delivery['pickup_time'] . '. ' : '')
            . (!empty($delivery['delivery_enabled']) ? 'Доставка: ' . $delivery['delivery_time'] . '. ' : '')
            . 'В рабочие часы. Время ориентировочное. Оформите заказ на сайте; состав и время подтвердит менеджер.',
        default => $row['answer'],
    };
    if (($row['mode'] ?? 'manual') !== 'manual' && !empty($row['prefix'])) $answer = $row['prefix'] . ' ' . $answer;
    return $answer;
}

function landingData(): array
{
    $contacts = getSettings('contacts');
    $socialValues = socialSettings($contacts);
    $socialLinks = [];
    foreach (socialNetworkDefaults() as $key => $network) {
        if (empty($socialValues[$key . '_visible'])) continue;
        $url = $socialValues[$key . '_url'];
        $socialLinks[] = ['name' => $socialValues[$key . '_name'], 'icon' => assetUrl('assets/icons/social.svg') . '#social-' . $key, 'url' => $url ?: '#contacts', 'placeholder' => $url === ''];
    }
    $delivery = getSettings('delivery');
    $hours = openingHours();
    $orderAvailability = orderAvailability();
    $products = [];
    $categories = [];
    $categoryCovers = [
        'coffee' => 'assets/img/catalog/coffee-v1.webp',
        'tea' => 'assets/img/catalog/tea-v1.webp',
        'desserts' => 'assets/img/catalog/desserts-v1.webp',
        'beans' => 'assets/img/catalog/beans-v1.webp',
    ];
    foreach (listRecords('categories', true) as $category) {
        if ($category['id'] === 'merch') continue;
        $category['products'] = array_values(array_filter(listRecords('products', true), fn (array $product): bool => $product['category'] === $category['id']));
        foreach ($category['products'] as &$product) {
            $product['show_portion'] = !str_contains($product['name'], $product['portion']);
            $product['short_ingredients'] = mb_strlen($product['ingredients'], 'UTF-8') <= 80 && substr_count($product['ingredients'], ',') <= 2;
        }
        unset($product);
        $illustrated = array_values(array_filter($category['products'], fn ($product) => !str_contains($product['image'], '/placeholders/')));
        $category['display_image'] = $illustrated[0] ?? $category['products'][0] ?? null;
        $category['cover_image'] = isset($categoryCovers[$category['id']])
            ? ['image' => $categoryCovers[$category['id']], 'width' => 768, 'height' => 512]
            : ($category['display_image'] ? ['image' => $category['display_image']['image'], 'width' => 480, 'height' => 360] : null);
        foreach ($category['products'] as $product) $products[] = $product;
        $categories[] = $category;
    }
    $reviews = listRecords('reviews', true);
    $faq = landingFaq($delivery, $hours);
    $targets = ['#welcome', '#menu', '#space', '#delivery', '#location', '#reviews', '#contacts'];
    if ($faq) $targets[] = '#faq';
    foreach ($categories as $category) $targets[] = '#' . $category['id'];
    $navigation = array_values(array_filter(listRecords('navigation', true), fn (array $row): bool => in_array($row['target'], $targets, true)));
    $contentRecords = visualContentRecords();
    $copyHtml = array_map('visualRecordHtml', $contentRecords);
    $copy = array_map('visualPlainText', $copyHtml);
    $images = array_column(listRecords('images'), null, 'id');
    $address = $contacts['city'] . ', ' . $contacts['street'];
    $demoAddress = $contacts['city'] === 'Екатеринбург' && $contacts['street'] === 'ул. Кофейная, 12';
    $map = ['address' => $address, 'overview' => $demoAddress, 'embed' => 'https://yandex.ru/map-widget/v1/?mode=search&text=' . rawurlencode($demoAddress ? $contacts['city'] : $address),
        'link' => $contacts['map_url'] ?: 'https://yandex.ru/maps/?text=' . rawurlencode($address)];
    $announcements = array_column(activeAnnouncements(), 'text');
    array_unshift($announcements, $hours['special'] ? $hours['today'] : $hours['weekly']);
    $announcements[] = deliveryDescription($delivery);
    $rating = getSettings('rating');
    $visualPreview = false;
    return compact('contacts', 'delivery', 'hours', 'products', 'categories', 'navigation', 'copy', 'copyHtml', 'images', 'faq', 'announcements', 'reviews', 'rating', 'map', 'socialLinks', 'visualPreview', 'orderAvailability');
}
