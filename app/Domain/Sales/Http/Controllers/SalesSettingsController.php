<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Sales\Http\Requests\SalesSettingsRequest;
use App\Domain\Sales\Support\SalesSettings;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SalesSettingsController extends SalesController
{
    public function edit(): Response
    {
        return Inertia::render('admin/sales/settings/form', [
            'settings' => array_merge(SalesSettings::DEFAULTS, Setting::get('sales')),
            'tax_serial' => SalesSettings::taxSerial(),
            'urls' => ['submit' => route('admin.sales.settings.update')],
        ]);
    }

    public function update(SalesSettingsRequest $request): RedirectResponse
    {
        $old = Setting::get('sales');
        $new = array_merge($old, $request->validated());
        // Penunjuk ikut awal rentang bila awalan/nomor awal diganti (rentang baru); memperpanjang nomor akhir saja tidak menggesernya.
        $moved = ($old['tax_serial_prefix'] ?? null) !== ($new['tax_serial_prefix'] ?? null) || (int) ($old['tax_serial_start'] ?? 0) !== (int) ($new['tax_serial_start'] ?? 0);
        $new['tax_serial_next'] = $moved ? ($new['tax_serial_start'] ?? null) : ($old['tax_serial_next'] ?? $new['tax_serial_start'] ?? null);
        Setting::put($new, 'sales');

        return back()->with('success', 'Aturan tersimpan');
    }
}
