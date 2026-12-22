<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

use InvalidArgumentException;

final class ContractViolationException extends InvalidArgumentException
{
    /**
     * @param non-empty-list<ContractViolation> $violations
     */
    public function __construct(
        private readonly array $violations,
    ) {
        if ($violations === []) {
            throw new InvalidArgumentException('A contract violation exception requires at least one violation.');
        }

        parent::__construct($violations[0]->message);
    }

    /**
     * @return non-empty-list<ContractViolation>
     */
    public function violations(): array
    {
        return $this->violations;
    }

    public function first(): ContractViolation
    {
        return $this->violations[0];
    }
}
