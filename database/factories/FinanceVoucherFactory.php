<?php

namespace Database\Factories;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceVoucher>
 */
class FinanceVoucherFactory extends Factory
{
    protected $model = FinanceVoucher::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'maker_id' => User::factory()->withRole(Access::KEUANGAN),
            'pay_to' => 'PT Pemasok '.fake()->company(),
            'voucher_date' => today(),
            'amount_in_words' => 'Satu juta rupiah',
            'bank_name' => 'BCA',
        ];
    }

    /** Voucher dengan satu baris item sebesar $amount (total ikut dihitung). */
    public function withItem(float $amount = 1000000): static
    {
        return $this->afterCreating(function (FinanceVoucher $voucher) use ($amount) {
            $voucher->items()->create(['acc_no' => '5-1001', 'account_name' => 'Biaya servis', 'description' => 'Servis alat', 'amount' => $amount]);
            $voucher->refreshTotal();
        });
    }
}
