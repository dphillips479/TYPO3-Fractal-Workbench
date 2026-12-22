<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

final class ContractLimits
{
    public const MAX_FILE_BYTES = 1_048_576;
    public const MAX_SCENARIOS = 100;
    public const MAX_NODES_PER_SCENARIO = 2_000;
    public const MAX_NODES_PER_DOCUMENT = 5_000;
    public const MAX_COMPONENT_DEPTH = 16;
    public const MAX_TEXT_BYTES = 65_536;
    public const MAX_SCENARIO_ID_CHARACTERS = 64;
    public const MAX_LABEL_CHARACTERS = 120;

    private function __construct() {}
}
