<?php

namespace App\Domain\Site\Http\Controllers;

use App\Domain\Inventory\Models\Item;
use App\Domain\Site\Http\Controllers\Concerns\SyncsImages;
use App\Domain\Site\Http\Requests\ItemWebsiteRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;

/** Bagian "Tampil di website" pada barang (katalog publik); data stok dan harga tetap di ItemController. */
class ItemWebsiteController extends Controller
{
    use SyncsImages;

    public function update(ItemWebsiteRequest $request, Item $item): RedirectResponse
    {
        $data = $request->validated();
        $item->fill([
            ...Arr::except($data, ['images', 'keep_images']),
            'specs' => array_values((array) ($data['specs'] ?? [])),
            'sort' => (int) ($data['sort'] ?? 0),
        ])->save();
        $this->syncImages($item, $request, 20);

        return back()->with('success', 'Tampilan di website disimpan.');
    }
}
