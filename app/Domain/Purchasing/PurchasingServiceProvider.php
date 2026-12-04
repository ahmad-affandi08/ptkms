<?php

namespace App\Domain\Purchasing;

use App\Admin\DomainProvider;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Support\Dashboard;
use App\Models\User;
use App\Support\Money;

/** Domain Pembelian dan Utang Usaha: pemasok, pesanan pembelian, tagihan, pembayaran, umur utang, dan aturan pembelian. */
class PurchasingServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'purchasing';
    }

    public function nav(): array
    {
        $see = ['pembelian.lihat', 'hutang.kelola', 'hutang.setujui'];

        return [
            ['group' => 'Pembelian', 'label' => 'Pemasok', 'route' => 'admin.purchasing.suppliers.index', 'icon' => 'truck', 'can' => ['pembelian.lihat', 'pemasok.kelola', 'pembelian.kelola', 'hutang.kelola'], 'sort' => 1],
            [
                'group' => 'Pembelian', 'label' => 'Pesanan Pembelian', 'route' => 'admin.purchasing.purchase-orders.index', 'icon' => 'clipboard-list', 'can' => ['pembelian.lihat', 'pembelian.kelola', 'pembelian.setujui'], 'sort' => 2,
                'badge' => fn (User $u) => PurchaseOrder::where('status', 'pending_approval')->get()->filter(fn (PurchaseOrder $o) => $o->canDecideBy($u))->count(),
            ],
            ['group' => 'Pembelian', 'label' => 'Aturan Pembelian', 'route' => 'admin.purchasing.settings', 'icon' => 'adjustments-horizontal', 'can' => ['pembelian.pengaturan'], 'sort' => 9],
            ['group' => 'Utang Usaha', 'label' => 'Tagihan Pemasok', 'route' => 'admin.purchasing.supplier-bills.index', 'icon' => 'receipt-2', 'can' => $see, 'sort' => 1, 'badge' => fn () => SupplierBill::where('status', 'hold')->count()],
            [
                'group' => 'Utang Usaha', 'label' => 'Pembayaran Pemasok', 'route' => 'admin.purchasing.supplier-payments.index', 'icon' => 'credit-card', 'can' => $see, 'sort' => 2,
                'badge' => fn (User $u) => SupplierPayment::where('status', 'pending')->get()->filter(fn (SupplierPayment $p) => $p->canDecideBy($u))->count(),
            ],
            ['group' => 'Utang Usaha', 'label' => 'Umur Utang', 'route' => 'admin.purchasing.payables-aging', 'icon' => 'clock', 'can' => $see, 'sort' => 3],
        ];
    }

    public function stats(User $user): array
    {
        if (! $user->canAny(['pembelian.kelola', 'pembelian.setujui', 'hutang.kelola', 'hutang.setujui'])) {
            return [];
        }

        $cards = [];
        $approvals = PurchaseOrder::where('status', 'pending_approval')->get()->filter(fn (PurchaseOrder $o) => $o->canDecideBy($user))->count();
        $approvals > 0 && $cards[] = ['label' => 'Pesanan pembelian menunggu persetujuan Anda', 'value' => $approvals, 'color' => 'warning', 'url' => route('admin.purchasing.purchase-orders.index', ['filters' => ['status' => 'pending_approval']])];

        if ($user->canAny(['pembelian.kelola', 'pembelian.setujui'])) {
            $waiting = PurchaseOrder::whereIn('status', ['approved', 'partial']);
            $late = (clone $waiting)->whereDate('expected_date', '<', today())->count();
            $cards[] = ['label' => 'Barang pesanan belum datang', 'value' => (clone $waiting)->count(), 'description' => $late ? "$late lewat tanggal perkiraan" : null, 'color' => $late ? 'danger' : 'info', 'url' => route('admin.purchasing.purchase-orders.index')];
        }

        if ($user->canAny(['hutang.kelola', 'hutang.setujui'])) {
            $due = SupplierBill::whereIn('status', ['open', 'hold'])->whereColumn('paid_total', '<', 'total');
            $sum = fn ($q) => Money::rp((float) $q->selectRaw('COALESCE(SUM(total - paid_total), 0) as due')->value('due'));
            $overdue = (clone $due)->whereDate('due_date', '<', today());
            $cards[] = ['label' => 'Utang usaha', 'value' => $sum(clone $due), 'description' => (clone $due)->count().' tagihan', 'url' => route('admin.purchasing.payables-aging')];
            $cards[] = ['label' => 'Utang lewat jatuh tempo', 'value' => $sum(clone $overdue), 'description' => $overdue->count().' tagihan', 'color' => $overdue->count() ? 'danger' : 'gray', 'url' => route('admin.purchasing.supplier-bills.index', ['filters' => ['scope' => 'overdue']])];

            $held = SupplierBill::where('status', 'hold')->count();
            $held > 0 && $cards[] = ['label' => 'Tagihan ditahan', 'value' => $held, 'description' => 'Selisih harga dari pesanan', 'color' => 'warning', 'url' => route('admin.purchasing.supplier-bills.index', ['filters' => ['scope' => 'hold']])];
            $pay = SupplierPayment::where('status', 'pending')->get()->filter(fn (SupplierPayment $p) => $p->canDecideBy($user))->count();
            $pay > 0 && $cards[] = ['label' => 'Pembayaran menunggu persetujuan Anda', 'value' => $pay, 'color' => 'warning', 'url' => route('admin.purchasing.supplier-payments.index', ['filters' => ['status' => 'pending']])];
        }

        return ['Pembelian dan utang' => $cards];
    }

    public function dashboard(User $user): array
    {
        return Dashboard::for($user);
    }
}
