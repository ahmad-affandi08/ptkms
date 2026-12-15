<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Staff;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\Quotation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Kotak masuk persetujuan: semua yang menunggu keputusan SATU pengguna. `query()` adalah satu-satunya sumber aturan "siapa boleh memutuskan apa"
 * (SDM memakai `Staff::*Query`, selebihnya mengulang `canDecideBy()` modelnya dalam SQL); hitungan, daftar, detail, dan aksi semuanya lewat situ.
 */
final class PersetujuanFeed
{
    public const PAGE = 40;

    public const MAX = 200;

    /** Jenis yang diputuskan di layar mobile atau (sign) diserahkan ke tampilan lengkap. */
    public const KINDS = ['leave', 'overtime', 'correction', 'claim', 'loan', 'trip', 'settlement', 'quotation', 'order', 'payment', 'voucher', 'sign'];

    /** Jenis yang punya layar detail di mobile (tanda tangan voucher butuh unggah QR, tetap di tampilan lengkap). */
    public const DETAIL_KINDS = ['leave', 'overtime', 'correction', 'claim', 'loan', 'trip', 'settlement', 'quotation', 'order', 'payment', 'voucher'];

    /** Kunci segmen filter → [label, jenis yang dicakup]. */
    public const FILTERS = [
        'leave' => ['Cuti', ['leave']], 'overtime' => ['Lembur', ['overtime']], 'correction' => ['Koreksi', ['correction']], 'claim' => ['Klaim', ['claim']], 'loan' => ['Pinjaman', ['loan']], 'trip' => ['Dinas', ['trip', 'settlement']],
        'quotation' => ['Penawaran', ['quotation']], 'order' => ['Pembelian', ['order']], 'payment' => ['Pembayaran', ['payment']], 'voucher' => ['Voucher', ['voucher', 'sign']],
    ];

    /** Sejak kapan baris menunggu keputusan (ekspresi SQL): dasar urutan dan umur permintaan. */
    private const SINCE = [
        'leave' => 'coalesce(manager_at, created_at)', 'overtime' => 'created_at', 'correction' => 'created_at', 'claim' => 'created_at', 'loan' => 'created_at',
        'trip' => 'coalesce(step1_at, submitted_at, created_at)', 'settlement' => 'coalesce(settlement_submitted_at, updated_at)',
        'quotation' => 'updated_at', 'order' => 'updated_at', 'payment' => 'created_at', 'voucher' => 'coalesce(submitted_at, updated_at)', 'sign' => 'coalesce(approved_at, updated_at)',
    ];

    /** Relasi yang dimuat daftar. */
    private const WITH = [
        'leave' => ['employee', 'type'], 'overtime' => ['employee'], 'correction' => ['employee'], 'claim' => ['employee'], 'loan' => ['employee'], 'trip' => ['employee', 'days'], 'settlement' => ['employee', 'days'],
        'quotation' => ['customer'], 'order' => ['supplier'], 'payment' => ['supplier'], 'voucher' => ['maker'], 'sign' => ['maker'],
    ];

    /**
     * Yang menunggu keputusan pengguna ini pada satu jenis; null bila pengguna tidak berhak memutuskan jenis itu sama sekali.
     * Pemisahan tugas ada di sini: pembuat tidak pernah memutuskan miliknya sendiri.
     *
     * @return Builder<Model>|null
     */
    public static function query(string $kind, User $user): ?Builder
    {
        /** @var Builder<Model>|null $query */
        $query = match ($kind) {
            'leave' => Staff::leaveQuery($user),
            'overtime' => Staff::overtimeQuery($user),
            'correction' => Staff::correctionQuery($user),
            'claim' => Staff::claimQuery($user),
            'loan' => Staff::loanQuery($user),
            'trip' => Staff::tripQuery($user),
            'settlement' => $user->can('perjalanan.cairkan') ? BusinessTrip::where('settlement_status', 'submitted')->whereDoesntHave('employee', fn ($e) => $e->where('user_id', $user->id)) : null,
            'quotation' => self::quotations($user),
            'order' => $user->can('pembelian.setujui') ? self::notBy(PurchaseOrder::where('status', 'pending_approval'), 'created_by', $user) : null,
            'payment' => $user->can('hutang.setujui') ? self::notBy(SupplierPayment::where('status', 'pending'), 'created_by', $user) : null,
            'voucher' => $user->can('voucher.periksa') ? self::notBy(FinanceVoucher::where('status', 'submitted'), 'maker_id', $user) : null,
            'sign' => $user->can('voucher.tandatangan')
                ? self::notBy(self::notBy(FinanceVoucher::where('status', 'approved'), 'maker_id', $user), 'checker_id', $user) : null,
            default => null,
        };

        return $query;
    }

