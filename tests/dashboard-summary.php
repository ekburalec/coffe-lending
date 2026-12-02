<?php
require dirname(__DIR__) . '/app/core/bootstrap.php';
$appDatabase = new PDO('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$appDatabase->exec('CREATE TABLE orders(status TEXT, total INTEGER, finished_at TEXT)');
$now = new DateTimeImmutable('2026-12-02 12:00:00', new DateTimeZone('Asia/Yekaterinburg'));
if (orderDashboardSummary($now)['week']['amount'] !== 0) throw new Exception('Empty data');
$query = $appDatabase->prepare('INSERT INTO orders VALUES(?,?,?)');
foreach ([['new',100,null],['processing',200,null],['delivered',300,'2026-12-02 00:00:00'],['collected',400,'2026-11-26 00:00:00'],['delivered',900,'2026-11-25 23:59:59'],['cancelled',500,'2026-12-02 11:00:00'],['delivered',800,'2026-12-03 00:00:00']] as $row) $query->execute($row);
$s = orderDashboardSummary($now);
if ($s['new']!==1 || $s['active']!==1 || $s['today']['amount']!==300 || $s['today']['completed']!==1 || $s['week']['amount']!==700 || $s['week']['completed']!==2 || $s['week']['cancelled']!==1) throw new Exception(json_encode($s));
echo 'PASS: counts, completed sums, cancellation, midnight and seven-day boundaries, empty data', PHP_EOL;
