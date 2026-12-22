<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class DashboardLibrary implements JsonSerializable
{
    public string $label;

    public ?string $version;

    /** @var array<string, string> */
    public array $namespaces;

    /** @var list<DashboardComponent> */
    public array $components;

    /**
     * @param array<string, string> $namespaces
     * @param list<DashboardComponent> $components
     */
    public function __construct(
        public string $id,
        public string $alias,
        string $label,
        ?string $version,
        array $namespaces,
        array $components,
    ) {
        CapabilitySet::assertId($id);
        if (preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1) {
            throw new InvalidArgumentException('Dashboard library aliases must be lowercase alphanumeric IDs.');
        }
        $this->label = PublicDiagnosticText::required($label, 'library label');
        if (strlen($this->label) > 160) {
            throw new InvalidArgumentException('Dashboard library labels must not exceed 160 bytes.');
        }
        if ($version !== null && (strlen($version) > 80 || preg_match('/^[A-Za-z0-9][A-Za-z0-9.+_-]*$/D', $version) !== 1)) {
            throw new InvalidArgumentException('Dashboard library versions must be bounded public version identifiers.');
        }
        $this->version = $version;
        foreach ($namespaces as $namespaceAlias => $namespace) {
            if (!is_string($namespaceAlias) || preg_match('/^[a-z][a-z0-9]*$/D', $namespaceAlias) !== 1
                || !is_string($namespace) || strlen($namespace) > 240
                || preg_match('/^[A-Za-z][A-Za-z0-9]*(?:(?:\\\\|:)[A-Za-z][A-Za-z0-9]*)*$/D', $namespace) !== 1
            ) {
                throw new InvalidArgumentException('Dashboard ViewHelper namespaces must be safe aliases and namespace identifiers.');
            }
        }
        ksort($namespaces, SORT_STRING);
        $identifiers = [];
        foreach ($components as $component) {
            if (!$component instanceof DashboardComponent) {
                throw new InvalidArgumentException('Dashboard libraries accept only dashboard components.');
            }
            if (isset($identifiers[$component->identifier])) {
                throw new InvalidArgumentException(sprintf('Dashboard component "%s" is duplicated in library "%s".', $component->identifier, $id));
            }
            $identifiers[$component->identifier] = true;
        }
        $this->namespaces = $namespaces;
        $this->components = array_values($components);
    }

    /** @return array{valid: int, degraded: int, invalid: int, total: int} */
    public function health(): array
    {
        $health = ['valid' => 0, 'degraded' => 0, 'invalid' => 0, 'total' => count($this->components)];
        foreach ($this->components as $component) {
            ++$health[$component->status];
        }

        return $health;
    }

    /** @return list<string> */
    public function componentIdentifiers(): array
    {
        return array_map(
            static fn (DashboardComponent $component): string => $component->identifier,
            $this->components,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'alias' => $this->alias,
            'label' => $this->label,
            'version' => $this->version,
            'namespaces' => $this->namespaces,
            'health' => $this->health(),
            'components' => array_map(
                static fn (DashboardComponent $component): array => $component->toArray(),
                $this->components,
            ),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
