<?php

namespace App\Domain\Inventory\Models;

use App\Domain\FieldService\Models\Partner;
use App\Domain\Site\Models\ProductCategory;
use App\Models\Concerns\Audited;
use App\Models\Concerns\AutoFills;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\HasLocalized;
use App\Models\Concerns\Listable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;

/**
 * Master tunggal barang: dipakai stok, penjualan, pembelian, dan (bila `is_published`) katalog di situs publik.
 *
 * @property CarbonInterface|null $registration_expires
 * @property array<string, string>|null $excerpt
 * @property array<string, string>|null $web_description
 * @property list<array{label: string, value: string}>|null $specs
 * @property array<string, array{title?: string, description?: string}>|null $seo
 */
class Item extends Model implements HasMedia
{
    use Audited;
    use AutoFills, HasImages, HasLocalized, Listable;

    public const SLUG_FROM = 'name';

    public const EXCERPT_FROM = 'web_description';

    public const KINDS = ['equipment' => 'Alat kesehatan', 'spare_part' => 'Suku cadang', 'consumable' => 'Habis pakai', 'service' => 'Jasa / layanan (tanpa stok)', 'software' => 'Software (tanpa stok)'];

    /** Jenis yang tidak punya stok fisik. */
    public const NON_STOCK = ['service', 'software'];

    public const TRACKING = ['none' => 'Tanpa pelacakan', 'serial' => 'Nomor seri', 'batch' => 'Nomor batch + kedaluwarsa'];

    protected $guarded = [];

    /** @var list<string> */
    protected array $localized = ['excerpt', 'web_description', 'seo'];

    protected function casts(): array
    {
        return ['sell_price' => 'float', 'avg_cost' => 'float', 'min_stock' => 'float', 'tax_exempt' => 'boolean', 'is_active' => 'boolean', 'registration_expires' => 'date', 'specs' => 'array', 'is_featured' => 'boolean'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'brand_id');
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /**
     * Barang yang tampil di katalog situs publik.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOnSite(Builder $query): Builder
    {
        // Jasa dijual lewat halaman Layanan, bukan katalog produk.
        return $query->visible()->where('is_active', true)->where('kind', '!=', 'service');
    }

    /** @return array<string, mixed> */
    public function toPublic(bool $full = false): array
    {
        return [
            'slug' => $this->slug,
            'type' => $this->kind === 'software' ? 'software' : 'device',
            'name' => $this->name,
            'model' => $this->model,
            'excerpt' => $this->tr('excerpt'),
            'category' => $this->category?->toPublic(),
            'brand' => $this->brand?->name,
            'image' => $this->cover(),
            ...$full ? [
                'description' => $this->tr('web_description'),
                'akl_number' => $this->registration_no,
                'specs' => $this->specs ?? [],
                'images' => $this->images(),
                'tokopedia_url' => $this->tokopedia_url,
                'shopee_url' => $this->shopee_url,
                'demo_url' => $this->demo_url,
            ] : [],
        ];
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return HasMany<StockBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    /** @return HasMany<StockSerial, $this> */
    public function serials(): HasMany
    {
        return $this->hasMany(StockSerial::class);
    }

    public function tracksStock(): bool
    {
        return ! in_array($this->kind, self::NON_STOCK, true);
    }

    public function onHand(?int $warehouseId = null, ?int $batchId = null): float
    {
        return (float) $this->movements()->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->when($batchId, fn ($q) => $q->where('batch_id', $batchId))->sum('qty');
    }
}
