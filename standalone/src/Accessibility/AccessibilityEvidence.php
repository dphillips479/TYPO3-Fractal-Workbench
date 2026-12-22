<?php

declare(strict_types=1);

namespace Typo3Fractal\Accessibility;

use InvalidArgumentException;
use JsonSerializable;

final readonly class AccessibilityEvidence implements JsonSerializable
{
    public const CATEGORIES = ['keyboard', 'focus', 'contrast', 'motion', 'zoom', 'semantics', 'screen-reader'];

    public function __construct(
        public string $id,
        public string $category,
        public string $source,
        public string $status,
        public string $tool,
        public string $toolVersion,
        public string $browser,
        public string $component,
        public string $scenario,
        public string $profile,
        public string $timestamp,
        public string $qualifier,
        public string $observation,
    ) {
        if (!in_array($category, self::CATEGORIES, true)
            || !in_array($source, ['automated', 'manual'], true)
            || !in_array($status, ['passed', 'failed', 'unreviewed'], true)
            || !in_array($qualifier, ['automated-only', 'manually-confirmed', 'needs-manual-review'], true)
            || ($source === 'automated' && $qualifier === 'manually-confirmed')
            || ($source === 'manual' && $qualifier === 'automated-only')
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $timestamp) !== 1
        ) {
            throw new InvalidArgumentException('Accessibility evidence provenance is invalid.');
        }
        foreach ([$id, $tool, $toolVersion, $browser, $component, $scenario, $profile, $observation] as $value) {
            if ($value === '' || strlen($value) > 1000) {
                throw new InvalidArgumentException('Accessibility evidence text is missing or unbounded.');
            }
        }
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
