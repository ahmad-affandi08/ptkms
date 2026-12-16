<?php

namespace App\Domain\Site\Models;

use App\Domain\Inventory\Models\Item;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inquiry extends Model
{
    use Audited;

    public const STATUSES = ['new' => 'Baru', 'in_progress' => 'Diproses', 'done' => 'Selesai'];

    public const TOPICS = ['quotation' => 'Permintaan penawaran', 'service' => 'Servis / perbaikan', 'consultation' => 'Konsultasi', 'other' => 'Lainnya'];

    protected $fillable = ['item_id', 'name', 'institution', 'email', 'phone', 'topic', 'message', 'status', 'notes', 'ip'];

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
