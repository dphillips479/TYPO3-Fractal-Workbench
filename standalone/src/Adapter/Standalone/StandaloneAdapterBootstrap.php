<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Standalone;

use ReflectionClass;
use Throwable;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\FractalProjectAdapterInterface;
use Typo3Fractal\Adapter\FractalAdapterBundleInterface;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;
use Typo3Fractal\Adapter\Provider\ProjectAdapterPlan;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Registry\AdapterRegistryCompiler;

final class StandaloneAdapterBootstrap
{
    /** @var array<string, ComposerAdapterDefinition> */
    private array $composerDefinitions = [];

    /** @var list<string> */
    private array $metadataDigests = [];

    /**
     * @var array<string, array{factory: StandaloneAdapterFactoryInterface, source: AdapterRegistrationSource}>
     */
    private array $directFactories = [];

    /**
     * @var list<array{adapter: FractalProjectAdapterInterface, source: AdapterRegistrationSource}>
     */
    private array $projectAdapters = [];

    /** @var list<array{bundle: FractalAdapterBundleInterface, source: AdapterRegistrationSource}> */
    private array $bundles = [];

    public function __construct(
        private readonly ComposerAdapterMetadataLoader $metadataLoader = new ComposerAdapterMetadataLoader(),
    ) {}

    public function withComposerInstalledJson(string $installedJson): self
    {
        $catalog = $this->metadataLoader->load($installedJson);
        foreach ($catalog->definitions() as $definition) {
            if (isset($this->composerDefinitions[$definition->id])
                || isset($this->directFactories[$definition->id])
                || $this->hasBundle($definition->id)
            ) {
                $this->fail(
                    'standalone.duplicate_bundle',
                    sprintf('Standalone adapter bundle "%s" is registered more than once.', $definition->id),
                    'Keep exactly one trusted registration for each bundle ID.',
                    $definition->id,
                );
            }
        }
        foreach ($catalog->definitions() as $definition) {
            $this->composerDefinitions[$definition->id] = $definition;
        }
        $this->metadataDigests[] = $catalog->digest;
        $this->metadataDigests = array_values(array_unique($this->metadataDigests));
        sort($this->metadataDigests, SORT_STRING);

        return $this;
    }

    public function withProjectAdapter(
        FractalProjectAdapterInterface $adapter,
        string $package = 'project/local',
        string $label = 'Explicit project bootstrap',
    ): self {
        $this->projectAdapters[] = [
            'adapter' => $adapter,
            'source' => new AdapterRegistrationSource(
                AdapterRegistrationSource::PROJECT,
                $package,
                $label,
            ),
        ];

        return $this;
    }

    public function withBundle(
        FractalAdapterBundleInterface $bundle,
        string $package = 'project/local',
        string $label = 'Explicit project adapter bundle',
    ): self {
        $id = $bundle->metadata()->id;
        if (isset($this->composerDefinitions[$id]) || isset($this->directFactories[$id])) {
            $this->fail(
                'standalone.duplicate_bundle',
                sprintf('Standalone adapter bundle "%s" is registered more than once.', $id),
                'Keep exactly one trusted registration for each bundle ID.',
                $id,
            );
        }
        foreach ($this->bundles as $registered) {
            if ($registered['bundle']->metadata()->id === $id) {
                $this->fail(
                    'standalone.duplicate_bundle',
                    sprintf('Standalone adapter bundle "%s" is registered more than once.', $id),
                    'Keep exactly one trusted registration for each bundle ID.',
                    $id,
                );
            }
        }
        $this->bundles[] = [
            'bundle' => $bundle,
            'source' => new AdapterRegistrationSource(
                AdapterRegistrationSource::PROJECT,
                $package,
                $label,
            ),
        ];

        return $this;
    }

    public function withFactory(
        string $bundleId,
        StandaloneAdapterFactoryInterface $factory,
        AdapterRegistrationSource $source,
    ): self {
        CapabilitySet::assertId($bundleId);
        if (isset($this->composerDefinitions[$bundleId])
            || isset($this->directFactories[$bundleId])
            || $this->hasBundle($bundleId)
        ) {
            $this->fail(
                'standalone.duplicate_bundle',
                sprintf('Standalone adapter bundle "%s" is registered more than once.', $bundleId),
                'Keep exactly one trusted registration for each bundle ID.',
                $bundleId,
            );
        }
        $this->directFactories[$bundleId] = ['factory' => $factory, 'source' => $source];

        return $this;
    }

