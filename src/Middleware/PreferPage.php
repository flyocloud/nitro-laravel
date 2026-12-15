<?php

namespace Flyo\Laravel\Middleware;

use Closure;
use Flyo\Laravel\PageRoutes;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Lets a CMS page win over a route with parameters, the way it did until 3.x.
 *
 * Every route of the application wins over a CMS page, since the pages are served by the fallback
 * route. A route like `/fit-und-gesund/{uniqueid}` therefore also catches the CMS page
 * `/fit-und-gesund/kurse`, which then answers with the 404 of the entity lookup. On such a route the
 * middleware checks whether the path is a CMS page and hands the request over to
 * PageRoutes::dispatch(), otherwise the route runs as usual. It belongs on the routes which share
 * their prefix with CMS pages, and only on those:
 *
 * ```php
 * Route::get('/fit-und-gesund/{uniqueid}', ...)->middleware(PreferPage::class);
 * ```
 *
 * It only acts on GET and HEAD requests of a route with parameters: a route with exactly the path
 * of a CMS page won in 3.x as well, it stays as it is. Fallback routes are left alone, so appending
 * it to the `web` group gives the routing of 3.x, at the price of a page check on every route with
 * parameters.
 *
 * The config is loaded for the check, which costs nothing extra on a route whose view renders the
 * layout with `$config`. When the api does not answer the route runs as usual, the config is not
 * requested a second time (see ConfigLoader), only what really needs it fails.
 */
class PreferPage
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->applies($request)) {
            return $next($request);
        }

        try {
            $page = PageRoutes::find($request);
        } catch (Throwable) {
            return $next($request);
        }

        return $page === null ? $next($request) : PageRoutes::dispatch($request);
    }

    private function applies(Request $request): bool
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return false;
        }

        $route = $request->route();

        return $route instanceof Route
            && ! $route->isFallback
            && $route->parameterNames() !== [];
    }
}
