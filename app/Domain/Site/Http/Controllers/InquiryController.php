<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Site\Http\Requests\InquiryRequest;
use App\Domain\Site\Models\Inquiry;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Pesan Masuk dari formulir kontak situs: dibaca, ditandai, dijadikan prospek. Izin: `konten.kelola`. */
class InquiryController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/site/inquiries/index', [
            'table' => Table::make(Inquiry::query()->with('item'), $request)
                ->search(['name', 'institution', 'email', 'phone', 'message'])->sortable(['created_at'])->defaultSort('created_at', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (Inquiry $i) => [
                    'id' => $i->id, 'url' => route('admin.site.inquiries.show', $i), 'delete_url' => route('admin.site.inquiries.destroy', $i),
                    'created_at' => $i->created_at?->toIso8601String(), 'name' => $i->name, 'institution' => $i->institution,
                    'topic' => Inquiry::TOPICS[$i->topic] ?? $i->topic, 'product' => $i->item?->name, 'phone' => $i->phone, 'wa_url' => $this->whatsapp($i),
                    'email' => $i->email, 'status' => $i->status,
                ])->get(),
            'filterOptions' => ['status' => Inquiry::STATUSES],
            'statuses' => Inquiry::STATUSES,
        ]);
    }

    public function show(Request $request, Inquiry $inquiry): Response
    {
        $opportunity = Opportunity::query()->where('inquiry_id', $inquiry->id)->first();
        $report = ServiceReport::query()->where('inquiry_id', $inquiry->id)->first();

        return Inertia::render('admin/site/inquiries/show', [
            'inquiry' => [
                'id' => $inquiry->id, 'created_at' => $inquiry->created_at?->toIso8601String(), 'name' => $inquiry->name, 'institution' => $inquiry->institution,
                'email' => $inquiry->email, 'phone' => $inquiry->phone, 'wa_url' => $this->whatsapp($inquiry), 'topic' => Inquiry::TOPICS[$inquiry->topic] ?? $inquiry->topic,
                'product' => $inquiry->item?->name, 'message' => $inquiry->message, 'status' => $inquiry->status, 'notes' => $inquiry->notes ?? '',
            ],
            'statuses' => Inquiry::STATUSES,
            'opportunity_url' => $opportunity && Route::has('admin.sales.opportunities.show') ? route('admin.sales.opportunities.show', $opportunity) : null,
            'report_url' => $report && $request->user()->canAny(['servis.kelola', 'servis.kerjakan']) ? route('admin.field-service.service-reports.show', $report->id) : null,
            'can_service' => ! $report && $inquiry->topic === 'service' && $request->user()->can('servis.kelola'),
            'can_lead' => ! $opportunity && $request->user()->can('penjualan.kelola'),
            'urls' => [
                'index' => route('admin.site.inquiries.index'), 'update' => route('admin.site.inquiries.update', $inquiry), 'destroy' => route('admin.site.inquiries.destroy', $inquiry),
                'done' => route('admin.site.inquiries.done', $inquiry), 'lead' => route('admin.site.inquiries.lead', $inquiry), 'service' => route('admin.site.inquiries.service', $inquiry),
            ],
        ]);
    }

    public function update(InquiryRequest $request, Inquiry $inquiry): RedirectResponse
    {
        $inquiry->update($request->validated());

        return back()->with('success', 'Pesan diperbarui.');
    }

    public function done(Inquiry $inquiry): RedirectResponse
    {
        $inquiry->update(['status' => 'done']);

        return back()->with('success', 'Pesan ditandai selesai.');
    }

    public function destroy(Inquiry $inquiry): RedirectResponse
    {
        $inquiry->delete();

        return redirect()->route('admin.site.inquiries.index')->with('success', 'Pesan dihapus.');
    }

    /** Pesan dari situs menjadi prospek: pelanggan dibuat (status Prospek) bila belum ada, lalu peluang di pipeline. Izin: `penjualan.kelola`. */
    public function lead(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $existing = Opportunity::query()->where('inquiry_id', $inquiry->id)->first();
        if ($existing) {
            return redirect()->route('admin.sales.opportunities.show', $existing);
        }

        $opportunity = DB::transaction(function () use ($inquiry, $request) {
            $name = filled($inquiry->institution) ? $inquiry->institution : $inquiry->name;
            $customer = Customer::where('name_key', Customer::key($name))->first() ?? Customer::create([
                'name' => $name, 'status' => 'prospect', 'type' => 'other', 'phone' => $inquiry->phone, 'email' => $inquiry->email, 'owner_id' => $request->user()->id,
            ]);
            $customer->contacts()->firstOrCreate(['name' => $inquiry->name], ['phone' => $inquiry->phone, 'email' => $inquiry->email, 'is_primary' => true]);
            $opportunity = Opportunity::create([
                'customer_id' => $customer->id, 'title' => (Inquiry::TOPICS[$inquiry->topic] ?? 'Pesan dari situs').': '.Str::limit((string) $inquiry->message, 80), 'source' => 'website',
                'owner_id' => $request->user()->id, 'inquiry_id' => $inquiry->id,
            ]);
            $inquiry->status === 'new' && $inquiry->update(['status' => 'in_progress']);

            return $opportunity;
        });

        return redirect()->route('admin.sales.opportunities.show', $opportunity)->with('success', 'Prospek dibuat. Pelanggan: '.$opportunity->customer->name);
    }

    /** Permintaan servis dari situs menjadi laporan servis baru (belum ditugaskan); pelanggan ditautkan otomatis bila namanya cocok. Izin: `servis.kelola`. */
    public function service(Inquiry $inquiry): RedirectResponse
    {
        $report = ServiceReport::query()->where('inquiry_id', $inquiry->id)->first() ?? DB::transaction(function () use ($inquiry) {
            $report = ServiceReport::create([
                'inquiry_id' => $inquiry->id, 'customer_name' => Str::limit(filled($inquiry->institution) ? $inquiry->institution : $inquiry->name, 120, ''),
                'customer_phone' => $inquiry->phone, 'device_name' => Str::limit($inquiry->item->name ?? 'Perlu dipastikan teknisi', 100, ''), 'complaint' => $inquiry->message,
            ]);
            $inquiry->status === 'new' && $inquiry->update(['status' => 'in_progress']);

            return $report;
        });

        return redirect()->route('admin.field-service.service-reports.show', $report->id)->with('success', 'Laporan servis dibuat dari permintaan ini. Tugaskan ke teknisi.');
    }

    private function whatsapp(Inquiry $inquiry): ?string
    {
        return $inquiry->phone ? 'https://wa.me/'.preg_replace('/^0/', '62', (string) preg_replace('/\D/', '', $inquiry->phone)) : null;
    }
}
