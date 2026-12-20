<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// Chapter 6.3. Laravel switches CSRF checking off while tests run, so a request test cannot prove the 419.
// These tests prove the protection is still WIRED to every route that needs it. The real 419 is shown in the
// lab (lab/attacker.html).
class CsrfRoutesTest extends TestCase
{
    private const CHANGING = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function test_every_changing_web_route_has_the_csrf_middleware(): void
    {
        $router = app('router');
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! array_intersect($route->methods(), self::CHANGING) || str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            // Laravel's own local-disk file route (storage/{path}): signed URLs only, not one of our routes.
            if (str_starts_with((string) $route->getName(), 'storage.')) {
                continue;
            }

            $names = array_map(fn ($m) => is_string($m) ? $m : 'closure', $router->gatherRouteMiddleware($route));
            $protected = collect($names)->contains(fn ($m) => str_contains($m, 'CsrfToken') || str_contains($m, 'RequestForgery'));

            $this->assertTrue($protected, "Route {$route->uri()} changes data but has no CSRF protection.");
            $checked++;
        }

        $this->assertGreaterThanOrEqual(3, $checked);   // register, login, logout
    }

    public function test_every_changing_api_route_requires_authentication_or_is_a_listed_public_one(): void
    {
        $publicPosts = ['api/v1/mobile/token'];   // credentials are the proof; throttled
        $router = app('router');

        foreach (Route::getRoutes() as $route) {
            if (! array_intersect($route->methods(), self::CHANGING) || ! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            if (in_array($route->uri(), $publicPosts, true)) {
                continue;
            }

            $names = array_map(fn ($m) => is_string($m) ? $m : 'closure', $router->gatherRouteMiddleware($route));
            $this->assertTrue(
                // The alias auth:sanctum is resolved to the class Illuminate\Auth\Middleware\Authenticate:sanctum
                collect($names)->contains(fn ($m) => str_starts_with($m, 'auth') || str_contains($m, 'Middleware\\Authenticate')),
                "API route {$route->uri()} changes data without authentication."
            );
        }

        $this->assertTrue(true);
    }

    public function test_no_get_route_changes_data(): void
    {
        $forbidden = ['store', 'update', 'destroy', 'pay', 'deposit', 'pickup', 'logout', 'changeRole', 'changeStatus', 'releaseLockout', 'register', 'login'];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $this->assertNotContains($route->getActionMethod(), $forbidden, "GET {$route->uri()} must not change data.");
        }
    }
}
