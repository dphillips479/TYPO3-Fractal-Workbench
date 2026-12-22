<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class DiagnosticException extends RuntimeException
{
    /**
     * @param non-empty-list<Diagnostic> $diagnostics
     */
    public function __construct(
        private readonly array $diagnostics,
        ?Throwable $previous = null,
    ) {
        if ($diagnostics === []) {
            throw new InvalidArgumentException('A diagnostic exception requires at least one diagnostic.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Diagnostic exceptions accept only shared diagnostics.');
            }
        }

        parent::__construct($diagnostics[0]->message, 0, $previous);
    }

    /**
     * @return non-empty-list<Diagnostic>
     */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }
}
