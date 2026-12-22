<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

use RuntimeException;
use stdClass;

/**
 * Small draft-2020-12 subset for the committed v1 contract schemas.
 */
final class JsonSchemaValidator
{
    /**
     * @param array<string, mixed> $schema
     */
    public function validate(mixed $instance, array $schema, string $code): ValidationResult
    {
        return new ValidationResult($this->validateNode($instance, $schema, $schema, '', $code));
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $rootSchema
     * @return list<ContractViolation>
     */
    private function validateNode(mixed $instance, array $schema, array $rootSchema, string $path, string $code): array
    {
        if (isset($schema['$ref']) && is_string($schema['$ref'])) {
            $schema = $this->resolveReference($rootSchema, $schema['$ref']);
        }

        if (isset($schema['oneOf']) && is_array($schema['oneOf'])) {
            $matches = 0;
            foreach ($schema['oneOf'] as $candidate) {
                if (is_array($candidate) && $this->validateNode($instance, $candidate, $rootSchema, $path, $code) === []) {
                    ++$matches;
                }
            }
            if ($matches !== 1) {
                return [$this->violation($code, $path, 'The value must match exactly one allowed shape.')];
            }
        }

        if (array_key_exists('const', $schema) && $instance !== $schema['const']) {
            return [$this->violation($code, $path, 'The value does not match the required constant.')];
        }

        if (isset($schema['type']) && is_string($schema['type']) && !$this->matchesType($instance, $schema['type'])) {
            return [$this->violation($code, $path, sprintf('The value must be of type %s.', $schema['type']))];
        }

        if ($instance instanceof stdClass) {
            return $this->validateObject($instance, $schema, $rootSchema, $path, $code);
        }
        if (is_array($instance)) {
            return $this->validateArray($instance, $schema, $rootSchema, $path, $code);
        }
        if (is_string($instance)) {
            return $this->validateString($instance, $schema, $path, $code);
        }

        return [];
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $rootSchema
     * @return list<ContractViolation>
     */
    private function validateObject(stdClass $instance, array $schema, array $rootSchema, string $path, string $code): array
    {
        $properties = get_object_vars($instance);
        $violations = [];
        foreach (($schema['required'] ?? []) as $required) {
            if (is_string($required) && !array_key_exists($required, $properties)) {
                $violations[] = $this->violation($code, JsonPointer::append($path, $required), 'The required property is missing.');
            }
        }

        $knownProperties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach ($properties as $name => $value) {
            $propertyPath = JsonPointer::append($path, $name);
            if (isset($schema['propertyNames']) && is_array($schema['propertyNames'])) {
                array_push($violations, ...$this->validateNode($name, $schema['propertyNames'], $rootSchema, $propertyPath, $code));
            }

            if (isset($knownProperties[$name]) && is_array($knownProperties[$name])) {
                array_push($violations, ...$this->validateNode($value, $knownProperties[$name], $rootSchema, $propertyPath, $code));
                continue;
            }

            $additional = $schema['additionalProperties'] ?? true;
            if ($additional === false) {
                $violations[] = $this->violation($code, $propertyPath, 'The property is not allowed.');
            } elseif (is_array($additional)) {
                array_push($violations, ...$this->validateNode($value, $additional, $rootSchema, $propertyPath, $code));
            }
        }

        return $violations;
    }

    /**
     * @param array<mixed> $instance
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $rootSchema
     * @return list<ContractViolation>
     */
    private function validateArray(array $instance, array $schema, array $rootSchema, string $path, string $code): array
    {
        $violations = [];
        if (isset($schema['maxItems']) && is_int($schema['maxItems']) && count($instance) > $schema['maxItems']) {
            $violations[] = $this->violation($code, $path, 'The array contains too many items.');
        }
        if (($schema['uniqueItems'] ?? false) === true) {
            $seen = [];
            foreach ($instance as $index => $value) {
                $key = serialize($value);
                if (isset($seen[$key])) {
                    $violations[] = $this->violation($code, JsonPointer::append($path, $index), 'The array item must be unique.');
                }
                $seen[$key] = true;
            }
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            foreach ($instance as $index => $value) {
                array_push($violations, ...$this->validateNode($value, $schema['items'], $rootSchema, JsonPointer::append($path, $index), $code));
            }
        }

        return $violations;
    }

    /**
     * @param array<string, mixed> $schema
     * @return list<ContractViolation>
     */
    private function validateString(string $instance, array $schema, string $path, string $code): array
    {
        $violations = [];
        $length = mb_strlen($instance, 'UTF-8');
        if (isset($schema['minLength']) && is_int($schema['minLength']) && $length < $schema['minLength']) {
            $violations[] = $this->violation($code, $path, 'The string is shorter than allowed.');
        }
        if (isset($schema['maxLength']) && is_int($schema['maxLength']) && $length > $schema['maxLength']) {
            $violations[] = $this->violation($code, $path, 'The string is longer than allowed.');
        }
        if (isset($schema['pattern']) && is_string($schema['pattern']) && preg_match('~' . str_replace('~', '\\~', $schema['pattern']) . '~uD', $instance) !== 1) {
            $violations[] = $this->violation($code, $path, 'The string does not match the required pattern.');
        }

        return $violations;
    }

    /**
     * @param array<string, mixed> $rootSchema
     * @return array<string, mixed>
     */
    private function resolveReference(array $rootSchema, string $reference): array
    {
        if (!str_starts_with($reference, '#/')) {
            throw new RuntimeException(sprintf('Unsupported JSON Schema reference "%s".', $reference));
        }

        $value = $rootSchema;
        foreach (explode('/', substr($reference, 2)) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
            if (!is_array($value) || !isset($value[$segment]) || !is_array($value[$segment])) {
                throw new RuntimeException(sprintf('Unresolvable JSON Schema reference "%s".', $reference));
            }
            $value = $value[$segment];
        }

        return $value;
    }

    private function matchesType(mixed $instance, string $type): bool
    {
        return match ($type) {
            'object' => $instance instanceof stdClass,
            'array' => is_array($instance),
            'string' => is_string($instance),
            'integer' => is_int($instance),
            'number' => is_int($instance) || is_float($instance),
            'boolean' => is_bool($instance),
            'null' => $instance === null,
            default => false,
        };
    }

    private function violation(string $code, string $path, string $message): ContractViolation
    {
        return new ContractViolation($code, $path, $message);
    }
}
