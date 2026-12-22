<?php

declare(strict_types=1);

namespace Typo3Fractal\Registry;

use InvalidArgumentException;
use JsonSerializable;
use OutOfBoundsException;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\Diagnostic;

final readonly class CompiledAdapterRegistry implements JsonSerializable
{
    /** @var array<string, AdapterRegistration> */
    private array $byId;

    /**
     * @param list<AdapterRegistration> $registrations
     * @param list<Diagnostic> $diagnostics
     * @param array<string, string> $replacements
     * @param list<AdapterResolution> $resolutions
     */
    public function __construct(
        public array $registrations,
        public CapabilitySet $capabilities,
        public array $diagnostics,
        public array $replacements,
        public AdapterSelection $selection,
        public array $resolutions = [],
    ) {
        $byId = [];
        foreach ($registrations as $registration) {
            if (!$registration instanceof AdapterRegistration) {
                throw new InvalidArgumentException('Compiled registries accept only adapter registrations.');
            }
            $byId[$registration->descriptor->id] = $registration;
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Compiled registries accept only shared diagnostics.');
            }
        }
        foreach ($resolutions as $resolution) {
            if (!$resolution instanceof AdapterResolution) {
                throw new InvalidArgumentException('Compiled registries accept only adapter resolution records.');
            }
        }
        $this->byId = $byId;
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->byId);
    }

    public function has(string $id): bool
    {
        return isset($this->byId[$id]);
    }

    public function adapter(string $id): object
    {
        if (!isset($this->byId[$id])) {
            throw new OutOfBoundsException(sprintf('Adapter "%s" is not active.', $id));
        }

        return $this->byId[$id]->adapter;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'apiVersion' => 1,
            'capabilities' => $this->capabilities->ids(),
            'selection' => $this->selection->toArray(),
            'replacements' => $this->replacements,
            'resolution' => array_map(
                static fn (AdapterResolution $resolution): array => $resolution->toArray(),
                $this->resolutions,
            ),
            'bundles' => $this->bundles(),
            'active' => array_map(
                static fn (AdapterRegistration $registration): array => [
                    'descriptor' => $registration->descriptor->toArray(),
                    'source' => $registration->source->toArray(),
                    ...($registration->bundle !== null ? ['bundle' => $registration->bundle->toArray()] : []),
                ],
                $this->registrations,
            ),
            'diagnostics' => array_map(
                static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(),
                $this->diagnostics,
            ),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @return list<array<string, mixed>> */
    private function bundles(): array
    {
        $bundles = [];
        foreach ($this->registrations as $registration) {
            if ($registration->bundle !== null) {
                $bundles[$registration->bundle->id] = $registration->bundle->toArray();
            }
        }
        ksort($bundles, SORT_STRING);

        return array_values($bundles);
    }
}
