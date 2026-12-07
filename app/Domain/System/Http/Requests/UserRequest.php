<?php

namespace App\Domain\System\Http\Requests;

use App\Domain\System\Support\Accounts;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

class UserRequest extends FormRequest
{
    /** Akun yang diubah (null saat membuat); di luar cakupan pengguna ini → 404, di atas hak aksesnya → 403. */
    public function target(): ?User
    {
        $id = $this->route('user');
        if ($id === null) {
            return null;
        }
        $user = Accounts::visibleTo($this->user())->findOrFail((int) $id);
        abort_unless(Accounts::manageable($this->user(), $user), 403);

        return $user;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $target = $this->target();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target?->id)],
            'password' => [$target ? 'nullable' : 'required', 'string', Password::default()],
            'is_active' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', Rule::in(Accounts::assignableRoles($this->user())->keys()->all())],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama', 'email' => 'email', 'password' => 'kata sandi', 'roles' => 'peran', 'roles.*' => 'peran', 'is_active' => 'status aktif'];
    }

    /** @return array<int, \Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $target = $this->target();
            if (! $target || $validator->errors()->isNotEmpty() || ! Accounts::isLastDirector($target)) {
                return;
            }
            // Akun Direktur terakhir tidak boleh kehilangan perannya atau dinonaktifkan, supaya sistem selalu punya pemegang kendali penuh.
            $direktur = Role::where('name', Access::DIREKTUR)->value('id');
            if (! in_array($direktur, array_map('intval', (array) $this->input('roles')), true)) {
                $validator->errors()->add('roles', 'Harus ada minimal satu Direktur aktif.');
            }
            if (! $this->boolean('is_active')) {
                $validator->errors()->add('is_active', 'Harus ada minimal satu Direktur aktif.');
            }
        }];
    }
}
