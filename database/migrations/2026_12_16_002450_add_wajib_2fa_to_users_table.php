<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sakelar wajib 2FA per akun (US-26, keputusan 16-12, prd/log-deviasi.md). Bawaan true; akun yang ada ikut true
     * lewat default kolom, sehingga tidak ada akun yang kehilangan 2FA karena migrasi ini.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('wajib_2fa')->default(true)->after('app_authentication_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('wajib_2fa');
        });
    }
};
