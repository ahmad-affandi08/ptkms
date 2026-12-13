<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Sales\Models\DeliveryOrder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Beranda Gudang: tiga pintu (penerimaan, pengiriman, cek stok) dengan hitungan dan pencarian cepat. */
class GudangController extends GudangBase
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stock = $user->canAny(['stok.lihat', 'stok.kelola']);
        $delivery = $user->canAny(['pengiriman.kelola', 'stok.lihat']);

        return Inertia::render('admin/m/gudang/index', [
            'doors' => [
                'terima' => $stock ? ['count' => StockReceipt::where('status', 'draft')->count(), 'url' => route('admin.mobile.gudang.terima.index')] : null,
                'kirim' => $delivery ? ['count' => DeliveryOrder::visibleTo($user)->where('status', 'draft')->count(), 'url' => route('admin.mobile.gudang.kirim.index')] : null,
                'stok' => $stock ? ['low' => GudangFeed::lowStock()->count(), 'url' => route('admin.mobile.gudang.stok.index')] : null,
            ],
            'search_url' => $stock ? route('admin.mobile.gudang.stok.index') : null,
        ]);
    }
}
