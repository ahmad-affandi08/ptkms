<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Http\Requests\TripSettingsRequest;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Support\TripSettings;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TripSettingsController extends Controller
{
    public function edit(): Response
    {
        $values = array_merge(TripSettings::DEFAULTS, Setting::get('trip'));

        return Inertia::render('admin/hr/trip-settings', [
            'values' => [...$values, 'final_approver_id' => $values['final_approver_id'] ? (string) $values['final_approver_id'] : ''],
            'approvers' => BusinessTrip::approverOptions()->pluck('name', 'id')->all(),
            'urls' => ['update' => route('admin.hr.trip-settings.update')],
        ]);
    }

    public function update(TripSettingsRequest $request): RedirectResponse
    {
        Setting::put($request->validated(), 'trip');

        return back()->with('success', 'Aturan tersimpan.');
    }
}
