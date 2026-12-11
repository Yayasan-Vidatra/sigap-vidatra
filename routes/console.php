<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sigap:bersihkan-unggahan')->hourly();

// Detak scheduler dan antrean untuk GET /kesehatan (NF-04).
Schedule::command('sigap:detak')->everyMinute();

// Waktu terjadwal di bawah memakai WITA (Bontang); lihat config sigap.zona_waktu.
Schedule::command('sigap:tutup-pengaduan-otomatis')->dailyAt('00:10')->timezone(config('sigap.zona_waktu.nama'));
Schedule::command('sigap:pengingat-batas-waktu')->dailyAt('07:00')->timezone(config('sigap.zona_waktu.nama'));
Schedule::command('sigap:pengingat-tenggat-besok')->weekdays()->at('07:00')->timezone(config('sigap.zona_waktu.nama'));
