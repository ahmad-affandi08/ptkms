<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    use Audited;

    protected $guarded = [];

    public function leaveRequestsExist(): bool
    {
        return LeaveRequest::where('leave_type_id', $this->id)->exists();
    }

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'uses_balance' => 'boolean', 'counts_calendar_days' => 'boolean', 'is_active' => 'boolean', 'max_days' => 'float'];
    }

    /**
     * @param  Builder<LeaveType>  $query
     * @return Builder<LeaveType>
     */
    public function scopeForGender(Builder $query, ?string $gender): Builder
    {
        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('gender')->orWhere('gender', $gender))->orderBy('sort');
    }
}
