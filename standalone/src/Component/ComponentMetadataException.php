<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use RuntimeException;
use Throwable;
use Typo3Fractal\Validation\ContractViolation;

final class ComponentMetadataException extends RuntimeException
{
    public function __construct(
        public readonly string $componentIdentifier,
        public readonly string $relativeMetadataPath,
        string $message,
        private readonly ?ContractViolation $violation = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(sprintf(
            'Invalid metadata for component "%s" in "%s": %s',
            $componentIdentifier,
            $relativeMetadataPath,
            $message,
        ), 0, $previous);
    }

    public function violation(): ?ContractViolation
    {
        return $this->violation;
    }
}
