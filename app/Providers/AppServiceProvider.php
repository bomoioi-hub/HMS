<?php

namespace App\Providers;

use App\Services\Hardware\Adapters\Proximity\UnavailableProximityTransport;
use App\Services\Hardware\Contracts\ProximityTransportInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Transport fisik reader proximity belum tersedia. Sampai vendor dan protokolnya diuji,
        // setiap perintah ke perangkat live ditolak. Tes dapat mengganti binding ini dengan pengganti.
        $this->app->bind(
            ProximityTransportInterface::class,
            UnavailableProximityTransport::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
