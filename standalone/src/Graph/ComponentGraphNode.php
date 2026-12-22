<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Metadata\ComponentLifecycleMetadata;

use const SORT_STRING;

final readonly class ComponentGraphNode implements JsonSerializable
{
    public string $label;

    /** @var list<array{name: string, type: ?string, optional: bool}> */
    public array $arguments;

    /** @var list<string> */
    public array $slots;

    /** @var list<string> */
    public array $scenarioIds;

    /**
     * @param list<array{name: string, type: ?string, optional: bool}> $arguments
     * @param list<string> $slots
     * @param list<string> $scenarioIds
     */
    public function __construct(
        public string $id,
        public string $libraryId,
        public string $libraryAlias,
        public string $componentIdentifier,
        string $label,
        public bool $documented,
        array $arguments = [],
        array $slots = [],
        array $scenarioIds = [],
        public ?ComponentLifecycleMetadata $lifecycle = null,
    ) {
        GraphIdentifier::assertQualified($id);
        if ($id !== $libraryAlias . ':' . $componentIdentifier
            || preg_match('/^[a-z][a-z0-9]*$/D', $libraryAlias) !== 1
            || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $libraryId) !== 1
        ) {
            throw new InvalidArgumentException('Graph node library identity is inconsistent.');
        }
        $this->label = PublicDiagnosticText::required($label, 'graph node label');
        $argumentNames = [];
        $normalizedArguments = [];
        foreach ($arguments as $argument) {
            if (!is_array($argument)
                || array_keys($argument) !== ['name', 'type', 'optional']
                || !is_string($argument['name'])
                || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $argument['name']) !== 1
                || ($argument['type'] !== null && !is_string($argument['type']))
                || !is_bool($argument['optional'])
                || isset($argumentNames[$argument['name']])
            ) {
                throw new InvalidArgumentException('Graph node argument contracts are invalid or duplicated.');
            }
            if ($argument['type'] !== null
                && (strlen($argument['type']) > 120
                    || PublicDiagnosticText::redact($argument['type']) !== trim($argument['type']))
            ) {
                throw new InvalidArgumentException('Graph node argument types must be bounded public text.');
            }
            $argumentNames[$argument['name']] = true;
            $normalizedArguments[] = [
                'name' => $argument['name'],
                'type' => $argument['type'] === null ? null : trim($argument['type']),
                'optional' => $argument['optional'],
            ];
        }
        usort($normalizedArguments, static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));
        self::assertStableList($slots, 'slot');
        self::assertStableList($scenarioIds, 'scenario');
        sort($slots, SORT_STRING);
        sort($scenarioIds, SORT_STRING);
        $this->arguments = array_values($normalizedArguments);
        $this->slots = array_values($slots);
        $this->scenarioIds = array_values($scenarioIds);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'libraryId' => $this->libraryId,
            'libraryAlias' => $this->libraryAlias,
            'componentIdentifier' => $this->componentIdentifier,
            'label' => $this->label,
            'documented' => $this->documented,
            'arguments' => $this->arguments,
            'slots' => $this->slots,
            'scenarios' => $this->scenarioIds,
            'lifecycle' => $this->lifecycle?->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @param list<string> $values */
    private static function assertStableList(array $values, string $field): void
    {
        if (count($values) > 512 || count($values) !== count(array_unique($values))) {
            throw new InvalidArgumentException(sprintf('Graph node %ss must be unique and bounded.', $field));
        }
        foreach ($values as $value) {
            if (!is_string($value)
                || strlen($value) > 160
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $value) !== 1
            ) {
                throw new InvalidArgumentException(sprintf('Graph node %ss must be stable IDs.', $field));
            }
        }
    }
}
