<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MapPlace extends Model
{
    protected $connection = 'mysql';

    protected $table = 'map_places';

    protected $fillable = [
        'place_name',
        'normalized_name',
        'latitude',
        'longitude',
        'google_place_id',
        'source',
        'attribution',
        'attribution_url',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
