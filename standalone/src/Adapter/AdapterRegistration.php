<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

final readonly class AdapterRegistration
{
    public function __construct(
        public AdapterDescriptor $descriptor,
        public object $adapter,
        public AdapterRegistrationSource $source,
        public ?AdapterBundleMetadata $bundle = null,
    ) {}
}
