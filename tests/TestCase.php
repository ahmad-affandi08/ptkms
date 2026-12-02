<?php

namespace Tests;

use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        // Tes yang berakhir dengan expectException tidak sempat mengembalikan waktu; jangan biarkan bocor ke tes berikutnya.
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Pengguna dengan peran setara peran lama (alias) supaya tes alur kerja tetap terbaca. */
    protected function userWith(string $alias, bool $active = true): User
    {
        [$role, $permissions] = match ($alias) {
            'admin' => [Access::DIREKTUR, []],
            'service_admin' => [Access::ADMIN_OPERASIONAL, []],
            'technician' => [Access::TEKNISI, []],
            'finance_maker' => [Access::KEUANGAN, []],
            'finance_checker' => [Access::MANAJER, []],
            'finance_signer' => ['', ['voucher.tandatangan']],
            'finance_viewer' => ['', ['voucher.lihat-semua']],
            'editor' => ['', ['konten.kelola']],
        };

        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => $active]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