    public function compile(
        EffectiveProjectConfiguration $configuration,
        ?CapabilitySet $environment = null,
    ): StandaloneAdapterPlan {
        $environment ??= new CapabilitySet(['fluid.core', 'runtime.standalone']);
        $registrations = [];
        $enabledBundles = [];

        foreach ($this->projectAdapters as $index => $entry) {
            $plan = $this->projectPlan($entry['adapter'], $entry['source']);
            $registrations = [...$registrations, ...$plan->registrations()];
            $enabledBundles[] = 'project.bootstrap.' . ($index + 1);
        }
        $bundles = $this->bundles;
        usort($bundles, static fn (array $left, array $right): int =>
            $left['bundle']->metadata()->id <=> $right['bundle']->metadata()->id
        );
        foreach ($bundles as $entry) {
            $metadata = $entry['bundle']->metadata();
            try {
                $plan = ProjectAdapterBuilder::fromBundle($entry['bundle'], $entry['source']);
            } catch (Throwable $exception) {
                $this->fail(
                    'standalone.bundle_failed',
                    sprintf('Standalone adapter bundle "%s" could not be registered.', $metadata->id),
                    'Correct or disable the trusted adapter bundle.',
                    $metadata->id,
                    $exception,
                );
            }
            $registrations = [...$registrations, ...$plan->registrations()];
            $enabledBundles[] = $metadata->id;
        }
        foreach ($this->directFactories as $bundleId => $entry) {
            $plan = $this->factoryPlan($bundleId, $entry['factory'], $entry['source']);
            $registrations = [...$registrations, ...$plan->registrations()];
            $enabledBundles[] = $bundleId;
        }
        foreach ($configuration->enabledAdapters as $bundleId) {
            $definition = $this->composerDefinitions[$bundleId] ?? null;
            if (!$definition instanceof ComposerAdapterDefinition) {
                $this->fail(
                    'standalone.bundle_unavailable',
                    sprintf('Enabled standalone adapter bundle "%s" is unavailable.', $bundleId),
                    'Install the package that declares this stable bundle ID or remove it from trusted configuration.',
                    $bundleId,
                );
            }
            $plan = $this->factoryPlan(
                $bundleId,
                $this->instantiateFactory($definition),
                $definition->source,
            );
            $registrations = [...$registrations, ...$plan->registrations()];
            $enabledBundles[] = $bundleId;
        }
        sort($enabledBundles, SORT_STRING);

        $registry = (new AdapterRegistryCompiler())->compile(
            $this->registrations($registrations),
            $environment,
            $configuration->adapterSelection,
        );

        return new StandaloneAdapterPlan(
            $registry,
            $enabledBundles,
            $this->metadataDigests,
            $configuration->provenance,
        );
    }

    private function instantiateFactory(ComposerAdapterDefinition $definition): StandaloneAdapterFactoryInterface
    {
        try {
            if (!class_exists($definition->factoryClass)) {
                throw new \RuntimeException('The declared factory is not autoloadable.');
            }
            $reflection = new ReflectionClass($definition->factoryClass);
            $constructor = $reflection->getConstructor();
            if (!$reflection->implementsInterface(StandaloneAdapterFactoryInterface::class)
                || !$reflection->isInstantiable()
                || ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0)
            ) {
                throw new \RuntimeException('The declared factory does not satisfy the standalone factory contract.');
            }
            $factory = $reflection->newInstance();
            if (!$factory instanceof StandaloneAdapterFactoryInterface) {
                throw new \RuntimeException('The declared factory does not satisfy the standalone factory contract.');
            }

            return $factory;
        } catch (Throwable $exception) {
            $this->fail(
                'standalone.factory_invalid',
                sprintf('Standalone adapter bundle "%s" has an invalid factory.', $definition->id),
                'Install a package with an autoloadable zero-argument standalone adapter factory.',
                $definition->id,
                $exception,
            );
        }
    }

    private function projectPlan(
        FractalProjectAdapterInterface $adapter,
        AdapterRegistrationSource $source,
    ): ProjectAdapterPlan {
        try {
            return ProjectAdapterBuilder::fromAdapter($adapter, $source);
        } catch (Throwable $exception) {
            $this->fail(
                'standalone.project_bootstrap_failed',
                'The explicit standalone project adapter could not be configured.',
                'Correct or remove the trusted local project bootstrap.',
                null,
                $exception,
            );
        }
    }

    private function factoryPlan(
        string $bundleId,
        StandaloneAdapterFactoryInterface $factory,
        AdapterRegistrationSource $source,
    ): ProjectAdapterPlan {
        try {
            return $factory->create($source);
        } catch (Throwable $exception) {
            $this->fail(
                'standalone.factory_failed',
                sprintf('Standalone adapter bundle "%s" could not be registered.', $bundleId),
                'Correct or disable the trusted adapter bundle.',
                $bundleId,
                $exception,
            );
        }
    }

    /**
     * @param list<AdapterRegistration> $registrations
     * @return list<AdapterRegistration>
     */
    private function registrations(array $registrations): array
    {
        foreach ($registrations as $registration) {
            if (!$registration instanceof AdapterRegistration) {
                throw new \InvalidArgumentException('Standalone bootstrap accepts only typed adapter registrations.');
            }
        }

        return $registrations;
    }

    private function fail(
        string $code,
        string $message,
        string $remediation,
        ?string $adapterId = null,
        ?Throwable $previous = null,
    ): never {
        throw new DiagnosticException([new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'adapter',
            message: $message,
            remediation: $remediation,
            adapterId: $adapterId,
        )], $previous);
    }

    private function hasBundle(string $id): bool
    {
        foreach ($this->bundles as $entry) {
            if ($entry['bundle']->metadata()->id === $id) {
                return true;
            }
        }

        return false;
    }
}
