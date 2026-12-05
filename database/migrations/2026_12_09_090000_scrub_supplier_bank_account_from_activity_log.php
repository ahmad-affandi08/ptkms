<?php

use App\Domain\Purchasing\Models\Supplier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Rekening pemasok terenkripsi di tabel suppliers, tetapi sempat tercatat sebagai teks biasa di log audit; hapus dari baris lama. */
return new class extends Migration
{
    public function up(): void
    {
        $types = ['supplier', Supplier::class];

        DB::table('activity_log')->whereIn('subject_type', $types)->where('properties', 'like', '%bank_account%')->orderBy('id')->each(function (object $row): void {
            $properties = json_decode((string) $row->properties, true);
            if (! is_array($properties)) {
                return;
            }
            foreach (['attributes', 'old'] as $key) {
                unset($properties[$key]['bank_account']);
            }
            DB::table('activity_log')->where('id', $row->id)->update(['properties' => json_encode($properties, JSON_UNESCAPED_UNICODE)]);
        });
    }
};
