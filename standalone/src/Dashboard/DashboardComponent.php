<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Diagnostic\ComponentSupportState;
use Typo3Fractal\Metadata\ComponentLifecycleMetadata;

final readonly class DashboardComponent implements JsonSerializable
{
    public const VALID = 'valid';
    public const DEGRADED = 'degraded';
    public const INVALID = 'invalid';

    public string $label;

    /** @var list<string> */
    public array $dependencies;

    /** @var list<Diagnostic> */
    public array $diagnostics;

    public string $supportState;

    /**
     * @param list<string> $dependencies
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public string $identifier,
        string $label,
        public string $category,
        public string $status = self::VALID,
        array $dependencies = [],
        array $diagnostics = [],
        public ?ComponentLifecycleMetadata $lifecycle = null,
        ?string $supportState = null,
    ) {
        self::assertIdentifier($identifier);
        CapabilitySet::assertId($category);
        if (!in_array($status, [self::VALID, self::DEGRADED, self::INVALID], true)) {
            throw new InvalidArgumentException('Dashboard component health is unsupported.');
        }
        $this->label = self::publicText($label, 'component label');
        foreach ($dependencies as $dependency) {
            if (!is_string($dependency)) {
                throw new InvalidArgumentException('Dashboard component dependencies must be identifiers.');
            }
            self::assertIdentifier($dependency);
        }
        if (count($dependencies) !== count(array_unique($dependencies))) {
            throw new InvalidArgumentException('Dashboard component dependencies must not contain duplicates.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Dashboard component diagnostics must use the shared diagnostic contract.');
            }
        }
        $this->dependencies = array_values($dependencies);
        $this->diagnostics = array_values($diagnostics);
        $supportState ??= match ($status) {
            self::INVALID => ComponentSupportState::CANNOT_BE_ANALYZED,
            self::DEGRADED => ComponentSupportState::DEGRADED,
            default => ComponentSupportState::FULLY_SUPPORTED,
        };
        ComponentSupportState::assert($supportState);
        $this->supportState = $supportState;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'identifier' => $this->identifier,
            'label' => $this->label,
            'category' => $this->category,
            'status' => $this->status,
            'supportState' => $this->supportState,
            'dependencies' => $this->dependencies,
            'diagnostics' => array_map(
                static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(),
                $this->diagnostics,
            ),
            'lifecycle' => $this->lifecycle?->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public static function assertIdentifier(string $identifier): void
    {
        if (strlen($identifier) > 160
            || preg_match('/^[a-z][A-Za-z0-9]*(?:[._-]+[A-Za-z0-9]+)*(?::[a-z][A-Za-z0-9]*(?:[._-]+[A-Za-z0-9]+)*)?$/D', $identifier) !== 1
        ) {
            throw new InvalidArgumentException('Dashboard component identifiers must be stable local or alias-qualified IDs.');
        }
    }

    private static function publicText(string $value, string $field): string
    {
        $value = PublicDiagnosticText::required($value, $field);
        if (strlen($value) > 240) {
            throw new InvalidArgumentException('Dashboard public text must not exceed 240 bytes.');
        }

        return $value;
    }
}
