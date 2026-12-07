<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kontak dan catatan aktivitas yang dikelola dari halaman pelanggan. */
class CustomerContactController extends SalesController
{
    public function store(Request $request, string $customer): RedirectResponse
    {
        $customer = $this->editable($request, $customer);
        $customer->contacts()->create($this->validated($request));

        return back()->with('success', 'Kontak ditambahkan.');
    }

    public function update(Request $request, string $customer, string $contact): RedirectResponse
    {
        $customer = $this->editable($request, $customer);
        $customer->contacts()->findOrFail($contact)->update($this->validated($request));

        return back()->with('success', 'Kontak disimpan.');
    }

    public function destroy(Request $request, string $customer, string $contact): RedirectResponse
    {
        $customer = $this->editable($request, $customer);
        $customer->contacts()->findOrFail($contact)->delete();

        return back()->with('success', 'Kontak dihapus.');
    }

    /** Aktivitas dari halaman pelanggan; waktu bawaannya sekarang. */
    public function activity(Request $request, string $customer): RedirectResponse
    {
        $user = $request->user();
        $customer = Customer::visibleTo($user)->findOrFail($customer);
        $this->abortUnless($user->can('pelanggan.kelola'));
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(CrmActivity::TYPES))],
            'happened_at' => ['nullable', 'date'],
            'summary' => ['required', 'string', 'max:255'],
            'next_follow_up' => ['nullable', 'date', 'after_or_equal:'.Biz::today()->toDateString()],
        ]);
        $customer->activities()->create([...$data, 'happened_at' => $data['happened_at'] ?? now(), 'user_id' => $user->id]);

        return back()->with('success', 'Aktivitas dicatat.');
    }

    private function editable(Request $request, string $customer): Customer
    {
        $customer = Customer::visibleTo($request->user())->findOrFail($customer);
        $this->abortUnless($customer->editableBy($request->user()));

        return $customer;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_primary' => ['boolean'],
        ]);

        return [...$data, 'is_primary' => (bool) ($data['is_primary'] ?? false)];
    }
}
