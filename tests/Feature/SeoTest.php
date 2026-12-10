<?php

namespace Tests\Feature;

use App\Support\PublicSeoPages;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SeoTest extends TestCase
{
    public function test_public_metadata_is_localized_in_the_initial_html(): void
    {
        $this->withoutVite();

        $this->withUnencryptedCookie('interface_locale', 'en')
            ->get('/faq?utm_source=test')
            ->assertOk()
            ->assertSee('<title inertia>Frequently Asked Questions | AENHANCE</title>', false)
            ->assertSee('Find answers to common questions about AEnhance', false)
            ->assertSee('<link rel="canonical" href="' . route('faq') . '">', false)
            ->assertSee('<meta property="og:image" content="' . asset('Aenhance.png') . '">', false)
            ->assertDontSee('name="robots" content="noindex"', false);

        $this->withUnencryptedCookie('interface_locale', 'fr')
            ->get('/faq')
            ->assertOk()
            ->assertSee('<title inertia>Questions fréquentes | AENHANCE</title>', false)
            ->assertSee('Trouvez les réponses aux questions fréquentes', false);

        $this->withUnencryptedCookie('interface_locale', 'ar')
            ->get('/faq')
            ->assertOk()
            ->assertSee('<title inertia>الأسئلة الشائعة | AENHANCE</title>', false)
            ->assertSee('اعثر على إجابات للأسئلة الشائعة', false);
    }

    public function test_sitemap_lists_the_public_routes_and_robots_advertises_it(): void
    {
        config(['seo.pages' => null]);
        $this->assertNotContains(
            StartSession::class,
            app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName('sitemap'))
        );

        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());

        $routes = array_keys(PublicSeoPages::TITLES);
        $this->assertContains('services.consultation', $routes);
        $this->assertContains('our-care-team', $routes);
        $this->assertCount(count($routes), $xml->url);

        foreach ($routes as $index => $routeName) {
            $this->assertTrue(Route::has($routeName));
            $this->assertSame(route($routeName), (string) $xml->url[$index]->loc);
        }

        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: ' . route('sitemap'), false);
    }

    public function test_sign_in_page_requests_no_indexing(): void
    {
        $this->withoutVite();

        $this->get('/login')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertDontSee('rel="canonical"', false);
    }
}
