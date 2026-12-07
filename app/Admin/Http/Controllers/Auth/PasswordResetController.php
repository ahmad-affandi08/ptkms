<?php

namespace App\Admin\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    public function request(): Response
    {
        return Inertia::render('admin/auth/forgot-password', ['urls' => ['email' => route('admin.password.email'), 'login' => route('admin.login')]]);
    }

    /** Jawaban sama apa pun hasilnya, supaya alamat yang terdaftar tidak bisa ditebak. */
    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        return back()->with('success', 'Bila alamat itu terdaftar, tautan pengaturan ulang kata sandi sudah dikirim.');
    }

    public function reset(Request $request, string $token): Response
    {
        return Inertia::render('admin/auth/reset-password', [
            'token' => $token, 'email' => (string) $request->query('email', ''),
            'urls' => ['update' => route('admin.password.update'), 'login' => route('admin.login')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => ['required'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', PasswordRule::default()]]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
            activity('akses')->causedBy($user)->performedOn($user)->event('password_reset')->log('Kata sandi diatur ulang lewat tautan email');
        });

        $status === Password::PASSWORD_RESET || throw ValidationException::withMessages(['email' => __($status)]);

        return redirect()->route('admin.login')->with('status', 'Kata sandi diubah. Silakan masuk.');
    }
}
