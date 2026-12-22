<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;
final readonly class PreviewValueResult implements JsonSerializable
{
    /** @var list<mixed> */
    public array $values;

    /**
     * @param list<mixed> $values
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(array $values, public array $diagnostics = [])
    {
        $this->values = array_map(ImmutableProviderValue::copy(...), $values);
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Preview value results accept only shared diagnostics.');
            }
        }
    }

    /** @return array{values: list<mixed>, diagnostics: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'values' => $this->values,
            'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
