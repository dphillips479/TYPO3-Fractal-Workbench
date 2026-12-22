<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

final class ProfileDimension
{
    public const VIEWPORT = 'viewport';
    public const THEME = 'theme';
    public const STATE = 'state';
    public const MOTION = 'motion';
    public const DIRECTION = 'direction';
    public const LOCALE = 'locale';
    public const TEXT_EXPANSION = 'textExpansion';
    public const CONTENT = 'content';
    public const NETWORK = 'network';
    public const MEDIA = 'media';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::VIEWPORT,
            self::THEME,
            self::STATE,
            self::MOTION,
            self::DIRECTION,
            self::LOCALE,
            self::TEXT_EXPANSION,
            self::CONTENT,
            self::NETWORK,
            self::MEDIA,
        ];
    }

    public static function capability(string $dimension, mixed $value): ?string
    {
        if ($dimension === self::STATE && $value === 'normal') {
            return null;
        }
        if ($dimension === self::STATE && in_array($value, ['hover', 'focus', 'active'], true)) {
            return ProfileCapabilitySet::PSEUDO_STATE;
        }

        return match ($dimension) {
            self::VIEWPORT => ProfileCapabilitySet::VIEWPORT,
            self::THEME => ProfileCapabilitySet::THEME,
            self::STATE => ProfileCapabilitySet::STATE_HINT,
            self::MOTION => ProfileCapabilitySet::MOTION,
            self::DIRECTION => ProfileCapabilitySet::DIRECTION,
            self::LOCALE => ProfileCapabilitySet::LOCALE,
            self::TEXT_EXPANSION => ProfileCapabilitySet::TEXT_EXPANSION,
            self::CONTENT => ProfileCapabilitySet::CONTENT,
            self::NETWORK => ProfileCapabilitySet::NETWORK,
            self::MEDIA => ProfileCapabilitySet::MEDIA,
            default => null,
        };
    }

    private function __construct() {}
}
