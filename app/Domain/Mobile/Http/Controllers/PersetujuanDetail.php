<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\FinanceVoucherLog;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\BusinessTripDay;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Overtime;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\Quotation;
use App\Models\User;
use App\Support\Biz;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Isi layar detail persetujuan per jenis: ringkasan, angka (mata uang dokumen), lampiran, riwayat, dan teks tombol keputusan. */
final class PersetujuanDetail
{
    /** Batas panjang catatan tolak/kembalikan sama dengan controller desktop tiap jenis. */
    public const NOTE_MAX = ['leave' => 255, 'overtime' => 255, 'correction' => 255, 'claim' => 500, 'loan' => 500, 'trip' => 500, 'settlement' => 500, 'quotation' => 255, 'order' => 255, 'payment' => 255, 'voucher' => 500];

    /** @return array<string, mixed> */
    public static function for(string $kind, Model $m, User $user): array
    {
        $base = match (true) {
            $m instanceof LeaveRequest => self::leave($m),
            $m instanceof OvertimeRequest => self::overtime($m),
            $m instanceof AttendanceCorrection => self::correction($m),
            $m instanceof ExpenseClaim => self::claim($m, $user),
            $m instanceof EmployeeLoan => self::loan($m),
            $m instanceof BusinessTrip && $kind === 'settlement' => self::settlement($m, $user),
            $m instanceof BusinessTrip => self::trip($m),
            $m instanceof Quotation => self::quotation($m, $user),
            $m instanceof PurchaseOrder => self::order($m),
            $m instanceof SupplierPayment => self::payment($m),
            $m instanceof FinanceVoucher => self::voucher($m),
            default => abort(404),
        };

        return [
            'kind' => $kind, 'attachments' => [], 'history' => [], 'lines' => [], 'lines_title' => null, 'totals' => [], 'hero' => null, 'notes' => [],
            ...$base,
            'note_max' => self::NOTE_MAX[$kind],
        ];
    }

    private static function when(CarbonInterface|string|null $at): ?string
    {
        return $at === null ? null : Carbon::parse($at)->timezone(Biz::timezone())->translatedFormat('j M Y, H:i');
    }

    /** @return array{status_label: string, tone: string} */
    private static function pending(string $label): array
    {
        return ['status_label' => $label, 'tone' => 'amber'];
    }

    /**
     * Baris label–nilai yang terisi saja.
     *
     * @param  list<array{0: string, 1: string}|null>  $rows
     * @return list<array{0: string, 1: string}>
     */
    private static function rows(array $rows): array
    {
        return array_values(array_filter($rows, fn (?array $r) => $r !== null && filled($r[1])));
    }

