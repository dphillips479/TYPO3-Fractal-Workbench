<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use TYPO3Fluid\Fluid\Core\Component\ComponentListProviderInterface;

// Fluid 4.3 predates the list-provider interface. Keep our contract in our own
// namespace and implement the real upstream interface whenever it is available.
if (interface_exists(ComponentListProviderInterface::class)) {
    interface CompatibleComponentListProviderInterface extends ComponentListProviderInterface {}
} else {
    interface CompatibleComponentListProviderInterface
    {
        /** @return list<string> */
        public function getAvailableComponents(): array;
    }
}
