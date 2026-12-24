<?php

namespace App\Catalog;

final class OfferDestination
{
    public static function host(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        abort_unless(filter_var($url, FILTER_VALIDATE_URL)
            && ($parts['scheme'] ?? '') === 'https'
            && str_contains($host, '.') && ! str_ends_with($host, '.')
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && ! preg_match('/(?:^|[.])(?:[0-9]+|0x[a-f0-9]+)$/i', $host)
            && ! isset($parts['user']) && ! isset($parts['port'])
            && ! str_contains($url, chr(92)), 422, 'Use an HTTPS domain without credentials or a port.');

        return $host;
    }

    public static function verify(string $url, string $storeHost, bool $affiliate, ?string $approved): ?string
    {
        $host = self::host($url);
        if ($host === $storeHost) {
            return null;
        }
        abort_unless($affiliate && $approved === $host, 422, 'Use https://'.$storeHost.'/ or have an administrator approve the exact affiliate domain for this offer.');

        return $host;
    }
}
