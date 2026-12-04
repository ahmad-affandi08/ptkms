<?php

namespace Tests\Unit;

use App\Domain\Payroll\Support\Bpjs;
use App\Domain\Payroll\Support\PayrollSettings;
use App\Domain\Payroll\Support\Pph21;
use App\Domain\Payroll\Support\TerTables;
use App\Domain\Payroll\Support\Thr;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Mesin pajak dan BPJS diuji terhadap contoh resmi di Lampiran PMK 168/2023 (Tuan A, B, D, G, H, I, F), bukan angka karangan.
 */
class PayrollEngineTest extends TestCase
{
    public function test_ter_tables_are_complete_and_ordered(): void
    {
        foreach (['A' => 43, 'B' => 39, 'C' => 40] as $cat => $limits) {
            $this->assertCount($limits, TerTables::LIMITS[$cat]);
            $this->assertCount($limits + 1, TerTables::RATES[$cat]);
            $this->assertSame(TerTables::LIMITS[$cat], collect(TerTables::LIMITS[$cat])->sort()->values()->all(), "batas $cat berurutan");
            $this->assertSame(TerTables::RATES[$cat], collect(TerTables::RATES[$cat])->sort()->values()->all(), "tarif $cat tidak turun");
            $rates = TerTables::RATES[$cat];
            $this->assertSame(34.0, (float) end($rates));
        }
    }

    public function test_ptkp_and_categories(): void
    {
        $this->assertSame(54_000_000, Pph21::ptkp('TK/0'));
        $this->assertSame(58_500_000, Pph21::ptkp('K/0'));
        $this->assertSame(58_500_000, Pph21::ptkp('TK/1'));
        $this->assertSame(63_000_000, Pph21::ptkp('K/1'));
        $this->assertSame(67_500_000, Pph21::ptkp('TK/3'));
        $this->assertSame(72_000_000, Pph21::ptkp('K/3'));
        foreach (['TK/0' => 'A', 'TK/1' => 'A', 'K/0' => 'A', 'TK/2' => 'B', 'TK/3' => 'B', 'K/1' => 'B', 'K/2' => 'B', 'K/3' => 'C'] as $status => $cat) {
            $this->assertSame($cat, Pph21::category($status), $status);
        }
        $this->assertSame('K/2', Pph21::statusFor('K', 2));
        $this->assertSame('TK/0', Pph21::statusFor('TK', 0));
        $this->assertSame('K/3', Pph21::statusFor('K/I', 9));
    }

    public function test_ter_matches_the_pmk_168_examples(): void
    {
        $this->assertSame(3_910_400, Pph21::ter('K/0', 30_080_000));   // Tuan A: 13%
        $this->assertSame(4_911_200, Pph21::ter('K/0', 35_080_000));   // 14%
        $this->assertSame(9_014_400, Pph21::ter('K/0', 50_080_000));   // 18%
        $this->assertSame(1_400_000, Pph21::ter('TK/0', 17_500_000));  // Tuan D: 8%
        $this->assertSame(1_085_000, Pph21::ter('TK/0', 15_500_000));  // Tuan B: 7%
        $this->assertSame(13_777_062, Pph21::ter('TK/0', 65_605_059)); // Tuan G: 21%
        $this->assertSame(34_000, Pph21::ter('K/2', 6_800_000));       // Tuan H kategori B: 0,5%
        $this->assertSame(10_450_000, Pph21::ter('K/1', 55_000_000));  // Tuan I kategori B: 19%
        $this->assertSame(3_300_000, Pph21::ter('K/3', 30_000_000));   // Tuan F kategori C: 11%
        $this->assertSame(0, Pph21::ter('TK/0', 5_400_000));           // batas atas lapisan 0% termasuk
        $this->assertSame(13_500, Pph21::ter('TK/0', 5_400_001));      // 0,25% dibulatkan ke bawah
        $this->assertSame(0, Pph21::ter('K/3', 6_600_000));
        $this->assertSame(0, Pph21::ter('TK/0', 0));
        $this->assertSame(24_000_000, Pph21::ter('TK/0', 100_000_000)); // A: lapisan 24%
    }

    public function test_ter_layers_around_boundaries(): void
    {
        $this->assertSame(25.0, TerTables::rate('A', 125_000_000));
        $this->assertSame(26.0, TerTables::rate('A', 125_000_001));
        $this->assertSame(34.0, TerTables::rate('A', 5_000_000_000));
        $this->assertSame(24.0, TerTables::rate('A', 103_000_000));
    }

    public function test_progressive_tax_rounds_taxable_income_down_to_thousands(): void
    {
        $this->assertSame(0, Pph21::progressive(0));
        $this->assertSame(280_000, Pph21::progressive(5_600_000));
        $this->assertSame(280_000, Pph21::progressive(5_600_999));
        $this->assertSame(3_000_000, Pph21::progressive(60_000_000));
        $this->assertSame(3_000_000 + 28_500_000 + 33_215_000, Pph21::progressive(382_860_000)); // Tuan A
        // 5% x 60 jt + 15% x 190 jt + 25% x 250 jt + 30% x 50 jt: lapisan 30% dimulai di atas Rp500 juta
        $this->assertSame(3_000_000 + 28_500_000 + 62_500_000 + 15_000_000, Pph21::progressive(550_000_000));
    }

