<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;

final readonly class AuditResult implements JsonSerializable
{
    /** @param list<Diagnostic> $diagnostics */
    public function __construct(public string $status, public array $diagnostics = [])
    {
        if (!in_array($status, ['passed', 'failed', 'unavailable'], true)) {
            throw new InvalidArgumentException('Audit result status is unsupported.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Audit results accept only shared diagnostics.');
            }
        }
    }

    /** @return array{status: string, diagnostics: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
