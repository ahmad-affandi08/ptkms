<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnCreditUse;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierBillLine;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Retur pembelian (nota debit). Melihat butuh pembelian.lihat atau hutang.*; mencatat, membatalkan, dan menerima kembali dana butuh hutang.kelola (rute). */
class PurchaseReturnController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/purchasing/returns/index', [
            'table' => Table::make(PurchaseReturn::query()->with(['supplier', 'bill']), $request)
                ->search(['number', 'supplier.name', 'bill.number'])
                ->sortable(['number', 'return_date', 'total'])
                ->defaultSort('return_date', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (PurchaseReturn $r) => [
                    'id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'party' => $r->supplier->name, 'document' => $r->bill->number, 'total' => $r->total, 'currency' => $r->currency,
                    'status' => $r->status, 'balance' => $r->credit_remaining, 'url' => route('admin.purchasing.purchase-returns.show', $r),
                ])->get(),
            'filterOptions' => ['status' => ['posted' => 'Berlaku', 'void' => 'Dibatalkan']],
        ]);
    }

    public function create(Request $request): Response
    {
        $bill = SupplierBill::query()->with(['supplier', 'lines.orderLine.item'])->findOrFail($request->integer('bill'));
        in_array($bill->status, ['open', 'hold'], true) || throw new DomainException('Hanya tagihan yang sudah dibukukan yang bisa diretur.');
        $returnable = PurchaseReturn::returnable($bill);

        return Inertia::render('admin/purchasing/returns/create', [
            'document' => ['id' => $bill->id, 'number' => $bill->number, 'party' => $bill->supplier->name, 'date' => $bill->bill_date->toDateString(), 'outstanding' => $bill->outstanding(), 'currency' => $bill->currency],
            'lines' => $bill->lines->map(function (SupplierBillLine $l) use ($returnable) {
                $item = $l->orderLine?->item;
                $stocked = $item && $item->tracksStock();

                return [
                    'id' => $l->id, 'description' => $l->description, 'unit' => $l->unit, 'qty' => $l->qty, 'returnable' => $returnable[$l->id], 'unit_price' => $l->unit_price,
                    'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate, 'restockable' => $stocked, 'restock_required' => $stocked, 'note' => null,
                    'tracking' => $stocked ? $item->tracking : 'none',
                    'serial_options' => $stocked && $item->tracking === 'serial' ? $this->serialOptions($item) : [],
                    'batch_options' => $stocked && $item->tracking === 'batch' ? $this->batchOptions($item) : [],
                ];
            })->values(),
            'warehouses' => Warehouse::query()->orderBy('name')->pluck('name', 'id')->all(),
            'copy' => ['title' => 'Retur pembelian', 'restock' => 'Barang keluar dari gudang', 'warehouse' => 'Gudang asal', 'document' => 'Tagihan', 'party' => 'Pemasok', 'balance' => 'Sisa tagihan'],
            'urls' => ['index' => route('admin.purchasing.supplier-bills.show', $bill), 'store' => route('admin.purchasing.purchase-returns.store')],
        ]);
    }

    /**
     * Nomor seri yang ada di gudang (per gudang: pilihan disaring di form menurut gudang asal).
     *
     * @return list<array{value: string, label: string, warehouse_id: int|null}>
     */
    private function serialOptions(Item $item): array
    {
        return array_values($item->serials()->where('status', 'in_stock')->orderBy('serial_no')->get()
            ->map(fn (StockSerial $s) => ['value' => $s->serial_no, 'label' => $s->serial_no, 'warehouse_id' => $s->warehouse_id])->all());
    }

    /**
     * Batch yang punya stok, per gudang.
     *
     * @return list<array{value: string, label: string, warehouse_id: int, max: float}>
     */
    private function batchOptions(Item $item): array
    {
        $options = [];
        foreach (Warehouse::query()->orderBy('name')->get() as $warehouse) {
            foreach ($item->batches()->orderBy('batch_no')->get() as $batch) {
                $max = round($item->onHand($warehouse->id, $batch->id), 2);
                $max > 0 && $options[] = ['value' => (string) $batch->id, 'label' => "{$batch->batch_no} (maks. {$max})", 'warehouse_id' => $warehouse->id, 'max' => $max];
            }
        }

        return $options;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:supplier_bills,id'],
            'return_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.restock' => ['boolean'],
            'lines.*.serials' => ['nullable', 'array', 'max:500'],
            'lines.*.serials.*' => ['string', 'max:80'],
            'lines.*.batch_id' => ['nullable', 'integer'],
        ]);
        $return = PurchaseReturn::record(SupplierBill::query()->findOrFail((int) $data['invoice_id']), CarbonImmutable::parse($data['return_date']), $data['reason'], $data['lines'], $data['warehouse_id'] ?? null, $request->user());

        return redirect()->route('admin.purchasing.purchase-returns.show', $return)->with('success', "Retur {$return->number} dicatat.");
    }

    public function show(Request $request, string $purchaseReturn): Response
    {
        $r = PurchaseReturn::query()->with(['supplier', 'bill', 'lines', 'creditUses.bill'])->findOrFail($purchaseReturn);
        $journal = Journal::query()->where('source_key', "purchase-return:{$r->id}")->first();
        $manage = (bool) $request->user()?->can('hutang.kelola');

        return Inertia::render('admin/purchasing/returns/show', [
            'return' => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'void_reason' => $r->void_reason, 'date' => $r->return_date->toDateString(), 'reason' => $r->reason, 'party' => $r->supplier->name,
                'document' => $r->bill->number, 'document_url' => route('admin.purchasing.supplier-bills.show', $r->bill), 'subtotal' => $r->subtotal, 'discount_total' => $r->discount_total,
                'currency' => $r->currency, 'exchange_rate' => $r->exchange_rate, 'tax_total' => $r->tax_total, 'total' => $r->total, 'applied' => $r->applied_total, 'balance' => $r->receivable_total, 'balance_left' => $r->credit_remaining,
                'journal_url' => $journal ? route('admin.accounting.journals.show', $journal) : null,
            ],
            'lines' => $r->lines->map(fn (PurchaseReturnLine $l) => [
                'id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'line_total' => $l->line_total, 'restock' => $l->restock,
                'detail' => collect([$l->serials ? 'No. seri: '.collect($l->serials)->pluck('no')->implode(', ') : null, $l->batch_id ? 'Batch #'.$l->batch_id : null])->filter()->implode(' · ') ?: null,
            ])->values(),
            'uses' => $r->creditUses->map(fn (PurchaseReturnCreditUse $u) => [
                'id' => $u->id, 'date' => $u->used_on->toDateString(), 'amount' => $u->amount, 'label' => $u->kind === 'bill' ? "Dipakai untuk tagihan {$u->bill?->number}" : 'Diterima kembali dari pemasok',
            ])->values(),
            'abilities' => ['void' => $manage && $r->isPosted() && $r->creditUntouched(), 'refund' => $manage && $r->isPosted() && $r->credit_remaining > 0],
            'accounts' => $manage ? Account::usable()->where('is_bank', true)->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all() : [],
            'copy' => [
                'group' => 'Pembelian', 'title' => 'Retur pembelian', 'document' => 'Tagihan', 'party' => 'Pemasok', 'applied' => 'Mengurangi sisa tagihan', 'balance' => 'Piutang ke pemasok', 'balance_left' => 'Piutang tersisa',
                'restock' => 'Keluar dari gudang', 'refund' => 'Terima kembali dana', 'refund_account' => 'Diterima di akun kas/bank', 'uses' => 'Pemakaian piutang',
            ],
            'urls' => [
                'index' => route('admin.purchasing.purchase-returns.index'), 'pdf' => route('documents.pdf', ['type' => 'purchase_return', 'id' => $r->id]),
                'void' => route('admin.purchasing.purchase-returns.void', $r), 'refund' => route('admin.purchasing.purchase-returns.refund', $r),
            ],
        ]);
    }

    public function void(Request $request, string $purchaseReturn): RedirectResponse
    {
        $r = PurchaseReturn::query()->findOrFail($purchaseReturn);
        $r->void((string) $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user());

        return back()->with('success', "Retur {$r->number} dibatalkan.");
    }

    public function refund(Request $request, string $purchaseReturn): RedirectResponse
    {
        $r = PurchaseReturn::query()->findOrFail($purchaseReturn);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'account_id' => ['required', Rule::exists('accounts', 'id')->where('is_bank', true)->where('is_active', true)],
            'used_on' => ['required', 'date'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        $r->refund((float) $data['amount'], Account::query()->findOrFail((int) $data['account_id']), CarbonImmutable::parse($data['used_on']), $request->user(), isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : null);

        return back()->with('success', 'Penerimaan dana dicatat.');
    }
}
