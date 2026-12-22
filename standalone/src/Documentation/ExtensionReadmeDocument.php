<?php

declare(strict_types=1);

namespace Typo3Fractal\Documentation;

final readonly class ExtensionReadmeDocument
{
    public function __construct(
        public string $extensionKey,
        public string $title,
        public string $relativePath,
        public string $contents,
        public bool $truncated = false,
    ) {}
}