<?php

namespace App\Google;

/** The dates a report covers, from the caller's start_date and end_date, or a number of days. */
class DateRange
{
    private const MAX_DAYS = 480;

    /**
     * @param  callable(int): array{0: string, 1: string}  $latest  the last N days, as the API in question counts them
     * @return array{start: string, end: string}
     */
    public static function resolve(array $args, int $defaultDays, callable $latest): array
    {
        $start = (string) ($args['start_date'] ?? '');
        $end = (string) ($args['end_date'] ?? '');

        if ($start !== '' || $end !== '') {
            if ($start === '' || $end === '') {
                throw new GoogleError('Give both start_date and end_date, or neither.');
            }
            foreach (['start_date' => $start, 'end_date' => $end] as $name => $date) {
                if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                    throw new GoogleError("$name must be a real date written YYYY-MM-DD.");
                }
            }
            if ($start > $end) {
                throw new GoogleError('start_date is after end_date.');
            }

            return compact('start', 'end');
        }

        $days = (int) ($args['days'] ?? $defaultDays);
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new GoogleError('days must be from 1 to ' . self::MAX_DAYS . '.');
        }
        [$start, $end] = $latest($days);

        return compact('start', 'end');
    }
}
