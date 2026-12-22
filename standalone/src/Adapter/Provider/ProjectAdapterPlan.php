<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Registry\AdapterRegistryCompiler;
use Typo3Fractal\Registry\AdapterSelection;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

final readonly class ProjectAdapterPlan implements JsonSerializable
{
    /**
     * @param list<AdapterRegistration> $registrations
     */
    public function __construct(private array $registrations)
    {
        foreach ($registrations as $registration) {
            if (!$registration instanceof AdapterRegistration) {
                throw new InvalidArgumentException('Project adapter plans accept only trusted adapter registrations.');
            }
        }
    }

    /** @return list<AdapterRegistration> */
    public function registrations(): array
    {
        return $this->registrations;
    }

    public function compile(
        CapabilitySet $environment,
        ?AdapterSelection $selection = null,
    ): CompiledAdapterRegistry {
        return (new AdapterRegistryCompiler())->compile($this->registrations, $environment, $selection);
    }

    /** @return array{apiVersion: int, registrations: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'apiVersion' => 1,
            'registrations' => array_map(
                static fn (AdapterRegistration $registration): array => [
                    'descriptor' => $registration->descriptor->toArray(),
                    'source' => $registration->source->toArray(),
                ],
                $this->registrations,
            ),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
