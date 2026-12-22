<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonException;
use stdClass;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\ViolationCode;

final class ProfileCatalogParser
{
    private ?string $sourceFile = null;

    /** @throws JsonException|ContractViolationException */
    public function parse(string $json, ?string $sourceFile = null): ProfileCatalog
    {
        $this->sourceFile = $sourceFile;
        if (strlen($json) > ContractLimits::MAX_FILE_BYTES) {
            $this->fail(ViolationCode::FILE_TOO_LARGE, '', sprintf('Preview profile files may not exceed %d bytes.', ContractLimits::MAX_FILE_BYTES));
        }
        $decoded = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof stdClass) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, '', 'Preview profile catalogues must be JSON objects.');
        }
        $this->assertOnlyFields($decoded, ['schemaVersion', 'profiles', 'combinations'], '');
        $root = get_object_vars($decoded);
        if (($root['schemaVersion'] ?? null) !== 1) {
            $this->fail(ViolationCode::UNSUPPORTED_SCHEMA_VERSION, '/schemaVersion', 'Only preview profile schema version 1 is supported.');
        }
        if (!isset($root['profiles']) || !is_array($root['profiles']) || !isset($root['combinations']) || !is_array($root['combinations'])) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, '', 'Preview profile catalogues require profile and combination arrays.');
        }
        try {
            $profiles = [];
            foreach ($root['profiles'] as $index => $value) {
                $path = JsonPointer::append('/profiles', $index);
                if (!$value instanceof stdClass) {
                    $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, $path, 'Preview profiles must be objects.');
                }
                $this->assertOnlyFields($value, [
                    'id', 'label', 'viewport', 'theme', 'state', 'motion', 'direction', 'locale',
                    'textExpansion', 'content', 'network', 'media', 'arguments',
                ], $path);
                $data = get_object_vars($value);
                $viewport = null;
                if (array_key_exists('viewport', $data) && $data['viewport'] !== null) {
                    if (!$data['viewport'] instanceof stdClass) {
                        $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, $path . '/viewport', 'Profile viewport must be an object or null.');
                    }
                    $this->assertOnlyFields($data['viewport'], ['name', 'width', 'height'], $path . '/viewport');
                    $viewportData = get_object_vars($data['viewport']);
                    $viewport = new ProfileViewport(
                        $this->requiredString($viewportData, 'name', $path . '/viewport'),
                        $this->requiredInt($viewportData, 'width', $path . '/viewport'),
                        $this->requiredInt($viewportData, 'height', $path . '/viewport'),
                    );
                }
                $arguments = [];
                if (array_key_exists('arguments', $data)) {
                    if (!$data['arguments'] instanceof stdClass) {
                        $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, $path . '/arguments', 'Profile arguments must be an object.');
                    }
                    $arguments = get_object_vars($data['arguments']);
                }
                $profiles[] = new PreviewProfile(
                    id: $this->requiredString($data, 'id', $path),
                    label: $this->requiredString($data, 'label', $path),
                    viewport: $viewport,
                    theme: $this->optionalString($data, 'theme', $path),
                    state: $this->optionalString($data, 'state', $path),
                    motion: $this->optionalString($data, 'motion', $path),
                    direction: $this->optionalString($data, 'direction', $path),
                    locale: $this->optionalString($data, 'locale', $path),
                    textExpansion: $this->optionalFloat($data, 'textExpansion', $path),
                    content: $this->optionalString($data, 'content', $path),
                    network: $this->optionalString($data, 'network', $path),
                    media: $this->optionalString($data, 'media', $path),
                    arguments: $arguments,
                );
            }
            $combinations = [];
            foreach ($root['combinations'] as $index => $value) {
                $path = JsonPointer::append('/combinations', $index);
                if (!$value instanceof stdClass) {
                    $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, $path, 'Profile combinations must be objects.');
                }
                $this->assertOnlyFields($value, ['id', 'label', 'profiles'], $path);
                $data = get_object_vars($value);
                if (!isset($data['profiles']) || !is_array($data['profiles'])) {
                    $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, $path . '/profiles', 'Profile combination profiles must be an array.');
                }
                foreach ($data['profiles'] as $profileIndex => $profileId) {
                    if (!is_string($profileId)) {
                        $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, JsonPointer::append($path . '/profiles', $profileIndex), 'Profile combination IDs must be strings.');
                    }
                }
                $combinations[] = new ProfileCombination(
                    $this->requiredString($data, 'id', $path),
                    $this->requiredString($data, 'label', $path),
                    array_values($data['profiles']),
                );
            }

            return new ProfileCatalog($profiles, $combinations);
        } catch (ContractViolationException $exception) {
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, '', $exception->getMessage());
        }
    }

    /** @param array<string, mixed> $data */
    private function requiredString(array $data, string $field, string $path): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, JsonPointer::append($path, $field), sprintf('Profile field "%s" must be a string.', $field));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private function optionalString(array $data, string $field, string $path): ?string
    {
        if (!array_key_exists($field, $data) || $data[$field] === null) {
            return null;
        }
        return $this->requiredString($data, $field, $path);
    }

    /** @param array<string, mixed> $data */
    private function requiredInt(array $data, string $field, string $path): int
    {
        $value = $data[$field] ?? null;
        if (!is_int($value)) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, JsonPointer::append($path, $field), sprintf('Profile field "%s" must be an integer.', $field));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private function optionalFloat(array $data, string $field, string $path): ?float
    {
        if (!array_key_exists($field, $data) || $data[$field] === null) {
            return null;
        }
        if (!is_int($data[$field]) && !is_float($data[$field])) {
            $this->fail(ViolationCode::INVALID_ARGUMENT_VALUE, JsonPointer::append($path, $field), sprintf('Profile field "%s" must be a number.', $field));
        }
        return (float)$data[$field];
    }

    /** @param list<string> $allowed */
    private function assertOnlyFields(stdClass $value, array $allowed, string $path): void
    {
        foreach (array_keys(get_object_vars($value)) as $field) {
            if (!in_array($field, $allowed, true)) {
                $this->fail(ViolationCode::UNKNOWN_FIELD, JsonPointer::append($path, $field), sprintf('Field "%s" is not allowed by preview profile schema version 1.', $field));
            }
        }
    }

    private function fail(string $code, string $path, string $message): never
    {
        throw new ContractViolationException([
            new ContractViolation($code, $path, $message, sourceFile: $this->sourceFile),
        ]);
    }
}
