<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use InvalidArgumentException;

/** @internal Pins workbench requests to the explicitly configured UI origin. */
final readonly class ServeRequestPolicy
{
    private string $origin;
    private string $scheme;

    public function __construct(string $origin)
    {
        $canonical = $this->canonicalOrigin($origin);
        if ($canonical === null) throw new InvalidArgumentException('The workbench origin must be an HTTP origin.');
        $this->origin = $canonical;
        $this->scheme = (string)parse_url($origin, PHP_URL_SCHEME);
    }

    /** @param array<string, mixed> $server */
    public function rejectionCode(array $server): ?string
    {
        $host = $server['HTTP_HOST'] ?? null;
        if (!is_string($host) || $this->canonicalOrigin($this->scheme . '://' . $host) !== $this->origin) {
            return 'cli.request_host_not_allowed';
        }
        $method = strtoupper(is_string($server['REQUEST_METHOD'] ?? null) ? $server['REQUEST_METHOD'] : 'GET');
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) return null;
        $origin = $server['HTTP_ORIGIN'] ?? null;
        if ($origin !== null && (!is_string($origin) || $this->canonicalOrigin($origin) !== $this->origin)) {
            return 'cli.request_origin_not_allowed';
        }
        $site = $server['HTTP_SEC_FETCH_SITE'] ?? null;
        if ($site !== null && !in_array($site, ['same-origin', 'none'], true)) {
            return 'cli.cross_site_write_not_allowed';
        }

        return null;
    }

    private function canonicalOrigin(string $origin): ?string
    {
        if (preg_match('/[\x00-\x20\x7F]/', $origin) === 1) return null;
        $parts = parse_url($origin);
        if (!is_array($parts) || !in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return null;
        }
        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);

        return $parts['scheme'] . '://' . strtolower($parts['host']) . ':' . $port;
    }
}
