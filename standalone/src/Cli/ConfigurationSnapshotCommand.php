<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Typo3Fractal\Configuration\FractalConfigurationSnapshot;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;

final readonly class ConfigurationSnapshotCommand
{
    /**
     * @param list<string> $capabilityRequirements
     * @param list<string> $unavailableCapabilities
     */
    public function create(
        ResolvedFractalConfiguration $configuration,
        array $capabilityRequirements = [],
        array $unavailableCapabilities = [],
    ): FractalConfigurationSnapshot {
        if ($configuration->sourceSite === null) {
            throw new UnifiedCliException('A TYPO3 Site is required to export a configuration snapshot.');
        }
        $portable = $configuration->effective->toArray();
        unset($portable['provenance']);
        // Resolved public labels travel with the snapshot, source catalogue paths do not.
        unset($portable['renderer']['viewHelpers']['translationFiles']);
        foreach ($portable['libraries'] as &$library) {
            if (is_array($library)) {
                unset($library['id']);
            }
        }
        unset($library);
        sort($capabilityRequirements, SORT_STRING);
        sort($unavailableCapabilities, SORT_STRING);

        return new FractalConfigurationSnapshot(
            $configuration->sourceSite,
            $configuration->settingsFingerprint(),
            $portable,
            array_values(array_unique($capabilityRequirements)),
            array_values(array_unique($unavailableCapabilities)),
        );
    }

    /**
     * @param list<string> $capabilityRequirements
     * @param list<string> $unavailableCapabilities
     */
    public function render(
        ResolvedFractalConfiguration $configuration,
        array $capabilityRequirements = [],
        array $unavailableCapabilities = [],
    ): string {
        return json_encode(
            $this->create($configuration, $capabilityRequirements, $unavailableCapabilities),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) . "\n";
    }
}
