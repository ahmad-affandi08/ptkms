<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\StockReceiptLine;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseOrderLine;
use App\Support\Biz;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Penerimaan barang di ponsel: daftar draf, isian jumlah/nomor seri/batch per baris, dan posting. Posting memakai StockReceipt::post (stok, harga pokok, jurnal).
 * Harga beli tidak pernah dikirim ke klien dan tidak disentuh saat menyimpan.
 */
class GudangTerimaController extends GudangBase
{
    private const DRAFT_LIMIT = 50;

    private const DONE_LIMIT = 30;

    private const ORDER_LIMIT = 30;

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $tab = $request->query('tab') === 'selesai' ? 'selesai' : 'draf';

        $query = StockReceipt::query()->with(['warehouse', 'purchaseOrder'])->withCount('lines')->orderByDesc('id');
        $receipts = $tab === 'selesai' ? $query->where('status', 'posted')->limit(self::DONE_LIMIT)->get() : $query->where('status', 'draft')->limit(self::DRAFT_LIMIT)->get();

        // Pesanan yang sudah disetujui dan belum punya draf penerimaan; "Terima barang" membuat drafnya (hanya bagi yang berhak menerima dari pesanan).
        $orders = $tab === 'draf' && $user->can('pembelian.kelola') && $user->can('stok.kelola')
            ? PurchaseOrder::visibleTo($user)->whereIn('status', ['approved', 'partial'])->whereDoesntHave('receipts', fn ($q) => $q->where('status', 'draft'))
                ->with('supplier')->withCount('lines')->orderByRaw('expected_date is null, expected_date')->orderBy('id')->limit(self::ORDER_LIMIT)->get()
            : null;

