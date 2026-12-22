<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use Typo3Fractal\Component\ComponentArgument;

final readonly class ControlProviderMatcher
{
    /**
     * @param list<string> $argumentNames
     * @param list<string> $valueTypes
     */
    public function __construct(
        public array $argumentNames = [],
        public array $valueTypes = [],
    ) {
        foreach ($argumentNames as $name) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/D', $name) !== 1) {
                throw new InvalidArgumentException('Control-provider argument matchers must use stable names.');
            }
        }
        foreach ($valueTypes as $type) {
            if (!is_string($type) || trim($type) === '' || preg_match('/[\x00-\x1F\x7F]/', $type) === 1) {
                throw new InvalidArgumentException('Control-provider value-type matchers must be safe strings.');
            }
        }
        if (count($argumentNames) !== count(array_unique($argumentNames)) || count($valueTypes) !== count(array_unique($valueTypes))) {
            throw new InvalidArgumentException('Control-provider matcher lists must not contain duplicates.');
        }
    }

    public function matches(ComponentArgument $argument): bool
    {
        return ($this->argumentNames === [] || in_array($argument->name, $this->argumentNames, true))
            && ($this->valueTypes === [] || in_array(strtolower(ltrim((string)$argument->type, '?')), $this->valueTypes, true));
    }

    public function specificity(): int
    {
        return ($this->argumentNames === [] ? 0 : 2000 - count($this->argumentNames))
            + ($this->valueTypes === [] ? 0 : 1000 - count($this->valueTypes));
    }
}
