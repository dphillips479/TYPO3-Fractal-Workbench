<?php

declare(strict_types=1);

namespace Typo3Fractal\Support;

use InvalidArgumentException;
use JsonSerializable;

final readonly class DiagnosticsBundle implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;
    public const KIND = 'typo3-fractal-diagnostics';

    /** @param array<string, mixed> $contents */
    public function __construct(private array $contents)
    {
        if (($contents['schemaVersion'] ?? null) !== self::SCHEMA_VERSION
            || ($contents['kind'] ?? null) !== self::KIND
            || !is_array($contents['privacy'] ?? null)
            || !is_array($contents['sections'] ?? null)
            || !is_array($contents['omitted'] ?? null)
        ) {
            throw new InvalidArgumentException('Diagnostics bundles must satisfy the explicit schema-v1 envelope.');
        }
        foreach (['sourceContentIncluded', 'sensitiveValuesIncluded', 'privateLocationsIncluded', 'automaticUpload', 'networkRequests'] as $flag) {
            if (($contents['privacy'][$flag] ?? null) !== false) {
                throw new InvalidArgumentException(sprintf('Diagnostics privacy flag "%s" must remain false.', $flag));
            }
        }
        $categories = [];
        foreach ($contents['omitted'] as $item) {
            if (!is_array($item)
                || !is_string($item['category'] ?? null)
                || preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $item['category']) !== 1
                || !is_string($item['reason'] ?? null)
                || trim($item['reason']) === ''
                || isset($categories[$item['category']])
            ) {
                throw new InvalidArgumentException('Diagnostics omitted categories must be stable, unique, and explained.');
            }
            $categories[$item['category']] = true;
        }
        foreach (['source-files', 'documentation-bodies', 'scenario-values', 'rendered-output', 'absolute-paths', 'environment-values', 'credentials-and-tokens', 'backend-users', 'request-state', 'browser-state', 'automatic-upload'] as $required) {
            if (!isset($categories[$required])) {
                throw new InvalidArgumentException(sprintf('Diagnostics bundles must record omitted category "%s".', $required));
            }
        }
        $this->assertPublicKeys($contents);
        $encoded = $this->json();
        if (strlen($encoded) > 2_097_152
            || preg_match('~(?<![A-Za-z0-9])/(?:home|Users|private|var|etc|tmp)/~i', $encoded) === 1
            || preg_match('~\b[A-Za-z]:\\\\(?:[^\\\\\s]+\\\\)+~', $encoded) === 1
            || preg_match('~\b[a-z][a-z0-9+.-]*://[^\s/@:]+:[^\s/@]+@~i', $encoded) === 1
        ) {
            throw new InvalidArgumentException('Diagnostics bundles may not contain private paths, credentialed URLs, or oversized output.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->contents;
    }

    public function json(): string
    {
        return json_encode(
            $this->contents,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    public function sha256(): string
    {
        return hash('sha256', $this->json());
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @param array<mixed> $value */
    private function assertPublicKeys(array $value): void
    {
        $forbidden = [
            'absolutepath',
            'backenduser',
            'credential',
            'environmentvalue',
            'projectroot',
            'requeststate',
            'secret',
            'sourcecode',
            'token',
        ];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $normalized = strtolower(str_replace(['-', '_'], '', $key));
                if (in_array($normalized, $forbidden, true)) {
                    throw new InvalidArgumentException('Diagnostics bundles contain a forbidden sensitive field.');
                }
            }
            if (is_array($item)) {
                $this->assertPublicKeys($item);
            }
        }
    }
}
