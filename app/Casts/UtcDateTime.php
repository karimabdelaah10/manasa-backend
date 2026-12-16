<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Halaqa-related moments are stored as UTC wall time, whatever APP_TIMEZONE is
 * (it is Africa/Cairo, and the other tables keep their timestamps in it).
 * Reads give back a UTC Carbon; show it to a person with App\Support\Zone.
 * When you bind a moment in a query, pass `->utc()` so it is written the same way.
 */
class UtcDateTime implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::createFromFormat('Y-m-d H:i:s', $value, 'UTC');
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Carbon::parse($value)->utc()->format('Y-m-d H:i:s');
    }
}
