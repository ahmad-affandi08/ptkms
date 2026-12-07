<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Http\Requests\FinanceVoucherActionRequest;
use App\Domain\Accounting\Http\Requests\FinanceVoucherRequest;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\FinanceVoucherItem;
use App\Domain\Accounting\Models\FinanceVoucherLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Voucher pembayaran bank: maker membuat dan mengajukan, checker menyetujui atau menolak, signer menandatangani.
 * Aturan dan pemisahan tugas ada di FinanceVoucher (can*By, submit, approve, reject, sign); di sini hanya memanggilnya.
 * Voucher tidak bisa dihapus (catatan keuangan).
 */
class FinanceVoucherController extends Controller
{
    /** Voucher di luar cakupan pengguna (pembuat murni hanya melihat miliknya) tidak ditemukan: 404. */
    private function find(Request $request, int|string $id): FinanceVoucher
    {
        return FinanceVoucher::visibleTo($this->user($request))->findOrFail($id);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $all = $user->seesAllVouchers();
        $months = collect(range(5, 0))->map(fn ($i) => Biz::today()->subMonths($i)->startOfMonth());
        $counts = FinanceVoucher::visibleTo($user)->where('created_at', '>=', $months->first())->pluck('created_at')->countBy(fn ($date) => $date->format('Y-m'));

        return Inertia::render('admin/accounting/finance-vouchers/index', [
            'table' => Table::make(FinanceVoucher::visibleTo($user)->with('maker'), $request)->search(['voucher_no', 'pay_to'])
                ->sortable(['voucher_no', 'voucher_date', 'total_amount', 'updated_at'])->defaultSort('updated_at', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (FinanceVoucher $v) => [
                    'id' => $v->id, 'voucher_no' => $v->voucher_no, 'voucher_date' => $v->voucher_date?->toDateString(), 'pay_to' => $v->pay_to, 'total_amount' => $v->total_amount,
                    'maker' => $v->maker?->name, 'status' => $v->status, 'url' => route('admin.accounting.finance-vouchers.show', $v),
                    'submit_url' => $v->canSubmitBy($user) ? route('admin.accounting.finance-vouchers.submit', $v) : null,
                    'approve_url' => $v->canReviewBy($user) ? route('admin.accounting.finance-vouchers.approve', $v) : null,
                    'reject_url' => $v->canReviewBy($user) ? route('admin.accounting.finance-vouchers.reject', $v) : null,
                    'can_sign' => $v->canSignBy($user),
                ])->get(),
            'statuses' => FinanceVoucher::STATUSES,
            'sees_all' => $all,
            'monthly' => $months->map(fn ($m) => ['label' => $m->format('M Y'), 'count' => $counts[$m->format('Y-m')] ?? 0])->all(),
            'urls' => ['create' => route('admin.accounting.finance-vouchers.create')],
        ]);
    }

    public function create(): Response
    {
        return $this->form(new FinanceVoucher(['voucher_date' => Biz::today()]));
    }

    public function store(FinanceVoucherRequest $request): RedirectResponse
    {
        $voucher = DB::transaction(function () use ($request) {
            $voucher = FinanceVoucher::create([...$request->safe()->except(['items', 'processed']), 'maker_id' => $request->user()->id]);
            $this->saveItems($voucher, $request->validated('items'));
            $request->file('processed') && $voucher->addMedia($request->file('processed'))->toMediaCollection('processed');

            return $voucher;
        });

        return redirect()->route('admin.accounting.finance-vouchers.show', $voucher)->with('success', 'Voucher dibuat.');
    }

