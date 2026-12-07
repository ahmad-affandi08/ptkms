<?php

namespace App\Domain\Site\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\AutoFills;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\HasLocalized;
use App\Models\Concerns\LinksCustomer;
use App\Models\Concerns\Listable;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;

class Project extends Model implements HasMedia
{
    use Audited;
    use AutoFills, HasImages, HasLocalized, LinksCustomer, Listable;

    public const CUSTOMER_NAME_FIELD = 'client';

    public const SLUG_FROM = 'title';

    public const EXCERPT_FROM = 'body';

    protected $guarded = [];

    /** @var list<string> */
    protected array $localized = ['title', 'excerpt', 'body'];

    /** @return array<string, mixed> */
    public function toPublic(bool $full = false): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->tr('title'),
            'client' => $this->client,
            'location' => $this->location,
            'year' => $this->year,
            'excerpt' => $this->tr('excerpt'),
            'image' => $this->cover(),
            ...$full ? ['body' => $this->tr('body'), 'images' => $this->images()] : [],
        ];
    }
}
