<?php

declare(strict_types=1);

namespace DPhillips\Typo3FractalContentBlocks;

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
    package: 'dphillips/typo3-fractal-preset-content-blocks',
    label: 'Content Blocks synthetic Content Area values',
)]
final readonly class SyntheticContentAreaValueProvider implements PreviewValueProviderInterface
{
    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: 'typo3.content-blocks.synthetic-content-area',
            kind: ProviderKind::VALUE,
            requirements: new CapabilityRequirement(['runtime.typo3']),
            provides: ['content-blocks.synthetic-content-area'],
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
            cache: AdapterDescriptor::CACHE_REQUEST,
            metadata: new AdapterMetadata(
                'Synthetic Content Area values',
                'Provides bounded synthetic Content Area values without reading or writing TYPO3 records.',
                '1.2.0',
                trust: 'typo3',
            ),
        );
    }

    public function descriptor(): PreviewValueProviderDescriptor
    {
        return new PreviewValueProviderDescriptor(
            id: 'typo3.content-blocks.synthetic-content-area',
            outputType: 'synthetic-content-area',
            requirements: new CapabilityRequirement(['runtime.typo3']),
            cache: 'request',
            persistable: false,
        );
    }

    public function values(PreviewValueRequest $request): PreviewValueResult
    {
        if (!$this->acceptsArrayValue($request->argument->type)
            || !$this->hasContentAreaSemantic($request->argument->name)
        ) {
            return new PreviewValueResult([]);
        }

        $values = [
            [
                '__fractalSynthetic' => true,
                'type' => 'content-area',
                'children' => [],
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

    private function hasContentAreaSemantic(string $argumentName): bool
    {
        $words = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $argumentName);
        $words = preg_split('/[^a-z0-9]+/', strtolower(is_string($words) ? $words : $argumentName), -1, PREG_SPLIT_NO_EMPTY);
        $words = $words ?: [];
        foreach ($words as $index => $word) {
            if ($word === 'contentarea' || $word === 'contentareas') {
                return true;
            }
            if ($word === 'content' && in_array($words[$index + 1] ?? null, ['area', 'areas'], true)) {
                return true;
            }
        }

        return false;
    }
}
