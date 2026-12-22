<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Adapter;

use DPhillips\Typo3Fractal\DependencyInjection\AsTypo3FractalAdapter;
use DPhillips\Typo3Fractal\DependencyInjection\AsTypo3FractalAdapterBundle;
use Psr\Http\Message\ServerRequestInterface;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\FractalAdapterBundleInterface;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\SpecialistProviderInterface;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Registry\AdapterRegistryCompiler;
use Typo3Fractal\Registry\AdapterSelection;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

final readonly class Typo3AdapterRegistry
{
    /** @var list<SpecialistProviderInterface> */
    private array $providers;

    /** @var list<FractalAdapterBundleInterface> */
    private array $bundles;

    /**
     * @param iterable<SpecialistProviderInterface> $providers
     * @param iterable<FractalAdapterBundleInterface> $bundles
     */
    public function __construct(
        iterable $providers,
        private Typo3AdapterRuntimeInterface $runtime,
        private AdapterRegistryCompiler $compiler,
        iterable $bundles = [],
    ) {
        $providers = is_array($providers) ? array_values($providers) : iterator_to_array($providers, false);
        foreach ($providers as $provider) {
            if (!$provider instanceof SpecialistProviderInterface) {
                throw new \InvalidArgumentException('TYPO3 adapter tags accept only specialist providers.');
            }
        }
        $this->providers = $providers;
        $bundles = is_array($bundles) ? array_values($bundles) : iterator_to_array($bundles, false);
        foreach ($bundles as $bundle) {
            if (!$bundle instanceof FractalAdapterBundleInterface) {
                throw new \InvalidArgumentException('TYPO3 adapter bundle tags accept only adapter bundles.');
            }
        }
        $this->bundles = $bundles;
    }

    public function context(?ServerRequestInterface $request = null): AdapterContext
    {
        return $this->runtime->context($request);
    }

    public function compile(?ServerRequestInterface $request = null, ?AdapterSelection $selection = null): CompiledAdapterRegistry
    {
        $registrations = [];
        $context = $this->runtime->context($request);
        try {
            $bundles = $this->bundles;
            usort(
                $bundles,
                static fn(FractalAdapterBundleInterface $left, FractalAdapterBundleInterface $right): int
                => $left->metadata()->id <=> $right->metadata()->id
            );
            $bundleIds = [];
            foreach ($bundles as $bundle) {
                $metadata = $bundle->metadata();
                if (isset($bundleIds[$metadata->id])) {
                    throw new DiagnosticException([new Diagnostic(
                        'bundle.duplicate_id',
                        DiagnosticSeverity::ERROR,
                        'adapter',
                        sprintf('Adapter bundle "%s" is registered more than once.', $metadata->id),
                        remediation: 'Keep exactly one TYPO3 DI service for each stable adapter bundle ID.',
                        adapterId: $metadata->id,
                    )]);
                }
                $bundleIds[$metadata->id] = true;
                $plan = ProjectAdapterBuilder::fromBundle($bundle, $this->bundleSource($bundle));
                $registrations = [...$registrations, ...$plan->registrations()];
            }
            foreach ($this->providers as $provider) {
                $registrations[] = new AdapterRegistration(
                    $provider->adapterDescriptor(),
                    $provider,
                    $this->source($provider),
                );
            }
            usort(
                $registrations,
                static fn(AdapterRegistration $left, AdapterRegistration $right): int
                => $left->descriptor->id <=> $right->descriptor->id
            );
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new DiagnosticException([new Diagnostic(
                'adapter.registration-failed',
                DiagnosticSeverity::ERROR,
                'adapter',
                'A TYPO3 DI adapter registration is invalid.',
                remediation: 'Correct or remove the invalid private tagged adapter service.',
            )], $exception);
        }

        return $this->compiler->compile(
            $registrations,
            $context->capabilities,
            $selection ?? $this->runtime->selection($request),
        );
    }

    /** @return array<string, mixed> */
    public function inspect(?ServerRequestInterface $request = null): array
    {
        return [
            'runtime' => $this->context($request)->toArray(),
            'registry' => $this->compile($request)->toArray(),
        ];
    }

    private function source(SpecialistProviderInterface $provider): AdapterRegistrationSource
    {
        $attributes = (new \ReflectionClass($provider))->getAttributes(AsTypo3FractalAdapter::class);
        if ($attributes !== []) {
            $attributes[0]->newInstance();
            $arguments = $attributes[0]->getArguments();
            $package = $arguments['package'] ?? $arguments[0] ?? 'dphillips/typo3-fractal-typo3';
            $label = $arguments['label'] ?? $arguments[1] ?? 'TYPO3 DI adapter';

            return new AdapterRegistrationSource(
                AdapterRegistrationSource::TYPO3_DI,
                $package,
                $label,
            );
        }

        return new AdapterRegistrationSource(
            AdapterRegistrationSource::TYPO3_DI,
            'dphillips/typo3-fractal-typo3',
            'Private tagged TYPO3 adapter',
        );
    }

    private function bundleSource(FractalAdapterBundleInterface $bundle): AdapterRegistrationSource
    {
        $attributes = (new \ReflectionClass($bundle))->getAttributes(AsTypo3FractalAdapterBundle::class);
        if ($attributes !== []) {
            $attributes[0]->newInstance();
            $arguments = $attributes[0]->getArguments();
            $package = $arguments['package'] ?? $arguments[0] ?? 'dphillips/typo3-fractal-typo3';
            $label = $arguments['label'] ?? $arguments[1] ?? 'TYPO3 DI adapter bundle';

            return new AdapterRegistrationSource(
                AdapterRegistrationSource::TYPO3_DI,
                $package,
                $label,
            );
        }

        return new AdapterRegistrationSource(
            AdapterRegistrationSource::TYPO3_DI,
            'dphillips/typo3-fractal-typo3',
            'Private tagged TYPO3 adapter bundle',
        );
    }
}
