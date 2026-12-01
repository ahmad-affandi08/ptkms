<?php

namespace App\Filament\Pages;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

/**
 * Halaman profil (ganti password sendiri). Nama dan email adalah identitas login dan dipakai untuk
 * email penugasan, jadi hanya admin yang boleh mengubahnya; yang lain hanya mengganti password.
 */
class EditProfile extends BaseEditProfile
{
    private function isAdmin(): bool
    {
        return auth()->user()?->can('pengguna.kelola') ?? false;
    }

    protected function getNameFormComponent(): Component
    {
        return TextInput::make('name')->label('Nama')->required()->maxLength(255)
            ->disabled(fn () => ! $this->isAdmin())->dehydrated(fn () => $this->isAdmin());
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')->label('Email')->email()->required()->maxLength(255)->unique(ignoreRecord: true)
            ->disabled(fn () => ! $this->isAdmin())->dehydrated(fn () => $this->isAdmin())
            ->helperText(fn () => $this->isAdmin() ? null : 'Untuk mengganti email, hubungi admin.');
    }
}
