<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class DashboardAdapter implements JsonSerializable
{
    public ?string $package;

    public ?string $remediation;

    public function __construct(
        public string $id,
        public string $kind,
        public bool $available,
        ?string $package = null,
        ?string $remediation = null,
        public int $apiVersion = 1,
    ) {
        CapabilitySet::assertId($id);
        CapabilitySet::assertId($kind);
        if ($apiVersion < 1) {
            throw new InvalidArgumentException('Dashboard adapter API versions must be positive.');
        }
        if ($package !== null && preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $package) !== 1) {
            throw new InvalidArgumentException('Dashboard adapter packages must use Composer package IDs.');
        }
        $this->package = $package;
        $this->remediation = PublicDiagnosticText::optional($remediation);
        if (!$available && $this->remediation === null) {
            throw new InvalidArgumentException('Unavailable dashboard adapters require public remediation.');
        }
    }

    /** @return array{id: string, kind: string, available: bool, package: ?string, apiVersion: int, remediation: ?string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'available' => $this->available,
            'package' => $this->package,
            'apiVersion' => $this->apiVersion,
            'remediation' => $this->remediation,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
