<?php

namespace App\Domain\Site\Models;

use App\Domain\Inventory\Models\Item;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;

class Inquiry extends Model
{
    use Audited { getActivitylogOptions as private auditedOptions; }

    public const STATUSES = ['new' => 'Baru', 'in_progress' => 'Diproses', 'done' => 'Selesai'];

    public const TOPICS = ['quotation' => 'Permintaan penawaran', 'service' => 'Servis / perbaikan', 'consultation' => 'Konsultasi', 'other' => 'Lainnya'];

    protected $fillable = ['item_id', 'name', 'institution', 'email', 'phone', 'topic', 'message', 'status', 'notes', 'ip'];

    /** Data pribadi pengunjung (isi pesan, kontak, alamat IP) tidak masuk log audit yang bisa dibaca banyak orang; hanya nama, instansi, keperluan, status, dan catatan staf. */
    public function getActivitylogOptions(): LogOptions
    {
        return $this->auditedOptions()->logExcept(['message', 'ip', 'email', 'phone', 'updated_at']);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
