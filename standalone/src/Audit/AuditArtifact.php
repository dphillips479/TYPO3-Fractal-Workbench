<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;
use JsonSerializable;

final readonly class AuditArtifact implements JsonSerializable
{
    public function __construct(
        public string $kind,
        public string $id,
        public string $sha256,
        public int $width,
        public int $height,
        public ?float $differenceRatio = null,
    ) {
        if (!in_array($kind, ['baseline', 'current', 'diff'], true)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,159}$/D', $id) !== 1
            || preg_match('/^[0-9a-f]{64}$/D', $sha256) !== 1
            || $width < 1 || $width > 16_384 || $height < 1 || $height > 16_384
            || ($differenceRatio !== null && (!is_finite($differenceRatio) || $differenceRatio < 0 || $differenceRatio > 1))
        ) {
            throw new InvalidArgumentException('Visual audit artifact metadata is invalid.');
        }
        if (($kind === 'diff') !== ($differenceRatio !== null)) {
            throw new InvalidArgumentException('Only diff artifacts carry a difference ratio.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'id' => $this->id,
            'sha256' => $this->sha256,
            'width' => $this->width,
            'height' => $this->height,
            'differenceRatio' => $this->differenceRatio,
        ];
    }

    public function jsonSerialize(): array { return $this->toArray(); }
}