    public function show(Request $request, string $voucher): Response
    {
        $user = $this->user($request);
        $voucher = $this->find($request, $voucher)->load('maker', 'checker', 'signer', 'items', 'logs.user', 'media');

        return Inertia::render('admin/accounting/finance-vouchers/show', [
            'voucher' => [
                'id' => $voucher->id, 'voucher_no' => $voucher->voucher_no, 'voucher_date' => $voucher->voucher_date?->toDateString(), 'pay_to' => $voucher->pay_to, 'bank_name' => $voucher->bank_name,
                'amount_in_words' => $voucher->amount_in_words, 'note' => $voucher->note, 'total_amount' => $voucher->total_amount, 'status' => $voucher->status,
                'maker' => $voucher->maker?->name, 'checker' => $voucher->checker?->name, 'signer' => $voucher->signer?->name,
                'items' => $voucher->items->map(fn (FinanceVoucherItem $i) => ['id' => $i->id, 'acc_no' => $i->acc_no, 'account_name' => $i->account_name, 'description' => $i->description, 'amount' => $i->amount])->all(),
                'files' => $this->files($voucher),
                'logs' => $voucher->logs->map(fn (FinanceVoucherLog $l) => [
                    'id' => $l->id, 'at' => $l->created_at->toIso8601String(), 'user' => $l->user?->name, 'action' => FinanceVoucherLog::ACTIONS[$l->action] ?? $l->action,
                    'status' => FinanceVoucher::STATUSES[$l->to_status] ?? $l->to_status, 'note' => $l->note,
                ])->all(),
            ],
            'can' => ['edit' => $voucher->canEditBy($user), 'submit' => $voucher->canSubmitBy($user), 'review' => $voucher->canReviewBy($user), 'sign' => $voucher->canSignBy($user)],
            'statuses' => FinanceVoucher::STATUSES,
            'company' => ['name' => FinanceVoucher::COMPANY_NAME, 'address' => FinanceVoucher::COMPANY_ADDRESS],
            'urls' => [
                'index' => route('admin.accounting.finance-vouchers.index'), 'edit' => route('admin.accounting.finance-vouchers.edit', $voucher),
                'submit' => route('admin.accounting.finance-vouchers.submit', $voucher), 'approve' => route('admin.accounting.finance-vouchers.approve', $voucher),
                'reject' => route('admin.accounting.finance-vouchers.reject', $voucher), 'sign' => route('admin.accounting.finance-vouchers.sign', $voucher),
            ],
        ]);
    }

    public function edit(Request $request, string $voucher): Response
    {
        $voucher = $this->find($request, $voucher);
        abort_unless($voucher->canEditBy($this->user($request)), 403);

        return $this->form($voucher->load('items', 'media'));
    }

    public function update(FinanceVoucherRequest $request, string $voucher): RedirectResponse
    {
        $voucher = $this->find($request, $voucher);
        abort_unless($voucher->canEditBy($this->user($request)), 403);

        DB::transaction(function () use ($request, $voucher) {
            $data = $request->safe()->except(['items', 'processed']);
            blank($data['voucher_no'] ?? null) && $data['voucher_no'] = $voucher->voucher_no; // nomor tidak boleh dikosongkan setelah dibuat
            $voucher->update($data);
            $this->saveItems($voucher, $request->validated('items'));
            $request->file('processed') && $voucher->addMedia($request->file('processed'))->toMediaCollection('processed');
        });

        return redirect()->route('admin.accounting.finance-vouchers.show', $voucher)->with('success', 'Voucher disimpan.');
    }

    public function submit(Request $request, string $voucher): RedirectResponse
    {
        $voucher = $this->find($request, $voucher);
        abort_unless($voucher->canSubmitBy($this->user($request)), 403);
        $voucher->submit($this->user($request));

        return back()->with('success', 'Voucher diajukan.');
    }

    public function approve(FinanceVoucherActionRequest $request, string $voucher): RedirectResponse
    {
        $voucher = $this->find($request, $voucher);
        abort_unless($voucher->canReviewBy($this->user($request)), 403);
        $voucher->approve($this->user($request), $request->file('qr'));

        return back()->with('success', 'Voucher disetujui.');
    }

    public function reject(FinanceVoucherActionRequest $request, string $voucher): RedirectResponse
    {
        $voucher = $this->find($request, $voucher);
        abort_unless($voucher->canReviewBy($this->user($request)), 403);
        $voucher->reject($this->user($request), $request->validated('note'));

        return back()->with('success', 'Voucher ditolak.');
    }

