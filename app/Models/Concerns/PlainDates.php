<?php

namespace App\Models\Concerns;

use DateTimeInterface;

/**
 * Columns cast as 'date:Y-m-d' are stored as plain dates even when a Carbon object is assigned.
 * Without this, Laravel writes "2026-12-05 00:00:00", which breaks equality checks on some databases.
 */
trait PlainDates
{
    public function setAttribute($key, $value)
    {
        $cast = $this->getCasts()[$key] ?? null;
        if ($value instanceof DateTimeInterface && is_string($cast) && str_starts_with($cast, 'date:')) {
            $value = $value->format('Y-m-d');
        }

        return parent::setAttribute($key, $value);
    }
}
