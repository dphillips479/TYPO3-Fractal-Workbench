<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Standalone;

use Throwable;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final class ComposerAdapterMetadataLoader
{
    private const MAX_BYTES = 8_388_608;
    private const MAX_CACHE_ENTRIES = 8;

    /**
     * Cache normalized scalar metadata only. Adapter objects and request state
     * never enter this process-local cache.
     *
     * @var array<string, list<array{id: string, factory: string, package: string}>>
     */
    private static array $normalizedCache = [];

    public function load(string $installedJson): ComposerAdapterCatalog
    {
        if (basename($installedJson) !== 'installed.json' || is_link($installedJson) || !is_file($installedJson)) {
            $this->fail(
                'standalone.metadata_unavailable',
                'Trusted Composer adapter metadata is unavailable.',
                'Use the generated vendor/composer/installed.json file.',
            );
        }
        $size = filesize($installedJson);
        if (!is_int($size) || $size > self::MAX_BYTES) {
            $this->fail(
                'standalone.metadata_invalid',
                'Trusted Composer adapter metadata exceeds the eight MiB limit.',
                'Regenerate the Composer installed metadata.',
            );
        }
        $contents = file_get_contents($installedJson);
        if (!is_string($contents)) {
            $this->fail(
                'standalone.metadata_unavailable',
                'Trusted Composer adapter metadata could not be read.',
                'Regenerate the Composer installed metadata.',
            );
        }

        $digest = hash('sha256', $contents);
        if (isset(self::$normalizedCache[$digest])) {
            return $this->catalog(self::$normalizedCache[$digest], $digest, true);
        }

        try {
            $decoded = json_decode($contents, true, 128, JSON_THROW_ON_ERROR);
            $normalized = $this->normalize($decoded);
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->fail(
                'standalone.metadata_invalid',
                'Trusted Composer adapter metadata is invalid.',
                'Regenerate the Composer installed metadata.',
                $exception,
            );
        }

        if (count(self::$normalizedCache) >= self::MAX_CACHE_ENTRIES) {
            array_shift(self::$normalizedCache);
        }
        self::$normalizedCache[$digest] = $normalized;

        return $this->catalog($normalized, $digest, false);
    }

    public static function clearMemoryCache(): void
    {
        self::$normalizedCache = [];
    }

    /**
     * @return list<array{id: string, factory: string, package: string}>
     */
    private function normalize(mixed $decoded): array
    {
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Composer installed metadata must be an object or package list.');
        }
        $packages = array_is_list($decoded) ? $decoded : ($decoded['packages'] ?? null);
        if (!is_array($packages) || !array_is_list($packages)) {
            throw new \InvalidArgumentException('Composer installed metadata must contain a package list.');
        }

        $normalized = [];
        $ids = [];
        foreach ($packages as $package) {
            if (!is_array($package) || array_is_list($package)) {
                throw new \InvalidArgumentException('Composer package metadata must be an object.');
            }
            $packageName = $package['name'] ?? null;
            if (!is_string($packageName) || preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $packageName) !== 1) {
                throw new \InvalidArgumentException('Composer package metadata contains an invalid package name.');
            }
            $extra = $package['extra'] ?? [];
            if (!is_array($extra) || ($extra !== [] && array_is_list($extra))) {
                throw new \InvalidArgumentException('Composer package extra metadata must be an object.');
            }
            $fractal = $extra['typo3-fractal'] ?? [];
            if (!is_array($fractal) || ($fractal !== [] && array_is_list($fractal))) {
                throw new \InvalidArgumentException('TYPO3 Fractal Composer metadata must be an object.');
            }
            foreach (array_keys($fractal) as $key) {
                if ($key !== 'adapters') {
                    throw new \InvalidArgumentException('TYPO3 Fractal Composer metadata contains an unknown field.');
                }
            }
            $adapters = $fractal['adapters'] ?? [];
            if (!is_array($adapters) || ($adapters !== [] && array_is_list($adapters))) {
                throw new \InvalidArgumentException('TYPO3 Fractal Composer adapters must map stable IDs to factory classes.');
            }
            foreach ($adapters as $id => $factoryClass) {
                if (!is_string($id) || !is_string($factoryClass)) {
                    throw new \InvalidArgumentException('TYPO3 Fractal Composer adapters must map stable IDs to factory classes.');
                }
                CapabilitySet::assertId($id);
                if (isset($ids[$id])) {
                    throw new \InvalidArgumentException('TYPO3 Fractal Composer adapter IDs must be globally unique.');
                }
                new ComposerAdapterDefinition(
                    $id,
                    $factoryClass,
                    new AdapterRegistrationSource(
                        AdapterRegistrationSource::COMPOSER,
                        $packageName,
                        'Composer package ' . $packageName,
                    ),
                );
                $ids[$id] = true;
                $normalized[] = ['id' => $id, 'factory' => $factoryClass, 'package' => $packageName];
            }
        }
        usort($normalized, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));

        return $normalized;
    }

    /**
     * @param list<array{id: string, factory: string, package: string}> $normalized
     */
    private function catalog(array $normalized, string $digest, bool $cacheHit): ComposerAdapterCatalog
    {
        return new ComposerAdapterCatalog(
            array_map(
                static fn (array $item): ComposerAdapterDefinition => new ComposerAdapterDefinition(
                    $item['id'],
                    $item['factory'],
                    new AdapterRegistrationSource(
                        AdapterRegistrationSource::COMPOSER,
                        $item['package'],
                        'Composer package ' . $item['package'],
                    ),
                ),
                $normalized,
            ),
            $digest,
            $cacheHit,
        );
    }

    private function fail(
        string $code,
        string $message,
        string $remediation,
        ?Throwable $previous = null,
    ): never {
        throw new DiagnosticException([new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'adapter',
            message: $message,
            remediation: $remediation,
        )], $previous);
    }
}
