<?php

namespace App\Domain\FieldService\Http\Controllers;

use App\Admin\Table;
use App\Domain\FieldService\Http\Requests\PartnerRequest;
use App\Domain\FieldService\Models\Partner;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Master merek/prinsipal: dipakai barang, dan logonya tampil di situs publik. Klien situs ada di Pelanggan. */
class PartnerController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/field-service/partners/index', [
            'table' => Table::make(Partner::query()->where('type', 'brand')->with('media'), $request)
                ->search(['name', 'url'])
                ->sortable(['name', 'sort'])
                ->defaultSort('sort', 'asc')
                ->map(fn (Partner $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sort' => $p->sort,
                    'is_published' => (bool) $p->is_published,
                    'logo' => $p->cover()['thumb'] ?? null,
                    'url' => route('admin.field-service.partners.edit', $p),
                    'toggle_url' => route('admin.field-service.partners.toggle', $p),
                    'delete_url' => route('admin.field-service.partners.destroy', $p),
                ])->get(),
            'urls' => ['create' => route('admin.field-service.partners.create')],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(PartnerRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['logo', 'remove_logo']) + ['type' => 'brand'];
        $data['sort'] ??= (int) Partner::max('sort') + 1;
        $partner = Partner::create($data);
        $this->saveLogo($request, $partner);

        return redirect()->route('admin.field-service.partners.index')->with('success', 'Merek ditambahkan.');
    }

    public function edit(Partner $partner): Response
    {
        return $this->form($partner);
    }

    public function update(PartnerRequest $request, Partner $partner): RedirectResponse
    {
        $data = $request->safe()->except(['logo', 'remove_logo']);
        $data['sort'] ??= $partner->sort;
        $partner->update($data);
        $this->saveLogo($request, $partner);

        return redirect()->route('admin.field-service.partners.index')->with('success', 'Merek disimpan.');
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        $partner->delete();

        return redirect()->route('admin.field-service.partners.index')->with('success', 'Merek dihapus.');
    }

    /** Tampilkan/sembunyikan di situs publik (kolom "Tampil" di daftar). */
    public function toggle(Partner $partner): RedirectResponse
    {
        $partner->update(['is_published' => ! $partner->is_published]);

        return back()->with('success', $partner->is_published ? 'Ditampilkan di situs.' : 'Disembunyikan dari situs.');
    }

    private function saveLogo(PartnerRequest $request, Partner $partner): void
    {
        if ($request->hasFile('logo')) {
            $partner->clearMediaCollection('images');
            $partner->addMediaFromRequest('logo')->toMediaCollection('images');
        } elseif ($request->boolean('remove_logo')) {
            $partner->clearMediaCollection('images');
        }
    }

    private function form(?Partner $partner): Response
    {
        return Inertia::render('admin/field-service/partners/form', [
            'partner' => $partner ? [
                'id' => $partner->id,
                'name' => $partner->name,
                'url' => $partner->url,
                'is_published' => (bool) $partner->is_published,
                'sort' => $partner->sort,
                'logo' => $partner->cover()['thumb'] ?? null,
            ] : null,
            'urls' => [
                'index' => route('admin.field-service.partners.index'),
                'submit' => $partner ? route('admin.field-service.partners.update', $partner) : route('admin.field-service.partners.store'),
            ],
        ]);
    }
}
