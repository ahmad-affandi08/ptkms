<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Setiap perubahan (siapa, kapan, nilai lama dan baru) masuk ke log audit; kata sandi dan token tidak pernah ikut. */
trait Audited
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logExcept(['password', 'remember_token', 'updated_at'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
