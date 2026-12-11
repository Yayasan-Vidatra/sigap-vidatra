<?php

namespace App\Policies;

use App\Enums\Peran;
use App\Models\Kategori;
use App\Models\User;
use App\Services\Pengaturan\PengelolaKategori;

/**
 * Pengaturan > Kategori (H-19): hanya Super Admin. Kategori yang sudah dipakai laporan tidak bisa dihapus, hanya
 * dinonaktifkan.
 */
class KategoriPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->peran === Peran::SuperAdmin;
    }

    public function view(User $user, Kategori $kategori): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Kategori $kategori): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Kategori $kategori): bool
    {
        return $this->viewAny($user) && PengelolaKategori::bolehDihapus($kategori);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
