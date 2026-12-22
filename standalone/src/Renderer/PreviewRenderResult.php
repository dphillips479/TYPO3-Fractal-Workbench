<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;
use JsonSerializable;

final readonly class PreviewRenderResult implements JsonSerializable
{
    /**
     * @param list<RenderDiagnostic> $diagnostics
     * @param list<array<string, mixed>> $assets
     * @param list<array<string, mixed>> $instances
     * @param list<string>|null $requestedAssetEntries private canonical requests, omitted from serialization
     */
    public function __construct(
        public string $html,
        public array $diagnostics = [],
        public array $assets = [],
        public array $instances = [],
        public ?array $requestedAssetEntries = null,
    ) {
        if ($requestedAssetEntries !== null) {
            if (!array_is_list($requestedAssetEntries) || count($requestedAssetEntries) !== count(array_unique($requestedAssetEntries))) throw new InvalidArgumentException('Render asset requests must be a unique canonical ID list.');
            foreach ($requestedAssetEntries as $entry) \Typo3Fractal\Capability\CapabilitySet::assertId($entry);
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof RenderDiagnostic) {
                throw new InvalidArgumentException('Render diagnostics must be RenderDiagnostic instances.');
            }
        }
        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                throw new InvalidArgumentException('Render assets must be serializable descriptor arrays.');
            }
        }
    }

    /**
     * @return array{html: string, diagnostics: list<array{code: string, severity: string, message: string}>, assets: list<array<string, mixed>>, instances?: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'html' => $this->html,
            'diagnostics' => array_map(
                static fn (RenderDiagnostic $diagnostic): array => $diagnostic->toArray(),
                $this->diagnostics,
            ),
            'assets' => $this->assets,
            ...($this->instances !== [] ? ['instances' => $this->instances] : []),
        ];
    }

    /**
     * @return array{html: string, diagnostics: list<array{code: string, severity: string, message: string}>, assets: list<array<string, mixed>>, instances?: list<array<string, mixed>>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
