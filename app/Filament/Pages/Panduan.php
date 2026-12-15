<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Panduan/FAQ panel petugas. Berisi cara membaca metadata berkas ekspor Excel dan mencocokkannya dengan Log Audit (US-23,
 * F-14, log deviasi 2026-11-20 "US-23, UC-14, F-14, Bagian 9"). Terbuka untuk semua petugas yang sudah masuk panel.
 */
class Panduan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?string $navigationLabel = 'Panduan';

    protected static ?string $title = 'Panduan';

    protected static ?string $slug = 'panduan';

    protected static ?int $navigationSort = 200;

    protected string $view = 'filament.pages.panduan';
}
