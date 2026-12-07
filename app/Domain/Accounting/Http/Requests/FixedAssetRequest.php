<?php

namespace App\Domain\Accounting\Http\Requests;

use App\Domain\Accounting\Models\FixedAsset;
use App\Support\Biz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Izin `aset.kelola` ditegakkan middleware rute. */
class FixedAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cost = (float) $this->input('cost', 0);
        $depreciable = max(0.0, $cost - (float) $this->input('residual_value', 0));

        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(FixedAsset::CATEGORIES))],
            'serial_number' => ['nullable', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'acquired_on' => ['required', 'date', 'before_or_equal:'.Biz::today()->toDateString()],
            'depreciation_start' => ['required', 'date', 'after_or_equal:acquired_on'],
            'cost' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'residual_value' => ['required', 'numeric', 'min:0', 'lt:cost'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'accumulated_opening' => ['required', 'numeric', 'min:0', 'lte:'.$depreciable],
            'asset_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('type', 'asset')],
            'accumulated_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('type', 'asset')],
            'acquisition_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('is_active', true)],
            'expense_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('type', 'expense')],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama aset', 'category' => 'kategori', 'acquired_on' => 'tanggal perolehan', 'depreciation_start' => 'mulai disusutkan', 'cost' => 'harga perolehan',
            'residual_value' => 'nilai sisa', 'useful_life_months' => 'umur ekonomis', 'accumulated_opening' => 'akumulasi penyusutan awal',
            'asset_account_id' => 'akun aset', 'accumulated_account_id' => 'akun akumulasi', 'expense_account_id' => 'akun beban', 'acquisition_account_id' => 'akun pembayaran',
        ];
    }
}
