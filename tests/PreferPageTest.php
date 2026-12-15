<?php

namespace Flyo\Laravel\Tests;

use Flyo\Laravel\Middleware\PreferPage;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * Every route of the application wins over a CMS page, so a route with a parameter also catches the
 * pages below its prefix. PreferPage lets the CMS page win again, the way the page routes of 3.x did.
 */
class PreferPageTest extends HttpTestCase
{
    protected function withPageMiddleware($app): void
    {
        $app['config']->set('flyo.page_middleware', ['count-runs']);
    }

    private function wildcardRoute(): void
    {
        Route::middleware(['web', PreferPage::class])->get('/about/{slug}', fn (string $slug) => "member {$slug}");
    }

    #[DataProvider('routeCache')]
    public function test_without_the_middleware_a_wildcard_route_hides_the_page(bool $cached): void
    {
        Route::middleware('web')->get('/about/{slug}', fn (string $slug) => "member {$slug}");
        $this->routes($cached);

        $this->get('/about/team')->assertOk()->assertSee('member team');

        $this->assertSame([], $this->pagesApi->requests);
    }

    #[DataProvider('routeCache')]
    public function test_a_page_wins_over_a_wildcard_route(bool $cached): void
    {
        $this->wildcardRoute();
        $this->routes($cached);

        $this->get('/about/team')
            ->assertOk()
            ->assertSee('page:title of about/team', false)
            ->assertHeader('CDN-Cache-Control');

        $this->assertSame([['about/team', 'en']], $this->pagesApi->requests);
    }

    #[DataProvider('routeCache')]
    public function test_the_route_serves_every_other_path(bool $cached): void
    {
        $this->wildcardRoute();
        $this->routes($cached);

        $this->get('/about/jane')->assertOk()->assertSee('member jane');

        $this->assertSame([], $this->pagesApi->requests);
    }

    public function test_an_url_encoded_page_wins_as_well(): void
    {
        Route::middleware(['web', PreferPage::class])->get('/{slug}', fn (string $slug) => "slug {$slug}");

        $this->get('/%C3%BCber-uns')->assertOk()->assertSee('page:title of über-uns', false);
        $this->get('/jane')->assertOk()->assertSee('slug jane');
    }

    public function test_a_route_with_exactly_the_path_of_a_page_still_wins(): void
    {
        Route::middleware(['web', PreferPage::class])->get('/about', fn () => 'own about');

        $this->get('/about')->assertOk()->assertSee('own about');

        $this->assertSame([], $this->pagesApi->requests);
    }

    public function test_other_methods_reach_the_route(): void
    {
        Route::middleware(PreferPage::class)->post('/about/{slug}', fn (string $slug) => "posted {$slug}");

        $this->post('/about/team')->assertOk()->assertSee('posted team');
    }

    public function test_a_failing_config_lets_the_route_run(): void
    {
        $this->fakeConfig(new RuntimeException('api down'));
        $this->wildcardRoute();

        $this->get('/about/team')->assertOk()->assertSee('member team');

        $this->assertCount(1, $this->configApi->requests);
    }

    #[DefineEnvironment('withPageMiddleware')]
    public function test_the_page_middleware_run_once_and_the_request_is_marked_as_a_page(): void
    {
        $runs = 0;
        Route::aliasMiddleware('count-runs', function ($request, $next) use (&$runs) {
            $runs++;
            $response = $next($request);
            $response->headers->set('X-Page', (string) $request->attributes->get('flyo.page'));

            return $response;
        });
        $this->wildcardRoute();

        $this->get('/about/team')->assertOk()->assertHeader('X-Page', 'about/team');

        $this->assertSame(1, $runs);
    }

    #[DataProvider('routeCache')]
    public function test_appended_to_the_web_group_it_routes_like_3x(bool $cached): void
    {
        $this->app['router']->pushMiddlewareToGroup('web', PreferPage::class);
        Route::middleware('web')->group(function () {
            Route::get('/about/{slug}', fn (string $slug) => "member {$slug}");
            Route::get('/about', fn () => 'own about');
        });
        $this->routes($cached);

        $this->get('/about/team')->assertOk()->assertSee('page:title of about/team', false);
        $this->get('/about/jane')->assertOk()->assertSee('member jane');
        $this->get('/about')->assertOk()->assertSee('own about');
        $this->get('/')->assertOk()->assertSee('page:title of', false);
        $this->get('/unknown')->assertNotFound();

        // the fallback route is left alone, every page is loaded once
        $this->assertSame([['about/team', 'en'], ['', 'en']], $this->pagesApi->requests);
    }
}
