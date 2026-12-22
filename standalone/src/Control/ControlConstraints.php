<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ControlConstraints implements JsonSerializable
{
    private const ALLOWED_ITEM_TYPES = ['string', 'boolean', 'integer', 'number', 'object'];

    /** @var array<string, int|float|string> */
    public array $values;

    /** @param array<string, mixed> $values */
    public function __construct(array $values = [])
    {
        $allowed = ['min', 'max', 'step', 'minLength', 'maxLength', 'minItems', 'maxItems', 'itemType'];
        foreach (array_keys($values) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new InvalidArgumentException('Control constraints contain an unsupported key.');
            }
        }
        foreach (['min', 'max', 'step'] as $key) {
            if (isset($values[$key]) && ((!is_int($values[$key]) && !is_float($values[$key])) || !is_finite((float)$values[$key]))) {
                throw new InvalidArgumentException(sprintf('Control constraint "%s" must be a finite number.', $key));
            }
        }
        foreach (['minLength', 'maxLength', 'minItems', 'maxItems'] as $key) {
            if (isset($values[$key]) && (!is_int($values[$key]) || $values[$key] < 0)) {
                throw new InvalidArgumentException(sprintf('Control constraint "%s" must be a non-negative integer.', $key));
            }
        }
        if (isset($values['step']) && $values['step'] <= 0) {
            throw new InvalidArgumentException('Control constraint "step" must be greater than zero.');
        }
        if (isset($values['min'], $values['max']) && $values['min'] > $values['max']) {
            throw new InvalidArgumentException('Control minimum must not exceed its maximum.');
        }
        if (isset($values['minLength'], $values['maxLength']) && $values['minLength'] > $values['maxLength']) {
            throw new InvalidArgumentException('Control minimum length must not exceed its maximum length.');
        }
        if (isset($values['minItems'], $values['maxItems']) && $values['minItems'] > $values['maxItems']) {
            throw new InvalidArgumentException('Control minimum item count must not exceed its maximum item count.');
        }
        if (isset($values['itemType']) && (!is_string($values['itemType']) || !in_array($values['itemType'], self::ALLOWED_ITEM_TYPES, true))) {
            throw new InvalidArgumentException('Control item types must be one of the supported scenario-safe types.');
        }

        $ordered = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $values)) {
                $ordered[$key] = $values[$key];
            }
        }
        $this->values = $ordered;
    }

    /** @return array<string, int|float|string> */
    public function toArray(): array
    {
        return $this->values;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
