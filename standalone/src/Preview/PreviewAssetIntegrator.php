<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use RuntimeException;
use Throwable;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetDescriptor;
use Typo3Fractal\Asset\AssetProvenance;
use Typo3Fractal\Renderer\PreviewRenderResult;
use Typo3Fractal\Renderer\RenderDiagnostic;

/** @internal */
final readonly class PreviewAssetIntegrator
{
    private PreviewAssetCollection $assets;

    public function __construct(?PreviewAssetCollection $assets = null)
    {
        $this->assets = $assets ?? new PreviewAssetCollection([]);
    }

    public function collection(): PreviewAssetCollection
    {
        return $this->assets;
    }

    /** @return list<RenderDiagnostic> */
    public function availabilityDiagnostics(): array
    {
        foreach ($this->assets->assets as $asset) {
            $source = $asset->localSource;
            if ($source === null) {
                continue;
            }
            $path = $source->absolute();
            if (!is_file($path) || !is_readable($path) || is_link($path) || realpath($path) !== $path) {
                return [new RenderDiagnostic(
                    'asset_local_source_missing',
                    RenderDiagnostic::SEVERITY_ERROR,
                    'A required local preview asset is unavailable.',
                )];
            }
        }

        return [];
    }

    public function integrate(PreviewRenderResult $result): PreviewRenderResult
    {
        return new PreviewRenderResult(
            $result->html,
            $result->diagnostics,
            $this->merge(($result->requestedAssetEntries === null ? $this->assets : $this->assets->selectRequestedEntries($result->requestedAssetEntries))->toArray(), $result->assets),
            $result->instances,
            $result->requestedAssetEntries,
        );
    }

    /**
     * @param list<array<string, mixed>> $declared
     * @param list<array<string, mixed>> $rendered
     * @return list<array<string, mixed>>
     */
    private function merge(array $declared, array $rendered): array
    {
        foreach ($rendered as $asset) {
            $this->assertSafeRenderedAsset($asset);
        }

        $byId = [];
        foreach (array_merge($declared, $rendered) as $asset) {
            $id = $asset['id'] ?? null;
            if (!is_string($id) || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1) {
                throw new RuntimeException('A rendered preview asset has an invalid stable ID.');
            }
            if (!isset($byId[$id])) {
                $byId[$id] = $asset;
                continue;
            }
            if ($this->comparable($byId[$id]) !== $this->comparable($asset)) {
                throw new RuntimeException('Declared and rendered preview assets conflict.');
            }
        }

        $incoming = [];
        $dependents = [];
        foreach ($byId as $id => $asset) {
            $dependencies = $asset['dependencies'] ?? [];
            if (!is_array($dependencies) || !array_is_list($dependencies)) {
                throw new RuntimeException('Rendered preview asset dependencies are invalid.');
            }
            foreach ($dependencies as $dependency) {
                if (!is_string($dependency) || !isset($byId[$dependency])) {
                    throw new RuntimeException('A rendered preview asset dependency is unavailable.');
                }
                $dependents[$dependency][] = $id;
            }
            $incoming[$id] = count($dependencies);
        }

        $ready = array_keys(array_filter($incoming, static fn (int $count): bool => $count === 0));
        $ordered = [];
        while ($ready !== []) {
            usort($ready, static fn (string $left, string $right): int => [
                is_int($byId[$left]['order'] ?? null) ? $byId[$left]['order'] : 0,
                $left,
            ] <=> [
                is_int($byId[$right]['order'] ?? null) ? $byId[$right]['order'] : 0,
                $right,
            ]);
            $id = array_shift($ready);
            $ordered[] = $byId[$id];
            foreach ($dependents[$id] ?? [] as $dependent) {
                if (--$incoming[$dependent] === 0) {
                    $ready[] = $dependent;
                }
            }
        }
        if (count($ordered) !== count($byId)) {
            throw new RuntimeException('Rendered preview asset dependencies contain a cycle.');
        }

        return $ordered;
    }

    /** @param array<string, mixed> $asset */
    private function comparable(array $asset): array
    {
        unset($asset['provenance'], $asset['localSource']);

        return $asset;
    }

    /** @param array<string, mixed> $asset */
    private function assertSafeRenderedAsset(array $asset): void
    {
        try {
            if (isset($asset['schemaVersion']) && $asset['schemaVersion'] !== 1) {
                throw new \InvalidArgumentException('Unsupported rendered asset schema.');
            }
            if (($asset['localSource'] ?? null) !== null || isset($asset['outputPath'])) {
                throw new \InvalidArgumentException('Rendered assets cannot declare local export paths.');
            }
            $provenance = null;
            if (($asset['provenance'] ?? null) !== null) {
                $value = $asset['provenance'];
                if (!is_array($value)) {
                    throw new \InvalidArgumentException('Rendered asset provenance is invalid.');
                }
                $provenance = new AssetProvenance(
                    $value['providerId'] ?? null,
                    $value['sourceType'] ?? null,
                    $value['sourceId'] ?? null,
                );
            }
            new PreviewAssetDescriptor(
                id: $asset['id'] ?? null,
                type: $asset['type'] ?? null,
                uri: $asset['uri'] ?? null,
                integrity: $asset['integrity'] ?? null,
                attributes: $asset['attributes'] ?? [],
                media: $asset['media'] ?? null,
                mimeType: $asset['mimeType'] ?? null,
                crossOrigin: $asset['crossOrigin'] ?? null,
                dependencies: $asset['dependencies'] ?? [],
                order: $asset['order'] ?? 0,
                inlineContent: $asset['inlineContent'] ?? null,
                provenance: $provenance,
                inject: $asset['inject'] ?? true,
            );
        } catch (Throwable $exception) {
            throw new RuntimeException('A rendered preview asset is invalid.', 0, $exception);
        }
    }
}
