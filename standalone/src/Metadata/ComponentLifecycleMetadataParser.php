<?php

declare(strict_types=1);

namespace Typo3Fractal\Metadata;

use JsonException;
use stdClass;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\ViolationCode;

use const SORT_STRING;

final class ComponentLifecycleMetadataParser
{
    private ?string $sourceComponent = null;
    private ?string $sourceFile = null;

    /** @throws JsonException|ContractViolationException */
    public function parse(
        string $json,
        string $componentIdentifier,
        ?string $sourceFile = null,
    ): ComponentLifecycleMetadata {
        $this->sourceComponent = $componentIdentifier;
        $this->sourceFile = $sourceFile;
        if (strlen($json) > ContractLimits::MAX_FILE_BYTES) {
            $this->fail(
                ViolationCode::FILE_TOO_LARGE,
                '',
                sprintf('Component lifecycle metadata may not exceed %d bytes.', ContractLimits::MAX_FILE_BYTES),
            );
        }
        $decoded = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof stdClass) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, '', 'Component lifecycle metadata must be a JSON object.');
        }
        $allowed = [
            'schemaVersion', 'status', 'owner', 'contact', 'introducedVersion', 'deprecatedVersion',
            'replacement', 'accessibility', 'themes', 'viewports', 'tags',
        ];
        $this->assertOnlyFields($decoded, $allowed);
        $values = get_object_vars($decoded);
        if (($values['schemaVersion'] ?? null) !== ComponentLifecycleMetadata::SCHEMA_VERSION) {
            $this->fail(
                ViolationCode::UNSUPPORTED_SCHEMA_VERSION,
                '/schemaVersion',
                'Only component lifecycle metadata schema version 1 is supported.',
            );
        }

        try {
            return new ComponentLifecycleMetadata(
                componentIdentifier: $componentIdentifier,
                status: $this->optionalString($values, 'status') ?? ComponentLifecycleMetadata::READY,
                owner: $this->optionalString($values, 'owner'),
                contact: $this->optionalString($values, 'contact'),
                introducedVersion: $this->optionalString($values, 'introducedVersion'),
                deprecatedVersion: $this->optionalString($values, 'deprecatedVersion'),
                replacement: $this->optionalString($values, 'replacement'),
                accessibility: $this->optionalString($values, 'accessibility') ?? ComponentLifecycleMetadata::ACCESSIBILITY_NOT_REVIEWED,
                themes: $this->stringList($values, 'themes'),
                viewports: $this->stringList($values, 'viewports'),
                tags: $this->stringList($values, 'tags'),
            );
        } catch (ContractViolationException $exception) {
            throw $exception;
        } catch (\InvalidArgumentException $exception) {
            $this->fail(
                ViolationCode::INVALID_ARGUMENT_VALUE,
                '',
                $exception->getMessage(),
            );
        }
    }

    /** @param array<string, mixed> $values */
    private function optionalString(array $values, string $field): ?string
    {
        if (!array_key_exists($field, $values) || $values[$field] === null) {
            return null;
        }
        if (!is_string($values[$field])) {
            $this->fail(
                ViolationCode::INVALID_ARGUMENT_VALUE,
                JsonPointer::append('', $field),
                sprintf('Component lifecycle field "%s" must be a string or null.', $field),
            );
        }

        return $values[$field];
    }

    /** @param array<string, mixed> $values @return list<string> */
    private function stringList(array $values, string $field): array
    {
        if (!array_key_exists($field, $values)) {
            return [];
        }
        $value = $values[$field];
        if (!is_array($value)) {
            $this->fail(
                ViolationCode::INVALID_ARGUMENT_VALUE,
                JsonPointer::append('', $field),
                sprintf('Component lifecycle field "%s" must be an array.', $field),
            );
        }
        foreach ($value as $index => $item) {
            if (!is_string($item)) {
                $this->fail(
                    ViolationCode::INVALID_ARGUMENT_VALUE,
                    JsonPointer::append(JsonPointer::append('', $field), $index),
                    sprintf('Component lifecycle field "%s" accepts only strings.', $field),
                );
            }
        }

        return array_values($value);
    }

    /** @param list<string> $allowed */
    private function assertOnlyFields(stdClass $value, array $allowed): void
    {
        $fields = array_keys(get_object_vars($value));
        sort($fields, SORT_STRING);
        foreach ($fields as $field) {
            if (!in_array($field, $allowed, true)) {
                $this->fail(
                    ViolationCode::UNKNOWN_FIELD,
                    JsonPointer::append('', $field),
                    sprintf('Field "%s" is not allowed by component lifecycle metadata schema version 1.', $field),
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
