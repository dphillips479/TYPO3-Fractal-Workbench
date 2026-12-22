<?php

declare(strict_types=1);

namespace Typo3Fractal\Value;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;
use stdClass;
use Typo3Fractal\Control\ControlChoice;
use Typo3Fractal\Control\ControlDefinition;
use Typo3Fractal\Control\ControlType;

final class ScenarioValueNormalizer
{
    private const MAX_DEPTH = 32;
    private const MAX_ITEMS = 10000;
    private const MAX_STRING_BYTES = 1048576;

    public function normalize(mixed $value, ControlDefinition $control): mixed
    {
        $normalized = match ($control->type) {
            ControlType::TEXT, ControlType::MULTILINE => $this->string($value),
            ControlType::BOOLEAN => $this->boolean($value),
            ControlType::INTEGER => $this->integer($value),
            ControlType::NUMBER => $this->number($value),
            ControlType::SELECT => $this->selectedScalar($value, $control),
            ControlType::MULTISELECT => $this->selectedList($value, $control),
            ControlType::URL => $this->url($value),
            ControlType::COLOR => $this->color($value),
            ControlType::DATETIME => $this->dateTime($value),
            ControlType::JSON => $control->serialization === 'object'
                ? $this->jsonObject($value)
                : $this->jsonCollection($value),
            ControlType::LIST => $this->list($value, $control),
            ControlType::READONLY => $this->scenarioSafe($value),
            default => $this->bySerialization($value, $control->serialization),
        };
        $this->assertConstraints($normalized, $control);

        return $normalized;
    }

