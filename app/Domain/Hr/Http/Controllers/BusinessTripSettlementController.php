<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Http\Requests\SettlementRequest;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\BusinessTripDay;
use App\Http\Controllers\Controller;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pertanggungjawaban perjalanan dinas setelah pulang: biaya sebenarnya, bukti, verifikasi Keuangan, dan voucher kekurangan. */
class BusinessTripSettlementController extends Controller
{
    private const MAX_RECEIPTS = 20;

    public function edit(Request $request, BusinessTrip $businessTrip): Response
    {
        $t = $businessTrip->load(['employee', 'days']);
        abort_unless($t->canSettleBy($this->user($request)), 403);
        $fresh = $t->settlement_status === null; // belum pernah disimpan: isian awal = rencana

        return Inertia::render('admin/hr/business-trips/settlement', [
            'trip' => ['id' => $t->id, 'number' => $t->number, 'employee' => $t->employee->full_name, 'total_advance' => $t->total_advance, 'review_note' => $t->settlement_review_note],
            'values' => [
                'days' => $t->days->map(fn (BusinessTripDay $d) => [
                    'date' => $d->date->toDateString(), 'city' => $d->city, 'customer' => $d->customer,
                    'planned_total' => $d->total(),
                    ...collect(BusinessTripDay::COSTS)->keys()->mapWithKeys(fn (string $c) => [BusinessTripDay::actual($c) => (float) $d->getAttribute($fresh ? $c : BusinessTripDay::actual($c))])->all(),
                    'act_other_label' => $fresh ? $d->other_label : $d->act_other_label,
                ])->all(),
                'actual_hotel' => $fresh ? $t->hotel_total : $t->actual_hotel, 'actual_meal' => $fresh ? $t->meal_total : $t->actual_meal, 'settlement_note' => $t->settlement_note ?? '',
            ],
            'planned' => ['hotel' => $t->hotel_total, 'meal' => $t->meal_total],
            'costs' => BusinessTripDay::COSTS,
            'receipts' => $t->receiptList(true),
            'max_receipts' => self::MAX_RECEIPTS,
            'urls' => [
                'index' => route('admin.hr.business-trips.index'), 'show' => route('admin.hr.business-trips.show', $t), 'save' => route('admin.hr.business-trips.settlement.update', $t),
                'receipts' => route('admin.hr.business-trips.receipts.store', $t),
            ],
        ]);
    }

    public function update(SettlementRequest $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $businessTrip->saveSettlement(
            $this->user($request), $request->dayCosts(), (float) $request->validated('actual_hotel'), (float) $request->validated('actual_meal'),
            $request->validated('settlement_note'), $request->input('action') === 'submit',
        );

        return redirect()->route('admin.hr.business-trips.show', $businessTrip)
            ->with('success', $request->input('action') === 'submit' ? 'Pertanggungjawaban dikirim ke Keuangan.' : 'Pertanggungjawaban disimpan sebagai draf.');
    }

    public function storeReceipts(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        abort_unless($businessTrip->canSettleBy($this->user($request)), 403);
        $request->validate(['files' => ['required', 'array', 'min:1'], 'files.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']], [], ['files' => 'bukti', 'files.*' => 'bukti']);
        $files = (array) $request->file('files');
        $businessTrip->getMedia('receipts')->count() + count($files) > self::MAX_RECEIPTS && throw new DomainException('Paling banyak '.self::MAX_RECEIPTS.' bukti per perjalanan.');

        foreach ($files as $file) {
            $businessTrip->addMedia($file)->toMediaCollection('receipts');
        }

        return back()->with('success', count($files).' bukti diunggah.');
    }

    public function receipt(Request $request, BusinessTrip $businessTrip, int $media): BinaryFileResponse
    {
        abort_unless($businessTrip->canSeeReceiptsBy($this->user($request)), 403);
        $file = $businessTrip->media()->where('collection_name', 'receipts')->findOrFail($media);

        return response()->file($file->getPath(), ['Content-Disposition' => 'inline; filename="'.addslashes($file->file_name).'"', 'Cache-Control' => 'private, no-store']);
    }

    public function destroyReceipt(Request $request, BusinessTrip $businessTrip, int $media): RedirectResponse
    {
        abort_unless($businessTrip->canSettleBy($this->user($request)), 403);
        $businessTrip->media()->where('collection_name', 'receipts')->findOrFail($media)->delete();

        return back()->with('success', 'Bukti dihapus.');
    }

    public function approve(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => 'catatan']);
        $businessTrip->reviewSettlement($this->user($request), true, $data['note'] ?? null);

        return back()->with('success', 'Pertanggungjawaban disetujui.');
    }

    public function reject(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => 'alasan pengembalian']);
        $businessTrip->reviewSettlement($this->user($request), false, $data['note']);

        return back()->with('success', 'Pertanggungjawaban dikembalikan ke pemohon.');
    }

    public function voucher(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $voucher = $businessTrip->createSettlementVoucher($this->user($request));

        return redirect()->route('admin.accounting.finance-vouchers.show', $voucher)->with('success', 'Voucher kekurangan dibuat (draf).');
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(403);
    }
}
