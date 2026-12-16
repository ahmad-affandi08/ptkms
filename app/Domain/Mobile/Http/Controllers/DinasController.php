<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Http\Controllers\BusinessTripController;
use App\Domain\Hr\Http\Controllers\BusinessTripSettlementController;
use App\Domain\Hr\Http\Requests\BusinessTripRequest;
use App\Domain\Hr\Http\Requests\SettlementRequest;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\BusinessTripDay;
use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Perjalanan dinas milik karyawan di ponsel: pengajuan, ringkasan, uang muka, bukti, dan pertanggungjawaban memakai ulang model dan FormRequest SDM. */
class DinasController extends Controller
{
    /** Tahap aktif pada `Stages` (Diajukan, Disetujui, Berjalan, Pertanggungjawaban); 4 = semua selesai. */
    private const STAGE = ['draft' => 0, 'pending' => 1, 'upcoming' => 2, 'running' => 2, 'report' => 3, 'review' => 3, 'done' => 4];

    /** Pengajuan baru: pilihan, nilai awal (rekening, atasan), aturan, dan validasi sama dengan form desktop. */
    public function create(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);

        return Inertia::render('admin/m/dinas/create', [
            ...app(BusinessTripController::class)->formProps($request, $employee, null),
            'urls' => ['index' => route('admin.mobile.ajuan.index', ['kind' => 'trip']), 'save' => route('admin.mobile.dinas.store')],
        ]);
    }

    public function store(BusinessTripRequest $request): RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        $trip = BusinessTrip::store(Staff::of($user) ?? abort(403), $request->trip(), $request->tripDays());
        $submit = $request->input('action') === 'submit';
        $submit && $trip->submit($user);

        return redirect()->route('admin.mobile.dinas.show', $trip)->with('success', $submit ? 'Pengajuan dikirim ke atasan.' : 'Draf tersimpan.');
    }

    public function show(Request $request, BusinessTrip $businessTrip): Response
    {
        $user = $request->user() ?? abort(403);
        $t = $this->own($user, $businessTrip)->load(['days', 'voucher']);
        $phase = AjuanFeed::tripPhase($t);
        $settled = $t->settlement_status !== null;
        $canSettle = $t->canSettleBy($user);

        return Inertia::render('admin/m/dinas/show', [
            'trip' => [
                'id' => $t->id, 'number' => $t->number, 'destination' => $t->destinationLabel(), 'depart_on' => $t->depart_on->toDateString(), 'return_on' => $t->return_on->toDateString(),
                'span' => BusinessTrip::spanDays($t->depart_on, $t->return_on),
                'purpose' => collect([
                    implode(', ', array_map(fn ($k) => BusinessTrip::TYPES[(int) $k] ?? (string) $k, (array) $t->types)),
                    $t->days->pluck('customer')->map(fn ($c) => trim((string) $c))->filter()->unique()->implode(', '),
                ])->filter()->implode(' · '),
                'status_label' => BusinessTrip::STATUSES[$t->status] ?? $t->status, ...AjuanFeed::tripBadge($t),
                'reject_note' => $t->status === 'rejected' ? $t->reject_note : null,
                'return_note' => $t->settlement_status === 'draft' ? $t->settlement_review_note : null,
                'settlement_label' => $t->status === 'approved' ? ($settled ? BusinessTrip::SETTLEMENT_STATUSES[$t->settlement_status] : 'Belum diisi') : null,
            ],
            // Rincian per tahap hanya untuk yang berjalan normal; yang ditolak atau dibatalkan cukup lencananya.
            'stage' => self::STAGE[$phase] ?? null,
            'advance' => [
                'total' => $t->total_advance, 'settled' => $settled, 'actual' => $settled ? $t->actual_total : null, 'balance' => $settled ? $t->settlement_balance : null,
                'voucher' => $t->voucher?->voucher_no, 'approved' => $t->status === 'approved',
            ],
            'expenses' => $this->expenses($t, $settled),
            'receipts' => $t->canSeeReceiptsBy($user) ? array_map(fn (array $r) => [
                'id' => $r['id'], 'name' => $r['name'], 'href' => $r['url'], 'destroy_url' => $r['destroy_url'],
                // Pratinjau gambar hanya untuk foto; PDF dibuka lewat tautan.
                'url' => preg_match('/\.(jpe?g|png)$/i', (string) $r['name']) ? $r['url'] : null,
            ], $t->receiptList($canSettle)) : [],
            'can' => ['settle' => $canSettle, 'cancel' => $t->canCancelBy($user)],
            'max_receipts' => BusinessTripSettlementController::MAX_RECEIPTS,
            'urls' => [
                'index' => route('admin.mobile.ajuan.index'), 'settlement' => route('admin.mobile.dinas.settlement', $t),
                'receipts' => route('admin.hr.business-trips.receipts.store', $t), 'cancel' => route('admin.hr.business-trips.cancel', $t),
                'pdf' => $t->status === 'draft' ? null : route('admin.hr.business-trips.pdf', [$t, 'download' => 1]),
            ],
        ]);
    }

    public function settlement(Request $request, BusinessTrip $businessTrip): Response
    {
        $user = $request->user() ?? abort(403);
        $t = $this->own($user, $businessTrip)->load(['days']);
        abort_unless($t->canSettleBy($user), 403);

        return Inertia::render('admin/m/dinas/settlement', [
            'trip' => ['id' => $t->id, 'number' => $t->number, 'destination' => $t->destinationLabel(), 'total_advance' => $t->total_advance, 'review_note' => $t->settlement_review_note],
            'values' => $t->settlementValues(),
            'planned' => ['hotel' => $t->hotel_total, 'meal' => $t->meal_total],
            'costs' => BusinessTripDay::COSTS,
            'receipts' => array_map(fn (array $r) => [
                'id' => $r['id'], 'name' => $r['name'], 'destroy_url' => $r['destroy_url'], 'url' => preg_match('/\.(jpe?g|png)$/i', (string) $r['name']) ? $r['url'] : null,
            ], $t->receiptList(true)),
            'max_receipts' => BusinessTripSettlementController::MAX_RECEIPTS,
            'urls' => ['show' => route('admin.mobile.dinas.show', $t), 'save' => route('admin.mobile.dinas.settlement.save', $t), 'receipts' => route('admin.hr.business-trips.receipts.store', $t)],
        ]);
    }

    public function saveSettlement(SettlementRequest $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $submit = $request->input('action') === 'submit';
        $businessTrip->saveSettlement(
            $request->user() ?? abort(403), $request->dayCosts(), (float) $request->validated('actual_hotel'), (float) $request->validated('actual_meal'),
            $request->validated('settlement_note'), $submit,
        );

        return redirect()->route('admin.mobile.dinas.show', $businessTrip)
            ->with('success', $submit ? 'Pertanggungjawaban dikirim ke Keuangan.' : 'Pertanggungjawaban disimpan sebagai draf.');
    }

    // --- Pembantu -----------------------------------------------------------------------------------------------

    /** Hanya perjalanan karyawan itu sendiri; milik orang lain 404. */
    private function own(User $user, BusinessTrip $trip): BusinessTrip
    {
        $employee = Staff::of($user) ?? abort(403);
        abort_unless($trip->employee_id === $employee->id, 404);

        return $trip;
    }

    /**
     * Rincian biaya per kelompok: biaya sebenarnya bila pertanggungjawaban sudah diisi, selain itu rencana uang muka (angka dari model).
     *
     * @return list<array{key: string, label: string, sub: string|null, amount: float}>
     */
    private function expenses(BusinessTrip $t, bool $settled): array
    {
        $days = $t->days;
        $rows = [];
        foreach (BusinessTripDay::COSTS as $col => $label) {
            $rows[] = [
                'key' => substr($col, 5), 'label' => $label, 'sub' => null,
                'amount' => round((float) $days->sum($settled ? BusinessTripDay::actual($col) : $col), 2),
            ];
        }
        $rows[] = ['key' => 'hotel', 'label' => 'Hotel', 'sub' => $t->hotel_nights > 0 ? "{$t->hotel_nights} malam" : null, 'amount' => $settled ? $t->actual_hotel : $t->hotel_total];
        $rows[] = ['key' => 'meal', 'label' => 'Uang makan', 'sub' => $t->meal_days > 0 ? "{$t->meal_days} hari" : null, 'amount' => $settled ? $t->actual_meal : $t->meal_total];

        return array_values(array_filter($rows, fn (array $r) => $r['amount'] > 0));
    }
}
