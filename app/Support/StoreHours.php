<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class StoreHours
{
    /**
     * Evaluate a store's operating_hours JSON in Africa/Lagos time.
     *
     * @param  array<string, mixed>|null  $operatingHours
     * @return array{hasHours: bool, isOpenNow: bool, statusLabel: string|null}
     */
    public static function status(?array $operatingHours, ?CarbonInterface $now = null): array
    {
        if (! is_array($operatingHours) || $operatingHours === []) {
            return [
                'hasHours' => false,
                'isOpenNow' => false,
                'statusLabel' => null,
            ];
        }

        // Normalize keys to lowercase weekday names (supports both 'Monday' and 'monday')
        $normalized = [];
        $hasAnyOpenDay = false;
        foreach ($operatingHours as $day => $config) {
            if (! is_array($config)) {
                continue;
            }
            $key = strtolower(trim((string) $day));
            $open = filter_var($config['open'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $start = trim((string) ($config['start'] ?? ''));
            $end = trim((string) ($config['end'] ?? ''));
            if ($open && $start !== '' && $end !== '') {
                $hasAnyOpenDay = true;
            }
            $normalized[$key] = [
                'open' => $open,
                'start' => $start,
                'end' => $end,
            ];
        }

        if (! $hasAnyOpenDay) {
            return [
                'hasHours' => false,
                'isOpenNow' => false,
                'statusLabel' => null,
            ];
        }

        $current = ($now ? Carbon::instance($now) : now())->copy()->timezone('Africa/Lagos');
        $todayKey = strtolower($current->format('l'));
        $today = $normalized[$todayKey] ?? null;

        if ($today && $today['open'] && $today['start'] !== '' && $today['end'] !== '') {
            $startTime = self::parseDayTime($current, $today['start']);
            $endTime = self::parseDayTime($current, $today['end']);

            if ($startTime && $endTime) {
                // Support overnight schedules where end <= start (e.g. 18:00 - 02:00)
                if ($endTime->lessThanOrEqualTo($startTime)) {
                    $endTime->addDay();
                }

                if ($current->betweenIncluded($startTime, $endTime)) {
                    return [
                        'hasHours' => true,
                        'isOpenNow' => true,
                        'statusLabel' => 'Open now · Closes ' . $endTime->format('g:i A'),
                    ];
                }

                if ($current->lessThan($startTime)) {
                    return [
                        'hasHours' => true,
                        'isOpenNow' => false,
                        'statusLabel' => 'Closed · Opens ' . $startTime->format('g:i A'),
                    ];
                }
            }
        }

        return [
            'hasHours' => true,
            'isOpenNow' => false,
            'statusLabel' => 'Closed now',
        ];
    }

    private static function parseDayTime(Carbon $day, string $hhmm): ?Carbon
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', $hhmm, $matches)) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            return null;
        }

        return $day->copy()->setTime($hour, $minute, 0);
    }
}