    /**
     * Jumlah per jenis (satu query hitung tiap jenis); hanya jenis yang boleh diputuskan pengguna ini.
     *
     * @return array<string, int>
     */
    public static function counts(User $user): array
    {
        $counts = [];
        foreach (self::KINDS as $kind) {
            $query = self::query($kind, $user);
            $query && $counts[$kind] = $query->count();
        }

        return $counts;
    }

    /** Jumlah item yang menunggu keputusan pengguna ini (untuk Beranda); sama dengan banyaknya baris daftar tanpa batas halaman. */
    public static function count(User $user): int
    {
        return array_sum(self::counts($user));
    }

    /** Berapa item menunggu keputusan pengguna ini lebih dari sekian hari (untuk pengingat pagi). */
    public static function overdue(User $user, int $days): int
    {
        $before = now()->subDays($days);
        $total = 0;
        foreach (self::KINDS as $kind) {
            $total += (int) self::query($kind, $user)?->whereRaw(self::SINCE[$kind].' < ?', [$before])->count();
        }

        return $total;
    }

    /** Satu baris menurut jenis dan id, hanya bila masih menunggu keputusan pengguna ini. */
    public static function find(string $kind, int $id, User $user): ?Model
    {
        return self::query($kind, $user)?->whereKey($id)->first();
    }

    /**
     * Yang menunggu, paling lama menunggu lebih dulu, paling banyak `$limit`; `more` bila masih ada lagi. Tiap jenis diambil `$limit + 1` baris
     * teratas, yang pasti mencakup bagiannya dalam urutan gabungan.
     *
     * @param  array<string, int>  $counts  hasil counts(): menentukan jenis yang boleh dan tidak kosong
     * @return array{items: list<array<string, mixed>>, more: bool}
     */
    public static function for(User $user, string $filter, int $limit, array $counts): array
    {
        $kinds = array_values(array_filter(self::FILTERS[$filter][1] ?? self::KINDS, fn (string $k) => ($counts[$k] ?? 0) > 0));
        $take = $limit + 1;
        /** @var Collection<int, array<string, mixed>> $rows */
        $rows = new Collection;

        foreach ($kinds as $kind) {
            $query = self::query($kind, $user);
            if (! $query) {
                continue;
            }
            $table = $query->getModel()->getTable();
            $models = $query->select("$table.*")->selectRaw(self::SINCE[$kind].' as since_at')->with(self::WITH[$kind])->orderBy('since_at')->orderBy("$table.id")->limit($take)->get();
            foreach ($models as $m) {
                $rows->push(self::item($kind, $m));
            }
        }

        $sorted = $rows->sortBy('sort')->values();

        return [
            'items' => array_values($sorted->take($limit)->map(function (array $r) {
                unset($r['sort']);

                return $r;
            })->all()),
            'more' => $sorted->count() > $limit,
        ];
    }

    /** Umur permintaan: "3 hari", "5 jam". */
    public static function age(CarbonInterface $since): string
    {
        return $since->diffForHumans(['parts' => 1, 'syntax' => CarbonInterface::DIFF_ABSOLUTE]);
    }

    /** Kota tujuan dari hari yang sudah dimuat (tanpa query tambahan per baris). */
    public static function destination(BusinessTrip $t): string
    {
        return $t->days->pluck('city')->map(fn ($c) => trim((string) $c))->filter()->unique()->implode(', ') ?: '-';
    }

