<?php

namespace App\Domain\Help\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Jawaban "apakah ini membantu?" satu pengguna untuk satu artikel.
 *
 * @property bool $helpful
 */
class HelpFeedback extends Model
{
    protected $table = 'help_feedback';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['helpful' => 'boolean'];
    }
}
