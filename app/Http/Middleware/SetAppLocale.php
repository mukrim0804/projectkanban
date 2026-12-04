<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class SetAppLocale
{
    public const SUPPORTED_LOCALES = ['id', 'en'];

    public const SESSION_KEY = 'app_locale';

    public const LEGACY_SESSION_KEY = 'locale';

    public const SHARED_COOKIE_KEY = 'mukrim_lang';

    public const SHARED_ROOT_DOMAIN = 'mukrim.my.id';

    public const COOKIE_LIFETIME_MINUTES = 525600; // 1 year (31536000 seconds)

    public static function normalizeLocale(?string $locale): ?string
    {
        $value = strtolower(trim((string) $locale));

        return in_array($value, self::SUPPORTED_LOCALES, true) ? $value : null;
    }

    public static function sharedCookieDomain(Request $request): ?string
    {
        $host = strtolower((string) $request->getHost());

        if ($host === self::SHARED_ROOT_DOMAIN || str_ends_with($host, '.'.self::SHARED_ROOT_DOMAIN)) {
            return '.'.self::SHARED_ROOT_DOMAIN;
        }

        return null;
    }

    public static function persistLocale(Request $request, string $locale): string
    {
        $resolved = self::normalizeLocale($locale) ?? 'id';

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $resolved);
            $request->session()->put(self::LEGACY_SESSION_KEY, $resolved);
        }

        Cookie::queue(cookie(
            self::SHARED_COOKIE_KEY,
            $resolved,
            self::COOKIE_LIFETIME_MINUTES,
            '/',
            self::sharedCookieDomain($request),
            $request->isSecure(),
            false,
            false,
            'lax'
        ));

        return $resolved;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $queryLocale = self::normalizeLocale($request->query('lang'));

        if ($queryLocale !== null) {
            $locale = self::persistLocale($request, $queryLocale);
        } else {
            $sharedCookieLocale = self::normalizeLocale($request->cookie(self::SHARED_COOKIE_KEY));
            $sessionLocale = null;

            if ($request->hasSession()) {
                $sessionLocale = self::normalizeLocale($request->session()->get(self::SESSION_KEY))
                    ?? self::normalizeLocale($request->session()->get(self::LEGACY_SESSION_KEY));
            }

            if ($sharedCookieLocale !== null) {
                $locale = $sharedCookieLocale;
            } elseif ($sessionLocale !== null) {
                $locale = $sessionLocale;
            } else {
                $locale = 'id';
            }

            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $locale);
                $request->session()->put(self::LEGACY_SESSION_KEY, $locale);
            }
        }

        App::setLocale($locale);

        return $next($request);
    }
}
