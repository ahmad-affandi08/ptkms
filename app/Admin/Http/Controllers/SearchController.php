<?php

namespace App\Admin\Http\Controllers;

use App\Admin\Registry;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pencarian data untuk palet Ctrl+K: hanya yang boleh dilihat pengguna, paling banyak 5 baris per jenis. */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        return response()->json(['results' => mb_strlen($term) < 2 ? [] : Registry::search($request->user() ?? abort(403), mb_substr($term, 0, 60))]);
    }
}
