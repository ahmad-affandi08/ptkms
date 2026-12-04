<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Http\Requests\AccountImportRequest;
use App\Domain\Accounting\Http\Requests\AccountRequest;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Chart;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Bagan akun. Akun yang sudah dipakai jurnal hanya bisa dinonaktifkan, dan jenisnya tidak bisa diubah. */
class AccountController extends Controller
{
    private const TYPE_WORDS = [
        'asset' => 'asset', 'aset' => 'asset', 'harta' => 'asset', 'liability' => 'liability', 'kewajiban' => 'liability', 'utang' => 'liability', 'hutang' => 'liability',
        'equity' => 'equity', 'ekuitas' => 'equity', 'modal' => 'equity', 'revenue' => 'revenue', 'pendapatan' => 'revenue', 'penjualan' => 'revenue',
        'cogs' => 'cogs', 'hpp' => 'cogs', 'harga pokok' => 'cogs', 'expense' => 'expense', 'beban' => 'expense', 'biaya' => 'expense',
    ];

    public function index(Request $request): Response
    {
        Chart::ensure();

        return Inertia::render('admin/accounting/accounts/index', [
            'table' => Table::make(Account::query()->withExists('lines'), $request)->search(['code', 'name'])->sortable(['code', 'name', 'type'])->defaultSort('code', 'asc')->perPage(100)
                ->filter('type', fn ($q, $v) => $q->where('type', $v))
                ->map(fn (Account $a) => [
                    'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type, 'is_bank' => $a->is_bank, 'is_active' => $a->is_active,
                    'in_use' => (bool) $a->lines_exists, 'update_url' => route('admin.accounting.accounts.update', $a), 'delete_url' => route('admin.accounting.accounts.destroy', $a),
                ])->get(),
            'types' => Account::TYPES,
            'urls' => ['store' => route('admin.accounting.accounts.store'), 'import' => route('admin.accounting.accounts.import')],
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        Account::create($request->validated());

        return back()->with('success', 'Akun ditambahkan.');
    }

    public function update(AccountRequest $request, Account $account): RedirectResponse
    {
        $data = $request->validated();
        // Jenis dikunci setelah akun dipakai jurnal (laporan bergantung padanya).
        $account->lines()->exists() && $data['type'] = $account->type;
        $account->update($data);

        return back()->with('success', 'Akun disimpan.');
    }

    public function destroy(Account $account): RedirectResponse
    {
        $account->lines()->exists() && throw new DomainException('Akun sudah dipakai jurnal; nonaktifkan saja.');
        $account->delete();

        return back()->with('success', 'Akun dihapus.');
    }

    /** Impor daftar tempel: "kode; nama; jenis; kas/bank". Kode yang sudah ada atau jenis yang tidak dikenal dilewati. */
    public function import(AccountImportRequest $request): RedirectResponse
    {
        $added = 0;
        $skipped = [];
        foreach (preg_split('/\R/', trim($request->validated('list'))) ?: [] as $n => $line) {
            $cells = array_map('trim', preg_split('/[;\t]/', $line) ?: []);
            if (count($cells) < 3 || $cells[0] === '' || $cells[1] === '' || mb_strlen($cells[0]) > 16 || mb_strlen($cells[1]) > 160) {
                $line !== '' && $skipped[] = 'baris '.($n + 1);

                continue;
            }
            $type = self::TYPE_WORDS[mb_strtolower($cells[2])] ?? null;
            if (! $type || Account::where('code', $cells[0])->exists()) {
                $skipped[] = $cells[0];

                continue;
            }
            Account::create(['code' => $cells[0], 'name' => $cells[1], 'type' => $type, 'is_bank' => in_array(mb_strtolower($cells[3] ?? ''), ['kas', 'bank', 'ya', '1'], true)]);
            $added++;
        }

        return back()->with($skipped ? 'warning' : 'success', "$added akun ditambahkan".($skipped ? '. Dilewati: '.implode(', ', array_slice($skipped, 0, 15)) : ''));
    }
}
