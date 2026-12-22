<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

use LogicException;
use Typo3Fractal\Adapter\Provider\ComponentLibraryProviderInterface;
use Typo3Fractal\Adapter\Provider\ExportContributionProviderInterface;
use Typo3Fractal\Adapter\Provider\InspectorControlProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewContextProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderInterface;
use Typo3Fractal\Adapter\Provider\ProjectAdapterPlan;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Adapter\Provider\ScenarioAuditAdapterInterface;
use Typo3Fractal\Adapter\Provider\SpecialistProviderInterface;
use Typo3Fractal\Adapter\Provider\StaticComponentLibraryProvider;
use Typo3Fractal\Component\ComponentLibraryDescriptor;

final class ProjectAdapterBuilder
{
    /** @var list<AdapterRegistration> */
    private array $registrations = [];

    private bool $sealed = false;

    public function __construct(
        private readonly AdapterRegistrationSource $source,
        private readonly ?AdapterBundleMetadata $bundle = null,
    ) {}

    public static function fromAdapter(
        FractalProjectAdapterInterface $adapter,
        AdapterRegistrationSource $source,
    ): ProjectAdapterPlan {
        $builder = new self($source);
        $adapter->configure($builder);

        return $builder->build();
    }

    public static function fromBundle(
        FractalAdapterBundleInterface $bundle,
        AdapterRegistrationSource $source,
    ): ProjectAdapterPlan {
        $metadata = $bundle->metadata();
        if ($metadata->apiVersion !== AdapterApi::CURRENT) {
            throw new LogicException(sprintf(
                'Adapter bundle "%s" targets unsupported API version %d.',
                $metadata->id,
                $metadata->apiVersion,
            ));
        }
        $builder = new self($source, $metadata);
        $bundle->configure($builder);

        return $builder->build();
    }

    public function addLibrary(ComponentLibraryDescriptor $library): self
    {
        $descriptor = new AdapterDescriptor(
            id: 'library.' . $library->id,
            kind: ProviderKind::LIBRARY,
            multiple: true,
            access: AdapterDescriptor::ACCESS_PROJECT,
        );

        return $this->register(
            new StaticComponentLibraryProvider($library, $descriptor),
            ProviderKind::LIBRARY,
        );
    }

    public function addLibraryProvider(ComponentLibraryProviderInterface $provider): self
    {
        return $this->register($provider, ProviderKind::LIBRARY);
    }

    public function addAssetProvider(PreviewAssetProviderInterface $provider): self
    {
        return $this->register($provider, ProviderKind::ASSET);
    }

    public function addContextProvider(PreviewContextProviderInterface $provider): self
    {
        return $this->register($provider, ProviderKind::CONTEXT);
    }

    public function addValueProvider(PreviewValueProviderInterface $provider): self
    {
        return $this->register($provider, ProviderKind::VALUE);
    }

    public function addControlProvider(InspectorControlProviderInterface $provider): self
    {
        return $this->register($provider, ProviderKind::CONTROL);
    }

    public function addAuditAdapter(ScenarioAuditAdapterInterface $adapter): self
    {
        return $this->register($adapter, ProviderKind::AUDIT);
    }

    public function addExportProvider(ExportContributionProviderInterface $provider): self
    {
        return $this->register($provider, ProviderKind::EXPORT);
    }

    public function build(): ProjectAdapterPlan
    {
        $this->assertOpen();
        $this->sealed = true;

        return new ProjectAdapterPlan($this->registrations);
    }

    private function register(SpecialistProviderInterface $provider, string $expectedKind): self
    {
        $this->assertOpen();
        $descriptor = $provider->adapterDescriptor();
        if ($descriptor->kind !== $expectedKind) {
            throw new LogicException(sprintf(
                'Provider "%s" declares kind "%s" but was registered as "%s".',
                $descriptor->id,
                $descriptor->kind,
                $expectedKind,
            ));
        }
        $this->registrations[] = new AdapterRegistration($descriptor, $provider, $this->source, $this->bundle);

        return $this;
    }

    private function assertOpen(): void
    {
        if ($this->sealed) {
            throw new LogicException('Project adapter builders are single-use and already sealed.');
        }
    }
}
