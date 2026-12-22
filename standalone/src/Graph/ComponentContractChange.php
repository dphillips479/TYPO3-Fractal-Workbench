<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ComponentContractChange implements JsonSerializable
{
    public function __construct(
        public string $component,
        public string $kind,
        public string $severity,
        public string $path,
        public ?string $before = null,
        public ?string $after = null,
    ) {
        GraphIdentifier::assertQualified($component);
        if (preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/D', $kind) !== 1
            || !in_array($severity, ['breaking', 'non-breaking', 'advisory'], true)
            || ($path !== '' && !str_starts_with($path, '/'))
        ) {
            throw new InvalidArgumentException('Component contract change kind, severity, or path is invalid.');
        }
    }

    /** @return array{component: string, kind: string, severity: string, path: string, before: ?string, after: ?string} */
    public function toArray(): array
    {
        return [
            'component' => $this->component,
            'kind' => $this->kind,
            'severity' => $this->severity,
            'path' => $this->path,
            'before' => $this->before,
            'after' => $this->after,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
