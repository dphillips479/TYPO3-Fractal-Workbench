<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final readonly class PreviewAssetCollection implements JsonSerializable
{
    /** @var list<PreviewAssetDescriptor> */
    public array $assets;

    /** @var array<string,list<string>> Request bindings are deliberately absent from JSON. */
    private array $entrypointBindings;
    private ?\Closure $entrypointSelector;

    /**
     * @param list<PreviewAssetDescriptor> $assets
     * @param array<string,list<string>> $entrypointBindings exact manifest input or alias => canonical IDs
     * @param (\Closure(list<string>):self)|null $entrypointSelector trusted provider-only graph resolver
     */
    public function __construct(array $assets, array $entrypointBindings = [], ?\Closure $entrypointSelector = null)
    {
        if ($entrypointBindings !== [] && $entrypointSelector === null) {
            throw new InvalidArgumentException('Entrypoint bindings require a trusted asset selection resolver.');
        }
        foreach ($entrypointBindings as $source => $entries) {
            if ((!is_string($source) && !is_int($source)) || $source === '' || !is_array($entries) || !array_is_list($entries) || $entries === []) {
                throw new InvalidArgumentException('Asset entrypoint bindings must map exact input strings to canonical entry IDs.');
            }
            foreach ($entries as $entry) \Typo3Fractal\Capability\CapabilitySet::assertId($entry);
        }
        $this->entrypointBindings = $entrypointBindings;
        $this->entrypointSelector = $entrypointSelector;
        $ids = [];
        foreach ($assets as $asset) {
            if (!$asset instanceof PreviewAssetDescriptor) {
                throw new InvalidArgumentException('Asset collections accept only preview asset descriptors.');
            }
            if (isset($ids[$asset->id])) {
                throw new InvalidArgumentException(sprintf('Preview asset ID "%s" is duplicated.', $asset->id));
            }
            $ids[$asset->id] = true;
        }
        $this->assertDependenciesExist($assets, $ids);
        $this->assets = $this->sortByDependencies($assets);
    }

    /**
     * Canonical construction path for combining provider results. Byte-identical
     * declarations collapse; the same ID with different metadata fails closed.
     *
     * @param iterable<PreviewAssetDescriptor> $assets
     */
    public static function fromCandidates(iterable $assets): self
    {
        $byId = [];
        foreach ($assets as $asset) {
            if (!$asset instanceof PreviewAssetDescriptor) {
                throw new InvalidArgumentException('Asset collections accept only preview asset descriptors.');
            }
            if (!isset($byId[$asset->id])) {
                $byId[$asset->id] = $asset;
                continue;
            }
            if (!self::equivalent($byId[$asset->id], $asset)) {
                throw self::failure(
                    'asset.id-conflict',
                    'Preview asset declarations conflict.',
                    'Give different assets unique stable IDs or make repeated declarations identical.',
                );
            }
        }

        return new self(array_values($byId));
    }

    /** @return array<string,list<string>> Trusted server metadata, never a public asset descriptor. */
    public function entrypointBindings(): array
    {
        return $this->entrypointBindings;
    }

    /** @return list<string> */
    public function entrypointIds(): array
    {
        $ids = [];
        foreach ($this->entrypointBindings as $entries) foreach ($entries as $entry) $ids[$entry] = true;
        $result = array_keys($ids);
        sort($result, SORT_STRING);
        return $result;
    }

    /** @param list<string> $entries */
    public function selectRequestedEntries(array $entries): self
    {
        if (!array_is_list($entries) || count($entries) !== count(array_unique($entries))) {
            throw new InvalidArgumentException('Requested asset entries must be a unique canonical ID list.');
        }
        $known = $this->entrypointIds();
        foreach ($entries as $entry) {
            \Typo3Fractal\Capability\CapabilitySet::assertId($entry);
            if (!in_array($entry, $known, true)) {
                throw new InvalidArgumentException('A requested asset entry is not declared by the trusted manifest providers.');
            }
        }
        if ($this->entrypointSelector === null) return $this;
        $selected = ($this->entrypointSelector)($entries);
        if (!$selected instanceof self) throw new InvalidArgumentException('Asset selection resolvers must return complete asset collections.');
        return $selected;
    }

    /**
     * Trusted authorization/normalization boundary. The transform runs again on
     * every reselected graph; it cannot silently discard or add asset identities.
     * @param \Closure(self):self $transformer
     */
    public function transform(\Closure $transformer): self
    {
        $transformed = $transformer(new self($this->assets));
        if (!$transformed instanceof self) throw new InvalidArgumentException('Asset transforms must return complete collections.');
        $before = array_map(static fn(PreviewAssetDescriptor $asset): string => $asset->id, $this->assets);
        $after = array_map(static fn(PreviewAssetDescriptor $asset): string => $asset->id, $transformed->assets);
        sort($before, SORT_STRING);
        sort($after, SORT_STRING);
        if ($before !== $after) throw new InvalidArgumentException('Asset authorization transforms must preserve declared asset identities.');
        if ($this->entrypointBindings === []) return $transformed;
        return new self($transformed->assets, $this->entrypointBindings, function (array $entries) use ($transformer): self {
            return $this->selectRequestedEntries($entries)->transform($transformer);
        });
    }

    /** Combine provider results without discarding private request resolvers. @param iterable<self> $collections */
    public static function combine(iterable $collections): self
    {
        $providers = [];
        $candidates = [];
        $bindings = [];
        foreach ($collections as $collection) {
            if (!$collection instanceof self) throw new InvalidArgumentException('Only complete asset collections may be combined.');
            $providers[] = $collection;
            foreach ($collection->assets as $asset) $candidates[] = $asset;
            foreach ($collection->entrypointBindings as $source => $entries) {
                $bindings[$source] = array_values(array_unique([...($bindings[$source] ?? []), ...$entries]));
                sort($bindings[$source], SORT_STRING);
            }
        }
        $combined = self::fromCandidates($candidates);
        if ($bindings === []) return $combined;
        ksort($bindings, SORT_STRING);
        return new self($combined->assets, $bindings, static function (array $entries) use ($providers): self {
            $selected = [];
            foreach ($providers as $provider) {
                $subset = array_values(array_intersect($entries, $provider->entrypointIds()));
                $selected[] = $provider->selectRequestedEntries($subset);
            }
            return self::combine($selected);
        });
    }

    public function byId(string $id): ?PreviewAssetDescriptor
    {
        foreach ($this->assets as $asset) {
            if ($asset->id === $id) {
                return $asset;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function toArray(): array
    {
        return array_map(static fn (PreviewAssetDescriptor $asset): array => $asset->toArray(), $this->assets);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param list<PreviewAssetDescriptor> $assets
     * @param array<string, true> $ids
     */
    private function assertDependenciesExist(array $assets, array $ids): void
    {
        foreach ($assets as $asset) {
            foreach ($asset->dependencies as $dependency) {
                if (!isset($ids[$dependency])) {
                    throw self::failure(
                        'asset.dependency-missing',
                        'A preview asset dependency is unavailable.',
                        'Declare every dependency in the resolved preview asset set.',
                    );
                }
            }
        }
    }

    /** @param list<PreviewAssetDescriptor> $assets
     * @return list<PreviewAssetDescriptor>
     */
    private function sortByDependencies(array $assets): array
    {
        $byId = [];
        $incoming = [];
        $dependents = [];
        foreach ($assets as $asset) {
            $byId[$asset->id] = $asset;
            $incoming[$asset->id] = count($asset->dependencies);
            foreach ($asset->dependencies as $dependency) {
                $dependents[$dependency][] = $asset->id;
            }
        }

        $ready = array_keys(array_filter($incoming, static fn (int $count): bool => $count === 0));
        $sorted = [];
        while ($ready !== []) {
            usort($ready, static function (string $left, string $right) use ($byId): int {
                return [$byId[$left]->order, $left] <=> [$byId[$right]->order, $right];
            });
            $id = array_shift($ready);
            $sorted[] = $byId[$id];
            foreach ($dependents[$id] ?? [] as $dependent) {
                --$incoming[$dependent];
                if ($incoming[$dependent] === 0) {
                    $ready[] = $dependent;
                }
            }
        }

        if (count($sorted) !== count($assets)) {
            throw self::failure(
                'asset.dependency-cycle',
                'Preview asset dependencies contain a cycle.',
                'Remove the circular dependency before resolving preview assets.',
            );
        }

        return $sorted;
    }

    private static function failure(string $code, string $message, string $remediation): DiagnosticException
    {
        return new DiagnosticException([new Diagnostic(
            $code,
            DiagnosticSeverity::ERROR,
            'asset',
            $message,
            remediation: $remediation,
        )]);
    }

    private static function equivalent(PreviewAssetDescriptor $left, PreviewAssetDescriptor $right): bool
    {
        $leftValue = $left->toArray();
        $rightValue = $right->toArray();
        unset($leftValue['provenance'], $rightValue['provenance']);

        return $leftValue === $rightValue;
    }
}
