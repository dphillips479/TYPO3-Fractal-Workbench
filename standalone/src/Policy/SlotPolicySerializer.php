<?php

declare(strict_types=1);

namespace Typo3Fractal\Policy;

use JsonException;
use Typo3Fractal\Validation\CanonicalJsonEncoder;

final class SlotPolicySerializer
{
    /**
     * @throws JsonException
     */
    /**
     * @param list<string> $slotDeclarationOrder
     */
    public function serialize(SlotPolicyDocument $document, array $slotDeclarationOrder = []): string
    {
        $slots = $document->slots();
        $orderedSlots = [];
        foreach ($slotDeclarationOrder as $name) {
            if (isset($slots[$name])) {
                $orderedSlots[$name] = $slots[$name];
                unset($slots[$name]);
            }
        }
        ksort($slots, SORT_STRING);
        foreach ($slots as $name => $policy) {
            $orderedSlots[$name] = $policy;
        }

        return CanonicalJsonEncoder::encode([
            'schemaVersion' => $document->schemaVersion,
            'slots' => (object)$orderedSlots,
        ]);
    }
}
