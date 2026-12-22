<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use InvalidArgumentException;
use JsonSerializable;

final readonly class OnboardingVerification implements JsonSerializable
{
    public function __construct(
        public string $status,
        public string $rendererId,
        public string $message,
        public ?string $remediation = null,
    ) {
        if (!in_array($status, ['not-present', 'verified', 'error'], true)) {
            throw new InvalidArgumentException('Onboarding verification status is invalid.');
        }
        if (strlen($rendererId) > 64 || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $rendererId) !== 1) {
            throw new InvalidArgumentException('Onboarding verification requires a stable renderer ID.');
        }
        foreach ([$message, $remediation] as $text) {
            if ($text !== null && ($text === '' || strlen($text) > 240 || str_contains($text, "\n"))) {
                throw new InvalidArgumentException('Onboarding verification text must be bounded public text.');
            }
        }
        if ($status !== 'verified' && $remediation === null) {
            throw new InvalidArgumentException('Unverified onboarding samples require remediation.');
        }
    }

    /** @return array{status: string, rendererId: string, message: string, remediation: string|null} */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'rendererId' => $this->rendererId,
            'message' => $this->message,
            'remediation' => $this->remediation,
        ];
    }

    /** @return array{status: string, rendererId: string, message: string, remediation: string|null} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
