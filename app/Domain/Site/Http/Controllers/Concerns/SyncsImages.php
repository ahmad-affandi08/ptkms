<?php

namespace App\Domain\Site\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

trait SyncsImages
{
    /** Hapus foto yang tidak dipertahankan, tambah unggahan baru, lalu urutkan sesuai `keep_images`. Bila $max = 1, foto baru menggantikan yang lama. */
    protected function syncImages(HasMedia $model, Request $request, int $max): void
    {
        $own = $model->getMedia('images');
        $new = array_values(array_filter((array) $request->file('images')));
        $replace = $max === 1 && $new !== [];
        $new = $replace ? [end($new)] : $new;
        $keep = $replace ? [] : array_values(array_intersect(array_map('intval', (array) $request->input('keep_images', [])), $own->pluck('id')->all()));

        $own->each(fn (Media $m) => in_array($m->id, $keep, true) || $m->delete());
        $added = array_map(fn ($file) => $model->addMedia($file)->toMediaCollection('images')->id, $new);

        Media::setNewOrder([...$keep, ...$added]);
    }
}
