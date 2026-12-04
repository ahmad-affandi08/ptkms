<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Domain\Payroll\Http\Requests\PayrollSettingsRequest;
use App\Domain\Payroll\Support\PayrollSettings;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Aturan penggajian yang boleh diperbarui perusahaan (tarif BPJS, batas upah, pembagi lembur, dst.). */
class PayrollSettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/payroll/settings/form', [
            'values' => PayrollSettings::all(),
            'updatedAt' => Setting::firstWhere('key', 'payroll')?->updated_at?->toIso8601String(),
            'urls' => ['update' => route('admin.payroll.settings.update')],
        ]);
    }

    public function update(PayrollSettingsRequest $request): RedirectResponse
    {
        // Tipe nilai mengikuti bawaannya (persen = desimal, batas upah/hari = bilangan bulat, saklar = boolean).
        $values = [];
        foreach (PayrollSettings::DEFAULTS as $key => $default) {
            $v = $request->validated($key);
            $values[$key] = match (true) {
                is_bool($default) => (bool) $v, is_int($default) => (int) $v, default => (float) $v,
            };
        }
        Setting::put($values, 'payroll');

        return back()->with('success', 'Aturan penggajian tersimpan. Berlaku untuk perhitungan berikutnya.');
    }
}
