<?php

declare(strict_types=1);

namespace App\Modules\Pos\Providers;

use App\Modules\Pos\Controllers\TillAppController;
use App\Modules\Pos\Http\Middleware\TillAccess;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PosServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('pos.till', TillAccess::class);

        if ($this->app->routesAreCached() || ! module_enabled('pos')) {
            return;
        }

        // The till's own API (not /api/v1: till tokens belong to a register, not a person).
        Route::middleware(['api', 'module:pos'])->prefix('api/pos/v1')->name('api.pos.')
            ->group(dirname(__DIR__).'/Routes/till_api.php');

        // The till app itself: plain files, no session. See TillAppController.
        Route::middleware(['module:pos'])->group(function () {
            Route::get('pos', [TillAppController::class, 'page'])->name('pos.till');
            Route::get('pos/sw.js', [TillAppController::class, 'worker'])->name('pos.till.worker');
            Route::get('pos/manifest.webmanifest', [TillAppController::class, 'manifest'])->name('pos.till.manifest');
            Route::get('pos/assets/{file}', [TillAppController::class, 'asset'])->where('file', '[a-z]+\\.(js|css)')->name('pos.till.asset');
        });
    }
}
