<?php

namespace App\Domain\Site\Models;

use App\Domain\Inventory\Models\Item;
use App\Models\Concerns\Audited;
use App\Models\Concerns\AutoFills;
use App\Models\Concerns\HasLocalized;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductCategory extends Model
{
    use Audited;
    use AutoFills, HasLocalized;

    public const SLUG_FROM = 'name';

    protected $guarded = [];

    /** @var list<string> */
    protected array $localized = ['name'];

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /** @return array<string, mixed> */
    public function toPublic(): array
    {
        return ['slug' => $this->slug, 'name' => $this->tr('name')];
    }
}
