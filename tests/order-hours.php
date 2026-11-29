<?php
declare(strict_types=1);
if (!getenv('APP_DATA_DIR')) throw new RuntimeException('Use an isolated APP_DATA_DIR');
require dirname(__DIR__) . '/app/core/bootstrap.php';
function checkHours(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
saveSettings('orders', array_merge(getSettings('orders'), ['enabled' => 1, 'local_demo' => 0, 'cutoff' => 0]));
foreach (listRecords('hours') as $row) {
    $row['opens'] = '08:00'; $row['closes'] = '00:00'; $row['closed'] = 0;
    saveRecord('hours', $row['id'], $row);
}
foreach (['2026-11-29 22:00:00', '2026-11-29 23:59:59', '2026-11-30 08:00:00'] as $time) {
    checkHours(orderAvailability(new DateTimeImmutable($time))['available'], 'Must accept at ' . $time);
}
foreach (['2026-11-30 00:00:00', '2026-11-30 07:59:59'] as $time) {
    checkHours(!orderAvailability(new DateTimeImmutable($time))['available'], 'Must close at ' . $time);
}
checkHours(orderAvailability(new DateTimeImmutable('2026-11-29 23:59:59'))['refresh_after'] === 1000, 'Refresh at midnight');
checkHours(orderAvailability(new DateTimeImmutable('2026-11-30 07:59:59'))['refresh_after'] === 1000, 'Refresh at opening');
saveRecord('exceptions', 'midnight-test', ['id' => 'midnight-test', 'date' => '2026-11-30', 'opens' => '08:00', 'closes' => '00:00', 'closed' => 1, 'visible' => 1, 'sort_order' => 0, 'note' => 'Test']);
checkHours(!orderAvailability(new DateTimeImmutable('2026-11-30 12:00:00'))['available'], 'Special closed day');
$settings = getSettings('orders'); $settings['enabled'] = 0; $settings['pause_message'] = ''; saveSettings('orders', $settings);
checkHours(!orderAvailability(new DateTimeImmutable('2026-11-29 12:00:00'))['available'], 'Manual pause');
echo "PASS: 22:00/open/23:59:59, midnight/early morning closed, boundary refresh, exceptions, pause\n";
