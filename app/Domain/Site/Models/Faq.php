<?php

namespace App\Domain\Site\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasLocalized;
use App\Models\Concerns\Listable;
use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    use Audited;
    use HasLocalized, Listable;

    protected $guarded = [];

    /** @var list<string> */
    protected array $localized = ['question', 'answer'];

    /** @return array<string, mixed> */
    public function toPublic(): array
    {
        return ['question' => $this->tr('question'), 'answer' => $this->tr('answer')];
    }
}
