<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;

final readonly class DiscoveryResult
{
    /** @var array<int, Throwable> */
    private array $trustedCauses;

    /**
     * @param list<ComponentDefinition> $components
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public array $components,
        public array $diagnostics = [],
        array $trustedCauses = [],
    ) {
        $identifiers = [];
        foreach ($components as $component) {
            if (!$component instanceof ComponentDefinition) {
                throw new InvalidArgumentException('Discovery results accept only component definitions.');
            }
            if (isset($identifiers[$component->identifier])) {
                throw new InvalidArgumentException(sprintf(
                    'Discovery result contains duplicate component "%s".',
                    $component->identifier,
                ));
            }
            $identifiers[$component->identifier] = true;
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Discovery results accept only shared diagnostics.');
            }
        }
        foreach ($trustedCauses as $index => $cause) {
            if (!is_int($index) || !isset($diagnostics[$index]) || !$cause instanceof Throwable) {
                throw new InvalidArgumentException('Trusted discovery causes must reference diagnostic indexes.');
            }
        }
        $this->trustedCauses = $trustedCauses;
    }

    public function hasErrors(): bool
    {
        foreach ($this->diagnostics as $diagnostic) {
            if ($diagnostic->isError()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Strict callers fail deterministically while tolerant callers retain components.
     *
     * @return list<ComponentDefinition>
     */
    public function requireSuccess(): array
    {
        $errors = [];
        $previous = null;
        foreach ($this->diagnostics as $index => $diagnostic) {
            if (!$diagnostic->isError()) {
                continue;
            }
            $errors[] = $diagnostic;
            $previous ??= $this->trustedCauses[$index] ?? null;
        }
        if ($errors !== []) {
            throw new DiagnosticException($errors, $previous);
        }

        return $this->components;
    }
}
