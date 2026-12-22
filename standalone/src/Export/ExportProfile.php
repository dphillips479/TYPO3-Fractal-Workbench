<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use JsonSerializable;

enum ExportProfile: string implements JsonSerializable
{
    case RENDERED = 'rendered';
    case REVIEW = 'review';
    case SOURCE = 'source';

    public function includesDocumentation(): bool
    {
        return $this !== self::RENDERED;
    }

    public function includesMetadata(): bool
    {
        return $this !== self::RENDERED;
    }

    public function includesTemplates(): bool
    {
        return $this === self::SOURCE;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }
}
