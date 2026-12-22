<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
final readonly class PreviewContextContribution
{
    /** @var array<string, mixed> */
    public array $values;

    /**
     * Safe serializable values are separate from an optional runtime-native
     * context object, which is never part of a public inspection payload.
     *
     * @param array<string, mixed> $values
     */
    public function __construct(
        public string $providerId,
        array $values = [],
        public ?object $nativeContext = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $providerId) !== 1) {
            throw new InvalidArgumentException('Context contribution provider IDs must be stable lowercase IDs.');
        }
        foreach ($values as $name => $value) {
            if (!is_string($name) || preg_match('/^[a-z][a-zA-Z0-9._-]*$/D', $name) !== 1) {
                throw new InvalidArgumentException('Context contribution keys must be stable identifiers.');
            }
            ImmutableProviderValue::copy($value);
        }
        $this->values = ImmutableProviderValue::copyMap($values);
    }
}
