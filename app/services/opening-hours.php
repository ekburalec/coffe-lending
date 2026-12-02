<?php
declare(strict_types=1);

function openingHours(?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now', new DateTimeZone(appConfig('timezone')));
    $now = $now->setTimezone(new DateTimeZone(appConfig('timezone')));
    $hours = listRecords('hours');
    $day = $now->format('N');
    $today = findRecord('hours', $day);
    $special = false;
    foreach (listRecords('exceptions', true) as $exception) {
        if ($exception['date'] === $now->format('Y-m-d')) {
            $today = $exception;
            $special = true;
            break;
        }
    }
    $groups = groupedOpeningHours($hours);
    $weekly = implode('; ', array_map(fn (array $group): string => $group['days'] . ' ' . $group['time'], $groups));
    $todayText = !$today || !empty($today['closed']) ? 'Сегодня закрыто' : 'Сегодня ' . $today['opens'] . '–' . $today['closes'];
    if ($special && !empty($today['note'])) $todayText .= '. ' . $today['note'];
    return ['weekly' => $weekly, 'today' => $todayText, 'special' => $special, 'rows' => $hours, 'groups' => $groups];
}

/** Объединяет только соседние дни с одинаковым режимом работы. */
function groupedOpeningHours(array $hours): array
{
    $labels = [1 => 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
    $groups = [];
    foreach ($hours as $row) {
        $day = (int) $row['id'];
        $time = !empty($row['closed']) ? 'Выходной' : $row['opens'] . '–' . $row['closes'];
        $last = array_key_last($groups);
        if ($last !== null && $groups[$last]['time'] === $time && $groups[$last]['end'] + 1 === $day) {
            $groups[$last]['end'] = $day;
        } else {
            $groups[] = ['start' => $day, 'end' => $day, 'time' => $time];
        }
    }
    foreach ($groups as &$group) {
        $group['days'] = $group['start'] === 1 && $group['end'] === 7 ? 'Ежедневно'
            : $labels[$group['start']] . ($group['start'] !== $group['end'] ? '–' . $labels[$group['end']] : '');
    }
    unset($group);
    return $groups;
}
