<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Standalone;

use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Configuration\ConfigurationProvenance;
use Typo3Fractal\Registry\AdapterRegistryCompiler;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

final readonly class StandaloneAdapterPlan implements JsonSerializable
{
    /**
     * @param list<string> $enabledBundles
     * @param list<string> $metadataDigests
     */
    public function __construct(
        public CompiledAdapterRegistry $registry,
        public array $enabledBundles,
        public array $metadataDigests,
        public ConfigurationProvenance $configurationProvenance,
    ) {}

    public static function convention(): self
    {
        return new self(
            (new AdapterRegistryCompiler())->compile(
                [],
                new CapabilitySet(['fluid.core', 'runtime.standalone']),
            ),
            [],
            [],
            new ConfigurationProvenance([
                '/adapters/enabled' => 'default',
                '/adapters/selection' => 'default',
            ]),
        );
    }

    /** @return list<string> */
    public function ids(): array
    {
        return $this->registry->ids();
    }

    public function has(string $id): bool
    {
        return $this->registry->has($id);
    }

    public function adapter(string $id): object
    {
        return $this->registry->adapter($id);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'runtime' => 'standalone',
            'enabledBundles' => $this->enabledBundles,
            'metadataDigests' => $this->metadataDigests,
            'configurationProvenance' => $this->configurationProvenance->toArray(),
            'registry' => $this->registry->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
