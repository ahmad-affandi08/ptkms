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
            'urls' => ['submit' => route('admin.sales.settings.update')],
        ]);
    }

    public function update(SalesSettingsRequest $request): RedirectResponse
    {
        Setting::put(array_merge(Setting::get('sales'), $request->validated()), 'sales');

        return back()->with('success', 'Aturan tersimpan');
    }
}
