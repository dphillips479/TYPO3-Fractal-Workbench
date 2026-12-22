<?php

declare(strict_types=1);

namespace Typo3Fractal\Registry;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class AdapterResolutionProvider implements JsonSerializable
{
    public const READY = 'ready';
    public const MISSING_CAPABILITY = 'missing_capability';
    public const REPLACED = 'replaced';
    public const NOT_SELECTED = 'not_selected';

    /**
     * @param list<string> $requiredCapabilities
     * @param list<string> $providedCapabilities
     * @param list<string> $missingCapabilities
     */
    public function __construct(
        public string $providerId,
        public string $sourceOrigin,
        public string $sourcePackage,
        public string $sourceProfileSetting,
        public string $implementation,
        public ?string $serviceId,
        public int $apiVersion,
        public ?string $overrideSource,
        public array $requiredCapabilities,
        public array $providedCapabilities,
        public array $missingCapabilities,
        public string $readiness,
    ) {
        foreach ([$providerId, $sourceOrigin, $implementation] as $id) {
            CapabilitySet::assertId($id);
        }
        if (preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $sourcePackage) !== 1) {
            throw new InvalidArgumentException('Resolution provider packages must use Composer package IDs.');
        }
        if ($sourceProfileSetting === '' || strlen($sourceProfileSetting) > 160
            || preg_match('/^[A-Za-z0-9._-]+$/D', $sourceProfileSetting) !== 1
        ) {
            throw new InvalidArgumentException('Resolution source settings must be bounded public configuration keys.');
        }
        if ($serviceId !== null) {
            PublicDiagnosticText::required($serviceId, 'service ID');
        }
        if ($apiVersion < 1 || !in_array($readiness, [self::READY, self::MISSING_CAPABILITY, self::REPLACED, self::NOT_SELECTED], true)) {
            throw new InvalidArgumentException('Resolution provider readiness or API version is invalid.');
        }
        foreach ([...$requiredCapabilities, ...$providedCapabilities, ...$missingCapabilities] as $capability) {
            CapabilitySet::assertId($capability);
        }
        if ($overrideSource !== null) {
            PublicDiagnosticText::required($overrideSource, 'override source');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'provider' => $this->providerId,
            'source' => [
                'origin' => $this->sourceOrigin,
                'package' => $this->sourcePackage,
                'profileSetting' => $this->sourceProfileSetting,
            ],
            'implementation' => $this->implementation,
            'serviceId' => $this->serviceId,
            'apiVersion' => $this->apiVersion,
            'overrideSource' => $this->overrideSource,
            'capabilities' => [
                'required' => $this->requiredCapabilities,
                'provided' => $this->providedCapabilities,
                'missing' => $this->missingCapabilities,
            ],
            'readiness' => $this->readiness,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
