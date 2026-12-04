<?php

namespace App\Domain\Purchasing\Console;

use App\Filament\Resources\PurchaseOrderResource;
use App\Filament\Resources\SupplierBillResource;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Models\User;
use App\Support\Bell;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Harian: bagian utang diingatkan tagihan yang jatuh tempo (3 hari ke depan atau terlewat); pembelian diingatkan barang yang terlambat datang. */
class PurchasingReminders extends Command
{
    protected $signature = 'purchasing:remind';

    protected $description = 'Ingatkan tagihan pemasok jatuh tempo dan pesanan pembelian yang terlambat';

    public function handle(): void
    {
        $bills = SupplierBill::open()->whereDate('due_date', '<=', today()->addDays(3))->get();
        if ($bills->isNotEmpty()) {
            $body = $bills->count().' tagihan pemasok jatuh tempo dalam 3 hari atau terlewat, total '.Money::rp((float) $bills->sum(fn (SupplierBill $b) => $b->outstanding())).'.';
            $this->tell('hutang.kelola', 'bills', 'Tagihan pemasok jatuh tempo', $body, SupplierBillResource::getUrl());
        }

        $late = PurchaseOrder::whereIn('status', ['approved', 'partial'])->whereDate('expected_date', '<', today())->count();
        $late > 0 && $this->tell('pembelian.kelola', 'orders', 'Barang pesanan terlambat', "$late pesanan pembelian lewat perkiraan tiba.", PurchaseOrderResource::getUrl());
    }

    private function tell(string $permission, string $key, string $title, string $body, string $url): void
    {
        foreach (User::permission($permission)->where('is_active', true)->get() as $user) {
            Cache::add("purchasing.remind.$key.{$user->id}.".today()->toDateString(), true, now()->addDay()) && Bell::send($user, $title, $body, $url, 'Lihat');
        }
    }
}
