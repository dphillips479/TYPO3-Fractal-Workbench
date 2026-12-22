<?php

declare(strict_types=1);

namespace Typo3Fractal\Metadata;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

use const SORT_STRING;

final readonly class ComponentLifecycleMetadata implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;

    public const EXPERIMENTAL = 'experimental';
    public const DRAFT = 'draft';
    public const READY = 'ready';
    public const DEPRECATED = 'deprecated';
    public const REMOVED = 'removed';

    public const ACCESSIBILITY_NOT_REVIEWED = 'not-reviewed';
    public const ACCESSIBILITY_IN_REVIEW = 'in-review';
    public const ACCESSIBILITY_REVIEWED = 'reviewed';
    public const ACCESSIBILITY_ISSUES_KNOWN = 'issues-known';

    /** @var list<string> */
    public array $themes;

    /** @var list<string> */
    public array $viewports;

    /** @var list<string> */
    public array $tags;

    /**
     * @param list<string> $themes
     * @param list<string> $viewports
     * @param list<string> $tags
     */
    public function __construct(
        public string $componentIdentifier,
        public string $status = self::READY,
        public ?string $owner = null,
        public ?string $contact = null,
        public ?string $introducedVersion = null,
        public ?string $deprecatedVersion = null,
        public ?string $replacement = null,
        public string $accessibility = self::ACCESSIBILITY_NOT_REVIEWED,
        array $themes = [],
        array $viewports = [],
        array $tags = [],
    ) {
        self::assertIdentifier($componentIdentifier);
        if (!in_array($status, self::statuses(), true)) {
            throw new InvalidArgumentException('Component lifecycle status is unsupported.');
        }
        if (!in_array($accessibility, self::accessibilityStatuses(), true)) {
            throw new InvalidArgumentException('Component accessibility review status is unsupported.');
        }
        if ($owner !== null) {
            self::assertPublicText($owner, 'owner', 120);
        }
        if ($contact !== null
            && (strlen($contact) > 120 || preg_match('/^[A-Za-z0-9][A-Za-z0-9._@+-]*$/D', $contact) !== 1)
        ) {
            throw new InvalidArgumentException('Component lifecycle contact must be a bounded public alias.');
        }
        foreach (['introducedVersion' => $introducedVersion, 'deprecatedVersion' => $deprecatedVersion] as $field => $version) {
            if ($version !== null
                && (strlen($version) > 64 || preg_match('/^v?[A-Za-z0-9][A-Za-z0-9.+_-]*$/D', $version) !== 1)
            ) {
                throw new InvalidArgumentException(sprintf('Component lifecycle %s must be a bounded public version.', $field));
            }
        }
        if ($replacement !== null) {
            self::assertIdentifier($replacement);
            if ($replacement === $componentIdentifier) {
                throw new InvalidArgumentException('A component may not replace itself.');
            }
        }
        self::assertStableIds($themes, 'theme');
        self::assertStableIds($viewports, 'viewport');
        if (count($tags) > 32 || count($tags) !== count(array_unique($tags))) {
            throw new InvalidArgumentException('Component lifecycle tags must be unique and contain at most 32 values.');
        }
        foreach ($tags as $tag) {
            if (!is_string($tag)
                || strlen($tag) > 64
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._+-]*$/D', $tag) !== 1
            ) {
                throw new InvalidArgumentException('Component lifecycle tags must be bounded public labels.');
            }
            self::assertUnredacted($tag, 'tag');
        }
        sort($themes, SORT_STRING);
        sort($viewports, SORT_STRING);
        sort($tags, SORT_STRING);
        $this->themes = array_values($themes);
        $this->viewports = array_values($viewports);
        $this->tags = array_values($tags);
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return [self::EXPERIMENTAL, self::DRAFT, self::READY, self::DEPRECATED, self::REMOVED];
    }

    /** @return list<string> */
    public static function accessibilityStatuses(): array
    {
        return [
            self::ACCESSIBILITY_NOT_REVIEWED,
            self::ACCESSIBILITY_IN_REVIEW,
            self::ACCESSIBILITY_REVIEWED,
            self::ACCESSIBILITY_ISSUES_KNOWN,
        ];
    }

    public function isObsolete(): bool
    {
        return in_array($this->status, [self::DEPRECATED, self::REMOVED], true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'status' => $this->status,
            'owner' => $this->owner,
            'contact' => $this->contact,
            'introducedVersion' => $this->introducedVersion,
            'deprecatedVersion' => $this->deprecatedVersion,
            'replacement' => $this->replacement,
            'accessibility' => $this->accessibility,
            'themes' => $this->themes,
            'viewports' => $this->viewports,
            'tags' => $this->tags,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @param array<mixed> $values */
    private static function assertStableIds(array $values, string $field): void
    {
        if (count($values) > 32 || count($values) !== count(array_unique($values))) {
            throw new InvalidArgumentException(sprintf('Component lifecycle %ss must be unique and contain at most 32 values.', $field));
        }
        foreach ($values as $value) {
            if (!is_string($value)
                || strlen($value) > 64
                || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $value) !== 1
            ) {
                throw new InvalidArgumentException(sprintf('Component lifecycle %ss must be stable public IDs.', $field));
            }
        }
    }

    private static function assertPublicText(string $value, string $field, int $limit): void
    {
        if (strlen($value) > $limit || preg_match('/[\r\n]/', $value) === 1 || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Component lifecycle %s must be bounded public text.', $field));
        }
        self::assertUnredacted($value, $field);
    }

    private static function assertUnredacted(string $value, string $field): void
    {
        if (PublicDiagnosticText::redact($value) !== trim($value)) {
            throw new InvalidArgumentException(sprintf('Component lifecycle %s must not contain private or secret-like text.', $field));
        }
    }

    private static function assertIdentifier(string $identifier): void
    {
        if (strlen($identifier) > 160
            || preg_match('/^[a-z][A-Za-z0-9]*(?:[._-]+[A-Za-z0-9]+)*(?::[a-z][A-Za-z0-9]*(?:[._-]+[A-Za-z0-9]+)*)?$/D', $identifier) !== 1
        ) {
            throw new InvalidArgumentException('Component lifecycle identifiers must be stable local or alias-qualified IDs.');
        }
    }
}
