<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

final class ClinicTime
{
    public const TIMEZONE = 'Asia/Manila';

    public static function now(): Carbon
    {
        return Carbon::now(self::TIMEZONE);
    }

    public static function today(): Carbon
    {
        return self::now()->startOfDay();
    }

    public static function parseAppointment(string|DateTimeInterface $dateTime): Carbon
    {
        if ($dateTime instanceof DateTimeInterface) {
            return Carbon::instance($dateTime)->setTimezone(self::TIMEZONE);
        }

        return Carbon::parse($dateTime, self::TIMEZONE)->setTimezone(self::TIMEZONE);
    }

    public static function formatAppointment(string|DateTimeInterface $dateTime, string $format): string
    {
        return self::parseAppointment($dateTime)->format($format);
    }

    public static function whereBusinessDate(Builder $query, string $column, ?string $date = null): Builder
    {
        return $query->whereDate($column, $date ?? self::today()->toDateString());
    }

    public static function formatSystemTimestamp(DateTimeInterface|string $timestamp, string $format): string
    {
        $dateTime = $timestamp instanceof DateTimeInterface
            ? Carbon::instance($timestamp)
            : Carbon::parse($timestamp, 'UTC');

        return $dateTime->setTimezone(self::TIMEZONE)->format($format);
    }

    /**
     * @return array{start: string, end_exclusive: string}
     */
    public static function utcDateRangeForClinicDates(string $fromDate, string $toDate): array
    {
        return [
            'start' => self::parseAppointment($fromDate)
                ->startOfDay()
                ->setTimezone('UTC')
                ->toDateTimeString(),
            'end_exclusive' => self::parseAppointment($toDate)
                ->startOfDay()
                ->addDay()
                ->setTimezone('UTC')
                ->toDateTimeString(),
        ];
    }
}
