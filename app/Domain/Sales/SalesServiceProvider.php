<?php

namespace App\Domain\Sales;

use App\Admin\DomainProvider;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Support\Dashboard;
use App\Models\User;
use App\Support\Biz;
use App\Support\Money;

/** Domain Penjualan: CRM, penawaran, pesanan, surat jalan, faktur, dan piutang. */
class SalesServiceProvider extends DomainProvider
{
    public const CUSTOMER_ACCESS = ['pelanggan.kelola', 'pelanggan.lihat-semua', 'penjualan.lihat-semua', 'penjualan.lihat-tim'];

    public const CRM_ACCESS = ['pelanggan.kelola', 'penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim'];

    public const QUOTATION_ACCESS = ['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim', 'penjualan.setujui-diskon'];

    public const ORDER_ACCESS = ['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim', 'pengiriman.kelola', 'faktur.kelola'];

    public const DELIVERY_ACCESS = ['pengiriman.kelola', 'penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim', 'faktur.kelola', 'stok.lihat'];

    public const INVOICE_ACCESS = ['faktur.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim'];

    public const RECEIVABLES_ACCESS = ['faktur.kelola', 'penjualan.lihat-semua'];

    protected function domain(): string
    {
        return 'sales';
    }

    /** Penawaran yang menunggu keputusan pengguna ini. */
    public static function approvalsFor(User $user): int
    {
        return Quotation::where('status', 'pending_approval')->get()->filter(fn (Quotation $q) => $q->canDecideBy($user))->count();
    }

    /** @return list<array<string, mixed>> */
    public function nav(): array
    {
        return [
            ['group' => 'Penjualan', 'label' => 'Pelanggan', 'route' => 'admin.sales.customers.index', 'icon' => 'building', 'can' => self::CUSTOMER_ACCESS, 'sort' => 1],
            ['group' => 'Penjualan', 'label' => 'Prospek & Pipeline', 'route' => 'admin.sales.opportunities.index', 'icon' => 'filter', 'can' => self::CRM_ACCESS, 'sort' => 2],
            [
                'group' => 'Penjualan', 'label' => 'Aktivitas & Tindak Lanjut', 'route' => 'admin.sales.crm-activities.index', 'icon' => 'messages', 'can' => self::CRM_ACCESS, 'sort' => 3,
                'badge' => fn (User $user) => CrmActivity::visibleTo($user)->due()->count(),
            ],
            ['group' => 'Penjualan', 'label' => 'Penawaran', 'route' => 'admin.sales.quotations.index', 'icon' => 'file-text', 'can' => self::QUOTATION_ACCESS, 'sort' => 4, 'badge' => fn (User $user) => self::approvalsFor($user)],
            ['group' => 'Penjualan', 'label' => 'Pesanan Penjualan', 'route' => 'admin.sales.sales-orders.index', 'icon' => 'shopping-cart', 'can' => self::ORDER_ACCESS, 'sort' => 5],
            ['group' => 'Penjualan', 'label' => 'Aturan Penjualan', 'route' => 'admin.sales.settings.edit', 'icon' => 'adjustments-horizontal', 'can' => ['penjualan.pengaturan'], 'sort' => 9],
            ['group' => 'Stok & Pengiriman', 'label' => 'Surat Jalan', 'route' => 'admin.sales.delivery-orders.index', 'icon' => 'truck', 'can' => self::DELIVERY_ACCESS, 'sort' => 4],
            [
                'group' => 'Penjualan', 'label' => 'Faktur Penjualan', 'route' => 'admin.sales.invoices.index', 'icon' => 'file-invoice', 'can' => self::INVOICE_ACCESS, 'sort' => 6,
                'badge' => fn (User $user) => Invoice::visibleTo($user)->open()->whereDate('due_date', '<', Biz::today())->count(),
            ],
            ['group' => 'Penjualan', 'label' => 'Retur Penjualan', 'route' => 'admin.sales.sales-returns.index', 'icon' => 'arrow-back-up', 'can' => self::INVOICE_ACCESS, 'sort' => 6.5],
            ['group' => 'Penjualan', 'label' => 'Umur Piutang', 'route' => 'admin.sales.receivables-aging.index', 'icon' => 'clock', 'can' => self::RECEIVABLES_ACCESS, 'sort' => 7],
        ];
    }

