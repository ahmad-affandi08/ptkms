<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_EDITOR = 'editor';

    public const ROLE_SERVICE_ADMIN = 'service_admin';

    public const ROLE_TECHNICIAN = 'technician';

    public const ROLE_FINANCE_MAKER = 'finance_maker';

    public const ROLE_FINANCE_CHECKER = 'finance_checker';

    public const ROLE_FINANCE_SIGNER = 'finance_signer';

    public const ROLES = [
        self::ROLE_ADMIN => 'Admin (semua akses)',
        self::ROLE_EDITOR => 'Editor (konten & pesan)',
        self::ROLE_SERVICE_ADMIN => 'Admin servis (laporan & teknisi)',
        self::ROLE_TECHNICIAN => 'Teknisi (laporan yang ditugaskan)',
        self::ROLE_FINANCE_MAKER => 'Finance - Maker (membuat voucher)',
        self::ROLE_FINANCE_CHECKER => 'Finance - Checker (menyetujui voucher)',
        self::ROLE_FINANCE_SIGNER => 'Finance - Signer (menandatangani voucher)',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** Konten situs dan pesan masuk. */
    public function canManageContent(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_EDITOR], true);
    }

    /** Membuat dan menugaskan laporan servis, serta mengelola teknisi. */
    public function canManageService(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_SERVICE_ADMIN], true);
    }

    public function isTechnician(): bool
    {
        return $this->role === self::ROLE_TECHNICIAN;
    }

    /** Boleh membuka menu Keuangan: tiga peran finance, plus admin untuk melihat (tanpa wewenang alur persetujuan). */
    public function canViewFinance(): bool
    {
        return $this->isAdmin() || in_array($this->role, [self::ROLE_FINANCE_MAKER, self::ROLE_FINANCE_CHECKER, self::ROLE_FINANCE_SIGNER], true);
    }
}
