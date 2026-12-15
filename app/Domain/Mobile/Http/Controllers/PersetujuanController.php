<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\Quotation;
use App\Http\Controllers\Controller;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Kotak masuk persetujuan di ponsel: keputusan memanggil method model yang sama dengan layar desktop (jurnal, saldo cuti, dan notifikasi ikut terjadi). */
class PersetujuanController extends Controller
{
    /** jenis → [label tombol tolak/kembalikan, label isian catatan, pesan sukses setujui, pesan sukses tolak] */
    private const DECISION = [
        'leave' => ['Tolak', 'Alasan penolakan', 'Cuti disetujui.', 'Cuti ditolak.'],
        'overtime' => ['Tolak', 'Alasan penolakan', 'Lembur disetujui.', 'Lembur ditolak.'],
        'correction' => ['Tolak', 'Alasan penolakan', 'Koreksi disetujui, absensi diperbarui.', 'Koreksi ditolak.'],
        'claim' => ['Tolak', 'Alasan penolakan', 'Klaim disetujui.', 'Klaim ditolak.'],
        'loan' => ['Tolak', 'Alasan penolakan', 'Pinjaman disetujui.', 'Pinjaman ditolak.'],
        'trip' => ['Tolak', 'Alasan penolakan', 'Perjalanan dinas disetujui.', 'Perjalanan dinas ditolak.'],
        'settlement' => ['Kembalikan', 'Alasan pengembalian', 'Pertanggungjawaban disetujui.', 'Pertanggungjawaban dikembalikan ke pemohon.'],
        'quotation' => ['Kembalikan', 'Catatan untuk sales', 'Penawaran disetujui.', 'Penawaran dikembalikan ke sales.'],
        'order' => ['Kembalikan', 'Catatan untuk pembuat', 'Pesanan disetujui.', 'Pesanan dikembalikan ke pembuat.'],
        'payment' => ['Tolak', 'Alasan penolakan', 'Pembayaran disetujui dan dibayarkan.', 'Pembayaran dibatalkan.'],
        'voucher' => ['Tolak', 'Alasan penolakan', 'Voucher disetujui.', 'Voucher ditolak.'],
    ];

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $counts = PersetujuanFeed::counts($user);
        abort_if($counts === [], 403);

        $filter = array_key_exists((string) $request->query('kind'), PersetujuanFeed::FILTERS) ? (string) $request->query('kind') : 'all';
        $limit = min(PersetujuanFeed::MAX, max(PersetujuanFeed::PAGE, (int) $request->query('limit', PersetujuanFeed::PAGE)));

