<?php

declare(strict_types=1);

namespace Typo3Fractal\Capability;

use InvalidArgumentException;
use JsonSerializable;

final readonly class CapabilityRequirement implements JsonSerializable
{
    /**
     * @param list<string> $allOf
     * @param list<string> $anyOf
     */
    public function __construct(
        public array $allOf = [],
        public array $anyOf = [],
    ) {
        foreach ([...$allOf, ...$anyOf] as $capability) {
            CapabilitySet::assertId($capability);
        }
        if (count($allOf) !== count(array_unique($allOf)) || count($anyOf) !== count(array_unique($anyOf))) {
            throw new InvalidArgumentException('Capability requirements must not contain duplicates.');
        }
    }

    public function isSatisfiedBy(CapabilitySet $capabilities): bool
    {
        foreach ($this->allOf as $required) {
            if (!$capabilities->has($required)) {
                return false;
            }
        }
        if ($this->anyOf === []) {
            return true;
        }
        foreach ($this->anyOf as $required) {
            if ($capabilities->has($required)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function missingFrom(CapabilitySet $capabilities): array
    {
        $missing = array_values(array_filter(
            $this->allOf,
            static fn (string $required): bool => !$capabilities->has($required),
        ));
        if ($this->anyOf !== [] && !array_filter(
            $this->anyOf,
            static fn (string $required): bool => $capabilities->has($required),
        )) {
            array_push($missing, ...$this->anyOf);
        }

        return array_values(array_unique($missing));
    }

    /**
     * @return array{allOf: list<string>, anyOf: list<string>}
     */
    public function toArray(): array
    {
        return ['allOf' => $this->allOf, 'anyOf' => $this->anyOf];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
