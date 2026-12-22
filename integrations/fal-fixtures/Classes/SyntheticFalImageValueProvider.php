<?php

declare(strict_types=1);

namespace DPhillips\Typo3FractalFalFixtures;

use DPhillips\Typo3Fractal\DependencyInjection\AsTypo3FractalAdapter;
use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\AdapterMetadata;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Adapter\Provider\PreviewValueResult;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Capability\CapabilityRequirement;

#[AsTypo3FractalAdapter(
    package: 'dphillips/typo3-fractal-preset-fal-fixtures',
    label: 'Local synthetic FAL image fixtures',
)]
final readonly class SyntheticFalImageValueProvider implements PreviewValueProviderInterface
{
    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: 'typo3.fal.synthetic-image',
            kind: ProviderKind::VALUE,
            requirements: new CapabilityRequirement(['runtime.typo3']),
            provides: ['fal.synthetic-image'],
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
            cache: AdapterDescriptor::CACHE_REQUEST,
            metadata: new AdapterMetadata(
                'Synthetic FAL image fixture',
                'Provides package-local image metadata without reading or creating FAL records.',
                '1.2.0',
                trust: 'typo3',
            ),
        );
    }

    public function descriptor(): PreviewValueProviderDescriptor
    {
        return new PreviewValueProviderDescriptor(
            id: 'typo3.fal.synthetic-image',
            outputType: 'synthetic-fal-image',
            requirements: new CapabilityRequirement(['runtime.typo3']),
            cache: 'request',
            persistable: false,
        );
    }

    public function values(PreviewValueRequest $request): PreviewValueResult
    {
        if (!$this->acceptsArrayValue($request->argument->type)
            || !$this->hasMediaSemantic($request->argument->name)
        ) {
            return new PreviewValueResult([]);
        }

        $values = [
            [
                '__fractalSynthetic' => true,
                'resourceIdentifier' => 'EXT:typo3_fractal_fal/Resources/Public/Fixtures/synthetic-image.svg',
                'name' => 'synthetic-image.svg',
                'mimeType' => 'image/svg+xml',
                'title' => 'Synthetic TYPO3 Fractal image',
                'alternative' => 'Deterministic local preview fixture',
                'width' => 640,
                'height' => 360,
            ],
            [],
        ];
        if ($this->acceptsNull($request->argument->type)) {
            $values[] = null;
        }

        return new PreviewValueResult($values);
    }

    private function acceptsArrayValue(?string $declaredType): bool
    {
        $type = strtolower(ltrim(trim($declaredType ?? ''), '?'));

        return $type === '' || $type === 'mixed' || $type === 'array' || str_starts_with($type, 'array<');
    }

    private function acceptsNull(?string $declaredType): bool
    {
        return str_starts_with(trim($declaredType ?? ''), '?');
    }

    private function hasMediaSemantic(string $argumentName): bool
    {
        $words = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $argumentName);
        $words = preg_split('/[^a-z0-9]+/', strtolower(is_string($words) ? $words : $argumentName), -1, PREG_SPLIT_NO_EMPTY);

        return array_intersect($words ?: [], ['image', 'images', 'media', 'file', 'files']) !== [];
    }
}
