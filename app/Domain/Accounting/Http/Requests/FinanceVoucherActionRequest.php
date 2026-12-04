<?php

namespace App\Domain\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Isian aksi voucher: setujui (QR checker, opsional), tolak (alasan), tandatangani (QR signer, wajib). */
class FinanceVoucherActionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $qr = ['file', 'mimetypes:'.implode(',', FinanceVoucherRequest::QR_TYPES), 'max:4096'];

        return match (true) {
            $this->routeIs('*.reject') => ['note' => ['required', 'string', 'max:500']],
            $this->routeIs('*.sign') => ['qr' => ['required', ...$qr]],
            default => ['qr' => ['nullable', ...$qr]],
        };
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['note' => 'alasan penolakan', 'qr' => 'file QR'];
    }
}
