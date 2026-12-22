<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ProfileCapabilitySet implements JsonSerializable
{
    public const VIEWPORT = 'profile.viewport';
    public const THEME = 'profile.theme';
    public const STATE_HINT = 'profile.state-hint';
    public const PSEUDO_STATE = 'profile.pseudo-state';
    public const MOTION = 'profile.motion';
    public const DIRECTION = 'profile.direction';
    public const LOCALE = 'profile.locale';
    public const TEXT_EXPANSION = 'profile.text-expansion';
    public const CONTENT = 'profile.content';
    public const NETWORK = 'profile.network';
    public const MEDIA = 'profile.media';

    /** @var array<string, true> */
    private array $capabilities;

    /** @param list<string> $capabilities */
    public function __construct(array $capabilities = [])
    {
        $known = self::all();
        $normalized = [];
        foreach ($capabilities as $capability) {
            if (!is_string($capability) || !in_array($capability, $known, true)) {
                throw new InvalidArgumentException('Profile capability is unsupported.');
            }
            $normalized[$capability] = true;
        }
        ksort($normalized, SORT_STRING);
        $this->capabilities = $normalized;
    }

    public function has(string $capability): bool
    {
        return isset($this->capabilities[$capability]);
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->capabilities);
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::VIEWPORT, self::THEME, self::STATE_HINT, self::PSEUDO_STATE,
            self::MOTION, self::DIRECTION, self::LOCALE, self::TEXT_EXPANSION,
            self::CONTENT, self::NETWORK, self::MEDIA,
        ];
    }

    public function toArray(): array
    {
        return $this->ids();
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
