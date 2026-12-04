<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface $effective_date
 * @property CarbonInterface|null $expires_on
 */
class LeaveBalance extends Model
{
    use Audited;

    public const KINDS = ['grant' => 'Hak cuti', 'usage' => 'Pemakaian', 'adjustment' => 'Penyesuaian'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['days' => 'float', 'effective_date' => 'date', 'expires_on' => 'date'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
