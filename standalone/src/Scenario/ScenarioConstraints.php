<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use Typo3Fractal\Validation\ContractLimits;

final class ScenarioConstraints
{
    public const COMPONENT_IDENTIFIER_PATTERN = '/^(?:[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*:)?[a-z][A-Za-z0-9]*(?:\.[a-z][A-Za-z0-9]*)*(?:--[a-z][A-Za-z0-9]*)?$/D';
    public const PROPERTY_NAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9_-]*$/D';
    public const SCENARIO_ID_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    public static function isComponentIdentifier(string $identifier): bool
    {
        return preg_match(self::COMPONENT_IDENTIFIER_PATTERN, $identifier) === 1;
    }

    public static function isPropertyName(string $name): bool
    {
        return preg_match(self::PROPERTY_NAME_PATTERN, $name) === 1;
    }

    public static function isScenarioId(string $id): bool
    {
        return mb_strlen($id, 'UTF-8') <= ContractLimits::MAX_SCENARIO_ID_CHARACTERS
            && preg_match(self::SCENARIO_ID_PATTERN, $id) === 1;
    }

    public static function isLabel(string $label): bool
    {
        $length = mb_strlen($label, 'UTF-8');

        return trim($label) !== '' && $length <= ContractLimits::MAX_LABEL_CHARACTERS;
    }

    private function __construct() {}
}
