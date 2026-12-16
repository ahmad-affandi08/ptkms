<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoiceLine;
use App\Domain\Sales\Models\SalesOrderLine;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Models\SalesReturnCreditUse;
use App\Domain\Sales\Models\SalesReturnLine;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Retur penjualan (nota kredit). Daftar dan detail mengikuti pembatasan faktur; mencatat, membatalkan, dan mengembalikan dana butuh `faktur.kelola` (rute). */
class SalesReturnController extends SalesController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/sales/returns/index', [
            'table' => Table::make(SalesReturn::query()->visibleTo($user)->with(['customer', 'invoice']), $request)
                ->search(['number', 'customer.name', 'invoice.number'])
                ->sortable(['number', 'return_date', 'total'])
                ->defaultSort('return_date', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (SalesReturn $r) => [
                    'id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'party' => $r->customer->name, 'document' => $r->invoice->number, 'total' => $r->total, 'currency' => $r->currency,
                    'status' => $r->status, 'balance' => $r->credit_remaining, 'url' => route('admin.sales.sales-returns.show', $r),
                ])->get(),
            'filterOptions' => ['status' => ['posted' => 'Berlaku', 'void' => 'Dibatalkan']],
        ]);
    }

    public function create(Request $request): Response
    {
        $invoice = Invoice::visibleTo($request->user())->with(['customer', 'lines'])->findOrFail($request->integer('invoice'));
        $invoice->status === 'issued' || throw new DomainException('Faktur dibatalkan; tidak bisa diretur.');
        $returnable = SalesReturn::returnable($invoice);

        return Inertia::render('admin/sales/returns/create', [
            'document' => ['id' => $invoice->id, 'number' => $invoice->number, 'party' => $invoice->customer->name, 'date' => $invoice->invoice_date->toDateString(), 'outstanding' => $invoice->outstanding(), 'currency' => $invoice->currency],
            'lines' => $invoice->lines->map(function (InvoiceLine $l) use ($returnable, $invoice) {
                $item = $l->sales_order_line_id ? SalesOrderLine::query()->find($l->sales_order_line_id)?->item()->first() : null;
                $stocked = $item && $item->tracksStock();

                return [
                    'id' => $l->id, 'description' => $l->description, 'unit' => $l->unit, 'qty' => $l->qty, 'returnable' => $returnable[$l->id], 'unit_price' => $l->unit_price,
                    'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate, 'restockable' => $stocked, 'restock_required' => false, 'note' => null,
                    'tracking' => $stocked ? $item->tracking : 'none',
                    'serial_options' => $stocked && $item->tracking === 'serial' ? $this->serialOptions($invoice, $item) : [],
                    'batch_options' => $stocked && $item->tracking === 'batch' ? $this->batchOptions($invoice, $item) : [],
                ];
            })->values(),
            'warehouses' => Warehouse::query()->orderBy('name')->pluck('name', 'id')->all(),
            'copy' => ['title' => 'Retur penjualan', 'restock' => 'Barang kembali ke gudang', 'warehouse' => 'Gudang tujuan', 'document' => 'Faktur', 'party' => 'Pelanggan', 'balance' => 'Sisa tagihan'],
            'urls' => ['index' => route('admin.sales.invoices.show', $invoice), 'store' => route('admin.sales.sales-returns.store')],
        ]);
    }

    /**
     * Nomor seri yang dikirim lewat faktur ini dan masih di tangan pelanggan.
     *
     * @return list<array{value: string, label: string}>
     */
    private function serialOptions(Invoice $invoice, Item $item): array
    {
        if ($invoice->delivery_order_id === null) {
            return [];
        }
        $ids = StockMovement::query()->where('item_id', $item->id)->where('source_type', (new DeliveryOrder)->getMorphClass())->where('source_id', $invoice->delivery_order_id)->whereNotNull('serial_id')->pluck('serial_id');

        return array_values(StockSerial::query()->whereIn('id', $ids)->where('status', 'sold')->where('customer_id', $invoice->customer_id)->orderBy('serial_no')->get()
            ->map(fn (StockSerial $s) => ['value' => $s->serial_no, 'label' => $s->serial_no])->all());
    }

    /**
     * Batch yang dikirim lewat faktur ini dengan sisa yang masih bisa dikembalikan.
     *
     * @return list<array{value: string, label: string, max: float}>
     */
    private function batchOptions(Invoice $invoice, Item $item): array
    {
        if ($invoice->delivery_order_id === null) {
            return [];
        }
        $delivered = StockMovement::query()->where('item_id', $item->id)->where('source_type', (new DeliveryOrder)->getMorphClass())->where('source_id', $invoice->delivery_order_id)->whereNotNull('batch_id')
            ->selectRaw('batch_id, -SUM(qty) as qty')->groupBy('batch_id')->pluck('qty', 'batch_id');
        $returned = StockMovement::query()->where('item_id', $item->id)->where('type', 'return')->where('source_type', (new SalesReturn)->getMorphClass())
            ->whereIn('source_id', SalesReturn::query()->where('invoice_id', $invoice->id)->where('status', 'posted')->pluck('id'))->whereNotNull('batch_id')
            ->selectRaw('batch_id, SUM(qty) as qty')->groupBy('batch_id')->pluck('qty', 'batch_id');

        return array_values($item->batches()->whereIn('id', $delivered->keys())->orderBy('batch_no')->get()->map(function ($b) use ($delivered, $returned) {
            $max = round((float) $delivered[$b->id] - (float) ($returned[$b->id] ?? 0), 2);

            return ['value' => (string) $b->id, 'label' => "{$b->batch_no} (maks. {$max})", 'max' => $max];
        })->filter(fn (array $o) => $o['max'] > 0)->all());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'integer'],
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
        $invoice = Invoice::visibleTo($request->user())->findOrFail((int) $data['invoice_id']);
        $return = SalesReturn::record($invoice, CarbonImmutable::parse($data['return_date']), $data['reason'], $data['lines'], $data['warehouse_id'] ?? null, $request->user());

        return redirect()->route('admin.sales.sales-returns.show', $return)->with('success', "Retur {$return->number} dicatat.");
    }

    public function show(Request $request, string $salesReturn): Response
    {
        $user = $request->user();
        $r = SalesReturn::query()->visibleTo($user)->with(['customer', 'invoice', 'lines', 'creditUses.invoice'])->findOrFail($salesReturn);
        $journal = Journal::query()->where('source_key', "sales-return:{$r->id}")->first();
        $manage = $user->can('faktur.kelola');

        return Inertia::render('admin/sales/returns/show', [
            'return' => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'void_reason' => $r->void_reason, 'date' => $r->return_date->toDateString(), 'reason' => $r->reason, 'party' => $r->customer->name,
                'document' => $r->invoice->number, 'document_url' => route('admin.sales.invoices.show', $r->invoice), 'subtotal' => $r->subtotal, 'discount_total' => $r->discount_total,
                'currency' => $r->currency, 'exchange_rate' => $r->exchange_rate, 'tax_total' => $r->tax_total, 'total' => $r->total, 'applied' => $r->applied_total, 'balance' => $r->deposit_total, 'balance_left' => $r->credit_remaining,
                'journal_url' => $journal ? route('admin.accounting.journals.show', $journal) : null,
            ],
            'lines' => $r->lines->map(fn (SalesReturnLine $l) => [
                'id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'line_total' => $l->line_total, 'restock' => $l->restock,
                'detail' => collect([$l->serials ? 'No. seri: '.collect($l->serials)->pluck('no')->implode(', ') : null, $l->batch_id ? 'Batch #'.$l->batch_id : null])->filter()->implode(' · ') ?: null,
            ])->values(),
            'uses' => $r->creditUses->map(fn (SalesReturnCreditUse $u) => [
                'id' => $u->id, 'date' => $u->used_on->toDateString(), 'amount' => $u->amount, 'label' => $u->kind === 'invoice' ? "Dipakai untuk faktur {$u->invoice?->number}" : 'Dikembalikan ke pelanggan',
            ])->values(),
            'abilities' => [
                'void' => $manage && $r->isPosted() && $r->creditUntouched(), 'refund' => $manage && $r->isPosted() && $r->credit_remaining > 0,
            ],
            'accounts' => $manage ? Account::usable()->where('is_bank', true)->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all() : [],
            'copy' => [
                'group' => 'Penjualan', 'title' => 'Retur penjualan', 'document' => 'Faktur', 'party' => 'Pelanggan', 'applied' => 'Mengurangi sisa tagihan', 'balance' => 'Saldo kredit pelanggan', 'balance_left' => 'Saldo kredit tersisa',
                'restock' => 'Kembali ke gudang', 'refund' => 'Kembalikan dana', 'refund_account' => 'Dibayar dari akun kas/bank', 'uses' => 'Pemakaian saldo kredit',
            ],
            'urls' => [
                'index' => route('admin.sales.sales-returns.index'), 'pdf' => route('documents.pdf', ['type' => 'sales_return', 'id' => $r->id]),
                'void' => route('admin.sales.sales-returns.void', $r), 'refund' => route('admin.sales.sales-returns.refund', $r),
            ],
        ]);
    }

    public function void(Request $request, string $salesReturn): RedirectResponse
    {
        $r = SalesReturn::query()->visibleTo($request->user())->findOrFail($salesReturn);
        $r->void((string) $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user());

        return back()->with('success', "Retur {$r->number} dibatalkan.");
    }

    public function refund(Request $request, string $salesReturn): RedirectResponse
    {
        $r = SalesReturn::query()->visibleTo($request->user())->findOrFail($salesReturn);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'account_id' => ['required', Rule::exists('accounts', 'id')->where('is_bank', true)->where('is_active', true)],
            'used_on' => ['required', 'date'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        $r->refund((float) $data['amount'], Account::query()->findOrFail((int) $data['account_id']), CarbonImmutable::parse($data['used_on']), $request->user(), isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : null);

        return back()->with('success', 'Pengembalian dana dicatat.');
    }
}
