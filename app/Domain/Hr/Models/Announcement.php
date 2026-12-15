<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use App\Support\Bell;
use App\Support\Biz;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Pengumuman perusahaan: ditulis SDM di back office, dibaca semua pengguna di aplikasi mobile (Beranda dan layar Pengumuman).
 * Teks biasa (tanpa HTML); baris baru dipertahankan di layar.
 *
 * @property CarbonInterface|null $expires_on
 */
class Announcement extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['pinned' => 'boolean', 'expires_on' => 'date'];
    }

    /**
     * Yang masih berlaku hari ini: belum lewat tanggal berakhir. Yang disematkan di atas, lalu yang terbaru.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', Biz::today()))
            ->orderByDesc('pinned')->orderByDesc('id');
    }

    /** Beri tahu semua pengguna aktif lewat lonceng dan notifikasi push (sekali, saat pengumuman dibuat). */
    public function announce(): void
    {
        $text = Str::limit(trim(preg_replace('/\s+/', ' ', $this->body) ?? ''), 140);
        $to = route('admin.mobile.pengumuman', absolute: false);
        User::where('is_active', true)->where('id', '!=', $this->created_by)->each(
            fn (User $u) => Bell::send($u, "Pengumuman: {$this->title}", $text, route('admin.mobile.pengumuman'), 'Baca', $to),
        );
    }
}
