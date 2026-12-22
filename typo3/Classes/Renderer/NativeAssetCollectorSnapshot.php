<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Utility\PathUtility;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetDescriptor;
use Typo3Fractal\Asset\AssetProvenance;
use Typo3Fractal\Asset\AssetType;

/**
 * Extension-owned compatibility boundary for atomic AssetCollector rendering.
 * Both supported Core majors expose getState()/updateState() for this purpose,
 * while descriptor extraction uses the public category getters.
 */
final readonly class NativeAssetCollectorSnapshot
{
    /** @var array<string, mixed> */
    private array $state;

    /** @var array<string, array<string, mixed>|list<string>> */
    private array $before;

    public function __construct(private AssetCollector $collector)
    {
        $this->state = $collector->getState();
        $this->before = $this->categories();
    }

    /** @return list<string> IDs bridged into TYPO3's native collector. */
    public function register(PreviewAssetCollection $assets): array
    {
        $registered = [];
        foreach ($assets->assets as $asset) {
            if (!$asset->inject) {
                continue;
            }
            $attributes = $asset->attributes;
            foreach (['integrity' => $asset->integrity, 'media' => $asset->media, 'type' => $asset->mimeType, 'crossorigin' => $asset->crossOrigin] as $name => $value) {
                if ($value !== null) {
                    $attributes[$name] = $value;
                }
            }
            $options = $asset->order < 0 ? ['priority' => true] : [];
            if ($asset->type === AssetType::STYLESHEET && $asset->uri !== null) {
                $this->collector->addStyleSheet($asset->id, $asset->uri, $attributes, $options);
                $registered[] = $asset->id;
                continue;
            }
            if (in_array($asset->type, [AssetType::CLASSIC_SCRIPT, AssetType::MODULE_SCRIPT], true) && $asset->uri !== null) {
                if ($asset->type === AssetType::MODULE_SCRIPT) {
                    $attributes['type'] = 'module';
                }
                $this->collector->addJavaScript($asset->id, $asset->uri, $attributes, $options);
                $registered[] = $asset->id;
                continue;
            }
            if ($asset->type === AssetType::INLINE_STYLE && $asset->inlineContent !== null) {
                $this->collector->addInlineStyleSheet($asset->id, $asset->inlineContent, [], $options);
                $registered[] = $asset->id;
            }
        }

        return $registered;
    }

    /**
     * @param list<string> $ignoredIds
     * @return list<array<string, mixed>>
     */
    public function descriptors(array $ignoredIds = []): array
    {
        return $this->descriptorCollection($ignoredIds)->toArray();
    }

    /** @param list<string> $ignoredIds */
    public function descriptorCollection(array $ignoredIds = []): PreviewAssetCollection
    {
        $after = $this->categories();
        $unsupportedInlineScripts = $this->changed($this->before['inlineScripts'], $after['inlineScripts']);
        $unsupportedModules = array_values(array_diff($after['modules'], $this->before['modules']));
        if ($unsupportedInlineScripts !== [] || $unsupportedModules !== []) {
            throw new \RuntimeException('The native render added an unsupported executable asset type.');
        }

        $descriptors = [];
        foreach ($this->changed($this->before['styles'], $after['styles']) as $id => $asset) {
            if (in_array($id, $ignoredIds, true)) {
                continue;
            }
            $descriptors[] = $this->externalDescriptor($id, AssetType::STYLESHEET, $asset);
        }
        foreach ($this->changed($this->before['scripts'], $after['scripts']) as $id => $asset) {
            if (in_array($id, $ignoredIds, true)) {
                continue;
            }
            $type = ($asset['attributes']['type'] ?? null) === 'module'
                ? AssetType::MODULE_SCRIPT
                : AssetType::CLASSIC_SCRIPT;
            $descriptors[] = $this->externalDescriptor($id, $type, $asset);
        }
        foreach ($this->changed($this->before['inlineStyles'], $after['inlineStyles']) as $id => $asset) {
            if (in_array($id, $ignoredIds, true)) {
                continue;
            }
            $source = $asset['source'] ?? null;
            if (!is_string($source)) {
                throw new \RuntimeException('The native inline style asset is invalid.');
            }
            $descriptors[] = new PreviewAssetDescriptor(
                id: $id,
                type: AssetType::INLINE_STYLE,
                uri: null,
                order: ($asset['options']['priority'] ?? false) === true ? -100 : 0,
                inlineContent: $source,
                provenance: new AssetProvenance(Typo3NativePreviewRenderBackend::ID, 'native', $id),
            );
        }

        return PreviewAssetCollection::fromCandidates($descriptors);
    }

    public function restore(): void
    {
        $this->collector->updateState($this->state);
    }

    /** @return array<string, array<string, mixed>|list<string>> */
    private function categories(): array
    {
        return [
            'styles' => $this->collector->getStyleSheets(),
            'scripts' => $this->collector->getJavaScripts(),
            'inlineStyles' => $this->collector->getInlineStyleSheets(),
            'inlineScripts' => $this->collector->getInlineJavaScripts(),
            'modules' => $this->collector->getJavaScriptModules(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, mixed>
     */
    private function changed(array $before, array $after): array
    {
        return array_filter(
            $after,
            static fn(mixed $asset, string $id): bool => !array_key_exists($id, $before) || $before[$id] !== $asset,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @param array<string, mixed> $asset */
    private function externalDescriptor(string $id, string $type, array $asset): PreviewAssetDescriptor
    {
        $source = $asset['source'] ?? null;
        if (!is_string($source) || $source === '') {
            throw new \RuntimeException('The native external asset is invalid.');
        }
        if (PathUtility::isExtensionPath($source)) {
            $source = PathUtility::getPublicResourceWebPath($source);
        }
        $nativeAttributes = is_array($asset['attributes'] ?? null) ? $asset['attributes'] : [];
        $attributes = [];
        foreach (['async', 'defer', 'nomodule'] as $booleanAttribute) {
            if (($nativeAttributes[$booleanAttribute] ?? false) === true) {
                $attributes[$booleanAttribute] = true;
            }
        }
        foreach (['fetchpriority', 'referrerpolicy'] as $stringAttribute) {
            if (isset($nativeAttributes[$stringAttribute]) && is_string($nativeAttributes[$stringAttribute])) {
                $attributes[$stringAttribute] = $nativeAttributes[$stringAttribute];
            }
        }

        return new PreviewAssetDescriptor(
            id: $id,
            type: $type,
            uri: $source,
            integrity: isset($nativeAttributes['integrity']) && is_string($nativeAttributes['integrity'])
                ? $nativeAttributes['integrity']
                : null,
            attributes: $attributes,
            media: isset($nativeAttributes['media']) && is_string($nativeAttributes['media'])
                ? $nativeAttributes['media']
                : null,
            mimeType: isset($nativeAttributes['type']) && is_string($nativeAttributes['type']) && $nativeAttributes['type'] !== 'module'
                ? $nativeAttributes['type']
                : null,
            crossOrigin: isset($nativeAttributes['crossorigin']) && is_string($nativeAttributes['crossorigin'])
                ? $nativeAttributes['crossorigin']
                : null,
            order: ($asset['options']['priority'] ?? false) === true ? -100 : 0,
            provenance: new AssetProvenance(Typo3NativePreviewRenderBackend::ID, 'native', $id),
        );
    }
}
