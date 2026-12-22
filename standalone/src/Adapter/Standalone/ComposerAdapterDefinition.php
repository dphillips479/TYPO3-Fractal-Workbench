<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Standalone;

use InvalidArgumentException;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class ComposerAdapterDefinition
{
    public function __construct(
        public string $id,
        public string $factoryClass,
        public AdapterRegistrationSource $source,
    ) {
        CapabilitySet::assertId($id);
        if (preg_match('/^(?:[A-Za-z_][A-Za-z0-9_]*\\\\)+[A-Za-z_][A-Za-z0-9_]*$/D', $factoryClass) !== 1) {
            throw new InvalidArgumentException('Standalone adapter factories must use autoloadable PHP class names.');
        }
    }

    /** @return array{id: string, source: array{origin: string, package: string, label: string}} */
    public function publicMetadata(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source->toArray(),
        ];
    }
}
