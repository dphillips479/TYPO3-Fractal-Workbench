<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class AdapterContext implements JsonSerializable
{
    public function __construct(
        public string $runtime,
        public CapabilitySet $capabilities,
        public ?string $siteIdentifier = null,
        public ?string $language = null,
    ) {
        if (!in_array($runtime, ['standalone', 'typo3'], true)) {
            throw new InvalidArgumentException('Adapter runtime must be standalone or typo3.');
        }
        foreach ([$siteIdentifier, $language] as $identifier) {
            if ($identifier !== null && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $identifier) !== 1) {
                throw new InvalidArgumentException('Adapter context identifiers must be safe stable values.');
            }
        }
    }

    /** @return array{runtime: string, capabilities: list<string>, siteIdentifier: ?string, language: ?string} */
    public function toArray(): array
    {
        return [
            'runtime' => $this->runtime,
            'capabilities' => $this->capabilities->ids(),
            'siteIdentifier' => $this->siteIdentifier,
            'language' => $this->language,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
