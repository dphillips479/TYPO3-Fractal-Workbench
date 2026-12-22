<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

interface UsageInventoryAdapterInterface
{
    public function id(): string;

    public function label(): string;

    /** @return list<UsageEvidence> */
    public function collect(UsageInventoryRequest $request): array;
}
