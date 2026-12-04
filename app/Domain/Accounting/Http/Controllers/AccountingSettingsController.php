<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Http\Requests\AccountingSettingsRequest;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Accounting\Support\Chart;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Aturan akuntansi: periode (mulai dicatat, tutup buku) dan akun untuk jurnal otomatis. */
class AccountingSettingsController extends Controller
{
    public function edit(): Response
    {
        Chart::ensure();
        $saved = Setting::get('accounting');

        return Inertia::render('admin/accounting/settings/edit', [
            'values' => [...array_map(fn ($a) => $a[0], AccountingSettings::ACCOUNTS), 'start_date' => '', 'locked_until' => '', ...array_map(fn ($v) => $v ?? '', $saved)],
            'accountFields' => array_map(fn ($a) => $a[1], AccountingSettings::ACCOUNTS),
            'accounts' => Account::usable()->get()->map(fn (Account $a) => ['value' => $a->code, 'label' => $a->label()])->all(),
            'urls' => ['update' => route('admin.accounting.settings.update')],
        ]);
    }

    public function update(AccountingSettingsRequest $request): RedirectResponse
    {
        Setting::put($request->validated(), 'accounting');

        return back()->with('success', 'Aturan tersimpan.');
    }
}
