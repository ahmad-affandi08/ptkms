<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Domain\Purchasing\Support\PurchaseSettings;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Aturan Pembelian: batas persetujuan pesanan, toleransi selisih harga tagihan, dan syarat bawaan. */
class PurchaseSettingsController extends Controller
{
    public function edit(): Response
    {
        $settings = array_merge(PurchaseSettings::DEFAULTS, Setting::get('purchasing'));

        return Inertia::render('admin/purchasing/settings', [
            'settings' => ['po_approval_threshold' => (float) $settings['po_approval_threshold'], 'bill_tolerance_pct' => (float) $settings['bill_tolerance_pct'], 'terms' => (string) ($settings['terms'] ?? '')],
            'urls' => ['update' => route('admin.purchasing.settings.update')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'po_approval_threshold' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'bill_tolerance_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ], [], ['po_approval_threshold' => 'batas persetujuan', 'bill_tolerance_pct' => 'toleransi selisih harga', 'terms' => 'syarat pembelian']);

        Setting::put([...$data, 'terms' => $data['terms'] ?? ''], 'purchasing');

        return back()->with('success', 'Aturan tersimpan.');
    }
}
