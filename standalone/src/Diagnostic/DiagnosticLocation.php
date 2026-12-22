<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

use InvalidArgumentException;
use JsonSerializable;

final readonly class DiagnosticLocation implements JsonSerializable
{
    public function __construct(
        public ?string $source = null,
        public ?int $line = null,
        public ?int $column = null,
        public ?string $jsonPointer = null,
    ) {
        if ($source === null && $line === null && $column === null && $jsonPointer === null) {
            throw new InvalidArgumentException('A diagnostic location requires source or pointer context.');
        }
        if ($source !== null && !$this->isSafeRelativeSource($source)) {
            throw new InvalidArgumentException('Diagnostic sources must be normalized relative paths or safe logical identifiers.');
        }
        if ($line !== null && $line < 1) {
            throw new InvalidArgumentException('Diagnostic lines must be positive.');
        }
        if ($column !== null && ($line === null || $column < 1)) {
            throw new InvalidArgumentException('Diagnostic columns require a positive line.');
        }
        if ($jsonPointer !== null && $jsonPointer !== '' && !str_starts_with($jsonPointer, '/')) {
            throw new InvalidArgumentException('Diagnostic JSON pointers must use RFC 6901 syntax.');
        }
    }

    /**
     * @return array{source: ?string, line: ?int, column: ?int, jsonPointer: ?string}
     */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'line' => $this->line,
            'column' => $this->column,
            'jsonPointer' => $this->jsonPointer,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function isSafeRelativeSource(string $source): bool
    {
        if ($source === '' || str_contains($source, "\0") || str_contains($source, '\\') || str_contains($source, '://')) {
            return false;
        }
        if (str_starts_with($source, '/') || preg_match('/^[A-Za-z]:/', $source) === 1) {
            return false;
        }
        if (in_array('..', explode('/', $source), true)) {
            return false;
        }

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/D', $source) === 1;
    }
}
