<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use Typo3Fractal\Adapter\Provider\InspectorControlProviderInterface;
use Typo3Fractal\Adapter\Provider\ProviderKind;

final readonly class ControlProviderRegistration
{
    public function __construct(
        public InspectorControlProviderInterface $provider,
        public ControlProviderMatcher $matcher = new ControlProviderMatcher(),
    ) {
        if ($provider->adapterDescriptor()->kind !== ProviderKind::CONTROL) {
            throw new InvalidArgumentException('Control-provider registrations require a control-kind adapter descriptor.');
        }
    }
}
