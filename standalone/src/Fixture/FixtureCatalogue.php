<?php

declare(strict_types=1);

namespace Typo3Fractal\Fixture;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class FixtureCatalogue implements JsonSerializable
{
    /** @var array<string, FixtureDefinition> */
    private array $byId;

    /** @param list<FixtureDefinition> $fixtures */
    public function __construct(
        public int $schemaVersion,
        public string $package,
        public string $version,
        array $fixtures,
    ) {
        if ($schemaVersion !== 1 || preg_match('/^[a-z0-9_.-]+\/[a-z0-9_.-]+$/D', $package) !== 1
            || preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $version) !== 1
        ) {
            throw new InvalidArgumentException('Fixture package identity/version is invalid.');
        }
        $byId = [];
        foreach ($fixtures as $fixture) {
            if (!$fixture instanceof FixtureDefinition || isset($byId[$fixture->id])) {
                throw new InvalidArgumentException('Fixture definitions must be typed and uniquely identified.');
            }
            $byId[$fixture->id] = $fixture;
        }
        ksort($byId, SORT_STRING);
        $this->byId = $byId;
    }

    public function fixture(string $id): FixtureDefinition
    {
        return $this->byId[$id] ?? throw new InvalidArgumentException(sprintf('Unknown fixture "%s".', $id));
    }

    /** @return list<FixtureDefinition> */
    public function compatible(CapabilitySet $capabilities): array
    {
        return array_values(array_filter($this->byId, static fn (FixtureDefinition $fixture): bool => $fixture->compatibleWith($capabilities)));
    }

    /** @param array<string, array<string, mixed>> $overrides */
    public function withOverrides(array $overrides): self
    {
        $fixtures = $this->byId;
        foreach ($overrides as $id => $data) {
            if (!isset($fixtures[$id]) || !is_array($data) || array_is_list($data)) {
                throw new InvalidArgumentException('Fixture overrides must target existing fixture IDs with data mappings.');
            }
            $source = $fixtures[$id];
            $fixtures[$id] = new FixtureDefinition($id, $source->qualifier, $source->capabilities, [...$source->data, ...$data]);
        }

        return new self($this->schemaVersion, $this->package, $this->version, array_values($fixtures));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['schemaVersion' => $this->schemaVersion, 'package' => $this->package, 'version' => $this->version, 'fixtures' => array_map(static fn (FixtureDefinition $fixture): array => $fixture->toArray(), array_values($this->byId))];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
