<?php

namespace App\Services;

class SiteUrlNormalizer
{
    /**
     * Produce a canonical fingerprint for a WordPress site URL.
     *
     * The scheme is intentionally ignored so that enabling HTTPS does not
     * consume a second activation slot. WWW is treated as identical, but other
     * subdomains are deliberately kept distinct. Subdirectory installs retain
     * their path so two WordPress installations on one domain stay separate.
     */
    public function normalize(string $url): string
    {
        $url = trim($url);

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('A valid site URL is required.');
        }

        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            throw new \InvalidArgumentException('A valid site URL is required.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Only http and https site URLs are supported.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Site URLs must not contain credentials.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        if ($host === '') {
            throw new \InvalidArgumentException('A valid site host is required.');
        }

        // Keep non-default ports distinct: two WordPress installs can share a
        // hostname on different ports. Standard ports are already implied by
        // the scheme, which is intentionally ignored.
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $is_default_port = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);

        if ($port !== null && ! $is_default_port) {
            $host .= ':'.$port;
        }

        // Paths are case-sensitive on many web servers and encoded slashes can
        // address different resources, so only collapse literal slashes and
        // trim the trailing one. Lower-casing or decoding could merge two
        // unrelated WordPress installations.
        $path = $parts['path'] ?? '/';
        $path = preg_replace('#/+#', '/', $path) ?? '/';
        $path = rtrim($path, '/');

        return $host.$path;
    }

    /**
     * Hash an already normalised URL produced by {@see self::normalize()}.
     */
    public function hash(string $normalizedUrl): string
    {
        return hash('sha256', $normalizedUrl);
    }

    /**
     * Build the display URL for an already normalised value.
     */
    public function canonicalUrl(string $normalizedUrl): string
    {
        return 'https://'.$normalizedUrl;
    }
}
