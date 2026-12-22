<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Scenario\ScenarioConstraints;

final readonly class ProfileMatrixResult implements JsonSerializable
{
    /** @var list<ResolvedProfileEntry> */
    private array $entries;

    /** @param list<ResolvedProfileEntry> $entries */
    public function __construct(
        public string $scenarioId,
        public ProfileCapabilitySet $capabilities,
        array $entries,
    ) {
        if (!ScenarioConstraints::isScenarioId($scenarioId)) {
            throw new InvalidArgumentException('Profile matrices require a valid scenario ID.');
        }
        $ids = [];
        foreach ($entries as $entry) {
            if (!$entry instanceof ResolvedProfileEntry || isset($ids[$entry->id]) || $entry->scenarioId !== $scenarioId) {
                throw new InvalidArgumentException('Profile matrix entries must be typed, unique, and match the scenario.');
            }
            $ids[$entry->id] = true;
        }
        usort($entries, static fn (ResolvedProfileEntry $left, ResolvedProfileEntry $right): int => strcmp($left->id, $right->id));
        $this->entries = array_values($entries);
    }

    /** @return list<ResolvedProfileEntry> */
    public function entries(): array
    {
        return $this->entries;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'scenarioId' => $this->scenarioId,
            'capabilities' => $this->capabilities->ids(),
            'entries' => array_map(static fn (ResolvedProfileEntry $entry): array => $entry->toArray(), $this->entries),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
