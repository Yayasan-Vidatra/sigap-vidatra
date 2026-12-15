<?php

namespace App\Models;

use Database\Factories\LabelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Label bebas pada pengaduan untuk filter Kotak Masuk dan Pengaduan Unit (H-11, H-12). Dikelola Admin Pengaduan
 * (LabelPolicy); PIC Unit hanya melihat.
 */
#[Table('label')]
#[Fillable(['nama'])]
class Label extends Model
{
    /** @use HasFactory<LabelFactory> */
    use HasFactory;

    public const CREATED_AT = 'dibuat_pada';

    public const UPDATED_AT = 'diperbarui_pada';

    /**
     * @return BelongsToMany<Laporan, $this>
     */
    public function laporan(): BelongsToMany
    {
        return $this->belongsToMany(Laporan::class, 'label_laporan');
    }
}