    /** @return array<string, mixed> */
    private static function leave(LeaveRequest $r): array
    {
        $r->loadMissing(['employee', 'type']);
        $type = $r->type;
        $hrStage = $r->status === 'pending_hr';
        $history = [['label' => 'Diajukan', 'at' => self::when($r->created_at), 'by' => null, 'note' => null]];
        $hrStage && $history[] = ['label' => 'Disetujui atasan', 'at' => self::when($r->manager_at), 'by' => User::whereKey($r->manager_id)->value('name'), 'note' => $r->manager_note];

        return [
            'title' => $type->name, 'who' => $r->employee->full_name, ...self::pending(LeaveRequest::STATUSES[$r->status] ?? $r->status),
            'since' => self::when($r->manager_at ?? $r->created_at),
            'rows' => self::rows([
                ['Tanggal', $r->period()],
                ['Lama', AjuanFeed::num($r->days).' hari'.($r->half_day ? ($r->half_day === 'am' ? ' (pagi, kerja siang)' : ' (siang, kerja pagi)') : '')],
                ['Alasan', (string) $r->reason],
                ['Bisa dihubungi', (string) $r->contact_phone],
                $type->uses_balance ? ['Sisa cuti setelah ini', AjuanFeed::num(LeaveLedger::available($r->employee, $type)).' hari'] : null,
            ]),
            'attachments' => $r->getMedia('attachments')->map(fn (Media $m) => ['id' => $m->id, 'name' => $m->file_name, 'url' => route('admin.hr.leave-requests.attachments.show', [$r, $m->id])])->all(),
            'history' => $history,
            'confirm' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function overtime(OvertimeRequest $r): array
    {
        $r->loadMissing('employee');

        return [
            'title' => 'Lembur', 'who' => $r->employee->full_name, ...self::pending(OvertimeRequest::STATUSES[$r->status] ?? $r->status), 'since' => self::when($r->created_at),
            'rows' => self::rows([
                ['Tanggal', $r->date->translatedFormat('l, j F Y')], ['Jam', substr($r->start_time, 0, 5).' – '.substr($r->end_time, 0, 5)],
                ['Lama', AjuanFeed::num($r->hours).' jam'], ['Jenis hari', Overtime::DAY_TYPES[$r->day_type] ?? $r->day_type],
                ['Setara upah', AjuanFeed::num($r->weighted_hours).' jam'], ['Pekerjaan', (string) $r->reason],
            ]),
            'history' => [['label' => 'Diajukan', 'at' => self::when($r->created_at), 'by' => null, 'note' => null]],
            'confirm' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function claim(ExpenseClaim $c, User $user): array
    {
        $c->loadMissing('employee');

        return [
            'title' => 'Klaim '.mb_strtolower($c->categoryLabel()), 'who' => $c->employee->full_name, ...self::pending(ExpenseClaim::STATUSES[$c->status] ?? $c->status), 'since' => self::when($c->created_at),
            'hero' => ['label' => 'Jumlah klaim', 'value' => $c->amountLabel(), 'sub' => $c->number],
            'rows' => self::rows([
                ['Tanggal pengeluaran', $c->spent_on->translatedFormat('l, j F Y')], ['Jenis', $c->categoryLabel()], ['Keterangan', $c->description],
            ]),
            'attachments' => $c->canSeeReceiptsBy($user) ? $c->receiptList() : [],
            'history' => [['label' => 'Diajukan', 'at' => self::when($c->created_at), 'by' => null, 'note' => null]],
            'confirm' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function loan(EmployeeLoan $l): array
    {
        $l->loadMissing('employee');

        return [
            'title' => 'Pinjaman karyawan', 'who' => $l->employee->full_name, ...self::pending(EmployeeLoan::STATUSES[$l->status] ?? $l->status), 'since' => self::when($l->created_at),
            'hero' => ['label' => 'Jumlah pinjaman', 'value' => $l->amountLabel(), 'sub' => $l->number],
            'rows' => self::rows([
                ['Cicilan', $l->installments.'× '.Money::rp($l->monthly).' (terakhir menyesuaikan)'], ['Keperluan', $l->reason],
                ['Mulai dipotong', 'Gaji bulan depan setelah disetujui dan dicairkan Keuangan'],
            ]),
            'history' => [['label' => 'Diajukan', 'at' => self::when($l->created_at), 'by' => null, 'note' => null]],
            'confirm' => 'Pinjaman disetujui lalu dicairkan Keuangan; cicilan dipotong otomatis dari slip gaji.',
        ];
    }

    /** @return array<string, mixed> */
    private static function correction(AttendanceCorrection $r): array
    {
        $r->loadMissing('employee');

        return [
            'title' => 'Koreksi absensi', 'who' => $r->employee->full_name, ...self::pending(AttendanceCorrection::STATUSES[$r->status] ?? $r->status), 'since' => self::when($r->created_at),
            'rows' => self::rows([
                ['Tanggal', $r->date->translatedFormat('l, j F Y')],
                ['Jam masuk', $r->clock_in ? substr($r->clock_in, 0, 5) : ''], ['Jam pulang', $r->clock_out ? substr($r->clock_out, 0, 5) : ''],
                ['Alasan', (string) $r->reason],
            ]),
            'history' => [['label' => 'Diajukan', 'at' => self::when($r->created_at), 'by' => null, 'note' => null]],
            'confirm' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function trip(BusinessTrip $t): array
    {
        $t->loadMissing(['employee', 'days', 'approver1', 'approver2']);
        $history = [['label' => 'Diajukan', 'at' => self::when($t->submitted_at ?? $t->created_at), 'by' => null, 'note' => null]];
        $t->status === 'pending_2' && $history[] = ['label' => 'Disetujui atasan 1', 'at' => self::when($t->step1_at), 'by' => $t->approver1?->name, 'note' => $t->step1_note];
        $second = $t->approver2_id && $t->approver2_id !== $t->approver1_id;
        $stage = $t->status === 'pending_2' ? 'Tahap 2 dari 2 (persetujuan akhir)' : 'Tahap 1 dari '.($second ? '2' : '1');
        $days = $t->days;
        $expenses = [];
        foreach (BusinessTripDay::COSTS as $col => $label) {
            $expenses[] = [$label, round((float) $days->sum($col), 2)];
        }
        $expenses[] = ['Hotel'.($t->hotel_nights > 0 ? " {$t->hotel_nights} malam" : ''), (float) $t->hotel_total];
        $expenses[] = ['Uang makan'.($t->meal_days > 0 ? " {$t->meal_days} hari" : ''), (float) $t->meal_total];

        return [
            'title' => 'Dinas ke '.PersetujuanFeed::destination($t), 'who' => $t->employee->full_name, ...self::pending(BusinessTrip::STATUSES[$t->status] ?? $t->status),
            'since' => self::when($t->step1_at ?? $t->submitted_at ?? $t->created_at),
            'hero' => ['label' => 'Uang muka', 'value' => Money::rp($t->total_advance), 'sub' => $t->number],
            'rows' => self::rows([
                ['Tahap', $stage],
                ['Tanggal', $t->depart_on->translatedFormat('j M').' – '.$t->return_on->translatedFormat('j M Y').' ('.BusinessTrip::spanDays($t->depart_on, $t->return_on).' hari)'],
                ['Berangkat dari', (string) $t->origin_city],
                ['Keperluan', implode(', ', array_map(fn ($k) => BusinessTrip::TYPES[(int) $k] ?? (string) $k, (array) $t->types))],
                ['Pembayaran', BusinessTrip::PAY_METHODS[$t->pay_method] ?? ''],
            ]),
            'lines_title' => 'Rencana per hari',
            'lines' => $days->map(fn (BusinessTripDay $d) => [
                'name' => $d->date->translatedFormat('D, j M').' · '.(trim((string) $d->city) ?: '-'), 'sub' => trim((string) $d->customer) ?: null, 'amount' => Money::rp($d->total()),
            ])->all(),
            'totals' => [
                ...array_map(fn (array $e) => ['label' => $e[0], 'value' => Money::rp($e[1]), 'strong' => false], array_values(array_filter($expenses, fn (array $e) => $e[1] > 0))),
                ['label' => 'Total uang muka', 'value' => Money::rp($t->total_advance), 'strong' => true],
            ],
            'history' => $history,
            'confirm' => $second && $t->status === 'pending_1'
                ? 'Perjalanan diteruskan ke penyetuju akhir. Uang muka diproses Keuangan setelah persetujuan akhir.'
                : 'Perjalanan disetujui dan uang muka '.Money::rp($t->total_advance).' diteruskan ke Keuangan untuk dicairkan.',
        ];
    }

    /** @return array<string, mixed> */
    private static function settlement(BusinessTrip $t, User $user): array
    {
        $t->loadMissing(['employee', 'days']);
        $expenses = [];
        foreach (BusinessTripDay::COSTS as $col => $label) {
            $expenses[] = [$label, round((float) $t->days->sum(BusinessTripDay::actual($col)), 2)];
        }
        $expenses[] = ['Hotel', (float) $t->actual_hotel];
        $expenses[] = ['Uang makan', (float) $t->actual_meal];
        $balance = (float) $t->settlement_balance;
        $outcome = match (true) {
            $balance > 0 => ['Disetor kembali ke perusahaan', Money::rp($balance)],
            $balance < 0 => ['Kurang bayar kepada pemohon', Money::rp(-$balance)],
            default => ['Selisih', 'Pas dengan uang muka'],
        };

        return [
            'title' => 'Pertanggungjawaban dinas', 'who' => $t->employee->full_name, ...self::pending('Menunggu verifikasi Keuangan'), 'since' => self::when($t->settlement_submitted_at),
            'hero' => ['label' => 'Biaya sebenarnya', 'value' => Money::rp($t->actual_total), 'sub' => $t->number],
            'rows' => self::rows([
                ['Tujuan', PersetujuanFeed::destination($t)],
                ['Tanggal', $t->depart_on->translatedFormat('j M').' – '.$t->return_on->translatedFormat('j M Y')],
                ['Uang muka', Money::rp($t->total_advance)],
                $outcome,
                ['Catatan pemohon', (string) $t->settlement_note],
            ]),
            'lines_title' => 'Biaya sebenarnya',
            'lines' => array_map(fn (array $e) => ['name' => $e[0], 'sub' => null, 'amount' => Money::rp($e[1])], array_values(array_filter($expenses, fn (array $e) => $e[1] > 0))),
            'totals' => [['label' => 'Total biaya', 'value' => Money::rp($t->actual_total), 'strong' => true]],
            'attachments' => $t->canSeeReceiptsBy($user) ? array_map(fn (array $r) => ['id' => $r['id'], 'name' => $r['name'], 'url' => $r['url']], $t->receiptList(false)) : [],
            'history' => [['label' => 'Dikirim ke Keuangan', 'at' => self::when($t->settlement_submitted_at), 'by' => null, 'note' => null]],
            'confirm' => 'Pertanggungjawaban dinyatakan selesai. Selisih terhadap uang muka ditindaklanjuti Keuangan.',
        ];
    }

    /** @return array<string, mixed> */
    private static function quotation(Quotation $q, User $user): array
    {
        $q->loadMissing(['customer', 'owner', 'lines']);
        $cur = $q->currency;
        $net = $q->toBase((float) $q->subtotal - (float) $q->discount_total);
        $cost = (float) $q->lines->sum(fn ($l) => $l->qty * $l->cost);
        $margin = $user->can('harga-beli.lihat') && $cost > 0 && $net > 0 ? round(($net - $cost) / $net * 100, 1) : null;
        $level = ['manager' => 'manajer', 'director' => 'direktur'][$q->approval_level] ?? null;

        return [
            'title' => "Penawaran $q->number", 'who' => $q->customer->name, ...self::pending(Quotation::STATUSES[$q->status] ?? $q->status), 'since' => self::when($q->updated_at),
            'hero' => ['label' => 'Total penawaran', 'value' => Money::in($q->total, $cur), 'sub' => $q->isForeign() ? 'Kurs '.number_format($q->rateValue(), 2, ',', '.').' · setara '.Money::rp($q->toBase((float) $q->total)) : null],
            'rows' => self::rows([
                ['Perihal', (string) $q->subject], ['Diajukan oleh', (string) $q->owner?->name],
                ['Tanggal', $q->quote_date->translatedFormat('j M Y')], ['Berlaku sampai', $q->valid_until->translatedFormat('j M Y')],
                ['Diskon tertinggi', AjuanFeed::num($q->maxDiscount()).'%'],
                ['Perlu persetujuan', $level ? ucfirst($level) : ''],
                ['Margin', $margin !== null ? AjuanFeed::num($margin).'%' : ''],
                ['Syarat', (string) $q->terms], ['Catatan', (string) $q->notes],
            ]),
            'lines_title' => 'Rincian',
            'lines' => $q->lines->map(fn ($l) => [
                'name' => $l->description, 'sub' => AjuanFeed::num($l->qty).' '.$l->unit.' × '.Money::in($l->unit_price, $cur).((float) $l->discount_pct > 0 ? ' · diskon '.AjuanFeed::num($l->discount_pct).'%' : ''),
                'amount' => Money::in($l->line_total, $cur),
            ])->all(),
            'totals' => array_values(array_filter([
                ['label' => 'Subtotal', 'value' => Money::in($q->subtotal, $cur), 'strong' => false],
                (float) $q->discount_total > 0 ? ['label' => 'Diskon', 'value' => '− '.Money::in($q->discount_total, $cur), 'strong' => false] : null,
                (float) $q->tax_total > 0 ? ['label' => 'Pajak', 'value' => Money::in($q->tax_total, $cur), 'strong' => false] : null,
                ['label' => 'Total', 'value' => Money::in($q->total, $cur), 'strong' => true],
            ])),
            'history' => [['label' => 'Diajukan', 'at' => self::when($q->updated_at), 'by' => $q->owner?->name, 'note' => null]],
            'confirm' => 'Penawaran dengan diskon ini disetujui dan bisa dikirim sales ke pelanggan.',
        ];
    }

    /** @return array<string, mixed> */
    private static function order(PurchaseOrder $o): array
    {
        $o->loadMissing(['supplier', 'warehouse', 'creator', 'lines']);
        $cur = $o->currency;

        return [
            'title' => "Pesanan pembelian $o->number", 'who' => $o->supplier->name, ...self::pending(PurchaseOrder::STATUSES[$o->status] ?? $o->status), 'since' => self::when($o->updated_at),
            'hero' => ['label' => 'Total pesanan', 'value' => Money::in($o->total, $cur), 'sub' => $o->isForeign() ? 'Kurs '.number_format($o->rateValue(), 2, ',', '.').' · setara '.Money::rp($o->toBase((float) $o->total)) : null],
            'rows' => self::rows([
                ['Perihal', (string) $o->subject], ['Dibuat oleh', (string) $o->creator?->name], ['Gudang', (string) $o->warehouse->name],
                ['Tanggal pesan', $o->order_date->translatedFormat('j M Y')], ['Perkiraan tiba', $o->expected_date?->translatedFormat('j M Y') ?? ''],
                ['Syarat', (string) $o->terms], ['Catatan', (string) $o->notes],
            ]),
            'lines_title' => 'Rincian',
            'lines' => $o->lines->map(fn ($l) => [
                'name' => $l->description, 'sub' => AjuanFeed::num($l->qty).' '.$l->unit.' × '.Money::in($l->unit_price, $cur).((float) $l->discount_pct > 0 ? ' · diskon '.AjuanFeed::num($l->discount_pct).'%' : ''),
                'amount' => Money::in($l->line_total, $cur),
            ])->all(),
            'totals' => array_values(array_filter([
                ['label' => 'Subtotal', 'value' => Money::in($o->subtotal, $cur), 'strong' => false],
                (float) $o->discount_total > 0 ? ['label' => 'Diskon', 'value' => '− '.Money::in($o->discount_total, $cur), 'strong' => false] : null,
                (float) $o->tax_total > 0 ? ['label' => 'Pajak', 'value' => Money::in($o->tax_total, $cur), 'strong' => false] : null,
                ['label' => 'Total', 'value' => Money::in($o->total, $cur), 'strong' => true],
            ])),
            'history' => [['label' => 'Diajukan', 'at' => self::when($o->updated_at), 'by' => $o->creator?->name, 'note' => null]],
            'confirm' => 'Pesanan disetujui dan siap dikirim ke pemasok serta diterima barangnya.',
        ];
    }

    /** @return array<string, mixed> */
    private static function payment(SupplierPayment $p): array
    {
        $p->loadMissing(['supplier', 'creator', 'allocations.bill']);
        $cur = $p->currency;

        return [
            'title' => "Pembayaran pemasok $p->number", 'who' => $p->supplier->name, ...self::pending(SupplierPayment::STATUSES[$p->status] ?? $p->status), 'since' => self::when($p->created_at),
            'hero' => ['label' => 'Jumlah dibayar', 'value' => Money::in($p->amount, $cur), 'sub' => $p->isForeign() ? 'Kurs '.number_format($p->rateValue(), 2, ',', '.').' · setara '.Money::rp($p->toBase((float) $p->amount)) : null],
            'rows' => self::rows([
                ['Diajukan oleh', (string) $p->creator?->name], ['Tanggal bayar', $p->paid_on->translatedFormat('j M Y')],
                ['Cara', InvoicePayment::METHODS[$p->method] ?? (string) $p->method],
                ['Dari akun', $p->account_id ? (string) Account::find($p->account_id)?->label() : ''],
                ['Referensi', (string) $p->reference], ['Catatan', (string) $p->notes],
            ]),
            'lines_title' => 'Tagihan yang dibayar',
            'lines' => $p->allocations->map(fn ($a) => [
                'name' => $a->bill->number, 'sub' => $a->bill->supplier_invoice_no ? 'Faktur pemasok '.$a->bill->supplier_invoice_no : null, 'amount' => Money::in($a->amount, $cur),
            ])->all(),
            'totals' => [['label' => 'Total', 'value' => Money::in($p->amount, $cur), 'strong' => true]],
            'history' => [['label' => 'Diajukan', 'at' => self::when($p->created_at), 'by' => $p->creator?->name, 'note' => null]],
            'confirm' => 'Menyetujui berarti membayar: tagihan dilunasi dan jurnal pembayaran dibuat. Tindakan ini tidak bisa dibatalkan dari sini.',
        ];
    }

    /** @return array<string, mixed> */
    private static function voucher(FinanceVoucher $v): array
    {
        $v->loadMissing(['maker', 'items', 'logs.user']);

        return [
            'title' => "Voucher $v->voucher_no", 'who' => $v->pay_to, ...self::pending(FinanceVoucher::STATUSES[$v->status] ?? $v->status), 'since' => self::when($v->submitted_at ?? $v->updated_at),
            'hero' => ['label' => 'Total voucher', 'value' => Money::rp($v->total_amount), 'sub' => $v->voucher_no],
            'rows' => self::rows([
                ['Dibuat oleh', (string) $v->maker?->name], ['Tanggal', (string) $v->voucher_date?->translatedFormat('j M Y')],
                ['Bank', (string) $v->bank_name], ['Terbilang', (string) $v->amount_in_words], ['Catatan', (string) $v->note],
            ]),
            'lines_title' => 'Rincian',
            'lines' => $v->items->map(fn ($i) => [
                'name' => $i->description ?: $i->account_name, 'sub' => "$i->acc_no · $i->account_name", 'amount' => Money::rp($i->amount),
            ])->all(),
            'totals' => [['label' => 'Total', 'value' => Money::rp($v->total_amount), 'strong' => true]],
            'history' => $v->logs->reverse()->map(fn (FinanceVoucherLog $l) => [
                'label' => FinanceVoucherLog::ACTIONS[$l->action] ?? $l->action, 'at' => self::when($l->created_at), 'by' => $l->user?->name, 'note' => $l->note,
            ])->values()->all(),
            'confirm' => 'Voucher disetujui dan diteruskan ke penandatangan.',
        ];
    }
}
