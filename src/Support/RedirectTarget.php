<?php

declare(strict_types=1);

namespace Grazulex\OneClickLogin\Support;

use Illuminate\Http\Request;

/**
 * Resolves where a user is sent after logging in with a magic link.
 *
 * The redirect URL of a link may come from the request that asked for it
 * (e.g. ->redirectTo($request->input('redirect'))): it is only followed when
 * it is a path of the application, or an http(s) URL on the application host
 * or on a host listed in `security.allowed_redirect_hosts`.
 */
final class RedirectTarget
{
    /**
     * The URL to redirect to: the given URL when it is allowed, the
     * `default_redirect_url` otherwise (or "/" when that one is not allowed either).
     */
    public static function resolve(?string $url, ?Request $request = null): string
    {
        if (is_string($url) && self::isAllowed($url, $request)) {
            return $url;
        }

        $default = config('oneclicklogin.default_redirect_url', '/');

        return is_string($default) && self::isAllowed($default, $request) ? $default : '/';
    }

    /**
     * Whether the URL is a path of the application or an http(s) URL on an allowed host.
     */
    public static function isAllowed(string $url, ?Request $request = null): bool
    {
        // Browsers ignore surrounding whitespace and control characters and read "\" as "/"
        if ($url === '' || mb_trim($url) !== $url || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            return false;
        }

        $scheme = $parts['scheme'] ?? null;
        $host = $parts['host'] ?? null;

        // A path ("/dashboard"), resolved against the application URL
        if ($scheme === null && $host === null) {
            return true;
        }

        if ($scheme !== null && ! in_array(mb_strtolower($scheme), ['http', 'https'], true)) {
            return false;
        }

        return is_string($host) && $host !== '' && self::isAllowedHost(mb_strtolower($host), $request);
    }

    /**
     * The application host (current request and `app.url`) and the hosts of
     * `security.allowed_redirect_hosts` ("*.example.com" allows its subdomains).
     */
    private static function isAllowedHost(string $host, ?Request $request): bool
    {
        $request ??= app()->bound('request') ? app('request') : null;

        $allowed = config('oneclicklogin.security.allowed_redirect_hosts', []);
        $allowed = is_string($allowed) ? explode(',', $allowed) : (is_array($allowed) ? $allowed : []);

        $allowed[] = $request instanceof Request ? $request->getHost() : null;
        $allowed[] = parse_url((string) config('app.url'), PHP_URL_HOST);

        foreach ($allowed as $pattern) {
            if (! is_string($pattern) || mb_trim($pattern) === '') {
                continue;
            }

            $pattern = mb_strtolower(mb_trim($pattern));

            if ($pattern === $host) {
                return true;
            }

            if (str_starts_with($pattern, '*.') && str_ends_with($host, mb_substr($pattern, 1))) {
                return true;
            }
        }

        return false;
    }
}
