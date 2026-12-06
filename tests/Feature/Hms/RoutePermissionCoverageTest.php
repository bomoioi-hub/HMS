<?php

namespace Tests\Feature\Hms;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

class RoutePermissionCoverageTest extends TestCase
{
    /** URI rute akun standar yang sengaja dibuka untuk setiap pengguna yang sudah masuk. */
    private const ACCOUNT_URIS = [
        'confirm-password',
        'email/verification-notification',
        'logout',
        'password',
        'profile',
        'verify-email',
        'verify-email/{id}/{hash}',
    ];

    public function test_setiap_rute_yang_memerlukan_login_juga_memerlukan_izin(): void
    {
        $tanpaIzin = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array('auth', $route->gatherMiddleware(), true))
            ->reject(fn (Route $route): bool => in_array($route->uri(), self::ACCOUNT_URIS, true))
            ->reject(fn (Route $route): bool => $this->hasPermissionMiddleware($route))
            ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
            ->values()
            ->all();

        $this->assertSame([], $tanpaIzin, 'Rute berikut tidak memiliki middleware permission: '.implode(', ', $tanpaIzin));
    }

    private function hasPermissionMiddleware(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (str_starts_with($middleware, 'permission:')) {
                return true;
            }
        }

        return false;
    }
}
