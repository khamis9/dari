<?php

namespace App\Enums;

use App\Support\Options;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** How often a service is done. One-time and on-request ones have no schedule. */
enum ServiceFrequency: string
{
    case OneTime = 'one_time';
    case Weekly = 'weekly';
    case TwiceMonthly = 'twice_monthly';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';
    case OnRequest = 'on_request';

    /** $variant: the wording of this place, shown until an admin renames it. */
    public function label(?string $variant = null): string
    {
        return Options::label(OptionList::ServiceFrequency, $this->value, match ($this) {
            self::OneTime => __('One-time'),
            self::Weekly => __('Weekly'),
            self::TwiceMonthly => __('Twice a month'),
            self::Monthly => __('Monthly'),
            self::Quarterly => __('Quarterly'),
            self::Yearly => __('Yearly'),
            self::OnRequest => __('On request'),
        }, $variant);
    }

    /** Has dates of its own: the next one follows from the last. */
    public function isScheduled(): bool
    {
        return ! in_array($this, [self::OneTime, self::OnRequest], true);
    }

    /**
     * The first date of the schedule that starts on $anchor falling after $after; null without a schedule.
     * Always counted from the anchor: monthly from 31 January gives 28 February, then 31 March.
     */
    public function nextDate(CarbonInterface $anchor, CarbonInterface $after): ?CarbonImmutable
    {
        if (! $this->isScheduled()) {
            return null;
        }

        $anchor = CarbonImmutable::parse($anchor->toDateString());
        $after = CarbonImmutable::parse($after->toDateString());

        for ($k = 0; ($date = $this->occurrence($anchor, $k))->lte($after); $k++);

        return $date;
    }

    /** The schedule's date number $k, 0 being the anchor itself. */
    private function occurrence(CarbonImmutable $anchor, int $k): CarbonImmutable
    {
        return match ($this) {
            self::Weekly => $anchor->addWeeks($k),
            self::Monthly => $anchor->addMonthsNoOverflow($k),
            self::Quarterly => $anchor->addMonthsNoOverflow(3 * $k),
            self::Yearly => $anchor->addYearsNoOverflow($k),
            self::TwiceMonthly => $this->twiceMonthly($anchor, $k),
            default => $anchor,
        };
    }

    /** The anchor's day of each month, and the day 15 days apart: 5 and 20, 15 and 30 (28 in February), 31 and 16. */
    private function twiceMonthly(CarbonImmutable $anchor, int $k): CarbonImmutable
    {
        $first = $anchor->addMonthsNoOverflow(intdiv($k, 2));

        if ($k % 2 === 0) {
            return $first;
        }

        return $anchor->day <= 15
            ? $first->day(min($anchor->day + 15, $first->daysInMonth))
            : $first->startOfMonth()->addMonth()->day($anchor->day - 15);
    }
}
