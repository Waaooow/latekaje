<?php

namespace App\Http\Middleware;

use App\Services\GovernanceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mode Perawatan Pintar LATEKAJE v4:
 * - Super Admin, KKK (admin), & Toolman (staff) tetap bebas masuk & bekerja normal lewat /admin/login.
 * - Peminjam (users), Admin Prakerin (assistant), & tamu melihat halaman perawatan 503 resmi TJKT.
 */
class EnforceSmartMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! GovernanceService::isMaintenanceActive()) {
            return $next($request);
        }

        // Endpoint healthcheck & logout selalu diizinkan agar kontainer sehat & pengguna bisa ganti akun
        if ($request->is('up', 'admin/logout')) {
            return $next($request);
        }

        $user = $request->user();

        if ($user !== null) {
            if (GovernanceService::canBypassMaintenance($user)) {
                return $next($request);
            }

            // Pengguna non-pengelola (Peminjam / Prakerin) yang sudah terlanjur login tetap diblokir 503
            return $this->maintenanceResponse($request, isAuthenticatedNonBypass: true);
        }

        // Tamu belum login: hanya izinkan halaman login pengelola & Livewire login submit
        if (
            $request->is('admin/login', 'login', 'livewire*')
            || $request->hasHeader('X-Livewire')
        ) {
            return $next($request);
        }

        return $this->maintenanceResponse($request, isAuthenticatedNonBypass: false);
    }

    private function maintenanceResponse(Request $request, bool $isAuthenticatedNonBypass): Response
    {
        $message = GovernanceService::maintenanceMessage();

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json([
                'message' => $message,
                'maintenance' => true,
            ], 503, [
                'Retry-After' => '300',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        return response()
            ->view('errors.503', [
                'maintenanceMessage' => $message,
                'isAuthenticatedNonBypass' => $isAuthenticatedNonBypass,
            ], 503)
            ->header('Retry-After', '300')
            ->header('Cache-Control', 'no-store, private');
    }
}
