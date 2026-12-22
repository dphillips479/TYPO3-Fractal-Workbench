<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use JsonSerializable;
use Typo3Fractal\Capability\CapabilityRequirement;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class AuditDescriptor implements JsonSerializable
{
    public string $label;

    public function __construct(
        public string $id,
        string $label,
        public CapabilityRequirement $requirements = new CapabilityRequirement(),
    ) {
        CapabilitySet::assertId($id);
        $this->label = PublicDiagnosticText::required($label, 'audit label');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'requirements' => $this->requirements->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
