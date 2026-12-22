<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Authoring;

use Typo3Fractal\Component\ComponentDefinition;

final readonly class ScenarioAuthoringState
{
    /**
     * @return array{
     *     slots: array<string, array{text: bool, components: list<string>, categories: list<string>}>,
     *     policyInherited: bool
     * }
     */
    public function forComponent(ComponentDefinition $component): array
    {
        $slots = [];
        foreach ($component->slots as $slotName) {
            $slots[$slotName] = $component->effectiveSlotPolicy($slotName)->toArray();
        }

        return [
            'slots' => $slots,
            'policyInherited' => $component->slotPolicyInherited,
        ];
    }
}
