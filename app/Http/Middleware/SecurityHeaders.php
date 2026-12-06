<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every web page (security review M1).
 *
 * - The site cannot be put inside a frame on another site (clickjacking on admin buttons): X-Frame-Options and
 *   frame-ancestors.
 * - Content-Security-Policy lists the outside hosts the pages really use: Google Fonts, unpkg (only the Boxicons
 *   and Leaflet package paths), OpenStreetMap tiles, the Photon and Nominatim place search, the Supabase photo bucket and the login and
 *   sign-up photos. Scripts: only files from this site and unpkg (Phase B moved every onclick=/onerror=/onload=
 *   handler and inline <script> into the page scripts, so 'unsafe-inline' is gone for scripts). Styles keep
 *   'unsafe-inline' (style="..." attributes are still used).
 * - Referrer-Policy keeps search filters in addresses from leaking to map and font hosts.
 * - HSTS only in production (HTTPS is guaranteed there).
 * A response that already set its own Content-Security-Policy (private files, repair photos) keeps it.
 */
class SecurityHeaders
{
    /** The unpkg packages the pages use (partials/fonts and partials/leaflet). Change both places together. */
    public const LEAFLET = 'leaflet@1.9.4';

    public const BOXICONS = 'boxicons@2.1.4';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        $h->set('X-Frame-Options', 'DENY');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), payment=(), usb=(), geolocation=(self)');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if (! $h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', self::policy());
        }
        if (app()->isProduction()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /** The Content-Security-Policy value. */
    public static function policy(): string
    {
        $photos = self::origin((string) config('services.photos.supabase_url'));
        $dev = self::viteDevServer();   // only while `npm run dev` runs on this computer
        $devWs = $dev ? preg_replace('~^http~', 'ws', $dev) : null;
        $join = fn (array $parts) => implode(' ', array_filter($parts));

        // unpkg is pinned to the two packages the pages load (CSP path matching), never the whole host: any other
        // package there (for example an old AngularJS) would otherwise be a script gadget that bypasses the policy.
        $leaflet = 'https://unpkg.com/' . self::LEAFLET . '/';
        $boxicons = 'https://unpkg.com/' . self::BOXICONS . '/';

        return implode('; ', [
            "default-src 'self'",
            $join(["script-src 'self' {$leaflet}", $dev]),
            $join(["style-src 'self' 'unsafe-inline' https://fonts.googleapis.com {$boxicons} {$leaflet}", $dev]),
            "font-src 'self' data: https://fonts.gstatic.com {$boxicons}",
            $join(["img-src 'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org {$leaflet} https://images.unsplash.com https://media.architecturaldigest.com", $photos]),
            $join(["connect-src 'self' https://photon.komoot.io https://nominatim.openstreetmap.org", $dev, $devWs]),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-src 'none'",
            "frame-ancestors 'none'",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
        ]);
    }

    /** "https://abc.supabase.co" from a longer address, or null. */
    private static function origin(string $url): ?string
    {
        $p = parse_url(trim($url));
        if (! is_array($p) || empty($p['host']) || ! in_array($p['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /** The Vite dev server address from public/hot (local development only), or null. */
    private static function viteDevServer(): ?string
    {
        if (app()->isProduction()) {
            return null;
        }
        $hot = public_path('hot');

        return File::exists($hot) ? self::origin((string) File::get($hot)) : null;
    }
}
