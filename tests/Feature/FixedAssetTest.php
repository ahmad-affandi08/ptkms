<?php

namespace Tests\Feature;

use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FixedAsset;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Depreciation;
use App\Domain\Accounting\Support\Reports;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Aset tetap: penyusutan garis lurus bulanan, pembatalan, pelepasan, kunci data, dan izin. */
class FixedAssetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->register(AccountingServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Chart::ensure();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    }

    private function manager(): User
    {
        return User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true]);
    }

    /** @param array<string, mixed> $attributes */
    private function asset(array $attributes = []): FixedAsset
    {
        return FixedAsset::create($attributes + [
            'code' => FixedAsset::nextCode(), 'name' => 'Mobil Operasional', 'category' => 'vehicle', 'acquired_on' => '2026-10-15', 'depreciation_start' => '2026-11-01',
            'cost' => 12000000, 'residual_value' => 0, 'useful_life_months' => 12, 'accumulated_opening' => 0, 'accumulated_depreciation' => 0,
        ]);
    }

    private function balance(string $code): float
    {
        return Reports::balance(Account::where('code', $code)->firstOrFail());
    }

    public function test_a_run_posts_one_balanced_journal_and_the_same_month_cannot_run_twice(): void
    {
        $a = $this->asset();
        $b = $this->asset(['name' => 'Laptop', 'cost' => 6000000, 'useful_life_months' => 6]);

        $journal = Depreciation::run(CarbonImmutable::parse('2026-11-15'));

        $this->assertSame('2026-11-30', $journal->date->toDateString());
        $this->assertSame(2000000.0, $journal->total());
        $this->assertSame(2000000.0, $this->balance('6600'));
        $this->assertSame(-2000000.0, $this->balance('1590')); // akumulasi penyusutan bersaldo kredit
        $this->assertSame(1000000.0, $a->fresh()->accumulated_depreciation);
        $this->assertSame(11000000.0, $a->fresh()->bookValue());
        $this->assertSame(1000000.0, $b->fresh()->accumulated_depreciation);

        $this->expectException(DomainException::class);
        Depreciation::run(CarbonImmutable::parse('2026-11-15'));
    }

    public function test_the_future_and_not_yet_started_assets_are_not_depreciated(): void
    {
        $this->asset(['depreciation_start' => '2027-01-01']);

        $this->assertCount(0, Depreciation::plan(CarbonImmutable::parse('2026-12-01')));
        $this->assertCount(1, Depreciation::plan(CarbonImmutable::parse('2027-01-01')));

        $this->expectException(DomainException::class);
        Depreciation::run(CarbonImmutable::parse('2027-01-01'));
    }

    public function test_the_last_month_takes_the_rounding_remainder_and_opening_accumulation_shortens_the_life(): void
    {
        $asset = $this->asset(['cost' => 1000000, 'useful_life_months' => 3, 'depreciation_start' => '2026-09-01']);
        $amounts = [];
        foreach (['2026-09', '2026-10', '2026-11', '2026-12'] as $month) {
            $plan = Depreciation::plan(CarbonImmutable::parse("{$month}-01"));
            $plan->isNotEmpty() && ($amounts[] = $plan->first()['amount']) && Depreciation::run(CarbonImmutable::parse("{$month}-01"));
        }
        $this->assertSame([333333.33, 333333.33, 333333.34], $amounts);
        $this->assertSame(0.0, $asset->fresh()->remaining());

        $opening = $this->asset(['cost' => 1200000, 'useful_life_months' => 12, 'accumulated_opening' => 1100000, 'accumulated_depreciation' => 1100000, 'depreciation_start' => '2026-11-01']);
        $this->assertSame(100000.0, Depreciation::plan(CarbonImmutable::parse('2026-11-01'))->firstWhere(fn ($r) => $r['asset']->is($opening))['amount']);
    }

    public function test_undoing_a_run_reverses_the_journal_and_the_accumulation(): void
    {
        $asset = $this->asset();
        $journal = Depreciation::run(CarbonImmutable::parse('2026-11-01'));

        $reversal = Depreciation::undo($journal);

        $this->assertSame($journal->id, $reversal->reversal_of_id);
        $this->assertSame(0.0, $asset->fresh()->accumulated_depreciation);
        $this->assertSame(0.0, $this->balance('6600'));
        $this->assertCount(1, Depreciation::plan(CarbonImmutable::parse('2026-11-01')));

        $this->expectException(DomainException::class);
        Depreciation::undo($journal);
    }

    public function test_disposal_posts_gain_or_loss_and_stops_depreciation(): void
    {
        $gain = $this->asset();
        Depreciation::run(CarbonImmutable::parse('2026-11-01')); // akumulasi 1.000.000, nilai buku 11.000.000
        $bank = Account::where('code', '1100')->firstOrFail();

        $journal = $gain->dispose(CarbonImmutable::parse('2026-12-10'), 12500000, $bank);

        $this->assertSame('disposed', $gain->fresh()->status);
        $this->assertSame($journal->id, $gain->fresh()->disposal_journal_id);
        $this->assertSame(12500000.0, $this->balance('1100'));
        $this->assertSame(1500000.0, $this->balance('4900')); // laba 12.500.000 − 11.000.000
        $this->assertSame(-12000000.0, $this->balance('1500')); // harga perolehan keluar dari akun aset
        $this->assertSame(0.0, $this->balance('1590')); // akumulasi ikut dihapus
        $this->assertCount(0, Depreciation::plan(CarbonImmutable::parse('2026-12-01')));

        $loss = $this->asset(['name' => 'Printer', 'cost' => 2000000, 'useful_life_months' => 20]);
        $loss->dispose(CarbonImmutable::parse('2026-12-10'), 0, null);
        $this->assertSame(2000000.0, $this->balance('6900')); // rugi sebesar nilai buku

        $this->expectException(DomainException::class);
        $gain->dispose(CarbonImmutable::parse('2026-12-11'), 0, null);
    }

    public function test_disposal_needs_a_receiving_account_when_there_are_proceeds_and_a_sane_date(): void
    {
        $asset = $this->asset();

        foreach ([[CarbonImmutable::parse('2026-12-10'), 100, null], [CarbonImmutable::parse('2026-10-01'), 0, null], [CarbonImmutable::parse('2027-01-10'), 0, null]] as [$date, $proceeds, $account]) {
            try {
                $asset->dispose($date, $proceeds, $account);
                $this->fail('Pelepasan seharusnya ditolak.');
            } catch (DomainException) {
                $this->assertSame('active', $asset->fresh()->status);
            }
        }
    }

    public function test_the_screens_save_lock_and_guard_assets(): void
    {
        $this->actingAs($this->manager());
        $payload = [
            'name' => 'Mobil', 'category' => 'vehicle', 'acquired_on' => '2026-12-01', 'depreciation_start' => '2026-12-15', 'cost' => 12000000, 'residual_value' => 0,
            'useful_life_months' => 12, 'accumulated_opening' => 0,
        ];

        $this->post('/admin/fixed-assets', ['cost' => 0, 'residual_value' => 5, 'accumulated_opening' => 1] + $payload)->assertSessionHasErrors(['cost', 'residual_value']);
        $this->post('/admin/fixed-assets', ['accumulated_opening' => 13000000] + $payload)->assertSessionHasErrors('accumulated_opening');
        $this->post('/admin/fixed-assets', $payload)->assertSessionHasNoErrors();

        $asset = FixedAsset::sole();
        $this->assertSame('AST-0001', $asset->code);
        $this->assertSame('2026-12-01', $asset->depreciation_start->toDateString()); // dibulatkan ke awal bulan

        $this->get('/admin/fixed-assets')->assertInertia(fn (Assert $p) => $p->where('totals.cost', 12000000)->has('table.data', 1)->where('can_manage', true));
        $this->get("/admin/fixed-assets/{$asset->id}")->assertInertia(fn (Assert $p) => $p->where('asset.monthly', 1000000)->where('deletable', true));
        $this->get('/admin/fixed-assets/depreciation?month=2026-12')->assertInertia(fn (Assert $p) => $p->where('total', 1000000)->has('plan', 1));

        $this->post('/admin/fixed-assets/depreciation', ['month' => '2026-12'])->assertSessionHas('success');
        $this->get('/admin/fixed-assets/depreciation?month=2026-12')->assertInertia(fn (Assert $p) => $p->has('plan', 0)->has('runs', 1));
        $this->assertSame(1000000.0, $asset->fresh()->accumulated_depreciation);

        // Setelah ada penyusutan: angka dasar dikunci, nama tetap bisa diubah, dan aset tidak bisa dihapus.
        $this->put("/admin/fixed-assets/{$asset->id}", ['name' => 'Mobil Baru', 'cost' => 99000000, 'useful_life_months' => 1] + $payload)->assertSessionHasNoErrors();
        $asset->refresh();
        $this->assertSame(['Mobil Baru', 12000000.0, 12], [$asset->name, $asset->cost, $asset->useful_life_months]);
        $this->delete("/admin/fixed-assets/{$asset->id}")->assertSessionHas('error');
        $this->assertModelExists($asset);

        // Jurnal penyusutan tidak dibalik manual dari layar jurnal.
        $journal = Journal::latest('id')->firstOrFail();
        $this->get('/admin/journals?filters[kind]=auto')->assertInertia(fn (Assert $p) => $p->where('table.data.0.number', $journal->number)->where('table.data.0.source', 'Aset tetap')->where('table.data.0.manual', false));
        $this->post("/admin/journals/{$journal->id}/reverse", ['reason' => 'salah'])->assertSessionHas('error');
        $this->assertFalse($journal->isReversed());

        // Pembatalan lewat Aset Tetap › Penyusutan.
        $this->post("/admin/fixed-assets/depreciation/{$journal->id}/undo")->assertSessionHas('success');
        $this->assertSame(0.0, $asset->fresh()->accumulated_depreciation);
    }

    public function test_a_payment_account_journals_the_acquisition_and_deleting_the_asset_reverses_it(): void
    {
        $this->actingAs($this->manager());
        $bank = Account::where('code', '1100')->firstOrFail();
        $payload = [
            'name' => 'Mobil', 'category' => 'vehicle', 'acquired_on' => '2026-12-01', 'depreciation_start' => '2026-12-01', 'cost' => 12000000, 'residual_value' => 0,
            'useful_life_months' => 12, 'accumulated_opening' => 0, 'acquisition_account_id' => $bank->id,
        ];

        $this->post('/admin/fixed-assets', $payload)->assertSessionHasNoErrors();
        $asset = FixedAsset::sole();
        $this->assertNotNull($asset->acquisition_journal_id);
        $this->assertSame(12000000.0, $this->balance('1500'));
        $this->assertSame(-12000000.0, $this->balance('1100'));
        $this->assertTrue(Journal::findOrFail($asset->acquisition_journal_id)->isFixedAssetEntry());

        $this->delete("/admin/fixed-assets/{$asset->id}")->assertSessionHas('success');
        $this->assertModelMissing($asset);
        $this->assertSame(0.0, $this->balance('1500'));
        $this->assertSame(0.0, $this->balance('1100'));

        // Tanpa akun pembayaran atau sebelum tanggal mulai pencatatan: tidak dijurnalkan.
        $this->post('/admin/fixed-assets', ['acquisition_account_id' => ''] + $payload)->assertSessionHasNoErrors();
        Setting::put(['start_date' => '2026-12-15'], 'accounting');
        $this->post('/admin/fixed-assets', $payload)->assertSessionHasNoErrors();
        $this->assertSame([null, null], FixedAsset::orderBy('id')->pluck('acquisition_journal_id')->all());
    }

    public function test_viewers_read_but_cannot_change_assets(): void
    {
        $asset = $this->asset();
        $viewer = User::factory()->withRole('', 'akuntansi.lihat')->create(['is_active' => true]);

        $this->actingAs($viewer);
        $this->get('/admin/fixed-assets')->assertOk()->assertInertia(fn (Assert $p) => $p->where('can_manage', false));
        $this->get("/admin/fixed-assets/{$asset->id}")->assertOk();
        $this->post('/admin/fixed-assets/depreciation', ['month' => '2026-11'])->assertForbidden();
        $this->post("/admin/fixed-assets/{$asset->id}/dispose", ['disposed_on' => '2026-12-10', 'proceeds' => 0])->assertForbidden();
        $this->get('/admin/fixed-assets/create')->assertForbidden();

        $this->actingAs(User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true]));
        $this->get('/admin/fixed-assets')->assertForbidden();
    }
}
