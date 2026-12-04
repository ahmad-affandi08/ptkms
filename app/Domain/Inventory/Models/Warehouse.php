<?php

namespace App\Domain\Inventory\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $w) => $w->is_default && static::whereKeyNot($w->id)->where('is_default', true)->update(['is_default' => false]));
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first() ?? static::first();
    }
}
