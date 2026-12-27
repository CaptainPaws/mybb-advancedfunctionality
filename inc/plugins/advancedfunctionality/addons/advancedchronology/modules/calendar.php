<?php

if (!defined('IN_MYBB')) {
    die('No direct access');
}

/**
 * A saved calendar revision is immutable. The sort key uses fixed radices,
 * independent of the length of any month or the language of its label.
 */
function af_achron_date(string $value, array $calendar, bool $partial = false): ?array
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $pattern = $partial ? '/\A(-?[0-9]{1,6})(?:-([0-9]{1,2})(?:-([0-9]{1,3}))?)?\z/D'
        : '/\A(-?[0-9]{1,6})-([0-9]{1,2})-([0-9]{1,3})\z/D';
    if (!preg_match($pattern, $value, $parts)) {
        throw new DomainException('invalid_date');
    }

    $year = (int)$parts[1];
    $month = isset($parts[2]) ? (int)$parts[2] : null;
    $day = isset($parts[3]) ? (int)$parts[3] : null;
    $months = $calendar['months'];
    if (($month !== null && !isset($months[$month - 1]))
        || ($day !== null && ($day < 1 || $day > $months[$month - 1]['days']))) {
        throw new DomainException('invalid_date');
    }

    $first = $year * 100000 + ($month ?? 0) * 1000 + ($day ?? 0);
    $lastMonth = $month ?? count($months);
    $last = $year * 100000 + $lastMonth * 1000 + ($day ?? $months[$lastMonth - 1]['days']);
    return ['year' => $year, 'month' => $month, 'day' => $day, 'key' => $first, 'last_key' => $last];
}

function af_achron_date_range(string $startValue, string $endValue, array $calendar, bool $required, bool $partial = false): array
{
    $start = af_achron_date($startValue, $calendar, $partial);
    $end = af_achron_date($endValue, $calendar, $partial);
    if (($required && $start === null) || ($end !== null && ($start === null || $end['last_key'] < $start['key']))) {
        throw new DomainException('invalid_date');
    }

    return ['start' => $start, 'end' => $end];
}

function af_achron_calendar_definition(string $era, array $months): array
{
    if (count($months) < 1 || count($months) > 32 || my_strlen($era) > 60) {
        throw new DomainException('invalid_calendar');
    }

    $definition = ['era' => trim($era), 'months' => []];
    foreach ($months as $month) {
        $name = trim((string)($month['name'] ?? ''));
        $days = filter_var($month['days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 366]]);
        if ($name === '' || my_strlen($name) > 60 || $days === false) {
            throw new DomainException('invalid_calendar');
        }

        $definition['months'][] = ['name' => $name, 'days' => $days];
    }

    return $definition;
}

function af_achron_default_calendar(): array
{
    return [
        'era' => '',
        'months' => array_map(
            static fn(int $number, int $days): array => ['name' => '', 'days' => $days, 'standard' => $number],
            range(1, 12),
            [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31]
        ),
    ];
}