        return Inertia::render('admin/m/persetujuan/index', [
            'kind' => $filter,
            'limit' => $limit,
            'total' => array_sum($counts),
            // Hanya segmen yang boleh dipakai pengguna ini, dengan jumlahnya.
            'filters' => $this->filters($counts),
            'feed' => PersetujuanFeed::for($user, $filter, $limit, $counts),
            'urls' => ['index' => route('admin.mobile.persetujuan.index')],
        ]);
    }

    public function show(Request $request, string $kind, int $id): Response|RedirectResponse
    {
        $user = $this->user($request);
        $record = $this->pending($kind, $id, $user);
        if ($record === null) {
            return $this->gone();
        }

        [$rejectLabel, $noteLabel] = self::DECISION[$kind];

        return Inertia::render('admin/m/persetujuan/show', [
            ...PersetujuanDetail::for($kind, $record, $user),
            'decision' => ['reject' => $rejectLabel, 'note' => $noteLabel],
            'urls' => [
                'index' => route('admin.mobile.persetujuan.index'),
                'approve' => route('admin.mobile.persetujuan.approve', [$kind, $id]), 'reject' => route('admin.mobile.persetujuan.reject', [$kind, $id]),
                'desktop' => $this->desktopUrl($kind, $record),
            ],
        ]);
    }

    public function approve(Request $request, string $kind, int $id): RedirectResponse
    {
        $user = $this->user($request);
        $record = $this->pending($kind, $id, $user);
        if ($record === null) {
            return $this->gone();
        }
        $message = self::DECISION[$kind][2];

        try {
            if ($record instanceof LeaveRequest) {
                $forward = ! $record->canHrDecide($user);
                $record->approve($user);
                $forward && $message = 'Cuti disetujui dan diteruskan ke SDM.';
            } elseif ($record instanceof BusinessTrip && $kind === 'settlement') {
                $record->reviewSettlement($user, true, null);
            } elseif ($record instanceof FinanceVoucher) {
                $record->approve($user);
            } elseif ($record instanceof OvertimeRequest || $record instanceof AttendanceCorrection || $record instanceof ExpenseClaim || $record instanceof EmployeeLoan || $record instanceof BusinessTrip || $record instanceof Quotation || $record instanceof PurchaseOrder || $record instanceof SupplierPayment) {
                $record->approve($user);
            } else {
                abort(404);
            }
        } catch (DomainException $e) {
            return $this->gone($e->getMessage());
        }

        return redirect()->route('admin.mobile.persetujuan.index')->with('success', $message);
    }

    public function reject(Request $request, string $kind, int $id): RedirectResponse
    {
        $user = $this->user($request);
        $record = $this->pending($kind, $id, $user);
        if ($record === null) {
            return $this->gone();
        }
        $data = $request->validate(['note' => ['required', 'string', 'max:'.PersetujuanDetail::NOTE_MAX[$kind]]], [], ['note' => mb_strtolower(self::DECISION[$kind][1])]);
        $note = trim($data['note']);

        try {
            match (true) {
                $record instanceof BusinessTrip && $kind === 'settlement' => $record->reviewSettlement($user, false, $note),
                $record instanceof Quotation, $record instanceof PurchaseOrder => $record->sendBack($user, $note),
                $record instanceof SupplierPayment => $record->cancel($user, $note),
                $record instanceof LeaveRequest, $record instanceof OvertimeRequest, $record instanceof AttendanceCorrection, $record instanceof ExpenseClaim, $record instanceof EmployeeLoan, $record instanceof BusinessTrip,
                $record instanceof FinanceVoucher => $record->reject($user, $note),
                default => abort(404),
            };
        } catch (DomainException $e) {
            return $this->gone($e->getMessage());
        }

        return redirect()->route('admin.mobile.persetujuan.index')->with('success', self::DECISION[$kind][3]);
    }

    // --- Pembantu -----------------------------------------------------------------------------------------------

    private function user(Request $request): User
    {
        return $request->user() ?? abort(403);
    }

    /** Baris yang masih menunggu keputusan pengguna ini; 403 bila pengguna tidak berhak memutuskan jenis itu, null bila sudah diputuskan atau bukan wewenangnya. */
    private function pending(string $kind, int $id, User $user): ?Model
    {
        $query = PersetujuanFeed::query($kind, $user) ?? abort(403);

        return $query->whereKey($id)->first();
    }

    /**
     * Segmen filter yang boleh dipakai pengguna ini dengan jumlahnya.
     *
     * @param  array<string, int>  $counts
     * @return list<array{value: string, label: string, count: int}>
     */
    private function filters(array $counts): array
    {
        $out = [];
        foreach (PersetujuanFeed::FILTERS as $key => [$label, $kinds]) {
            $mine = array_intersect_key($counts, array_flip($kinds));
            $mine !== [] && $out[] = ['value' => $key, 'label' => $label, 'count' => array_sum($mine)];
        }

        return $out;
    }

    /** Sudah diputuskan (orang lain, atau tautan lama): kembali ke kotak masuk dengan pesan, bukan halaman galat. */
    private function gone(?string $message = null): RedirectResponse
    {
        return redirect()->route('admin.mobile.persetujuan.index')->with('error', $message ?? 'Pengajuan ini sudah diputuskan atau tidak lagi menunggu keputusan Anda.');
    }

    /** Layar desktop untuk jenis ini (catatan opsional, lampiran besar, dan sebagainya). */
    private function desktopUrl(string $kind, Model $record): string
    {
        return match ($kind) {
            'leave' => route('admin.hr.leave-requests.show', $record),
            'overtime' => route('admin.hr.overtime-requests.index'),
            'correction' => route('admin.hr.attendance-corrections.index'),
            'claim' => route('admin.hr.expense-claims.index'),
            'loan' => route('admin.hr.employee-loans.index'),
            'trip', 'settlement' => route('admin.hr.business-trips.show', $record),
            'quotation' => route('admin.sales.quotations.show', $record),
            'order' => route('admin.purchasing.purchase-orders.show', $record),
            'payment' => route('admin.purchasing.supplier-payments.show', $record),
            default => route('admin.accounting.finance-vouchers.show', $record),
        };
    }
}
