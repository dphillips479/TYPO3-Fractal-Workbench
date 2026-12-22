<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class DashboardCapability implements JsonSerializable
{
    public ?string $remediation;

    public function __construct(
        public string $id,
        public bool $available,
        ?string $remediation = null,
        public string $source = 'renderer',
    ) {
        if (preg_match('/^[a-z][A-Za-z0-9]*(?:[._-][A-Za-z0-9]+)*$/D', $id) !== 1) {
            throw new \InvalidArgumentException('Dashboard capability IDs must be stable public IDs.');
        }
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $source) !== 1) {
            throw new \InvalidArgumentException('Dashboard capability sources must be stable lowercase IDs.');
        }
        $this->remediation = PublicDiagnosticText::optional($remediation);
        if (!$available && $this->remediation === null) {
            throw new \InvalidArgumentException('Unavailable dashboard capabilities require public remediation.');
        }
    }

    /** @return array{id: string, available: bool, source: string, remediation: ?string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'available' => $this->available,
            'source' => $this->source,
            'remediation' => $this->remediation,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
