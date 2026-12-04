<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Http\Requests\HrSettingsRequest;
use App\Domain\Hr\Support\HrSettings;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class HrSettingsController extends Controller
{
    public function edit(): Response
    {
        $values = array_merge(HrSettings::DEFAULTS, Setting::get('hr'));

        return Inertia::render('admin/hr/settings', [
            'values' => [...$values, 'attendance_start' => $values['attendance_start'] ? substr((string) $values['attendance_start'], 0, 10) : '', 'require_selfie' => (bool) $values['require_selfie']],
            'urls' => ['update' => route('admin.hr.settings.update')],
        ]);
    }

    public function update(HrSettingsRequest $request): RedirectResponse
    {
        Setting::put($request->validated(), 'hr');

        return back()->with('success', 'Aturan tersimpan.');
    }
}
