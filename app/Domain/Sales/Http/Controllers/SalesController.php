<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

abstract class SalesController extends Controller
{
    /** Filter yang sudah menyala saat daftar dibuka pertama kali (pilihan "Semua" mematikannya). */
    protected function defaultFilter(Request $request, string $name, string $value): void
    {
        $filters = (array) $request->query('filters', []);
        array_key_exists($name, $filters) || $request->query->set('filters', [...$filters, $name => $value]);
    }

    protected function abortUnless(bool $allowed): void
    {
        abort_unless($allowed, 403);
    }
}
