<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EnamadSetting extends Model
{
    protected $fillable = ['code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function current(): self
    {
        return static::query()->first() ?? new static(['is_active' => false]);
    }
}