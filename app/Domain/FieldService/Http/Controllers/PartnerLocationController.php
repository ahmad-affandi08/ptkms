<?php

namespace App\Domain\FieldService\Http\Controllers;

use App\Admin\Table;
use App\Domain\FieldService\Http\Requests\PartnerLocationRequest;
use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Sales\Models\Customer;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;

/** Mitra rumah sakit per provinsi, ditampilkan sebagai peta Indonesia dan daftar. */
class PartnerLocationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/field-service/partner-locations/index', [
            'table' => Table::make($this->locations(), $request)
                ->search(['province_name', 'hospital_name', 'address'])
                ->sortable(['province_name', 'hospital_name', 'maintenance_count'])
                ->defaultSort('province_name', 'asc')
                ->filter('province_code', fn ($q, $v) => $q->where('province_code', $v))
                ->map(fn (PartnerLocation $l) => [
                    'id' => $l->id,
                    'province_name' => $l->province_name,
                    'hospital_name' => $l->hospital_name,
                    'address' => $l->address,
                    'maintenance_count' => (int) $l->maintenance_count,
                    'recorded' => (int) $l->getAttribute('recorded'),
                    'customer' => $l->customer?->name,
                    'url' => route('admin.field-service.partner-locations.edit', $l),
                    'delete_url' => route('admin.field-service.partner-locations.destroy', $l),
                ])->get(),
            'filterOptions' => ['province_code' => Provinces::ALL],
            'map' => $this->map(),
            'urls' => ['create' => route('admin.field-service.partner-locations.create')],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(PartnerLocationRequest $request): RedirectResponse
    {
        PartnerLocation::create($request->validated());

        return redirect()->route('admin.field-service.partner-locations.index')->with('success', 'Rumah sakit ditambahkan.');
    }

    public function edit(PartnerLocation $partnerLocation): Response
    {
        return $this->form($partnerLocation);
    }

    public function update(PartnerLocationRequest $request, PartnerLocation $partnerLocation): RedirectResponse
    {
        $partnerLocation->update($request->validated());

        return redirect()->route('admin.field-service.partner-locations.index')->with('success', 'Rumah sakit disimpan.');
    }

    public function destroy(PartnerLocation $partnerLocation): RedirectResponse
    {
        $partnerLocation->delete();

        return redirect()->route('admin.field-service.partner-locations.index')->with('success', 'Rumah sakit dihapus.');
    }

    private function form(?PartnerLocation $location): Response
    {
        return Inertia::render('admin/field-service/partner-locations/form', [
            'location' => $location ? [...$location->only(['id', 'province_code', 'hospital_name', 'address', 'maintenance_count']), 'customer_id' => (string) ($location->customer_id ?? '')] : null,
            'customers' => $this->customerOptions(),
            'provinceOptions' => Provinces::ALL,
            'urls' => [
                'index' => route('admin.field-service.partner-locations.index'),
                'submit' => $location ? route('admin.field-service.partner-locations.update', $location) : route('admin.field-service.partner-locations.store'),
            ],
        ]);
    }

    /**
     * Lokasi beserta jumlah laporan servis selesai milik pelanggan yang tertaut (`recorded`); angka manual `maintenance_count` adalah riwayat sebelum sistem.
     *
     * @return Builder<PartnerLocation>
     */
    private function locations(): Builder
    {
        return PartnerLocation::query()->select('partner_locations.*')->with('customer')->addSelect(['recorded' => ServiceReport::query()->selectRaw('count(*)')
            ->whereColumn('service_reports.customer_id', 'partner_locations.customer_id')->where('status', 'done')]);
    }

    /** @return array<int, string>|null */
    private function customerOptions(): ?array
    {
        $user = request()->user();

        return $user instanceof User ? Customer::pickerFor($user) : null;
    }

    /**
     * Data peta SVG Indonesia (bentuk provinsi dari resources/data) dengan jumlah rumah sakit dan maintenance per provinsi.
     *
     * @return array<string, mixed>
     */
    private function map(): array
    {
        $map = json_decode(File::get(resource_path('data/indonesia-provinces.json')), true);
        $shapes = array_column((array) $map['provinces'], 'path', 'code');

        $byProvince = $this->locations()->orderBy('hospital_name')->get()->groupBy('province_code')->map(fn ($rows, $code) => [
            'code' => (string) $code,
            'name' => Provinces::name((string) $code) ?? $rows->first()->province_name,
            'count' => $rows->count(),
            'maintenance' => (int) $rows->sum(fn ($r) => $r->maintenance_count + (int) $r->getAttribute('recorded')),
            'shape' => isset($shapes[(string) $code]),
            'hospitals' => $rows->map(fn ($r) => ['name' => $r->hospital_name, 'address' => $r->address, 'maintenance' => (int) $r->maintenance_count + (int) $r->getAttribute('recorded')])->values()->all(),
        ]);

        return [
            'width' => $map['width'],
            'height' => $map['height'],
            'shapes' => array_map(fn ($path, $code) => ['code' => (string) $code, 'name' => Provinces::name((string) $code), 'path' => $path], $shapes, array_keys($shapes)),
            'provinces' => $byProvince->sortBy('name')->values()->all(),
            'totals' => ['hospitals' => $byProvince->sum('count'), 'provinces' => $byProvince->count(), 'maintenance' => $byProvince->sum('maintenance')],
        ];
    }
}
