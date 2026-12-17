<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Inventory\Models\Item;
use App\Domain\Sales\Support\SalesSettings;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

abstract class SalesController extends Controller
{
    /** Filter yang sudah menyala saat daftar dibuka pertama kali (pilihan "Semua" mematikannya). */
    protected function defaultFilter(Request $request, string $name, string $value): void
    {
        $filters = (array) $request->query('filters', []);
        array_key_exists($name, $filters) || $request->query->set('filters', [...$filters, $name => $value]);
    }

    protected function abortUnless(bool $allowed): void
    {
        abort_unless($allowed, 403);
    }

    /**
     * Pilihan barang untuk baris penawaran dan pesanan; harga pokok hanya bagi yang boleh melihatnya.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function itemOptions(User $user): array
    {
        $ppn = (float) SalesSettings::get('ppn_rate');
        $showCost = $user->can('harga-beli.lihat');

        return Item::where('is_active', true)->with('brand')->orderBy('name')->get()->map(fn (Item $i) => [
            'value' => (string) $i->id, 'label' => $i->name, 'description' => trim(implode(' ', array_filter([$i->name, $i->brand?->name, $i->model]))), 'unit' => $i->unit,
            'price' => $i->sell_price, 'tax_rate' => $i->tax_exempt ? 0 : $ppn, 'cost' => $showCost ? $i->avg_cost : null,
        ])->values()->all();
    }
}
