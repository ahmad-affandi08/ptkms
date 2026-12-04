<?php

namespace App\Domain\FieldService\Http\Requests;

use App\Domain\FieldService\Models\ServiceReport;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Unggahan foto dan lampiran laporan servis (disk privat). Jenis dan ukuran diperiksa di sini. */
class ServiceReportMediaRequest extends FormRequest
{
    /** Koleksi => batas jumlah berkas (null = tanpa batas). */
    public const COLLECTIONS = ['before' => 6, 'after' => 6, 'problem' => 4, 'attachments' => null];

    public function authorize(): bool
    {
        return (bool) $this->user()?->canAny(['servis.kelola', 'servis.kerjakan']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $photo = $this->input('collection') !== 'attachments';

        return [
            'collection' => ['required', Rule::in(array_keys(self::COLLECTIONS))],
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:8192', $photo ? 'mimes:jpg,jpeg,png,webp' : 'mimes:pdf,doc,docx'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['files' => 'berkas', 'files.*' => 'berkas'];
    }

    /**
     * Batas jumlah foto dihitung bersama yang sudah tersimpan.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $collection = (string) $this->input('collection');
            $max = self::COLLECTIONS[$collection] ?? null;
            $report = $this->route('serviceReport');
            if ($max === null || $validator->errors()->isNotEmpty() || ! is_numeric($report)) {
                return;
            }
            $existing = ServiceReport::query()->visibleTo($this->user())->find((int) $report)?->getMedia($collection)->count() ?? 0;
            if ($existing + count((array) $this->file('files')) > $max) {
                $validator->errors()->add('files', "Maksimal {$max} berkas di koleksi ini (sudah ada {$existing}).");
            }
        }];
    }
}
