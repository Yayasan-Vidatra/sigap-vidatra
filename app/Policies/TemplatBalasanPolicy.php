<?php

namespace App\Policies;

use App\Models\TemplatBalasan;
use App\Models\User;
use App\Services\Pengaturan\PengelolaTemplatBalasan;

/**
 * Pengaturan > Templat Balasan (H-19): Admin Pengaduan untuk templat pengaduan, Ketua Tim WBS untuk templat WBS.
 * Templat kanal lain tidak terlihat dan tidak bisa diubah.
 */
class TemplatBalasanPolicy
{
    public function viewAny(User $user): bool
    {
        return PengelolaTemplatBalasan::kanalUntuk($user) !== null;
    }

    public function view(User $user, TemplatBalasan $templat): bool
    {
        return PengelolaTemplatBalasan::kanalUntuk($user) === $templat->jenis;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, TemplatBalasan $templat): bool
    {
        return $this->view($user, $templat);
    }

    public function delete(User $user, TemplatBalasan $templat): bool
    {
        return $this->view($user, $templat);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