    public function sign(FinanceVoucherActionRequest $request, string $voucher): RedirectResponse
    {
        $voucher = $this->find($request, $voucher);
        abort_unless($voucher->canSignBy($this->user($request)), 403);
        $voucher->sign($this->user($request), $request->file('qr'));

        return back()->with('success', 'Voucher ditandatangani dan dijurnalkan.');
    }

    /** File QR/tanda tangan (disk privat) dialirkan lewat sini, hanya untuk pengguna yang boleh melihat voucher. */
    public function qr(Request $request, string $voucher, string $collection): StreamedResponse
    {
        abort_unless(array_key_exists($collection, FinanceVoucher::QR_COLLECTIONS), 404);
        $media = $this->find($request, $voucher)->getFirstMedia($collection);

        return ($media ?? abort(404))->toInlineResponse($request);
    }

    private function form(FinanceVoucher $voucher): Response
    {
        return Inertia::render('admin/accounting/finance-vouchers/form', [
            'voucher' => [
                'voucher_no' => $voucher->voucher_no ?? '', 'voucher_date' => $voucher->voucher_date?->toDateString() ?? Biz::today()->toDateString(), 'pay_to' => $voucher->pay_to ?? '',
                'bank_name' => $voucher->bank_name ?? '', 'amount_in_words' => $voucher->amount_in_words ?? '', 'note' => $voucher->note ?? '',
                'items' => $voucher->exists
                    ? $voucher->items->map(fn (FinanceVoucherItem $i) => ['id' => $i->id, 'acc_no' => $i->acc_no, 'account_name' => $i->account_name, 'description' => $i->description ?? '', 'amount' => (float) $i->amount])->all()
                    : [['id' => null, 'acc_no' => '', 'account_name' => '', 'description' => '', 'amount' => '']],
                'processed_url' => $voucher->exists && $voucher->getFirstMedia('processed') ? route('admin.accounting.finance-vouchers.qr', [$voucher, 'processed']) : null,
            ],
            'company' => ['name' => FinanceVoucher::COMPANY_NAME, 'address' => FinanceVoucher::COMPANY_ADDRESS],
            'label' => FinanceVoucher::QR_COLLECTIONS['processed'],
            'urls' => [
                'index' => route('admin.accounting.finance-vouchers.index'),
                'save' => $voucher->exists ? route('admin.accounting.finance-vouchers.update', $voucher) : route('admin.accounting.finance-vouchers.store'),
            ],
            'editing' => $voucher->exists,
        ]);
    }

    /** @return list<array{key: string, label: string, url: string, name: string}> */
    private function files(FinanceVoucher $voucher): array
    {
        $files = [];
        foreach (FinanceVoucher::QR_COLLECTIONS as $collection => $label) {
            $media = $voucher->getFirstMedia($collection);
            $files[] = ['key' => $collection, 'label' => $label, 'url' => $media ? route('admin.accounting.finance-vouchers.qr', [$voucher, $collection]) : '', 'name' => $media ? $media->file_name : ''];
        }

        return $files;
    }

    /**
     * Rincian disinkronkan: baris berid diperbarui, tanpa id ditambah, yang tidak dikirim dihapus (total dihitung ulang model).
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function saveItems(FinanceVoucher $voucher, array $items): void
    {
        $keep = [];
        foreach ($items as $row) {
            $data = ['acc_no' => $row['acc_no'], 'account_name' => $row['account_name'], 'description' => $row['description'] ?? null, 'amount' => $row['amount']];
            $item = ! empty($row['id']) ? $voucher->items()->whereKey($row['id'])->first() : null;
            $item ? $item->update($data) : $item = $voucher->items()->create($data);
            $keep[] = $item->id;
        }
        $voucher->items()->whereNotIn('id', $keep)->get()->each->delete();
        $voucher->refreshTotal();
    }
}
