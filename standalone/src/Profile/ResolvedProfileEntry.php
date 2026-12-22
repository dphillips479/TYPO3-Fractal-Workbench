<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Scenario\ScenarioConstraints;
use Typo3Fractal\Validation\JsonValueNormalizer;

final readonly class ResolvedProfileEntry implements JsonSerializable
{
    public string $label;

    /** @var array<string, mixed> */
    public array $arguments;

    /** @var array<string, mixed> */
    public array $intent;

    /** @var array<string, mixed> */
    public array $applied;

    /** @var list<Diagnostic> */
    public array $diagnostics;

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $intent
     * @param array<string, mixed> $applied
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public string $id,
        string $label,
        public string $scenarioId,
        array $arguments,
        array $intent,
        array $applied,
        array $diagnostics,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1) {
            throw new InvalidArgumentException('Resolved profile IDs must be stable IDs.');
        }
        if (!ScenarioConstraints::isScenarioId($scenarioId)) {
            throw new InvalidArgumentException('Resolved profiles require a valid scenario ID.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Resolved profiles accept only shared diagnostics.');
            }
        }
        $this->label = PublicDiagnosticText::required($label, 'label');
        $this->arguments = JsonValueNormalizer::normalizeObjectMap($arguments);
        $this->intent = JsonValueNormalizer::normalizeObjectMap($intent);
        $this->applied = JsonValueNormalizer::normalizeObjectMap($applied);
        $this->diagnostics = array_values($diagnostics);
    }

    public function readiness(): string
    {
        return $this->diagnostics === [] ? 'ready' : 'partial';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'scenarioId' => $this->scenarioId,
            'readiness' => $this->readiness(),
            'arguments' => $this->arguments,
            'intent' => $this->intent,
            'applied' => $this->applied,
            'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
