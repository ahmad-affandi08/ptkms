<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Models\Currency;
use App\Domain\Accounting\Models\ExchangeRate;
use App\Domain\Accounting\Support\Fx;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Mata uang dan kurs harian. Melihat butuh akuntansi.lihat; mengubah butuh kurs.kelola (rute). Rupiah adalah mata uang dasar dan tidak punya kurs. */
class CurrencyController extends Controller
{
    public function index(Request $request): Response
    {
        $latest = ExchangeRate::query()->orderByDesc('rate_date')->get()->unique('currency_code')->keyBy('currency_code');

        return Inertia::render('admin/accounting/currencies/index', [
            'currencies' => Currency::query()->orderByRaw("code = 'IDR' desc")->orderBy('code')->get()->map(fn (Currency $c) => [
                'code' => $c->code, 'name' => $c->name, 'symbol' => $c->symbol, 'is_active' => $c->is_active, 'is_base' => $c->code === Fx::BASE,
                'rate' => $latest[$c->code]->rate ?? null, 'rate_date' => ($latest[$c->code] ?? null)?->rate_date->toDateString(),
                'url' => $c->code === Fx::BASE ? null : route('admin.accounting.currencies.show', $c->code), 'update_url' => route('admin.accounting.currencies.update', $c->code),
            ])->values()->all(),
            'can_manage' => (bool) $request->user()?->can('kurs.kelola'),
            'urls' => ['store' => route('admin.accounting.currencies.store'), 'revaluation' => route('admin.accounting.fx-revaluation.index')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'name' => ['required', 'string', 'max:60'],
            'symbol' => ['required', 'string', 'max:8'],
        ]);
        $code = strtoupper($data['code']);
        Currency::query()->whereKey($code)->exists() && throw new DomainException("Mata uang {$code} sudah ada.");
        Currency::create(['code' => $code, 'name' => $data['name'], 'symbol' => $data['symbol'], 'is_active' => true]);

        return redirect()->route('admin.accounting.currencies.show', $code)->with('success', "Mata uang {$code} ditambahkan. Isi kursnya.");
    }

    public function update(Request $request, string $currency): RedirectResponse
    {
        $model = Currency::query()->findOrFail($currency);
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'symbol' => ['required', 'string', 'max:8'], 'is_active' => ['required', 'boolean']]);
        ($model->code === Fx::BASE && ! $data['is_active']) && throw new DomainException('Rupiah adalah mata uang dasar dan tidak bisa dinonaktifkan.');
        $model->update($data);

        return back()->with('success', 'Mata uang disimpan.');
    }

    public function show(Request $request, string $currency): Response
    {
        $model = Currency::query()->findOrFail($currency);
        $model->code === Fx::BASE && abort(404);

        return Inertia::render('admin/accounting/currencies/show', [
            'currency' => ['code' => $model->code, 'name' => $model->name, 'symbol' => $model->symbol, 'is_active' => $model->is_active],
            'rates' => $model->rates()->limit(200)->get()->map(fn (ExchangeRate $r) => ['id' => $r->id, 'date' => $r->rate_date->toDateString(), 'rate' => $r->rate, 'delete_url' => route('admin.accounting.exchange-rates.destroy', $r)])->values()->all(),
            'can_manage' => (bool) $request->user()?->can('kurs.kelola'),
            'today' => Biz::today()->toDateString(),
            'urls' => ['index' => route('admin.accounting.currencies.index'), 'rate' => route('admin.accounting.currencies.rates.store', $model->code), 'update' => route('admin.accounting.currencies.update', $model->code)],
        ]);
    }

    /** Kurs untuk satu tanggal; mengisi tanggal yang sama lagi mengganti kursnya. */
    public function storeRate(Request $request, string $currency): RedirectResponse
    {
        $model = Currency::query()->findOrFail($currency);
        $model->code === Fx::BASE && throw new DomainException('Rupiah tidak punya kurs.');
        $data = $request->validate([
            'rate_date' => ['required', 'date', 'before_or_equal:'.Biz::today()->toDateString()],
            'rate' => ['required', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        ExchangeRate::query()->updateOrCreate(['currency_code' => $model->code, 'rate_date' => $data['rate_date']], ['rate' => $data['rate'], 'created_by' => $request->user()?->id]);

        return back()->with('success', 'Kurs disimpan.');
    }

    public function destroyRate(ExchangeRate $exchangeRate): RedirectResponse
    {
        $exchangeRate->delete();

        return back()->with('success', 'Kurs dihapus.');
    }
}