    /** @return array<string, mixed> */
    private static function item(string $kind, Model $m): array
    {
        $since = Carbon::parse((string) $m->getAttribute('since_at'));
        $filter = (string) array_key_first(array_filter(self::FILTERS, fn (array $f) => in_array($kind, $f[1], true)));
        $url = $kind === 'sign' ? route('admin.accounting.finance-vouchers.show', $m) : route('admin.mobile.persetujuan.show', [$kind, $m->getKey()]);
        [$title, $who, $sub, $amount] = match (true) {
            $m instanceof LeaveRequest => [$m->type->name, $m->employee->full_name, $m->period().' · '.AjuanFeed::num($m->days).' hari', null],
            $m instanceof OvertimeRequest => ['Lembur', $m->employee->full_name, $m->date->translatedFormat('D, j M').' · '.substr($m->start_time, 0, 5).'–'.substr($m->end_time, 0, 5).' · '.AjuanFeed::num($m->hours).' jam', null],
            $m instanceof AttendanceCorrection => ['Koreksi absensi', $m->employee->full_name, $m->date->translatedFormat('D, j M Y').' · '.$m->reason, null],
            $m instanceof ExpenseClaim => ['Klaim '.mb_strtolower($m->categoryLabel()), $m->employee->full_name, $m->spent_on->translatedFormat('D, j M').' · '.$m->description, Money::rp($m->amount)],
            $m instanceof EmployeeLoan => ['Pinjaman '.Money::rp($m->amount), $m->employee->full_name, $m->installments.' cicilan · '.$m->reason, Money::rp($m->monthly).'/bulan'],
            $m instanceof BusinessTrip && $kind === 'settlement' => ['Pertanggungjawaban dinas', $m->employee->full_name, self::destination($m).' · '.$m->number, 'Biaya '.Money::rp($m->actual_total)],
            $m instanceof BusinessTrip => ['Dinas ke '.self::destination($m), $m->employee->full_name, $m->depart_on->translatedFormat('j M').' – '.$m->return_on->translatedFormat('j M Y').' · '.BusinessTrip::spanDays($m->depart_on, $m->return_on).' hari', 'Uang muka '.Money::rp($m->total_advance)],
            $m instanceof Quotation => ["Penawaran $m->number", $m->customer->name, $m->subject ?: 'Menunggu persetujuan diskon', Money::in($m->total, $m->currency)],
            $m instanceof PurchaseOrder => ["Pesanan pembelian $m->number", $m->supplier->name, $m->subject ?: 'Menunggu persetujuan', Money::in($m->total, $m->currency)],
            $m instanceof SupplierPayment => ["Pembayaran pemasok $m->number", $m->supplier->name, 'Dibayar '.$m->paid_on->translatedFormat('j M Y'), Money::in($m->amount, $m->currency)],
            $m instanceof FinanceVoucher && $kind === 'sign' => ["Tanda tangan voucher $m->voucher_no", $m->pay_to, 'Dibuat '.($m->maker->name ?? '-').' · selesaikan di tampilan lengkap', Money::rp($m->total_amount)],
            $m instanceof FinanceVoucher => ["Voucher $m->voucher_no", $m->pay_to, 'Dibuat '.($m->maker->name ?? '-'), Money::rp($m->total_amount)],
            default => ['-', null, null, null],
        };

        return [
            'sort' => $since->getTimestamp() * 1000 + (int) $m->getKey() % 1000, 'key' => "$kind-{$m->getKey()}", 'kind' => $kind, 'filter' => $filter,
            'title' => $title, 'who' => $who, 'sub' => $sub, 'amount' => $amount, 'age' => self::age($since), 'late' => $since->diffInHours() >= 72,
            'url' => $url, 'external' => $kind === 'sign',
        ];
    }

    /** @return Builder<Quotation>|null */
    private static function quotations(User $user): ?Builder
    {
        $free = $user->can('penjualan.diskon-bebas');
        if (! $free && ! $user->can('penjualan.setujui-diskon')) {
            return null;
        }

        // Selaras Quotation::canApproveLevel(): diskon bebas memutuskan semua tingkat, setujui-diskon hanya sampai tingkat manajer.
        return self::notBy(Quotation::where('status', 'pending_approval')->when(! $free, fn (Builder $q) => $q->whereIn('approval_level', ['none', 'manager'])), 'owner_id', $user);
    }

    /**
     * Pembuat tidak memutuskan miliknya sendiri; kolom kosong tetap lolos (sama seperti `!==` di canDecideBy()).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function notBy(Builder $query, string $column, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull($column)->orWhere($column, '!=', $user->id));
    }
}
