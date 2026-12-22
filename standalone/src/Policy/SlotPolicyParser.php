<?php

declare(strict_types=1);

namespace Typo3Fractal\Policy;

use JsonException;
use stdClass;
use Typo3Fractal\Scenario\ScenarioConstraints;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\ViolationCode;

final class SlotPolicyParser
{
    private ?string $sourceComponent = null;
    private ?string $sourceFile = null;

    /**
     * @throws JsonException
     * @throws ContractViolationException
     */
    public function parse(string $json, ?string $sourceComponent = null, ?string $sourceFile = null): SlotPolicyDocument
    {
        $this->sourceComponent = $sourceComponent;
        $this->sourceFile = $sourceFile;

        if (strlen($json) > ContractLimits::MAX_FILE_BYTES) {
            $this->fail(
                ViolationCode::FILE_TOO_LARGE,
                '',
                sprintf('Slot policies may not exceed %d bytes.', ContractLimits::MAX_FILE_BYTES),
            );
        }

        $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof stdClass) {
            $this->fail(ViolationCode::INVALID_POLICY, '', 'A slot policy must be a JSON object.');
        }
        $this->assertOnlyFields($decoded, ['schemaVersion', 'slots'], '');
        $properties = get_object_vars($decoded);

        if (($properties['schemaVersion'] ?? null) !== 1) {
            $this->fail(
                ViolationCode::UNSUPPORTED_SCHEMA_VERSION,
                '/schemaVersion',
                'Only slot-policy schema version 1 is supported.',
            );
        }
        $slotsValue = $properties['slots'] ?? null;
        if (!$slotsValue instanceof stdClass) {
            $this->fail(ViolationCode::INVALID_POLICY, '/slots', 'The slots property must be a JSON object.');
        }

        $slotValues = get_object_vars($slotsValue);
        ksort($slotValues, SORT_STRING);
        $slots = [];
        foreach ($slotValues as $name => $policyValue) {
            $path = JsonPointer::append('/slots', $name);
            if (!ScenarioConstraints::isPropertyName($name)) {
                $this->fail(ViolationCode::INVALID_POLICY, $path, sprintf('Slot name "%s" is invalid.', $name));
            }
            $slots[$name] = $this->parsePolicy($policyValue, $path);
        }

        return new SlotPolicyDocument($slots);
    }

    private function parsePolicy(mixed $value, string $path): SlotPolicy
    {
        if (!$value instanceof stdClass) {
            $this->fail(ViolationCode::INVALID_POLICY, $path, 'Each slot policy must be a JSON object.');
        }
        $this->assertOnlyFields($value, ['text', 'components', 'categories'], $path);
        $properties = get_object_vars($value);

        $textAllowed = $properties['text'] ?? null;
        if (!is_bool($textAllowed)) {
            $this->fail(ViolationCode::INVALID_POLICY, JsonPointer::append($path, 'text'), 'Policy text must be a boolean.');
        }

        $components = $this->parseStringList(
            $properties['components'] ?? null,
            JsonPointer::append($path, 'components'),
            static fn (string $identifier): bool => ScenarioConstraints::isComponentIdentifier($identifier),
            'exact component identifier',
        );
        $categories = $this->parseStringList(
            $properties['categories'] ?? null,
            JsonPointer::append($path, 'categories'),
            static fn (string $category): bool => preg_match('/^[a-z][A-Za-z0-9]*$/D', $category) === 1,
            'normalized first-segment category',
        );

        return new SlotPolicy($textAllowed, $components, $categories);
    }

    /**
     * @param callable(string): bool $isValid
     * @return list<string>
     */
    private function parseStringList(mixed $value, string $path, callable $isValid, string $description): array
    {
        if (!is_array($value)) {
            $this->fail(ViolationCode::INVALID_POLICY, $path, 'Policy allowlists must be arrays.');
        }

        $result = [];
        $seen = [];
        foreach ($value as $index => $item) {
            $itemPath = JsonPointer::append($path, $index);
            if (!is_string($item) || !$isValid($item)) {
                $this->fail(
                    ViolationCode::INVALID_POLICY,
                    $itemPath,
                    sprintf('Policy values must be a valid %s.', $description),
                );
            }
            if (isset($seen[$item])) {
                $this->fail(ViolationCode::INVALID_POLICY, $itemPath, 'Policy allowlist values must be unique.');
            }
            $seen[$item] = true;
            $result[] = $item;
        }
        sort($result, SORT_STRING);

        return $result;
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
                    ViolationCode::INVALID_POLICY,
                    JsonPointer::append($path, $field),
                    sprintf('Field "%s" is not allowed by slot-policy schema version 1.', $field),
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
