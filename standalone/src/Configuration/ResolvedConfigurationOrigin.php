<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class ResolvedConfigurationOrigin implements JsonSerializable
{
    public function __construct(
        public string $source,
        public string $label,
        public bool $inherited = false,
        public bool $automatic = false,
    ) {
        CapabilitySet::assertId($source);
        if ($label === '' || strlen($label) > 160 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $label) === 1) {
            throw new InvalidArgumentException('Resolved configuration origin labels must be bounded public text.');
        }
    }

    /** @return array{source: string, label: string, inherited: bool, automatic: bool} */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'label' => $this->label,
            'inherited' => $this->inherited,
            'automatic' => $this->automatic,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
