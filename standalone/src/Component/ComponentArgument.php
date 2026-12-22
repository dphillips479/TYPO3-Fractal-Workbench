<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

final readonly class ComponentArgument
{
    public function __construct(
        public string $name,
        public ?string $type,
        public bool $optional,
        public ?string $default,
        public ?string $description,
    ) {}
}
