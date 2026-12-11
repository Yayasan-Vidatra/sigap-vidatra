<?php

namespace App\Policies;

use App\Models\Label;
use App\Models\User;
use App\Services\Pengaduan\PengelolaLabel;

/**
 * Pengaturan > Label (H-19): hanya Admin Pengaduan. PIC Unit hanya melihat label pada pengaduan unitnya.
 */
class LabelPolicy
{
    public function viewAny(User $user): bool
    {
        return PengelolaLabel::bolehMengelola($user);
    }

    public function view(User $user, Label $label): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Label $label): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Label $label): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
