<?php

declare(strict_types=1);

namespace Typo3Fractal\Asset;

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AssetRequest;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;

final readonly class DirectAssetProvider implements PreviewAssetProviderInterface
{
    private PreviewAssetCollection $collection;

    /** @param iterable<PreviewAssetDescriptor> $assets */
    public function __construct(
        private AdapterDescriptor $descriptor,
        iterable $assets,
    ) {
        $declared = [];
        foreach ($assets as $asset) {
            if (!$asset instanceof PreviewAssetDescriptor || $asset->provenance !== null) {
                $declared[] = $asset;
                continue;
            }
            $declared[] = new PreviewAssetDescriptor(
                $asset->id,
                $asset->type,
                $asset->uri,
                $asset->integrity,
                $asset->attributes,
                $asset->media,
                $asset->mimeType,
                $asset->crossOrigin,
                $asset->dependencies,
                $asset->order,
                $asset->inlineContent,
                new AssetProvenance($descriptor->id, 'direct', $asset->id),
                $asset->localSource,
                $asset->inject,
            );
        }
        $this->collection = PreviewAssetCollection::fromCandidates($declared);
    }

    public function adapterDescriptor(): AdapterDescriptor
    {
        return $this->descriptor;
    }

    public function supports(AssetRequest $request): bool
    {
        return true;
    }

    public function assets(AssetRequest $request): PreviewAssetCollection
    {
        return $this->collection;
    }
}
