<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

use RuntimeException;
use Throwable;

class ScenarioRepositoryException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
