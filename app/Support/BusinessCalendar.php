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
