<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class AuditFinding implements JsonSerializable
{
    public string $message;
    public ?string $selector;

    public function __construct(
        public string $id,
        public string $ruleId,
        public string $severity,
        string $message,
        ?string $selector = null,
        public ?string $suppressedBy = null,
    ) {
        foreach ([$id, $ruleId] as $value) {
            if (strlen($value) > 160 || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $value) !== 1) {
                throw new InvalidArgumentException('Audit finding and rule IDs must be bounded portable IDs.');
            }
        }
        if (!in_array($severity, ['critical', 'serious', 'moderate', 'minor', 'info'], true)) {
            throw new InvalidArgumentException('Audit finding severity is invalid.');
        }
        if ($suppressedBy !== null && preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $suppressedBy) !== 1) {
            throw new InvalidArgumentException('Audit suppression IDs must be stable IDs.');
        }
        $this->message = PublicDiagnosticText::required($message, 'audit finding message');
        $this->selector = PublicDiagnosticText::optional($selector);
    }

    public function suppress(string $suppressionId): self
    {
        return new self($this->id, $this->ruleId, $this->severity, $this->message, $this->selector, $suppressionId);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ruleId' => $this->ruleId,
            'severity' => $this->severity,
            'message' => $this->message,
            'selector' => $this->selector,
            'suppressedBy' => $this->suppressedBy,
        ];
    }

    public function jsonSerialize(): array { return $this->toArray(); }
}
