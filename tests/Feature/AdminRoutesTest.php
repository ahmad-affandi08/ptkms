<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminRoutesTest extends TestCase
{
    /**
     * Semua domain berbagi awalan /admin. Dua rute dengan metode dan URI sama diam-diam menimpa satu sama lain di
     * koleksi rute Laravel, jadi bentrokan antar domain dicari langsung dari berkas rute.
     */
    public function test_no_two_domains_claim_the_same_top_level_admin_uri(): void
    {
        $seen = [];
        foreach (glob(app_path('Domain/*/routes.php')) ?: [] as $file) {
            $domain = basename(dirname($file));
            preg_match_all("/^Route::(get|post|put|patch|delete|resource)\\('([^']+)'/m", (string) file_get_contents($file), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $method, $uri]) {
                $key = ($method === 'resource' ? 'resource:' : "$method:").explode('/', $uri)[0];
                $seen[$key][$domain] = true;
            }
        }

        $clashes = array_filter($seen, fn ($domains) => count($domains) > 1);
        $this->assertSame([], array_map('array_keys', $clashes), 'URI /admin yang dipakai lebih dari satu domain');
    }

    public function test_every_named_admin_route_resolves_to_a_controller_method(): void
    {
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'admin.')) {
                continue;
            }
            $action = $route->getAction('uses');
            if (is_string($action) && str_contains($action, '@')) {
                [$class, $method] = explode('@', $action);
                $this->assertTrue(method_exists($class, $method), "{$route->getName()} menunjuk ke $action yang tidak ada");
            }
        }
    }
}
