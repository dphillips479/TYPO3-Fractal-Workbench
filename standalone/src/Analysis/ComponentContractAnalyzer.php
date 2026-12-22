<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use InvalidArgumentException;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticLocation;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

use const DIRECTORY_SEPARATOR;

final class ComponentContractAnalyzer implements ComponentContractAnalyzerInterface
{
    private const MAX_SOURCE_BYTES = 1_048_576;
    private const SCHEMA_VERSION = 1;

    /** @var array<string, ComponentContractAnalysis> */
    private array $cache = [];

    /** @var array<string, array<string, true>> canonical path hash => cache keys */
    private array $cacheKeysByPath = [];

    public function __construct(
        private readonly ParserAnalysisEngineInterface $parser = new FluidParserAnalysisEngine(),
        private readonly ParserAnalysisEngineInterface $fallback = new DegradedAnalysisEngine(),
        private readonly int $cacheLimit = 128,
    ) {
        if ($cacheLimit < 1 || $cacheLimit > 4096) {
            throw new InvalidArgumentException('Analysis cache limits must be between 1 and 4096 entries.');
        }
    }

    public function analyzeFile(
        string $templatePath,
        string $relativeSource,
        array $componentAliases = ['fr' => null],
    ): ComponentContractAnalysis {
        // Validates and guarantees that no absolute/private source reaches diagnostics.
        new DiagnosticLocation($relativeSource);
        $componentAliases = $this->normalizeAliases($componentAliases);
        $resolved = realpath($templatePath);
        $normalizedInput = rtrim($templatePath, DIRECTORY_SEPARATOR);
        if ($resolved === false || !is_file($resolved) || is_link($templatePath) || $normalizedInput !== $resolved) {
            return $this->sourceFailure(
                $relativeSource,
                $componentAliases,
                'analysis.source_unavailable',
                'The Fluid analysis source is unavailable.',
                'Provide an existing canonical non-symlink template file.',
            );
        }
        clearstatcache(true, $resolved);
        $size = filesize($resolved);
        if (!is_int($size) || $size > self::MAX_SOURCE_BYTES) {
            return $this->sourceFailure(
                $relativeSource,
                $componentAliases,
                'analysis.source_too_large',
                'The Fluid analysis source exceeds the safety limit.',
                'Reduce the template below the one-megabyte analysis limit.',
            );
        }
        $source = file_get_contents($resolved);
        if (!is_string($source)) {
            return $this->sourceFailure(
                $relativeSource,
                $componentAliases,
                'analysis.source_unreadable',
                'The Fluid analysis source could not be read.',
                'Make the configured template readable and analyze again.',
            );
        }
        if (strlen($source) > self::MAX_SOURCE_BYTES) {
            return $this->sourceFailure(
                $relativeSource,
                $componentAliases,
                'analysis.source_too_large',
                'The Fluid analysis source exceeds the safety limit.',
                'Reduce the template below the one-megabyte analysis limit.',
            );
        }

        $engine = $this->parser->isAvailable() ? $this->parser : $this->fallback;
        $stat = stat($resolved);
        $cacheKey = 'sha256:' . hash('sha256', json_encode([
            'schema' => self::SCHEMA_VERSION,
            'engine' => $engine->cacheIdentity(),
            'path' => hash('sha256', $resolved),
            'device' => is_array($stat) ? ($stat['dev'] ?? null) : null,
            'inode' => is_array($stat) ? ($stat['ino'] ?? null) : null,
            'size' => strlen($source),
            'mtime' => is_array($stat) ? ($stat['mtime'] ?? null) : null,
            'digest' => hash('sha256', $source),
            'aliases' => $componentAliases,
        ], JSON_THROW_ON_ERROR));
        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $analysis = $engine->analyzeSource($source, $relativeSource, $componentAliases, $cacheKey);
        if (!$analysis->hasErrors()) {
            $this->cache[$cacheKey] = $analysis;
            $pathHash = hash('sha256', $resolved);
            $this->cacheKeysByPath[$pathHash][$cacheKey] = true;
            $this->evictIfNeeded();
        }

        return $analysis;
    }

    public function invalidate(string $templatePath): void
    {
        $resolved = realpath($templatePath);
        if ($resolved === false) {
            $parent = realpath(dirname($templatePath));
            if ($parent === false) {
                return;
            }
            $resolved = $parent . DIRECTORY_SEPARATOR . basename($templatePath);
        }
        $pathHash = hash('sha256', $resolved);
        foreach (array_keys($this->cacheKeysByPath[$pathHash] ?? []) as $cacheKey) {
            unset($this->cache[$cacheKey]);
        }
        unset($this->cacheKeysByPath[$pathHash]);
    }

    public function clearCache(): void
    {
        $this->cache = [];
        $this->cacheKeysByPath = [];
    }

    /** @param array<string, string|null> $componentAliases */
    private function normalizeAliases(array $componentAliases): array
    {
        if ($componentAliases === []) {
            throw new InvalidArgumentException('Analysis requires at least one component-library alias.');
        }
        foreach ($componentAliases as $alias => $description) {
            if (!is_string($alias) || preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1
                || ($description !== null && (!is_string($description) || preg_match('/[\x00-\x1F\x7F]/', $description) === 1))
            ) {
                throw new InvalidArgumentException('Analysis aliases must map stable Fluid aliases to safe descriptions.');
            }
        }
        ksort($componentAliases, SORT_STRING);

        return $componentAliases;
    }

    /** @param array<string, string|null> $componentAliases */
    private function sourceFailure(
        string $relativeSource,
        array $componentAliases,
        string $code,
        string $message,
        string $remediation,
    ): ComponentContractAnalysis {
        $engine = $this->parser->isAvailable() ? $this->parser : $this->fallback;
        $cacheKey = 'sha256:' . hash('sha256', json_encode([
            self::SCHEMA_VERSION,
            $engine->cacheIdentity(),
            $relativeSource,
            $componentAliases,
            $code,
        ], JSON_THROW_ON_ERROR));

        return new ComponentContractAnalysis(
            $relativeSource,
            $this->parser->isAvailable() ? AnalysisFidelity::PARSER : AnalysisFidelity::DEGRADED,
            $cacheKey,
            array_keys($componentAliases),
            [],
            [],
            [],
            [],
            [new Diagnostic(
                $code,
                DiagnosticSeverity::ERROR,
                'analysis',
                $message,
                location: new DiagnosticLocation($relativeSource),
                remediation: $remediation,
            )],
        );
    }

    private function evictIfNeeded(): void
    {
        while (count($this->cache) > $this->cacheLimit) {
            $oldestKey = array_key_first($this->cache);
            if ($oldestKey === null) {
                return;
            }
            unset($this->cache[$oldestKey]);
            foreach ($this->cacheKeysByPath as $pathHash => $keys) {
                unset($this->cacheKeysByPath[$pathHash][$oldestKey]);
                if ($this->cacheKeysByPath[$pathHash] === []) {
                    unset($this->cacheKeysByPath[$pathHash]);
                }
            }
        }
    }
}
