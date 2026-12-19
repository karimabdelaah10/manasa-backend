<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $fillable = [
        'name_ar', 'name_en', 'iso2', 'phone_code', 'phone_length', 'currency_code', 'currency_name_ar',
        'currency_symbol', 'timezone', 'is_active', 'sort',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** an amount in this country's currency: 150 -> «150 ج.م», 12.5 -> «12.50 ج.م» */
    public function money(int|float|string|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }
        $n = (float) $amount;
        $text = fmod($n, 1.0) === 0.0 ? number_format($n, 0, '.', '') : number_format($n, 2, '.', '');

        return $text.' '.$this->currency_symbol;
    }
}
