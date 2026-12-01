<?php

namespace App\Policies;

use App\Models\User;

/**
 * Satu kebijakan untuk semua model konten situs: hanya admin dan editor yang boleh menyentuhnya.
 * Admin servis dan teknisi masuk ke panel yang sama tapi tidak melihat menu ini.
 */
class ContentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function view(User $user): bool
    {
        return $user->canManageContent();
    }

    public function create(User $user): bool
    {
        return $user->canManageContent();
    }

    public function update(User $user): bool
    {
        return $user->canManageContent();
    }

    public function delete(User $user): bool
    {
        return $user->canManageContent();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function reorder(User $user): bool
    {
        return $user->canManageContent();
    }

    public function replicate(User $user): bool
    {
        return $user->canManageContent();
    }
}
