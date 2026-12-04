<?php

namespace App\Domain\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceVoucherLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = ['create' => 'Dibuat', 'upload' => 'Unggah QR', 'submit' => 'Diajukan', 'approve' => 'Disetujui', 'reject' => 'Ditolak', 'sign' => 'Ditandatangani'];

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