    public function search(User $user, string $term): array
    {
        return [
            ...($user->canAny(self::CUSTOMER_ACCESS) ? $this->hits('Pelanggan', 'building', Customer::visibleTo($user), ['code', 'name', 'city'], $term, fn (Customer $c) => [
                'label' => $c->name, 'description' => $c->city, 'url' => route('admin.sales.customers.show', $c),
            ]) : []),
            ...($user->canAny(self::CRM_ACCESS) ? $this->hits('Prospek', 'filter', Opportunity::visibleTo($user)->with('customer'), ['title', 'customer.name'], $term, fn (Opportunity $o) => [
                'label' => $o->title, 'description' => $o->customer?->name, 'url' => route('admin.sales.opportunities.show', $o),
            ]) : []),
            ...($user->canAny(self::QUOTATION_ACCESS) ? $this->hits('Penawaran', 'file-text', Quotation::visibleTo($user)->with('customer'), ['number', 'subject', 'customer.name'], $term, fn (Quotation $q) => [
                'label' => $q->number, 'description' => $q->customer?->name, 'url' => route('admin.sales.quotations.show', $q),
            ]) : []),
            ...($user->canAny(self::ORDER_ACCESS) ? $this->hits('Pesanan Penjualan', 'shopping-cart', SalesOrder::visibleTo($user)->with('customer'), ['number', 'customer_po_no', 'customer.name'], $term, fn (SalesOrder $o) => [
                'label' => $o->number, 'description' => $o->customer?->name, 'url' => route('admin.sales.sales-orders.show', $o),
            ]) : []),
            ...($user->canAny(self::DELIVERY_ACCESS) ? $this->hits('Surat Jalan', 'truck', DeliveryOrder::visibleTo($user)->with('order.customer'), ['number', 'order.number'], $term, fn (DeliveryOrder $d) => [
                'label' => $d->number, 'description' => $d->order?->customer?->name, 'url' => route('admin.sales.delivery-orders.show', $d),
            ]) : []),
            ...($user->canAny(self::INVOICE_ACCESS) ? $this->hits('Faktur Penjualan', 'file-invoice', Invoice::visibleTo($user)->with('customer'), ['number', 'customer.name'], $term, fn (Invoice $i) => [
                'label' => $i->number, 'description' => $i->customer?->name, 'url' => route('admin.sales.invoices.show', $i),
            ]) : []),
        ];
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function stats(User $user): array
    {
        if (! $user->canAny([...self::QUOTATION_ACCESS, 'pengiriman.kelola', 'faktur.kelola'])) {
            return [];
        }

        $cards = [];
        if ($user->canAny(['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim'])) {
            $open = Opportunity::visibleTo($user)->whereNotIn('stage', ['won', 'lost']);
            $cards[] = ['label' => 'Pipeline berjalan', 'value' => Money::rp((float) (clone $open)->sum('amount')), 'description' => (clone $open)->count().' prospek', 'url' => route('admin.sales.opportunities.index')];

            $followUps = CrmActivity::visibleTo($user)->due()->count();
            $followUps > 0 && $cards[] = ['label' => 'Tindak lanjut jatuh tempo', 'value' => $followUps, 'color' => 'warning', 'url' => route('admin.sales.crm-activities.index')];
        }

        $approvals = self::approvalsFor($user);
        $approvals > 0 && $cards[] = ['label' => 'Penawaran menunggu persetujuan Anda', 'value' => $approvals, 'color' => 'warning', 'url' => route('admin.sales.quotations.index')];

        if ($user->can('pengiriman.kelola')) {
            $ready = SalesOrder::whereIn('status', ['confirmed', 'partial'])->count();
            $cards[] = ['label' => 'Pesanan siap dikirim', 'value' => $ready, 'color' => $ready ? 'info' : 'gray', 'url' => route('admin.sales.sales-orders.index')];
        }
        if ($user->canAny(self::RECEIVABLES_ACCESS)) {
            $late = Invoice::visibleTo($user)->open()->whereDate('due_date', '<', Biz::today());
            $cards[] = [
                'label' => 'Piutang lewat jatuh tempo', 'value' => Money::rp((float) (clone $late)->selectRaw('COALESCE(SUM((total - paid_total) * exchange_rate), 0) as due')->value('due')),
                'description' => (clone $late)->count().' faktur', 'color' => (clone $late)->exists() ? 'danger' : 'gray', 'url' => route('admin.sales.receivables-aging.index'),
            ];
        }

        return ['Penjualan' => $cards];
    }

    public function dashboard(User $user): array
    {
        return Dashboard::for($user);
    }
}
