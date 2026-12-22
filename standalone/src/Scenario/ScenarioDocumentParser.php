<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use JsonException;
use stdClass;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\JsonValueNormalizer;
use Typo3Fractal\Validation\ViolationCode;

final class ScenarioDocumentParser
{
    private ?string $sourceComponent = null;
    private ?string $sourceFile = null;
    private int $documentNodeCount = 0;
    private int $scenarioNodeCount = 0;

    /**
     * @throws JsonException
     * @throws ContractViolationException
     */
    public function parse(string $json, ?string $expectedComponent = null, ?string $sourceFile = null): ScenarioDocument
    {
        $this->sourceComponent = $expectedComponent;
        $this->sourceFile = $sourceFile;
        $this->documentNodeCount = 0;

        if (strlen($json) > ContractLimits::MAX_FILE_BYTES) {
            $this->fail(
                ViolationCode::FILE_TOO_LARGE,
                '',
                sprintf('Scenario documents may not exceed %d bytes.', ContractLimits::MAX_FILE_BYTES),
            );
        }

        $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof stdClass) {
            $this->fail(ViolationCode::UNKNOWN_FIELD, '', 'A scenario document must be a JSON object.');
        }

        return $this->parseDocument($decoded, $expectedComponent);
    }

    private function parseDocument(stdClass $document, ?string $expectedComponent): ScenarioDocument
    {
        $this->assertOnlyFields($document, ['schemaVersion', 'component', 'scenarios'], '');
        $properties = get_object_vars($document);

        if (($properties['schemaVersion'] ?? null) !== 1) {
            $this->fail(
                ViolationCode::UNSUPPORTED_SCHEMA_VERSION,
                '/schemaVersion',
                'Only scenario schema version 1 is supported.',
            );
        }

        $component = $properties['component'] ?? null;
        if (!is_string($component) || !ScenarioConstraints::isComponentIdentifier($component)) {
            $this->fail(ViolationCode::COMPONENT_MISMATCH, '/component', 'The scenario component identifier is invalid.');
        }
        $this->sourceComponent ??= $component;
        if ($expectedComponent !== null && $component !== $expectedComponent) {
            $this->fail(
                ViolationCode::COMPONENT_MISMATCH,
                '/component',
                sprintf('Scenario component "%s" does not match "%s".', $component, $expectedComponent),
            );
        }

        $scenariosValue = $properties['scenarios'] ?? null;
        if (!is_array($scenariosValue)) {
            $this->fail(ViolationCode::UNKNOWN_FIELD, '/scenarios', 'The scenarios property must be an array.');
        }
        if (count($scenariosValue) > ContractLimits::MAX_SCENARIOS) {
            $this->fail(
                ViolationCode::MAX_SCENARIOS_EXCEEDED,
                '/scenarios',
                sprintf('A document may contain at most %d scenarios.', ContractLimits::MAX_SCENARIOS),
            );
        }

        $scenarios = [];
        $ids = [];
        foreach ($scenariosValue as $index => $scenarioValue) {
            $path = JsonPointer::append('/scenarios', $index);
            $this->scenarioNodeCount = 0;
            $scenario = $this->parseScenario($scenarioValue, $path, $component);
            if (isset($ids[$scenario->id])) {
                $this->fail(
                    ViolationCode::DUPLICATE_SCENARIO_ID,
                    JsonPointer::append($path, 'id'),
                    sprintf('Scenario ID "%s" occurs more than once.', $scenario->id),
                );
            }
            $ids[$scenario->id] = true;
            $scenarios[] = $scenario;
        }

        return new ScenarioDocument($component, $scenarios);
    }

    private function parseScenario(mixed $value, string $path, string $rootComponent): Scenario
    {
        if (!$value instanceof stdClass) {
            $this->fail(ViolationCode::UNKNOWN_FIELD, $path, 'Each scenario must be an object.');
        }
        $this->assertOnlyFields($value, ['id', 'label', 'arguments', 'slots'], $path);
        $properties = get_object_vars($value);

        $id = $properties['id'] ?? null;
        if (!is_string($id) || !ScenarioConstraints::isScenarioId($id)) {
            $this->fail(
                ViolationCode::INVALID_SCENARIO_ID,
                JsonPointer::append($path, 'id'),
                'Scenario IDs must be 1 to 64 characters in lower-kebab-case.',
            );
        }

        $label = $properties['label'] ?? null;
        if (!is_string($label) || !ScenarioConstraints::isLabel($label)) {
            $this->fail(
                ViolationCode::INVALID_LABEL,
                JsonPointer::append($path, 'label'),
                'Scenario labels must contain 1 to 120 Unicode characters and must not be blank.',
            );
        }

        $arguments = $this->parseArguments($properties['arguments'] ?? null, JsonPointer::append($path, 'arguments'));
        $slots = $this->parseSlots(
            $properties['slots'] ?? null,
            JsonPointer::append($path, 'slots'),
            1,
            [$rootComponent],
        );

        return new Scenario($id, $label, $arguments, $slots);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseArguments(mixed $value, string $path): array
    {
        if (!$value instanceof stdClass) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, $path, 'Arguments must be a JSON object.');
        }

        $arguments = get_object_vars($value);
        ksort($arguments, SORT_STRING);
        foreach ($arguments as $name => $argumentValue) {
            if (!ScenarioConstraints::isPropertyName($name)) {
                $this->fail(
                    ViolationCode::UNKNOWN_ARGUMENT,
                    JsonPointer::append($path, $name),
                    sprintf('Argument name "%s" is invalid.', $name),
                );
            }
            $arguments[$name] = JsonValueNormalizer::normalize($argumentValue);
        }

        return $arguments;
    }

    /**
     * @param list<string> $componentStack
     * @return array<string, list<ScenarioNode>>
     */
    private function parseSlots(mixed $value, string $path, int $parentDepth, array $componentStack): array
    {
        if (!$value instanceof stdClass) {
            $this->fail(ViolationCode::UNKNOWN_SLOT, $path, 'Slots must be a JSON object.');
        }

        $slotValues = get_object_vars($value);
        ksort($slotValues, SORT_STRING);
        $slots = [];
        foreach ($slotValues as $name => $nodesValue) {
            $slotPath = JsonPointer::append($path, $name);
            if (!ScenarioConstraints::isPropertyName($name)) {
                $this->fail(ViolationCode::UNKNOWN_SLOT, $slotPath, sprintf('Slot name "%s" is invalid.', $name));
            }
            if (!is_array($nodesValue)) {
                $this->fail(ViolationCode::UNKNOWN_SLOT, $slotPath, 'Slot content must be an array of nodes.');
            }

            $nodes = [];
            foreach ($nodesValue as $index => $nodeValue) {
                $nodes[] = $this->parseNode(
                    $nodeValue,
                    JsonPointer::append($slotPath, $index),
                    $parentDepth,
                    $componentStack,
                );
            }
            $slots[$name] = $nodes;
        }

        return $slots;
    }

    /**
     * @param list<string> $componentStack
     */
    private function parseNode(mixed $value, string $path, int $parentDepth, array $componentStack): ScenarioNode
    {
        $this->incrementNodeCount($path);
        if (!$value instanceof stdClass) {
            $this->fail(ViolationCode::UNKNOWN_NODE_TYPE, $path, 'Scenario nodes must be JSON objects.');
        }

        $properties = get_object_vars($value);
        $type = $properties['type'] ?? null;
        if (!is_string($type) || !in_array($type, ['text', 'component'], true)) {
            $this->fail(
                ViolationCode::UNKNOWN_NODE_TYPE,
                JsonPointer::append($path, 'type'),
                'Scenario node type must be "text" or "component".',
            );
        }

        if ($type === 'text') {
            $this->assertOnlyFields($value, ['type', 'text'], $path);
            $text = $properties['text'] ?? null;
            if (!is_string($text)) {
                $this->fail(
                    ViolationCode::MAX_TEXT_LENGTH_EXCEEDED,
                    JsonPointer::append($path, 'text'),
                    'Text node content must be a string.',
                );
            }
            if (strlen($text) > ContractLimits::MAX_TEXT_BYTES) {
                $this->fail(
                    ViolationCode::MAX_TEXT_LENGTH_EXCEEDED,
                    JsonPointer::append($path, 'text'),
                    sprintf('Text nodes may not exceed %d UTF-8 bytes.', ContractLimits::MAX_TEXT_BYTES),
                );
            }

            return new TextNode($text);
        }

        $this->assertOnlyFields($value, ['type', 'component', 'arguments', 'slots'], $path);
        $component = $properties['component'] ?? null;
        if (!is_string($component) || !ScenarioConstraints::isComponentIdentifier($component)) {
            $this->fail(
                ViolationCode::UNKNOWN_COMPONENT,
                JsonPointer::append($path, 'component'),
                'Component nodes require a valid discovered component identifier.',
            );
        }

        $depth = $parentDepth + 1;
        if ($depth > ContractLimits::MAX_COMPONENT_DEPTH) {
            $this->fail(
                ViolationCode::MAX_DEPTH_EXCEEDED,
                $path,
                sprintf('Component nesting may not exceed depth %d.', ContractLimits::MAX_COMPONENT_DEPTH),
            );
        }
        if (in_array($component, $componentStack, true)) {
            $this->fail(
                ViolationCode::CYCLE_DETECTED,
                JsonPointer::append($path, 'component'),
                sprintf('Component "%s" creates a recursive composition cycle.', $component),
            );
        }

        $arguments = $this->parseArguments($properties['arguments'] ?? null, JsonPointer::append($path, 'arguments'));
        $slots = $this->parseSlots(
            $properties['slots'] ?? null,
            JsonPointer::append($path, 'slots'),
            $depth,
            [...$componentStack, $component],
        );

        return new ComponentNode($component, $arguments, $slots);
    }

    private function incrementNodeCount(string $path): void
    {
        ++$this->scenarioNodeCount;
        ++$this->documentNodeCount;
        if ($this->scenarioNodeCount > ContractLimits::MAX_NODES_PER_SCENARIO) {
            $this->fail(
                ViolationCode::MAX_NODES_EXCEEDED,
                $path,
                sprintf('A scenario may contain at most %d nodes.', ContractLimits::MAX_NODES_PER_SCENARIO),
            );
        }
        if ($this->documentNodeCount > ContractLimits::MAX_NODES_PER_DOCUMENT) {
            $this->fail(
                ViolationCode::MAX_NODES_EXCEEDED,
                $path,
                sprintf('A document may contain at most %d nodes.', ContractLimits::MAX_NODES_PER_DOCUMENT),
            );
        }
    }

    /**
     * @param list<string> $allowedFields
     */
    private function assertOnlyFields(stdClass $value, array $allowedFields, string $path): void
    {
        $fields = array_keys(get_object_vars($value));
        sort($fields, SORT_STRING);
        foreach ($fields as $field) {
            if (!in_array($field, $allowedFields, true)) {
                $this->fail(
                    ViolationCode::UNKNOWN_FIELD,
                    JsonPointer::append($path, $field),
                    sprintf('Field "%s" is not allowed by scenario schema version 1.', $field),
                );
            }
        }
    }

    private function fail(string $code, string $path, string $message): never
    {
        throw new ContractViolationException([
            new ContractViolation($code, $path, $message, $this->sourceComponent, $this->sourceFile),
        ]);
    }
}
