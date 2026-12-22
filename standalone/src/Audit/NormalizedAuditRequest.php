<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Validation\ContractLimits;

final readonly class NormalizedAuditRequest
{
    public function __construct(
        public AdapterContext $context,
        public AuditTarget $target,
        public string $html,
    ) {
        if ($html === '' || strlen($html) > ContractLimits::MAX_FILE_BYTES || !mb_check_encoding($html, 'UTF-8')) {
            throw new InvalidArgumentException('Normalized audits require bounded UTF-8 rendered HTML.');
        }
        if (!hash_equals($target->contentDigest, 'sha256:' . hash('sha256', $html))) {
            throw new InvalidArgumentException('Audit target digest does not match the rendered HTML.');
        }
    }
}
