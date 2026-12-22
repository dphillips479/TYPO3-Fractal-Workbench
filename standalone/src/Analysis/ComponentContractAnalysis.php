<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use InvalidArgumentException;
use JsonSerializable;
use Throwable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;

final readonly class ComponentContractAnalysis implements JsonSerializable
{
    /**
     * @param list<string> $aliases
     * @param list<NamespaceDeclaration> $namespaces
     * @param list<AnalyzedArgument> $arguments
     * @param list<AnalyzedSlot> $slots
     * @param list<ComponentReference> $references
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public string $source,
        public string $fidelity,
        public string $cacheKey,
        public array $aliases,
        public array $namespaces,
        public array $arguments,
        public array $slots,
        public array $references,
        public array $diagnostics = [],
        private ?Throwable $cause = null,
    ) {
        if (!in_array($fidelity, [AnalysisFidelity::PARSER, AnalysisFidelity::DEGRADED], true)) {
            throw new InvalidArgumentException('Analysis fidelity is unsupported.');
        }
        if (preg_match('/^sha256:[a-f0-9]{64}$/D', $cacheKey) !== 1) {
            throw new InvalidArgumentException('Analysis cache keys must be SHA-256 identifiers.');
        }
        foreach ($namespaces as $namespace) {
            if (!$namespace instanceof NamespaceDeclaration) {
                throw new InvalidArgumentException('Analysis namespaces must be namespace declarations.');
            }
        }
        foreach ($arguments as $argument) {
            if (!$argument instanceof AnalyzedArgument) {
                throw new InvalidArgumentException('Analysis arguments must be analyzed arguments.');
            }
        }
        foreach ($slots as $slot) {
            if (!$slot instanceof AnalyzedSlot) {
                throw new InvalidArgumentException('Analysis slots must be analyzed slots.');
            }
        }
        foreach ($references as $reference) {
            if (!$reference instanceof ComponentReference) {
                throw new InvalidArgumentException('Analysis references must be component references.');
            }
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Analysis results accept only shared diagnostics.');
            }
        }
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

    public function requireSuccess(): self
    {
        $errors = array_values(array_filter(
            $this->diagnostics,
            static fn (Diagnostic $diagnostic): bool => $diagnostic->isError(),
        ));
        if ($errors !== []) {
            throw new DiagnosticException($errors, $this->cause);
        }

        return $this;
    }

    public function trustedCause(): ?Throwable
    {
        return $this->cause;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'source' => $this->source,
            'fidelity' => $this->fidelity,
            'cacheKey' => $this->cacheKey,
            'aliases' => $this->aliases,
            'namespaces' => array_map(static fn (NamespaceDeclaration $item): array => $item->toArray(), $this->namespaces),
            'arguments' => array_map(static fn (AnalyzedArgument $item): array => $item->toArray(), $this->arguments),
            'slots' => array_map(static fn (AnalyzedSlot $item): array => $item->toArray(), $this->slots),
            'references' => array_map(static fn (ComponentReference $item): array => $item->toArray(), $this->references),
            'diagnostics' => array_map(static fn (Diagnostic $item): array => $item->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
