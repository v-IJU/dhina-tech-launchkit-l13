<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Localization\AdminLocales;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel and API language: the signed-in user's choice (My profile > Language), else the admin default.
 * Website pages run SetWebsiteLocale after this, so the website keeps its own switcher.
 */
class SetUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        // Session users (admin panel); API calls with a staff token are resolved by Sanctum.
        $user = $request->user() ?? ($request->bearerToken() ? $request->user('sanctum') : null);
        $locale = AdminLocales::for($user instanceof User ? $user : null);
        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
