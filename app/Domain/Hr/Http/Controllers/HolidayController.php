<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\HolidayRequest;
use App\Domain\Hr\Models\Holiday;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    /** Libur nasional bertanggal tetap tiap tahun; libur keagamaan dan cuti bersama berubah dan diisi manual dari SKB 3 Menteri. */
    private const FIXED = ['01-01' => 'Tahun Baru Masehi', '05-01' => 'Hari Buruh Internasional', '06-01' => 'Hari Lahir Pancasila', '08-17' => 'Hari Kemerdekaan RI', '12-25' => 'Hari Raya Natal'];

    public function index(Request $request): Response
    {
        $canDeduct = $request->user()->can('cuti.kelola');

        return Inertia::render('admin/hr/holidays/index', [
            'table' => Table::make(Holiday::query(), $request)
                ->search(['name'])->sortable(['date', 'name'])->defaultSort('date', 'desc')
                ->filter('type', fn (Builder $q, $v) => $q->where('type', $v))
                ->filter('date_from', fn (Builder $q, $v) => $q->whereDate('date', '>=', $v))
                ->filter('date_to', fn (Builder $q, $v) => $q->whereDate('date', '<=', $v))
                ->map(fn (Holiday $h) => [
                    'id' => $h->id, 'date' => $h->date->toDateString(), 'name' => $h->name, 'type' => $h->type, 'type_label' => Holiday::TYPES[$h->type] ?? $h->type,
                    'update_url' => route('admin.hr.holidays.update', $h), 'destroy_url' => route('admin.hr.holidays.destroy', $h),
                    'deduct_url' => $canDeduct && $h->type === 'collective' ? route('admin.hr.holidays.deduct', $h) : null,
                ]),
            'filterOptions' => ['type' => Holiday::TYPES],
            'options' => ['years' => collect(range(Biz::today()->year, Biz::today()->year + 2))->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all()],
            'urls' => ['store' => route('admin.hr.holidays.store'), 'paste' => route('admin.hr.holidays.paste'), 'fixed' => route('admin.hr.holidays.fixed')],
        ]);
    }

    public function store(HolidayRequest $request): RedirectResponse
    {
        Holiday::create($request->validated());

        return back()->with('success', 'Hari libur ditambahkan.');
    }

    public function update(HolidayRequest $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($request->validated());

        return back()->with('success', 'Hari libur disimpan.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('success', 'Hari libur dihapus.');
    }

    /** Tempel daftar dari SKB 3 Menteri; tanggal yang sudah ada dilewati, baris yang salah dilaporkan. */
    public function paste(Request $request): RedirectResponse
    {
        $data = $request->validate(['list' => ['required', 'string', 'max:20000']], [], ['list' => 'daftar']);
        [$rows, $errors] = Holiday::parse($data['list']);
        $added = collect($rows)->filter(fn ($row) => Holiday::firstOrCreate(['date' => $row['date']], $row)->wasRecentlyCreated)->count();

        return back()->with($errors ? 'warning' : 'success', "$added hari libur ditambahkan.".($errors ? "\n".implode("\n", $errors) : ''));
    }

    public function fixed(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']], [], ['year' => 'tahun'])['year'];
        foreach (self::FIXED as $day => $name) {
            Holiday::firstOrCreate(['date' => "$year-$day"], ['name' => $name, 'type' => 'national']);
        }

        return back()->with('success', 'Libur tetap ditambahkan.');
    }

    /** Memotong 1 hari cuti tahunan dari tiap karyawan aktif yang punya saldo (kebijakan cuti bersama perusahaan). Aman diulang. */
    public function deduct(Holiday $holiday): RedirectResponse
    {
        $holiday->type === 'collective' || throw new DomainException('Hanya cuti bersama yang memotong cuti.');
        $result = $holiday->deductAnnualLeave();

        return back()->with('success', "{$result['applied']} karyawan dipotong, {$result['skipped']} dilewati (saldo kosong).");
    }
}
