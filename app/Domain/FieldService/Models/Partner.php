<?php

namespace App\Domain\FieldService\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\Listable;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;

/** Master merek/prinsipal: dipakai barang dan logo prinsipal di situs. (Klien situs ada di Pelanggan.) */
class Partner extends Model implements HasMedia
{
    use Audited;
    use HasImages, Listable;

    public const TYPES = ['brand' => 'Brand / Prinsipal'];

    protected $guarded = [];

    /** @return array<string, mixed> */
    public function toPublic(): array
    {
        return ['name' => $this->name, 'url' => $this->url, 'logo' => $this->cover()];
    }
}