    public function test_final_month_matches_pmk_examples(): void
    {
        // Tuan A (K/0), Desember 2024: bruto 450.960.000, iuran pensiun 1,2 juta + zakat 2,4 juta, sudah dipotong 50.120.000.
        $a = Pph21::finalMonth('K/0', 450_960_000, 1_200_000 + 2_400_000, 12, 50_120_000);
        $this->assertSame(6_000_000, $a['job_cost']);
        $this->assertSame(441_360_000, $a['net']);
        $this->assertSame(58_500_000, $a['ptkp']);
        $this->assertSame(382_860_000, $a['taxable']);
        $this->assertSame(64_715_000, $a['annual_tax']);
        $this->assertSame(14_595_000, $a['due']);

        // Tuan D (TK/0) berhenti Agustus: bruto 140 juta, 8 bulan, pensiun 800 ribu, sudah dipotong 9,8 juta: lebih potong 3,62 juta.
        $d = Pph21::finalMonth('TK/0', 140_000_000, 800_000, 8, 9_800_000);
        $this->assertSame(4_000_000, $d['job_cost']);
        $this->assertSame(81_200_000, $d['taxable']);
        $this->assertSame(6_180_000, $d['annual_tax']);
        $this->assertSame(-3_620_000, $d['due']);

        // Tuan B (TK/0) mulai September, Desember: 62 juta, 4 bulan, pensiun 400 ribu, sudah dipotong 3.255.000.
        $b = Pph21::finalMonth('TK/0', 62_000_000, 400_000, 4, 3_255_000);
        $this->assertSame(2_000_000, $b['job_cost']);
        $this->assertSame(5_600_000, $b['taxable']);
        $this->assertSame(-2_975_000, $b['due']);
    }

    public function test_no_tax_id_pays_twenty_percent_more(): void
    {
        $this->assertSame((int) floor(3_910_400 * 1.2), Pph21::ter('K/0', 30_080_000, true));
        $a = Pph21::finalMonth('K/0', 450_960_000, 3_600_000, 12, 0, true);
        $this->assertSame((int) floor(64_715_000 * 1.2), $a['annual_tax']);
    }

    public function test_gross_up_makes_the_allowance_equal_the_tax_it_covers(): void
    {
        $salary = 20_000_000;
        $allowance = Pph21::grossUp(fn (int $t) => Pph21::ter('TK/0', $salary + $t));
        $tax = Pph21::ter('TK/0', $salary + $allowance);
        $this->assertLessThanOrEqual(1, abs($tax - $allowance));
        $this->assertGreaterThan(0, $allowance);
        $this->assertSame(0, Pph21::grossUp(fn (int $t) => Pph21::ter('TK/0', 4_000_000 + $t)));
    }

    public function test_bpjs_contributions_and_wage_caps(): void
    {
        $s = PayrollSettings::DEFAULTS;
        $all = ['kes' => true, 'jht' => true, 'jp' => true, 'jkk' => true, 'jkm' => true];

        $a = Bpjs::compute(10_000_000, $all, $s);
        $this->assertSame([400_000, 100_000, 370_000, 200_000, 200_000, 100_000, 24_000, 30_000], [
            $a['kes_employer'], $a['kes_employee'], $a['jht_employer'], $a['jht_employee'], $a['jp_employer'], $a['jp_employee'], $a['jkk'], $a['jkm'],
        ]);

        $b = Bpjs::compute(20_000_000, $all, $s);
        $this->assertSame(480_000, $b['kes_employer']);               // batas upah Kesehatan Rp12 juta
        $this->assertSame(120_000, $b['kes_employee']);
        $this->assertSame(210_948, $b['jp_employer']);                // batas upah JP
        $this->assertSame(105_474, $b['jp_employee']);
        $this->assertSame(740_000, $b['jht_employer']);               // JHT tanpa batas upah

        $none = Bpjs::compute(10_000_000, ['kes' => true], $s);
        $this->assertSame(0, $none['jht_employee'] + $none['jp_employee'] + $none['jkk'] + $none['jkm']);
        $this->assertSame(0, Bpjs::compute(10_000_000, [], $s)['kes_employer']);
        $this->assertSame(50_000, Bpjs::compute(10_000_000, ['jkk' => true, 'jkk_rate' => 0.5], $s)['jkk']);
    }

    public function test_thr_is_one_month_after_a_year_and_proportional_before(): void
    {
        $ref = Carbon::parse('2026-03-20');
        $this->assertSame(10_000_000, Thr::amount(10_000_000, Carbon::parse('2025-03-20'), $ref));
        $this->assertSame(10_000_000, Thr::amount(10_000_000, Carbon::parse('2020-01-01'), $ref));
        $this->assertSame(1_666_666, Thr::amount(10_000_000, Carbon::parse('2026-01-01'), $ref));       // 2 bulan penuh
        $this->assertSame(2_500_000, Thr::amount(10_000_000, Carbon::parse('2026-01-01'), $ref, 15));   // 19 hari sisa dibulatkan
        $this->assertSame(0, Thr::amount(10_000_000, Carbon::parse('2026-03-01'), $ref));
        $this->assertSame(0, Thr::amount(10_000_000, Carbon::parse('2026-04-01'), $ref));
        $this->assertSame(9, Thr::months(Carbon::parse('2025-06-10'), $ref));
        $this->assertSame(11, Thr::months(Carbon::parse('2025-03-21'), $ref));
    }
}
