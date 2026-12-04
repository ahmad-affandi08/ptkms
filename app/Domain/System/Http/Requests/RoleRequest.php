<?php

namespace App\Domain\System\Http\Requests;

use App\Domain\System\Support\Accounts;
use App\Support\Access;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $role = $this->route('role');

        return ! $role instanceof Role || Accounts::roleEditable($this->user(), $role);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Role|null $role */
        $role = $this->route('role');
        $system = $role && in_array($role->name, Access::SYSTEM_ROLES, true);

        return [
            // Peran bawaan tidak bisa diganti namanya: nama dari permintaan diabaikan.
            'name' => $system ? ['nullable'] : ['required', 'string', 'max:60', Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role?->id)],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Access::all()), function (string $attribute, mixed $value, Closure $fail) {
                // Hanya hak akses yang dipegang sendiri yang boleh diberikan (mencegah menaikkan hak).
                $this->user()->can($value) || $fail('Anda tidak memegang hak akses ini.');
            }],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama peran', 'permissions' => 'hak akses', 'permissions.*' => 'hak akses'];
    }
}
