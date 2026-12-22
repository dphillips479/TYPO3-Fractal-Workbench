<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ProfileViewport implements JsonSerializable
{
    public function __construct(public string $name, public int $width, public int $height)
    {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $name) !== 1
            || $width < 240 || $width > 7680
            || $height < 240 || $height > 4320
        ) {
            throw new InvalidArgumentException('Profile viewport requires a stable name and dimensions within 240×240 to 7680×4320.');
        }
    }

    /** @return array{name: string, width: int, height: int} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'width' => $this->width, 'height' => $this->height];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
