<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\WorkLocationRequest;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkLocation;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkLocationController extends Controller
{
    public function index(Request $request): Response
    {
        $used = Employee::whereNotNull('work_location_id')->pluck('work_location_id')->unique()->all();

        return Inertia::render('admin/hr/work-locations/index', [
            'table' => Table::make(WorkLocation::query(), $request)
                ->search(['name', 'address'])->sortable(['name', 'radius_m'])->defaultSort('name')
                ->map(fn (WorkLocation $l) => [
                    'id' => $l->id, 'name' => $l->name, 'address' => $l->address, 'latitude' => $l->latitude, 'longitude' => $l->longitude, 'radius_m' => $l->radius_m,
                    'timezone' => $l->timezone, 'timezone_label' => WorkLocation::TIMEZONES[$l->timezone] ?? $l->timezone, 'is_active' => $l->is_active,
                    'update_url' => route('admin.hr.work-locations.update', $l),
                    'destroy_url' => in_array($l->id, $used, true) ? null : route('admin.hr.work-locations.destroy', $l),
                ]),
            'options' => ['timezones' => WorkLocation::TIMEZONES],
            'urls' => ['store' => route('admin.hr.work-locations.store')],
        ]);
    }

    public function store(WorkLocationRequest $request): RedirectResponse
    {
        WorkLocation::create($request->validated());

        return back()->with('success', 'Lokasi kerja ditambahkan.');
    }

    public function update(WorkLocationRequest $request, WorkLocation $workLocation): RedirectResponse
    {
        $workLocation->update($request->validated());

        return back()->with('success', 'Lokasi kerja disimpan.');
    }

    public function destroy(WorkLocation $workLocation): RedirectResponse
    {
        Employee::where('work_location_id', $workLocation->id)->exists() && throw new DomainException('Lokasi masih dipakai karyawan.');
        $workLocation->delete();

        return back()->with('success', 'Lokasi kerja dihapus.');
    }
}