    public function scenarioSafe(mixed $value, int $depth = 0, int &$items = 0): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Scenario values exceed the maximum nesting depth.');
        }
        if (is_string($value)) {
            if (strlen($value) > self::MAX_STRING_BYTES
                || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1
            ) {
                throw new InvalidArgumentException('Scenario strings must be bounded UTF-8-compatible text without control bytes.');
            }
            return $value;
        }
        if (is_int($value) || is_bool($value) || $value === null) {
            return $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Scenario numbers must be finite.');
            }
            return $value;
        }
        $object = is_object($value) && get_class($value) === stdClass::class;
        if ($object) {
            $value = get_object_vars($value);
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException('Scenario values may contain only JSON-compatible scalars, lists, and objects.');
        }
        $normalized = [];
        foreach ($value as $key => $item) {
            if (++$items > self::MAX_ITEMS) {
                throw new InvalidArgumentException('Scenario values exceed the maximum item count.');
            }
            if (!is_int($key) && (!is_string($key) || $key === '' || preg_match('/[\x00-\x1F\x7F]/', $key) === 1)) {
                throw new InvalidArgumentException('Scenario object keys must be non-empty safe strings.');
            }
            $normalized[$key] = $this->scenarioSafe($item, $depth + 1, $items);
        }
        if ($object) {
            ksort($normalized, SORT_STRING);
            return (object)$normalized;
        }
        if (array_is_list($value)) {
            return array_values($normalized);
        }
        foreach (array_keys($normalized) as $key) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Scenario objects must not mix numeric and string keys.');
            }
        }
        ksort($normalized, SORT_STRING);

        return $normalized;
    }

    private function string(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('This control requires a string value.');
        }
        $items = 0;
        return $this->scenarioSafe($value, items: $items);
    }

    private function boolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return match ($value) {
            'true', '1', 1 => true,
            'false', '0', 0 => false,
            default => throw new InvalidArgumentException('Boolean controls accept only explicit boolean values.'),
        };
    }

    private function integer(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $value) === 1) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT);
            if ($parsed !== false) {
                return $parsed;
            }
        }
        throw new InvalidArgumentException('Integer controls accept only lossless base-10 integers.');
    }

    private function number(mixed $value): int|float
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && is_finite($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            $parsed = (float)$value;
            if (is_finite($parsed)) {
                return $parsed;
            }
        }
        throw new InvalidArgumentException('Number controls accept only finite numeric values.');
    }

    private function selectedScalar(mixed $value, ControlDefinition $control): mixed
    {
        if ($control->valueProvider !== null && $control->choices === []) {
            $items = 0;

            return $this->scenarioSafe($value, items: $items);
        }
        if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value) && $value !== null) {
            throw new InvalidArgumentException('Select controls accept only scalar choice values.');
        }
        if ($control->choices !== [] && !$this->choiceExists($value, $control->choices)) {
            throw new InvalidArgumentException('The selected value is not a declared choice.');
        }
        return $value;
    }

    /** @return list<mixed> */
    private function selectedList(mixed $value, ControlDefinition $control): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException('Multiselect controls require an ordered list.');
        }
        $selected = [];
        foreach ($value as $item) {
            $item = $this->selectedScalar($item, $control);
            if (in_array($item, $selected, true)) {
                throw new InvalidArgumentException('Multiselect values must not contain duplicates.');
            }
            $selected[] = $item;
        }
        return $selected;
    }

    private function url(mixed $value): string
    {
        $url = $this->string($value);
        if ($url === '' || preg_match('/^(?:javascript|data|vbscript):/i', $url) === 1 || str_starts_with($url, '//')) {
            throw new InvalidArgumentException('URL controls reject empty, executable, and scheme-relative values.');
        }
        $parts = parse_url($url);
        if ($parts === false) {
            throw new InvalidArgumentException('URL controls require a valid URI reference.');
        }
        $scheme = $parts['scheme'] ?? null;
        if ($scheme !== null && !in_array(strtolower((string)$scheme), ['http', 'https', 'mailto', 'tel'], true)) {
            throw new InvalidArgumentException('URL controls allow only relative, HTTP(S), mailto, and tel values.');
        }
        if (in_array(strtolower((string)$scheme), ['http', 'https'], true) && empty($parts['host'])) {
            throw new InvalidArgumentException('Absolute HTTP(S) URLs require a host.');
        }
        return $url;
    }

    private function color(mixed $value): string
    {
        $color = $this->string($value);
        if (preg_match('/^#[0-9a-fA-F]{6}(?:[0-9a-fA-F]{2})?$/D', $color) !== 1) {
            throw new InvalidArgumentException('Color controls require a six- or eight-digit hexadecimal color.');
        }
        return strtolower($color);
    }

    private function dateTime(mixed $value): string
    {
        $dateTime = $this->string($value);
        $format = match (true) {
            preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dateTime) === 1 => '!Y-m-d',
            preg_match('/^\d{2}:\d{2}$/D', $dateTime) === 1 => '!H:i',
            preg_match('/^\d{2}:\d{2}:\d{2}$/D', $dateTime) === 1 => '!H:i:s',
            preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}Z$/D', $dateTime) === 1 => '!Y-m-d\TH:i\Z',
            preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $dateTime) === 1 => '!Y-m-d\TH:i:s\Z',
            preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}[+-]\d{2}:\d{2}$/D', $dateTime) === 1 => '!Y-m-d\TH:iP',
            preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D', $dateTime) === 1 => '!Y-m-d\TH:i:sP',
            default => null,
        };
        $parsed = $format === null ? false : DateTimeImmutable::createFromFormat($format, $dateTime);
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsed === false || is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new InvalidArgumentException('Date/time controls require an ISO date, time, or date-time string.');
        }
        return $dateTime;
    }

    /** @return array<string, mixed>|stdClass */
    private function jsonObject(mixed $value): array|stdClass
    {
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidArgumentException('JSON object controls require valid JSON.', 0, $exception);
            }
        }
        if (!(is_object($value) && get_class($value) === stdClass::class)
            && (!is_array($value) || array_is_list($value) && $value !== [])
        ) {
            throw new InvalidArgumentException('JSON object controls require a JSON object.');
        }
        $items = 0;
        return $this->scenarioSafe($value, items: $items);
    }

    /** @return array<mixed>|stdClass */
    private function jsonCollection(mixed $value): array|stdClass
    {
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidArgumentException('JSON collection controls require valid JSON.', 0, $exception);
            }
        }
        if (!is_array($value) && !(is_object($value) && get_class($value) === stdClass::class)) {
            throw new InvalidArgumentException('JSON collection controls require a JSON object or list.');
        }
        $items = 0;
        return $this->scenarioSafe($value, items: $items);
    }

    /** @return list<mixed> */
    private function list(mixed $value, ControlDefinition $control): array
    {
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidArgumentException('List controls require valid JSON arrays.', 0, $exception);
            }
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException('List controls require an ordered JSON list.');
        }
        $items = 0;
        $value = $this->scenarioSafe($value, items: $items);
        $itemType = $control->constraints->values['itemType'] ?? null;
        if ($itemType !== null) {
            foreach ($value as $item) {
                $valid = match ($itemType) {
                    'string' => is_string($item),
                    'boolean' => is_bool($item),
                    'integer' => is_int($item),
                    'number' => is_int($item) || is_float($item),
                    'object' => $item instanceof stdClass || is_array($item) && !array_is_list($item),
                    default => false,
                };
                if (!$valid) {
                    throw new InvalidArgumentException('A list item does not match the declared item type.');
                }
            }
        }
        return $value;
    }

    private function bySerialization(mixed $value, ?string $serialization): mixed
    {
        return match ($serialization) {
            'string' => $this->string($value),
            'boolean' => $this->boolean($value),
            'integer' => $this->integer($value),
            'number' => $this->number($value),
            'array' => $this->list($value, new ControlDefinition(ControlType::LIST)),
            'object' => $this->jsonObject($value),
            default => $this->scenarioSafe($value),
        };
    }

    /** @param list<ControlChoice> $choices */
    private function choiceExists(mixed $value, array $choices): bool
    {
        foreach ($choices as $choice) {
            if ($choice->value === $value) {
                return true;
            }
        }
        return false;
    }

    private function assertConstraints(mixed $value, ControlDefinition $control): void
    {
        $constraints = $control->constraints->values;
        if ((is_int($value) || is_float($value)) && isset($constraints['min']) && $value < $constraints['min']) {
            throw new InvalidArgumentException('The control value is below its minimum.');
        }
        if ((is_int($value) || is_float($value)) && isset($constraints['max']) && $value > $constraints['max']) {
            throw new InvalidArgumentException('The control value exceeds its maximum.');
        }
        if (is_string($value)) {
            $length = strlen($value);
            if (isset($constraints['minLength']) && $length < $constraints['minLength']) {
                throw new InvalidArgumentException('The control value is shorter than its minimum length.');
            }
            if (isset($constraints['maxLength']) && $length > $constraints['maxLength']) {
                throw new InvalidArgumentException('The control value exceeds its maximum length.');
            }
        }
        if (is_array($value)) {
            if (isset($constraints['minItems']) && count($value) < $constraints['minItems']) {
                throw new InvalidArgumentException('The control value contains too few items.');
            }
            if (isset($constraints['maxItems']) && count($value) > $constraints['maxItems']) {
                throw new InvalidArgumentException('The control value contains too many items.');
            }
        }
        if ((is_int($value) || is_float($value)) && isset($constraints['step'])) {
            $base = (float)($constraints['min'] ?? 0);
            $distance = ((float)$value - $base) / (float)$constraints['step'];
            if (abs($distance - round($distance)) > 1.0E-9) {
                throw new InvalidArgumentException('The control value does not match its declared step.');
            }
        }
    }
}
