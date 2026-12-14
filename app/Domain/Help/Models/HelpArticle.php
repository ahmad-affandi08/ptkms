<?php

namespace App\Domain\Help\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu artikel panduan. Dipakai aplikasi HP dan back office; siapa yang melihat ditentukan HelpLibrary.
 *
 * @property string $slug
 * @property string $title
 * @property string|null $summary
 * @property string $category
 * @property string $platform
 * @property list<string>|null $permissions
 * @property bool $needs_employee
 * @property list<string> $steps
 * @property string|null $tip
 * @property list<string>|null $pages
 * @property bool $starter
 * @property bool $common
 * @property bool $problem
 * @property CarbonInterface|null $announced_on
 * @property bool $is_published
 * @property int $sort
 */
class HelpArticle extends Model
{
    use Audited;

    public const CATEGORIES = [
        'mulai' => 'Mulai', 'absen' => 'Absen', 'pengajuan' => 'Cuti dan pengajuan', 'gaji' => 'Slip dan gaji', 'servis' => 'Servis', 'persetujuan' => 'Persetujuan',
        'gudang' => 'Stok dan gudang', 'penjualan' => 'Penjualan', 'pembelian' => 'Pembelian', 'akuntansi' => 'Akuntansi', 'sdm' => 'SDM', 'sistem' => 'Sistem',
    ];

    public const PLATFORMS = ['mobile' => 'Aplikasi HP', 'desktop' => 'Back office', 'both' => 'Keduanya'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'permissions' => 'array', 'steps' => 'array', 'pages' => 'array', 'needs_employee' => 'boolean', 'starter' => 'boolean', 'common' => 'boolean',
            'problem' => 'boolean', 'announced_on' => 'date', 'is_published' => 'boolean', 'sort' => 'integer',
        ];
    }

    /** @return HasMany<HelpFeedback, $this> */
    public function feedback(): HasMany
    {
        return $this->hasMany(HelpFeedback::class);
    }
}
