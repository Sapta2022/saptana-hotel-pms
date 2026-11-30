<?php

namespace App\Support;

use App\Models\Hotel;

/**
 * Holds the hotel the current request (or console job) works for.
 * Every hotel-owned model is filtered by this id, so one hotel never sees another's data.
 */
class Tenant
{
    private static ?int $id = null;

    private static ?Hotel $hotel = null;

    public static function set(?int $id): void
    {
        self::$id = $id;
        self::$hotel = null;
    }

    public static function reset(): void
    {
        self::set(null);
    }

    public static function id(): ?int
    {
        return self::$id;
    }

    public static function hotel(): ?Hotel
    {
        if (self::$id && (! self::$hotel || self::$hotel->id !== self::$id)) {
            self::$hotel = Hotel::query()->find(self::$id);
        }

        return self::$hotel;
    }

    /** Run a callback as a given hotel, then restore the previous one. */
    public static function as(int $hotelId, callable $callback): mixed
    {
        $previous = self::$id;
        self::set($hotelId);
        try {
            return $callback();
        } finally {
            self::set($previous);
        }
    }

    /** Run a callback once for every active hotel (used by nightly jobs). */
    public static function eachHotel(callable $callback): void
    {
        foreach (Hotel::query()->where('active', true)->get() as $hotel) {
            self::as($hotel->id, fn () => $callback($hotel));
        }
    }
}
