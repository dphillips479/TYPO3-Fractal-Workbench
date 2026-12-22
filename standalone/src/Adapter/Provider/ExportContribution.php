<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
final readonly class ExportContribution
{
    /** @var list<ExportContributionFile> */
    public array $files;

    /** @var array<string, mixed> */
    public array $metadata;

    /**
     * @param list<ExportContributionFile> $files
     * @param array<string, mixed> $metadata
     */
    public function __construct(array $files = [], array $metadata = [])
    {
        $paths = [];
        foreach ($files as $file) {
            if (!$file instanceof ExportContributionFile) {
                throw new InvalidArgumentException('Export contributions accept only declared contribution files.');
            }
            if (isset($paths[$file->relativePath])) {
                throw new InvalidArgumentException(sprintf('Export contribution path "%s" is duplicated.', $file->relativePath));
            }
            $paths[$file->relativePath] = true;
        }
        $this->files = $files;
        $this->metadata = ImmutableProviderValue::copyMap($metadata);
    }
}