        return Inertia::render('admin/m/gudang/terima/index', [
            'tab' => $tab,
            'receipts' => $receipts->map(fn (StockReceipt $r) => [
                'id' => $r->id, 'number' => $r->number, 'received_on' => $r->received_on->toDateString(), 'warehouse' => $r->warehouse->name, 'supplier_name' => $r->supplier_name,
                'reference' => collect([$r->purchaseOrder?->number, $r->supplier_doc_no])->filter()->implode(' · '), 'lines_count' => $r->lines_count, 'status' => $r->status,
                'url' => route('admin.mobile.gudang.terima.show', $r->id),
            ])->values()->all(),
            'orders' => $orders?->map(fn (PurchaseOrder $o) => [
                'id' => $o->id, 'number' => $o->number, 'supplier' => $o->supplier->name, 'expected_date' => $o->expected_date?->toDateString(),
                'late' => (bool) $o->expected_date?->lt(Biz::today()), 'status' => $o->status, 'status_label' => PurchaseOrder::STATUSES[$o->status] ?? $o->status, 'lines_count' => $o->lines_count,
                'receive_url' => route('admin.mobile.gudang.terima.receive', $o->id),
            ])->values()->all(),
            'statuses' => StockReceipt::STATUSES,
            'limits' => ['draf' => self::DRAFT_LIMIT, 'selesai' => self::DONE_LIMIT, 'orders' => self::ORDER_LIMIT],
            'urls' => ['index' => route('admin.mobile.gudang.terima.index'), 'home' => route('admin.mobile.gudang.index')],
        ]);
    }

    public function show(Request $request, int $receipt): Response
    {
        $user = $this->user($request);
        $r = StockReceipt::with(['warehouse', 'purchaseOrder', 'lines.item'])->findOrFail($receipt);
        $editable = $r->status === 'draft' && $user->can('stok.kelola');
        // Jumlah maksimum yang masih boleh diterima untuk baris dari pesanan pembelian (sisa pesanan; draf belum mengurangi sisa).
        $orderLines = PurchaseOrderLine::whereIn('id', $r->lines->pluck('purchase_order_line_id')->filter())->get()->keyBy('id');

        return Inertia::render('admin/m/gudang/terima/show', [
            'receipt' => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'status_label' => StockReceipt::STATUSES[$r->status] ?? $r->status, 'received_on' => $r->received_on->toDateString(),
                'warehouse' => $r->warehouse->name, 'purchase_order' => $r->purchaseOrder?->number, 'supplier_name' => $r->supplier_name,
                'supplier_doc_no' => $r->supplier_doc_no ?? '', 'notes' => $r->notes ?? '',
                'lines' => $r->lines->map(fn (StockReceiptLine $l) => [
                    'id' => $l->id, 'item' => ['name' => $l->item->name, 'sku' => $l->item->sku, 'unit' => $l->item->unit, 'tracking' => $l->item->tracking],
                    'qty' => $l->qty, 'max' => $l->purchase_order_line_id ? $orderLines[$l->purchase_order_line_id]?->remainingToReceive() : null,
                    'batch_no' => $l->batch_no ?? '', 'expiry_date' => $l->expiry_date?->toDateString() ?? '', 'serials' => $l->serials ?? [],
                ])->values()->all(),
            ],
            'editable' => $editable,
            'urls' => [
                'index' => route('admin.mobile.gudang.terima.index'),
                'save' => $editable ? route('admin.mobile.gudang.terima.update', $r->id) : null,
                'post' => $editable ? route('admin.mobile.gudang.terima.post', $r->id) : null,
                'desktop' => $editable ? route('admin.inventory.stock-receipts.edit', $r) : route('admin.inventory.stock-receipts.show', $r),
            ],
        ]);
    }

    public function update(Request $request, int $receipt): RedirectResponse
    {
        $this->persist($request, $receipt);

        return back()->with('success', 'Draf penerimaan disimpan.');
    }

    /** Simpan isian lalu posting; bila posting ditolak (mis. nomor seri sudah terdaftar) isian tetap tersimpan sebagai draf. */
    public function post(Request $request, int $receipt): RedirectResponse
    {
        $this->persist($request, $receipt)->post($this->user($request));

        return redirect()->route('admin.mobile.gudang.terima.show', $receipt)->with('success', 'Barang masuk ke stok.');
    }

    /** Membuat draf penerimaan dari sisa pesanan (sama dengan "Terima barang" di desktop), lalu membuka isiannya. */
    public function receive(Request $request, int $order): RedirectResponse
    {
        $purchaseOrder = PurchaseOrder::visibleTo($this->user($request))->findOrFail($order);
        $receipt = $purchaseOrder->receive();

        return redirect()->route('admin.mobile.gudang.terima.show', $receipt->id)->with('success', 'Draf penerimaan dibuat dari sisa pesanan.');
    }

    /**
     * Isian petugas gudang: jumlah, nomor seri, batch dan kedaluwarsa tiap baris, catatan, dan no. surat jalan pemasok. Aturan sama dengan StockReceiptRequest.
     * Baris yang tidak dikirim berarti tidak diterima: dihapus dari draf (sisanya tetap di pesanan). Barang, gudang, tanggal, dan harga tidak berubah.
     */
    private function persist(Request $request, int $id): StockReceipt
    {
        StockReceipt::findOrFail($id);
        $data = $request->validate([
            'supplier_doc_no' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.id' => ['required', 'integer', 'distinct'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'lines.*.batch_no' => ['nullable', 'string', 'max:64'],
            'lines.*.expiry_date' => ['nullable', 'date'],
            'lines.*.serials' => ['nullable', 'array'],
            'lines.*.serials.*' => ['string', 'max:80'],
        ], [], ['lines' => 'barang diterima', 'lines.*.qty' => 'jumlah', 'lines.*.batch_no' => 'no. batch', 'lines.*.expiry_date' => 'kedaluwarsa', 'lines.*.serials' => 'nomor seri']);

        return DB::transaction(function () use ($id, $data) {
            $receipt = StockReceipt::lockForUpdate()->findOrFail($id);
            $receipt->status === 'draft' || throw new DomainException('Penerimaan sudah diposting dan terkunci.');
            $lines = $receipt->lines()->with('item')->get()->keyBy('id');

            $errors = [];
            foreach ($data['lines'] as $i => $row) {
                $line = $lines[$row['id']] ?? null;
                if (! $line) {
                    $errors["lines.$i.id"] = 'Baris tidak ditemukan di penerimaan ini.';

                    continue;
                }
                $tracking = $line->item->tracking;
                $tracking === 'batch' && blank($row['batch_no'] ?? null) && $errors["lines.$i.batch_no"] = 'No. batch wajib diisi.';
                $tracking === 'batch' && blank($row['expiry_date'] ?? null) && $errors["lines.$i.expiry_date"] = 'Tanggal kedaluwarsa wajib diisi.';
                $tracking === 'serial' && blank(array_filter((array) ($row['serials'] ?? []))) && $errors["lines.$i.serials"] = 'Nomor seri wajib diisi (satu per unit).';
            }
            $errors === [] || throw ValidationException::withMessages($errors);

            $receipt->update(['supplier_doc_no' => $data['supplier_doc_no'] ?? null, 'notes' => $data['notes'] ?? null]);
            $receipt->lines()->whereNotIn('id', array_column($data['lines'], 'id'))->delete();
            foreach ($data['lines'] as $row) {
                $tracking = $lines[$row['id']]->item->tracking;
                $lines[$row['id']]->update([
                    'qty' => $row['qty'],
                    'batch_no' => $tracking === 'batch' ? $row['batch_no'] : null,
                    'expiry_date' => $tracking === 'batch' ? $row['expiry_date'] : null,
                    'serials' => $tracking === 'serial' ? array_values(array_filter(array_map('trim', $row['serials'] ?? []))) : null,
                ]);
            }

            return $receipt;
        });
    }
}
