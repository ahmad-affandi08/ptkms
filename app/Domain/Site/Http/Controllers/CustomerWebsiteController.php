<?php

namespace App\Domain\Site\Http\Controllers;

use App\Domain\Sales\Models\Customer;
use App\Domain\Site\Http\Requests\CustomerWebsiteRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/** Bagian "Tampil di website sebagai klien" pada pelanggan; data penjualan tetap di CustomerController. */
class CustomerWebsiteController extends Controller
{
    public function update(CustomerWebsiteRequest $request, Customer $customer): RedirectResponse
    {
        $data = $request->validated();
        $customer->update([
            'show_on_site' => (bool) ($data['show_on_site'] ?? false),
            'site_url' => $data['site_url'] ?? null,
            'site_sort' => (int) ($data['site_sort'] ?? 0),
        ]);

        if ($request->hasFile('logo')) {
            $customer->clearMediaCollection('images');
            $customer->addMediaFromRequest('logo')->toMediaCollection('images');
        } elseif ($request->boolean('remove_logo')) {
            $customer->clearMediaCollection('images');
        }

        return back()->with('success', 'Tampilan klien di website disimpan.');
    }
}
