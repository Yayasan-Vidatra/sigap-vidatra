<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * Pengganti middleware 2FA wajib Filament: akun dengan `wajib_2fa = false` (keputusan 16-12, prd/log-deviasi.md)
 * tidak dialihkan ke halaman pemasangan 2FA. Akun lain tetap wajib memasang 2FA sebelum memakai panel.
 */
class PastikanMfaBilaWajib extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->wajib_2fa) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
