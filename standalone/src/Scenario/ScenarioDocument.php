<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\ViolationCode;

final readonly class ScenarioDocument implements JsonSerializable
{
    /**
     * @param list<Scenario> $scenarios
     */
    public function __construct(
        public string $componentIdentifier,
        private array $scenarios = [],
        public int $schemaVersion = 1,
    ) {
        if ($schemaVersion !== 1) {
            throw new InvalidArgumentException('Only scenario schema version 1 is supported.');
        }
        if (!ScenarioConstraints::isComponentIdentifier($componentIdentifier)) {
            throw new InvalidArgumentException('Scenario documents require a valid component identifier.');
        }

        $ids = [];
        foreach ($scenarios as $scenario) {
            if (!$scenario instanceof Scenario) {
                throw new InvalidArgumentException('Scenario documents may contain only scenarios.');
            }
            if (isset($ids[$scenario->id])) {
                throw new InvalidArgumentException('Scenario IDs must be unique within a document.');
            }
            $ids[$scenario->id] = true;
        }
    }

    /**
     * @return list<Scenario>
     */
    public function scenarios(): array
    {
        return $this->scenarios;
    }

    public function scenario(string $id): ?Scenario
    {
        foreach ($this->scenarios as $scenario) {
            if ($scenario->id === $id) {
                return $scenario;
            }
        }

        return null;
    }

    /**
     * The optional asserted ID is a fail-closed identity check, never a mutation value.
     */
    public function renameScenario(string $scenarioId, string $label, ?string $assertedScenarioId = null): self
    {
        $index = null;
        foreach ($this->scenarios as $candidateIndex => $scenario) {
            if ($scenario->id === $scenarioId) {
                $index = $candidateIndex;
                break;
            }
        }

        if ($index === null) {
            $this->fail(
                ViolationCode::INVALID_SCENARIO_ID,
                '/scenarios',
                sprintf('Scenario "%s" does not exist.', $scenarioId),
            );
        }

        $idPath = JsonPointer::append(JsonPointer::append('/scenarios', $index), 'id');
        if ($assertedScenarioId !== null && $assertedScenarioId !== $scenarioId) {
            $this->fail(
                ViolationCode::INVALID_SCENARIO_ID,
                $idPath,
                'The asserted scenario ID does not match the rename target.',
            );
        }

        $labelPath = JsonPointer::append(JsonPointer::append('/scenarios', $index), 'label');
        if (!ScenarioConstraints::isLabel($label)) {
            $this->fail(
                ViolationCode::INVALID_LABEL,
                $labelPath,
                'Scenario labels must contain 1 to 120 Unicode characters and must not be blank.',
            );
        }

        $scenarios = $this->scenarios;
        $scenarios[$index] = $scenarios[$index]->withLabel($label);

        return new self($this->componentIdentifier, $scenarios, $this->schemaVersion);
    }

    /**
     * @return array{schemaVersion: 1, component: string, scenarios: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'schemaVersion' => $this->schemaVersion,
            'component' => $this->componentIdentifier,
            'scenarios' => array_map(
                static fn (Scenario $scenario): array => $scenario->toArray(),
                $this->scenarios,
            ),
        ];
    }

    /**
     * @return array{schemaVersion: 1, component: string, scenarios: list<Scenario>}
     */
    public function jsonSerialize(): array
    {
        return [
            'schemaVersion' => $this->schemaVersion,
            'component' => $this->componentIdentifier,
            'scenarios' => $this->scenarios,
        ];
    }

    private function fail(string $code, string $path, string $message): never
    {
        throw new ContractViolationException([
            new ContractViolation($code, $path, $message, $this->componentIdentifier),
        ]);
    }
}
