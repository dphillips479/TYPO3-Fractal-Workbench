<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

final readonly class ValidationResult
{
    /**
     * @param list<ContractViolation> $violations
     */
    public function __construct(
        private array $violations = [],
    ) {}

    public function isValid(): bool
    {
        return $this->violations === [];
    }

    /**
     * @return list<ContractViolation>
     */
    public function violations(): array
    {
        return $this->violations;
    }

    public function throwIfInvalid(): void
    {
        if ($this->violations !== []) {
            throw new ContractViolationException($this->violations);
        }
    }
}
