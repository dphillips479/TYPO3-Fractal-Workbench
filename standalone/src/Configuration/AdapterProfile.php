<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Registry\AdapterSelection;

final readonly class AdapterProfile implements JsonSerializable
{
    /** @param list<string> $enabledAdapters */
    public function __construct(
        public string $id,
        public string $label,
        public AdapterSelection $selection,
        public array $enabledAdapters = [],
    ) {
        CapabilitySet::assertId($id);
        if ($label === '' || strlen($label) > 160 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $label) === 1) {
            throw new InvalidArgumentException('Adapter profile labels must be bounded public text.');
        }
        foreach ($enabledAdapters as $adapterId) {
            CapabilitySet::assertId($adapterId);
        }
        if (count($enabledAdapters) !== count(array_unique($enabledAdapters))) {
            throw new InvalidArgumentException('Adapter profile enabled IDs must be unique.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'selection' => $this->selection->toArray(),
            'enabled' => $this->enabledAdapters,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
