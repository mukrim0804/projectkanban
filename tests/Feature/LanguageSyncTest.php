<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAppLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;
use Tests\TestCase;

class LanguageSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_locale_is_indonesian(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="id">', false);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Kanban/Index')
            ->where('locale', 'id')
        );
    }

    public function test_lang_query_param_switches_locale_and_sets_plain_shared_cookie(): void
    {
        $response = $this->get('/?lang=en');

        $response->assertOk();
        $response->assertSee('<html lang="en">', false);
        $response->assertPlainCookie(SetAppLocale::SHARED_COOKIE_KEY, 'en');
        $response->assertSessionHas(SetAppLocale::SESSION_KEY, 'en');
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Kanban/Index')
            ->where('locale', 'en')
        );

        $cookie = $this->findResponseCookie($response, SetAppLocale::SHARED_COOKIE_KEY);
        $this->assertNotNull($cookie);
        $this->assertSame('en', $cookie->getValue());
        $this->assertSame('/', $cookie->getPath());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertNull($cookie->getDomain());
    }

    public function test_unencrypted_shared_cookie_overrides_local_session_locale(): void
    {
        $response = $this
            ->withSession([
                SetAppLocale::SESSION_KEY => 'id',
                SetAppLocale::LEGACY_SESSION_KEY => 'id',
            ])
            ->withUnencryptedCookie(SetAppLocale::SHARED_COOKIE_KEY, 'en')
            ->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="en">', false);
        $response->assertSessionHas(SetAppLocale::SESSION_KEY, 'en');
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Kanban/Index')
            ->where('locale', 'en')
        );
    }

    public function test_lang_switch_route_updates_cookie_and_strips_stale_lang_query_param(): void
    {
        $responseEn = $this->from('http://localhost/kanban?lang=id&filter=bug')
            ->get('/lang/en');

        $responseEn->assertRedirect('http://localhost/kanban?filter=bug');
        $responseEn->assertPlainCookie(SetAppLocale::SHARED_COOKIE_KEY, 'en');
        $responseEn->assertSessionHas(SetAppLocale::SESSION_KEY, 'en');

        $responseId = $this->from('http://localhost/kanban?lang=en')
            ->get('/lang/id');

        $responseId->assertRedirect('http://localhost/kanban');
        $responseId->assertPlainCookie(SetAppLocale::SHARED_COOKIE_KEY, 'id');
        $responseId->assertSessionHas(SetAppLocale::SESSION_KEY, 'id');
    }

    public function test_lang_switch_route_supports_json_requests(): void
    {
        $response = $this->getJson('/lang/en');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'locale' => 'en',
            ]);
        $response->assertPlainCookie(SetAppLocale::SHARED_COOKIE_KEY, 'en');
        $response->assertSessionHas(SetAppLocale::SESSION_KEY, 'en');
    }

    public function test_shared_cookie_sets_wildcard_root_domain_on_kanban_subdomain(): void
    {
        $response = $this->get('https://kanban.mukrim.my.id/?lang=en');

        $response->assertOk();
        $response->assertPlainCookie(SetAppLocale::SHARED_COOKIE_KEY, 'en');

        $cookie = $this->findResponseCookie($response, SetAppLocale::SHARED_COOKIE_KEY);
        $this->assertNotNull($cookie);
        $this->assertSame('.mukrim.my.id', $cookie->getDomain());
        $this->assertSame('/', $cookie->getPath());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));

        $switchResponse = $this->from('https://kanban.mukrim.my.id/?lang=en')
            ->get('https://kanban.mukrim.my.id/lang/id');

        $switchResponse->assertRedirect('https://kanban.mukrim.my.id/');
        $switchResponse->assertPlainCookie(SetAppLocale::SHARED_COOKIE_KEY, 'id');

        $switchCookie = $this->findResponseCookie($switchResponse, SetAppLocale::SHARED_COOKIE_KEY);
        $this->assertNotNull($switchCookie);
        $this->assertSame('.mukrim.my.id', $switchCookie->getDomain());
        $this->assertFalse($switchCookie->isHttpOnly());
    }

    private function findResponseCookie($response, string $name): ?SymfonyCookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }
}
