<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use InvalidArgumentException;

final readonly class OnboardingConfirmation
{
    public function __construct(
        public string $proposalDigest,
        public bool $confirmed,
    ) {
        if (preg_match('/^[a-f0-9]{64}$/D', $proposalDigest) !== 1) {
            throw new InvalidArgumentException('Onboarding confirmation requires a proposal digest.');
        }
    }

    public function authorize(OnboardingProposal $proposal): void
    {
        if (!$this->confirmed) {
            throw new InvalidArgumentException('The sample write requires explicit confirmation.');
        }
        if (!hash_equals($proposal->digest, $this->proposalDigest)) {
            throw new InvalidArgumentException('The sample proposal changed after confirmation; inspect and confirm it again.');
        }
    }
}
