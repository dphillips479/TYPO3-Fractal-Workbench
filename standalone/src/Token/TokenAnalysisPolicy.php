<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;

final readonly class TokenAnalysisPolicy
{
    /** @var list<string> */
    public array $rawValueProperties;

    /** @param list<string> $rawValueProperties */
    public function __construct(
        public bool $rawValueWarningsEnabled = false,
        array $rawValueProperties = [],
    ) {
        if (!$rawValueWarningsEnabled && $rawValueProperties !== []) {
            throw new InvalidArgumentException('Raw-value properties require the warning policy to be enabled.');
        }
        if (count($rawValueProperties) > 64) {
            throw new InvalidArgumentException('Raw-value policy property count exceeds its limit.');
        }
        $properties = [];
        foreach ($rawValueProperties as $property) {
            if (!is_string($property) || preg_match('/^-?[a-z][a-z0-9-]*$/D', $property) !== 1 || isset($properties[$property])) {
                throw new InvalidArgumentException('Raw-value policy properties must be unique CSS property names.');
            }
            $properties[$property] = true;
        }
        $normalizedProperties = array_keys($properties);
        sort($normalizedProperties, SORT_STRING);
        $this->rawValueProperties = $normalizedProperties;
    }
}
