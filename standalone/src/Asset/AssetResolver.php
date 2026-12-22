<?php

declare(strict_types=1);

namespace Typo3Fractal\Asset;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Adapter\Provider\AssetRequest;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final readonly class AssetResolver
{
    /** @var list<PreviewAssetProviderInterface> */
    private array $providers;

    /** @param iterable<PreviewAssetProviderInterface> $providers */
    public function __construct(iterable $providers)
    {
        $providers = is_array($providers) ? array_values($providers) : iterator_to_array($providers, false);
        foreach ($providers as $provider) {
            if (!$provider instanceof PreviewAssetProviderInterface) {
                throw new InvalidArgumentException('Asset resolvers accept only preview asset providers.');
            }
        }
        usort($providers, static function (PreviewAssetProviderInterface $left, PreviewAssetProviderInterface $right): int {
            $leftDescriptor = $left->adapterDescriptor();
            $rightDescriptor = $right->adapterDescriptor();

            return [-$leftDescriptor->priority, $leftDescriptor->id]
                <=> [-$rightDescriptor->priority, $rightDescriptor->id];
        });
        $this->providers = $providers;
    }

    public function resolve(AssetRequest $request): PreviewAssetCollection
    {
        $collections = [];
        foreach ($this->providers as $provider) {
            try {
                if (!$provider->supports($request)) {
                    continue;
                }
                $collections[] = $provider->assets($request);
            } catch (DiagnosticException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                throw new DiagnosticException([new Diagnostic(
                    'asset.provider-failed',
                    DiagnosticSeverity::ERROR,
                    'asset',
                    'A preview asset provider failed.',
                    remediation: 'Correct or disable the failing preview asset provider.',
                    adapterId: $provider->adapterDescriptor()->id,
                )], $exception);
            }
        }

        return PreviewAssetCollection::combine($collections);
    }
}
