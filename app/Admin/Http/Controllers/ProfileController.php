<?php

namespace App\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('admin/profile', [
            'profile' => ['name' => $request->user()->name, 'email' => $request->user()->email, 'can_edit_identity' => $request->user()->can('pengguna.kelola')],
            'urls' => ['update' => route('admin.profile.update')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        // Sama seperti panel lama: nama dan email hanya diubah pemegang izin pengguna.kelola; yang lain hanya kata sandi.
        $identity = $user->can('pengguna.kelola');
        $data = $request->validate([
            'name' => [$identity ? 'required' : 'prohibited', 'string', 'max:120'],
            'email' => [$identity ? 'required' : 'prohibited', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ]);

        $user->update(array_filter(['name' => $data['name'] ?? null, 'email' => $data['email'] ?? null, 'password' => $data['password'] ?? null], fn ($v) => $v !== null));

        return back()->with('success', 'Profil disimpan.');
    }
}
