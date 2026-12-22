<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use JsonSerializable;

interface ScenarioNode extends JsonSerializable
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
