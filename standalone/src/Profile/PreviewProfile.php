<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Validation\JsonValueNormalizer;

final readonly class PreviewProfile implements JsonSerializable
{
    public string $label;

    /** @var array<string, mixed> */
    public array $arguments;

    /**
     * @param array<string, mixed> $arguments
     */
    public function __construct(
        public string $id,
        string $label,
        public ?ProfileViewport $viewport = null,
        public ?string $theme = null,
        public ?string $state = null,
        public ?string $motion = null,
        public ?string $direction = null,
        public ?string $locale = null,
        public ?float $textExpansion = null,
        public ?string $content = null,
        public ?string $network = null,
        public ?string $media = null,
        array $arguments = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1) {
            throw new InvalidArgumentException('Preview profile IDs must be stable lowercase IDs.');
        }
        $this->label = PublicDiagnosticText::required($label, 'profile label');
        self::assertEnum($theme, ['light', 'dark', 'high-contrast'], 'theme');
        self::assertEnum($state, ['normal', 'hover', 'focus', 'active', 'disabled', 'loading'], 'state');
        self::assertEnum($motion, ['no-preference', 'reduced'], 'motion');
        self::assertEnum($direction, ['ltr', 'rtl'], 'direction');
        self::assertEnum($content, ['empty', 'minimal', 'typical', 'long', 'maximum'], 'content');
        self::assertEnum($network, ['online', 'offline', 'slow'], 'network');
        self::assertEnum($media, ['available', 'unavailable', 'reduced-data'], 'media');
        if ($locale !== null && (strlen($locale) > 35 || preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $locale) !== 1)) {
            throw new InvalidArgumentException('Profile locales must be bounded BCP 47 language tags.');
        }
        if ($textExpansion !== null && ($textExpansion < 0.5 || $textExpansion > 3.0 || !is_finite($textExpansion))) {
            throw new InvalidArgumentException('Profile text expansion must be between 0.5 and 3.0.');
        }
        if ($viewport === null && $theme === null && $state === null && $motion === null
            && $direction === null && $locale === null && $textExpansion === null
            && $content === null && $network === null && $media === null && $arguments === []
        ) {
            throw new InvalidArgumentException('A preview profile must define at least one dimension or argument override.');
        }
        if (count($arguments) > 256) {
            throw new InvalidArgumentException('Preview profiles accept at most 256 argument overrides.');
        }
        foreach ($arguments as $name => $_value) {
            if (!is_string($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/D', $name) !== 1) {
                throw new InvalidArgumentException('Preview profile argument names are invalid.');
            }
        }
        $this->arguments = JsonValueNormalizer::normalizeObjectMap($arguments);
    }

    /** @return array<string, mixed> */
    public function dimensions(): array
    {
        return array_filter([
            ProfileDimension::VIEWPORT => $this->viewport?->toArray(),
            ProfileDimension::THEME => $this->theme,
            ProfileDimension::STATE => $this->state,
            ProfileDimension::MOTION => $this->motion,
            ProfileDimension::DIRECTION => $this->direction,
            ProfileDimension::LOCALE => $this->locale,
            ProfileDimension::TEXT_EXPANSION => $this->textExpansion,
            ProfileDimension::CONTENT => $this->content,
            ProfileDimension::NETWORK => $this->network,
            ProfileDimension::MEDIA => $this->media,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            ...$this->dimensions(),
            'arguments' => $this->arguments,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @param list<string> $allowed */
    private static function assertEnum(?string $value, array $allowed, string $field): void
    {
        if ($value !== null && !in_array($value, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Preview profile %s is unsupported.', $field));
        }
    }
}
