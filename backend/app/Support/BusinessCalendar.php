<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Business days in the warehouse time zone: Monday to Friday, minus configured holidays. */
final class BusinessCalendar
{
    public static function timezone(): string
    {
        return (string) Settings::get('store.timezone', 'America/Chicago');
    }

    /** A date picked in a form ("2026-12-31") as the first moment of that day at the store (returned in UTC). */
    public static function startOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::timezone())->startOfDay()->utc();
    }

    /** The last second of that day at the store (returned in UTC). */
    public static function endOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::timezone())->endOfDay()->utc();
    }

    /** The day a moment falls on at the store. */
    public static function local(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::timezone());
    }

    public static function isBusinessDay(CarbonInterface $day): bool
    {
        $local = CarbonImmutable::instance($day)->setTimezone(self::timezone());
        if ($local->isWeekend()) {
            return false;
        }

        /** @var list<string> $holidays */
        $holidays = (array) Settings::get('calendar.holidays', []);

        return ! in_array($local->toDateString(), $holidays, true);
    }

    /** End of the business day that is $days business days after $from (returned in UTC). */
    public static function endOfBusinessDayAfter(CarbonInterface $from, int $days): CarbonImmutable
    {
        $cursor = CarbonImmutable::instance($from)->setTimezone(self::timezone());
        $added = 0;
        while ($added < $days) {
            $cursor = $cursor->addDay();
            if (self::isBusinessDay($cursor)) {
                $added++;
            }
        }

        return $cursor->endOfDay()->utc();
    }

    /** The business day before the given moment, at the same local time (returned in UTC). */
    public static function previousBusinessDay(CarbonInterface $moment): CarbonImmutable
    {
        $cursor = CarbonImmutable::instance($moment)->setTimezone(self::timezone())->subDay();
        while (! self::isBusinessDay($cursor)) {
            $cursor = $cursor->subDay();
        }

        return $cursor->utc();
    }

    public static function nextBusinessDay(CarbonInterface $from): CarbonImmutable
    {
        $cursor = CarbonImmutable::instance($from)->setTimezone(self::timezone())->addDay();
        while (! self::isBusinessDay($cursor)) {
            $cursor = $cursor->addDay();
        }

        return $cursor->startOfDay()->utc();
    }
}
