<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\Field;

/**
 * Kanvas tanda tangan (jari/stylus/mouse). Nilainya PNG data URL.
 * shortcut: disimpan sebagai teks di kolom JSON `details` (±20 KB per tanda tangan); pindahkan ke media bila jadi masalah.
 */
class SignaturePad extends Field
{
    protected string $view = 'filament.forms.signature-pad';

    protected function setUp(): void
    {
        parent::setUp();

        // Nilai ini nanti dimasukkan ke <img src> di PDF, jadi hanya PNG data URL berukuran wajar yang diterima.
        $this->rules(['nullable', 'string', 'starts_with:data:image/png;base64,', 'max:300000']);
    }
}
