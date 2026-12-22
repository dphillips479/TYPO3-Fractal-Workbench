<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use JsonSerializable;

/**
 * @phpstan-type ExportedComponentArray array{
 *     identifier: string,
 *     displayName: string,
 *     html: string,
 *     preview: string,
 *     template: string,
 *     sourceTemplate: string,
 *     documentation: string|null,
 *     sourceDocumentation: string|null
 * }
 * @phpstan-type ExportResultArray array{
 *     targetDirectory?: string,
 *     manifest: string,
 *     schema: string,
 *     components: list<array<string, mixed>>,
 *     assets: list<array<string, mixed>>,
 *     manifestVersion?: int,
 *     profile?: string,
 *     bundleDigest?: string
 *     portability: array{selfContained: bool, runtimeRequired: ?string, notice: string}
 * }
 */
final readonly class ComponentExportResult implements JsonSerializable
{
    /**
     * @param list<array<string, mixed>> $components
     */
    public function __construct(
        public string $targetDirectory,
        public string $manifest,
        public string $schema,
        public array $components,
        public array $assets = [],
        public ?int $manifestVersion = null,
        public ?string $profile = null,
        public ?string $bundleDigest = null,
        public array $portability = ['selfContained' => true, 'runtimeRequired' => null, 'notice' => 'This export is independently runnable.'],
    ) {}

    /**
     * @return ExportResultArray
     */
    public function toArray(): array
    {
        $result = [
            'manifest' => $this->manifest,
            'schema' => $this->schema,
            'components' => $this->components,
            'assets' => $this->assets,
            'portability' => $this->portability,
        ];
        if ($this->manifestVersion === null) {
            $result = ['targetDirectory' => $this->targetDirectory, ...$result];
        } else {
            $result['manifestVersion'] = $this->manifestVersion;
            $result['profile'] = $this->profile;
            $result['bundleDigest'] = $this->bundleDigest;
        }

        return $result;
    }

    /**
     * @return ExportResultArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
