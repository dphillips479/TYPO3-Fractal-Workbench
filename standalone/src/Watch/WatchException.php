<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use RuntimeException;

final class WatchException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
