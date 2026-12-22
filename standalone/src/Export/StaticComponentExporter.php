<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use InvalidArgumentException;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Typo3Fractal\Adapter\Provider\ExportContribution;
use Typo3Fractal\Adapter\Provider\ExportContributionFile;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Preview\ComponentPreviewModel;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Preview\ComponentPreviewResponse;
use Typo3Fractal\Preview\PreviewAssetMarkup;
use Typo3Fractal\Renderer\RenderDiagnostic;
use Typo3Fractal\Documentation\Localized\LocalizedDocumentationResolver;

use const DIRECTORY_SEPARATOR;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const SORT_STRING;

final readonly class StaticComponentExporter
{
    private const MANIFEST_V2 = 'manifest.json';
    private const SCHEMA_V2 = 'export-manifest-v2.schema.json';
    private const CONTRIBUTIONS = 'export-contributions.json';
    private const MAX_CONTRIBUTIONS = 32;
    private const MAX_CONTRIBUTION_FILES = 128;
    private const MAX_CONTRIBUTION_FILE_BYTES = 1048576;
    private const MAX_CONTRIBUTION_TOTAL_BYTES = 8388608;

    public function __construct(
        private ComponentPreviewRenderer $renderer,
        private bool $includeScripts = false,
        private string $documentationLocale = 'en',
        private LocalizedDocumentationResolver $localizedDocumentation = new LocalizedDocumentationResolver(),
    ) {}

    /**
     * @param array<string, ComponentPreviewRequest> $requestsByIdentifier
     */
    public function exportAll(string $targetDirectory, array $requestsByIdentifier = []): ComponentExportResult
    {
        $requests = [];
        foreach ($this->renderer->components() as $component) {
            $request = $requestsByIdentifier[$component->identifier] ?? new ComponentPreviewRequest($component->identifier);
            if (!$request instanceof ComponentPreviewRequest) {
                throw new InvalidArgumentException('Export request overrides must be ComponentPreviewRequest instances keyed by component identifier.');
            }
            if ($request->componentIdentifier !== $component->identifier) {
                throw new InvalidArgumentException(sprintf(
                    'Export request override for "%s" targets "%s".',
                    $component->identifier,
                    $request->componentIdentifier,
                ));
            }

            $requests[] = $request;
        }

        return $this->exportRequests($targetDirectory, $requests);
    }

    /**
     * @param list<ComponentPreviewRequest> $requests
     */
    public function exportRequests(string $targetDirectory, array $requests): ComponentExportResult
    {
        $this->assertCanRenderForExport();
        $targetDirectory = $this->prepareTargetDirectory($targetDirectory);
        $prepared = [];
        foreach ($requests as $request) {
            if (!$request instanceof ComponentPreviewRequest) {
                throw new InvalidArgumentException('Static component exports require ComponentPreviewRequest instances.');
            }
            $prepared[] = $this->prepareExportRequest($request);
        }

        [$assets, $assetFiles] = $this->prepareAssets($prepared);
        foreach ($assetFiles as $assetFile) {
            $this->writeFile(
                $this->targetPath($targetDirectory, $assetFile['path']),
                $assetFile['contents'],
            );
        }

        $components = array_map(
            fn (array $export): array => $this->writeExportRequest($targetDirectory, $export, $assets),
            $prepared,
        );

        $manifest = 'manifest.json';
        $schema = 'manifest.schema.json';
        $this->writeJson($this->targetPath($targetDirectory, $schema), $this->manifestSchema());
        $paths = [...array_column($assetFiles, 'path'), $schema];
        foreach ($components as $component) {
            foreach (['html', 'preview', 'template', 'documentation'] as $field) {
                if (is_string($component[$field] ?? null)) {
                    $paths[] = $component[$field];
                }
            }
        }
        $portability = $this->bundlePortability($targetDirectory, $components, $assets, $paths);
        $this->writeJson($this->targetPath($targetDirectory, $manifest), [
            'schema' => $schema,
            'portability' => $portability,
            'components' => $components,
            'assets' => $assets,
        ]);

        return new ComponentExportResult($targetDirectory, $manifest, $schema, $components, $assets, portability: $portability);
    }

    /**
     * Export every discovered component through the explicit manifest-v2 profile path.
     *
     * @param array<string, ComponentPreviewRequest> $requestsByIdentifier
     */
    public function exportProfile(
        string $targetDirectory,
        ExportOptions $options,
        array $requestsByIdentifier = [],
    ): ComponentExportResult {
        $requests = [];
        foreach ($this->renderer->components() as $component) {
            $request = $requestsByIdentifier[$component->identifier] ?? new ComponentPreviewRequest($component->identifier);
            if (!$request instanceof ComponentPreviewRequest) {
                throw new InvalidArgumentException('Export request overrides must be ComponentPreviewRequest instances keyed by component identifier.');
            }
            if ($request->componentIdentifier !== $component->identifier) {
                throw new InvalidArgumentException(sprintf(
                    'Export request override for "%s" targets "%s".',
                    $component->identifier,
                    $request->componentIdentifier,
                ));
            }
            $requests[] = $request;
        }

        return $this->exportProfileRequests($targetDirectory, $options, $requests);
    }

    /**
     * @param list<ComponentPreviewRequest> $requests
     * @param list<ExportContribution> $contributions
     */
    public function exportProfileRequests(
        string $targetDirectory,
        ExportOptions $options,
        array $requests,
        array $contributions = [],
    ): ComponentExportResult {
        $this->assertCanRenderForExport();
        $target = $this->atomicTarget($targetDirectory);
        $staging = $this->createSiblingDirectory($target['parent'], '.' . $target['name'] . '.fractal-stage-');
        $backup = null;
        $promoted = false;

        try {
            $result = $this->writeProfileBundle($staging, $options, $requests, $contributions);
            $this->validateProfileBundle($staging);

            if (file_exists($target['path']) || is_link($target['path'])) {
                if (is_link($target['path']) || !is_dir($target['path'])) {
                    throw new RuntimeException('Static export targets must be directories and may not be symlinks.');
                }
                if ($this->directoryEntries($target['path']) !== [] && !$options->replaceExisting) {
                    throw new RuntimeException('Static export refuses to merge into a non-empty target without explicit replacement.');
                }
                if ($this->directoryEntries($target['path']) === []) {
                    if (!rmdir($target['path'])) {
                        throw new RuntimeException('Could not remove the empty static export target before promotion.');
                    }
                } else {
                    $backup = $this->uniqueSiblingPath($target['parent'], '.' . $target['name'] . '.fractal-backup-');
                    if (!rename($target['path'], $backup)) {
                        throw new RuntimeException('Could not preserve the existing static export target before replacement.');
                    }
                }
            }

            if (!rename($staging, $target['path'])) {
                if ($backup !== null && !file_exists($target['path'])) {
                    rename($backup, $target['path']);
                    $backup = null;
                }
                throw new RuntimeException('Could not atomically promote the validated static export bundle.');
            }
            $promoted = true;
            if ($backup !== null) {
                $this->removeTree($backup);
                $backup = null;
            }

            return new ComponentExportResult(
                targetDirectory: $target['path'],
                manifest: $result->manifest,
                schema: $result->schema,
                components: $result->components,
                assets: $result->assets,
                manifestVersion: 2,
                profile: $options->profile->value,
                bundleDigest: $result->bundleDigest,
                portability: $result->portability,
            );
        } catch (\Throwable $exception) {
            if (!$promoted && is_dir($staging)) {
                $this->removeTree($staging);
            }
            if ($backup !== null && !file_exists($target['path']) && is_dir($backup)) {
                rename($backup, $target['path']);
                $backup = null;
            }
            throw $exception;
        }
    }

    /**
     * @param list<ComponentPreviewRequest> $requests
     * @param list<ExportContribution> $contributions
     */
    private function writeProfileBundle(string $staging, ExportOptions $options, array $requests, array $contributions): ComponentExportResult
    {
        $seen = [];
        foreach ($requests as $request) {
            if (!$request instanceof ComponentPreviewRequest) {
                throw new InvalidArgumentException('Static component exports require ComponentPreviewRequest instances.');
            }
            if (isset($seen[$request->componentIdentifier])) {
                throw new InvalidArgumentException(sprintf(
                    'Manifest-v2 export received duplicate component request "%s".',
                    $request->componentIdentifier,
                ));
            }
            $seen[$request->componentIdentifier] = true;
        }

        $legacy = $this->exportRequests($staging, $requests);
        $this->removeRelativeFile($staging, $legacy->manifest);
        $this->removeRelativeFile($staging, $legacy->schema);

        $componentsByIdentifier = [];
        foreach ($this->renderer->components() as $component) {
            $componentsByIdentifier[$component->identifier] = $component;
        }

        $components = [];
        $contractDigests = [];
        foreach ($legacy->components as $componentExport) {
            $identifier = $componentExport['identifier'];
            $component = $componentsByIdentifier[$identifier] ?? null;
            if (!$component instanceof ComponentDefinition) {
                throw new RuntimeException('Manifest-v2 export lost a discovered component definition.');
            }

            $documentation = $componentExport['documentation'];
            $template = $componentExport['template'];
            if (!$options->profile->includesDocumentation() && is_string($documentation)) {
                $this->removeRelativeFile($staging, $documentation);
                $documentation = null;
            }
            if (!$options->profile->includesTemplates()) {
                $this->removeRelativeFile($staging, $template);
                $template = null;
            }

            $scenario = null;
            $policy = null;
            if ($options->profile->includesMetadata()) {
                $scenario = $this->copyDeclaredMetadata(
                    $staging,
                    $component->scenarioPath,
                    $component->relativeScenarioPath,
                    'metadata/scenarios',
                    'scenario',
                );
                $policy = $this->copyDeclaredMetadata(
                    $staging,
                    $component->slotPolicyPath,
                    $component->relativeSlotPolicyPath,
                    'metadata/policies',
                    'slot policy',
                );
            }

            $contractDigest = $this->digest($this->componentContract($component));
            $contractDigests[$identifier] = $contractDigest;
            $components[] = [
                'identifier' => $identifier,
                'displayName' => $componentExport['displayName'],
                'contractDigest' => $contractDigest,
                'html' => $componentExport['html'],
                'preview' => $componentExport['preview'],
                'documentation' => $documentation,
                'documentationLocale' => $componentExport['documentationLocale'],
                'template' => $template,
                'scenario' => $scenario,
                'policy' => $policy,
            ];
        }

        $schemaSource = dirname(__DIR__, 2) . '/contracts/' . self::SCHEMA_V2;
        $this->writeFile($this->targetPath($staging, self::SCHEMA_V2), $this->readFile($schemaSource, 'export manifest v2 schema'));
        $this->writeContributions($staging, $contributions);
        $this->pruneEmptyDirectories($staging);

        $capabilities = $this->renderer->capabilities()->toArray();
        $assets = $legacy->assets;
        $files = $this->profileFiles($staging);
        $portability = $this->bundlePortability($staging, $components, $assets, array_column($files, 'path'));
        $manifest = [
            'schemaVersion' => 2,
            'schema' => self::SCHEMA_V2,
            'profile' => $options->profile->value,
            'tool' => [
                'name' => 'dphillips/typo3-fractal',
                'version' => $options->toolVersion,
            ],
            'configurationDigest' => $options->configurationDigest,
            'backend' => [
                'id' => $this->renderer->backendId(),
                'capabilities' => $capabilities,
                'capabilityDigest' => $this->digest($capabilities),
            ],
            'portability' => $portability,
            'contractDigest' => $this->digest($contractDigests),
            'assetDigest' => $this->digest($assets),
            'components' => $components,
            'assets' => $assets,
            'files' => $files,
        ];
        $manifest['bundleDigest'] = $this->digest($manifest);
        $this->writeJson($this->targetPath($staging, self::MANIFEST_V2), $manifest);

        return new ComponentExportResult(
            targetDirectory: $staging,
            manifest: self::MANIFEST_V2,
            schema: self::SCHEMA_V2,
            components: $components,
            assets: $assets,
            manifestVersion: 2,
            profile: $options->profile->value,
            bundleDigest: $manifest['bundleDigest'],
            portability: $portability,
        );
    }

    /** @param list<ExportContribution> $contributions */
    private function writeContributions(string $staging, array $contributions): void
    {
        if (count($contributions) > self::MAX_CONTRIBUTIONS) {
            throw new RuntimeException('Static exports accept at most 32 export contributions.');
        }
        $files = [];
        $records = [];
        $totalBytes = 0;
        foreach ($contributions as $contribution) {
            if (!$contribution instanceof ExportContribution) {
                throw new InvalidArgumentException('Static exports require typed export contributions.');
            }
            $paths = [];
            foreach ($contribution->files as $file) {
                if (!$file instanceof ExportContributionFile) {
                    throw new InvalidArgumentException('Static export contribution files must use the declared file contract.');
                }
                $path = $file->relativePath;
                if (preg_match('~^[A-Za-z0-9][A-Za-z0-9._/-]{0,239}$~D', $path) !== 1
                    || str_contains($path, '//')
                    || str_ends_with($path, '/')
                    || $this->isReservedContributionPath($path)
                ) {
                    throw new RuntimeException('Static export contribution paths must be bounded relative paths outside generated bundle namespaces.');
                }
                foreach (array_keys($files) as $existing) {
                    if ($path === $existing || str_starts_with($path, $existing . '/') || str_starts_with($existing, $path . '/')) {
                        throw new RuntimeException('Static export contributions contain conflicting file paths.');
                    }
                }
                $bytes = strlen($file->contents);
                if ($bytes > self::MAX_CONTRIBUTION_FILE_BYTES) {
                    throw new RuntimeException('Static export contribution files may not exceed 1 MiB.');
                }
                $totalBytes += $bytes;
                if ($totalBytes > self::MAX_CONTRIBUTION_TOTAL_BYTES || count($files) >= self::MAX_CONTRIBUTION_FILES) {
                    throw new RuntimeException('Static export contributions exceed the bounded file or byte limit.');
                }
                $files[$path] = $file->contents;
                $paths[] = $path;
            }
            try {
                $metadata = json_encode($contribution->metadata, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new RuntimeException('Static export contribution metadata could not be encoded.', 0, $exception);
            }
            $totalBytes += strlen($metadata);
            if ($totalBytes > self::MAX_CONTRIBUTION_TOTAL_BYTES) {
                throw new RuntimeException('Static export contributions exceed the bounded file or byte limit.');
            }
            $records[] = [
                'files' => $paths,
                'metadata' => $contribution->metadata,
            ];
        }
        if ($records === []) {
            return;
        }

        foreach ($files as $path => $contents) {
            $target = $this->targetPath($staging, $path);
            if (file_exists($target) || is_link($target)) {
                throw new RuntimeException('Static export contribution paths may not replace generated bundle files.');
            }
            $this->writeFile($target, $contents);
        }
        $this->writeJson($this->targetPath($staging, self::CONTRIBUTIONS), [
            'schemaVersion' => 1,
            'contributions' => $records,
        ]);
    }

    private function isReservedContributionPath(string $path): bool
    {
        return in_array($path, [self::MANIFEST_V2, self::SCHEMA_V2, self::CONTRIBUTIONS], true)
            || preg_match('~^(?:components|assets|documentation|templates|metadata)(?:/|$)~', $path) === 1;
    }

    private function assertCanRenderForExport(): void
    {
        if (!$this->renderer->capabilities()->canRenderForExport) {
            throw new RuntimeException(sprintf(
                'Render backend "%s" cannot render export content.',
                $this->renderer->backendId(),
            ));
        }
    }

    /**
     * Read only the artifacts this export wrote and inventoried, including
     * profile-specific contributions. Never inspect pre-existing target files.
     *
     * @param list<array<string, mixed>> $components
     * @param list<array<string, mixed>> $assets
     * @param list<string> $paths
     * @return array{selfContained: bool, runtimeRequired: ?string, notice: string}
     */
    private function bundlePortability(string $directory, array $components, array $assets, array $paths): array
    {
        if (!$this->renderer->capabilities()->exportIsSelfContained) {
            return $this->portability([], [], $assets);
        }
        $documents = [];
        foreach ($components as $component) {
            $documents[$component['html']] = $this->readFile($this->targetPath($directory, $component['html']), 'rendered export document');
        }
        $files = [];
        foreach (array_unique($paths) as $path) {
            if (!isset($documents[$path])) {
                $files[] = ['path' => $path, 'contents' => $this->readFile($this->targetPath($directory, $path), 'inventoried export artifact')];
            }
        }

        return $this->portability($documents, $files, $assets);
    }

    /**
     * @param array<string, string> $documents
     * @param list<array{path: string, contents: string}> $files
     * @param list<array<string, mixed>> $assets
     * @return array{selfContained: bool, runtimeRequired: ?string, notice: string}
     */
    private function portability(array $documents, array $files, array $assets): array
    {
        $selfContained = $this->renderer->capabilities()->exportIsSelfContained;
        if ($selfContained && !(new ExportResourceAudit())->isSelfContained($documents, $files, $assets)) {
            return [
                'selfContained' => false,
                'runtimeRequired' => 'external-resources',
                'notice' => 'Some preview resources are external, missing or statically unresolved. Application services are not emulated.',
            ];
        }

        return [
            'selfContained' => $selfContained,
            'runtimeRequired' => $selfContained ? null : 'typo3',
            'notice' => $selfContained
                ? 'Declared and statically resolved preview resources are bundled for an HTTP document-root preview. Application services are not emulated.'
                : 'This snapshot contains non-portable TYPO3 dependencies and requires a compatible TYPO3 runtime.',
        ];
    }

    /**
     * @return array{
     *     identifier: string,
     *     displayName: string,
     *     html: string,
     *     preview: string,
     *     template: string,
     *     sourceTemplate: string,
     *     documentation: string|null,
     *     sourceDocumentation: string|null
     * }
     */
    private function prepareExportRequest(ComponentPreviewRequest $request): array
    {
        $model = $this->renderer->model($request);
        $this->assertSafeSourcePath($model->component->identifier, $model->component->relativeTemplatePath, 'template');
        $templatePath = $this->declaredSourcePath(
            $model->component->identifier,
            $model->component->templatePath,
            $model->component->relativeTemplatePath,
            'template',
        );

        $response = $this->renderer->render($request);
        foreach ($response->renderResult->diagnostics as $diagnostic) {
            if ($diagnostic->severity === RenderDiagnostic::SEVERITY_ERROR) {
                throw new RuntimeException('Static export stopped because a required preview asset is unavailable.');
            }
        }
        $renderedHtml = $this->withoutPreviewInstrumentation($response->html);
        $localizedDocumentation = $this->localizedDocumentation->resolve($model->component, $this->documentationLocale);
        $documentationContents = $localizedDocumentation->content;
        if ($localizedDocumentation->relativePath !== null) {
            $this->assertSafeSourcePath($model->component->identifier, $localizedDocumentation->relativePath, 'documentation');
        }

        return [
            'model' => $model,
            'response' => $response,
            'renderedHtml' => $renderedHtml,
            'templateContents' => $this->readFile($templatePath, 'component template'),
            'documentationContents' => $documentationContents,
            'relativeDocumentationPath' => $localizedDocumentation->relativePath,
            'documentationLocale' => $localizedDocumentation->toArray(),
        ];
    }

    /**
     * @param array{model: ComponentPreviewModel, response: ComponentPreviewResponse, renderedHtml: string, templateContents: string, documentationContents: string|null} $export
     * @param list<array<string, mixed>> $assets
     * @return array{
     *     identifier: string,
     *     displayName: string,
     *     html: string,
     *     preview: string,
     *     template: string,
     *     sourceTemplate: string,
     *     documentation: string|null,
     *     sourceDocumentation: string|null
     * }
     */
    private function writeExportRequest(string $targetDirectory, array $export, array $assets): array
    {
        $model = $export['model'];
        $response = $export['response'];
        $renderedHtml = $export['renderedHtml'];
        $componentDirectory = 'components/' . $this->safeIdentifierPath($model->component->identifier);
        $html = $componentDirectory . '/index.html';
        $preview = $componentDirectory . '/preview.json';
        $template = 'templates/' . $model->component->relativeTemplatePath;
        $documentation = null;
        if ($export['relativeDocumentationPath'] !== null && $export['documentationContents'] !== null) {
            $documentation = 'documentation/' . $export['relativeDocumentationPath'];
            $this->writeFile($this->targetPath($targetDirectory, $documentation), $export['documentationContents']);
        }

        $previewPayload = $response->toArray();
        $previewPayload['html'] = $renderedHtml;
        $previewPayload['assets'] = $assets;
        $this->writeFile($this->targetPath($targetDirectory, $html), $this->htmlDocument($model->component, $renderedHtml, $assets));
        $this->writeJson($this->targetPath($targetDirectory, $preview), $previewPayload);
        $this->writeFile($this->targetPath($targetDirectory, $template), $export['templateContents']);

        return [
            'identifier' => $model->component->identifier,
            'displayName' => $model->component->displayName,
            'html' => $html,
            'preview' => $preview,
            'template' => $template,
            'sourceTemplate' => $model->component->relativeTemplatePath,
            'documentation' => $documentation,
            'sourceDocumentation' => $export['relativeDocumentationPath'],
            'documentationLocale' => $export['documentationLocale'],
        ];
    }

    /**
     * @param list<array{model: ComponentPreviewModel, response: ComponentPreviewResponse, renderedHtml: string, templateContents: string, documentationContents: string|null}> $prepared
     * @return array{list<array<string, mixed>>, list<array{path: string, contents: string}>}
     */
    private function prepareAssets(array $prepared): array
    {
        $byId = [];
        foreach ($prepared as $export) {
            foreach ($export['response']->renderResult->assets as $asset) {
                $id = $asset['id'] ?? null;
                if (!is_string($id)) {
                    throw new RuntimeException('Static export received an invalid preview asset.');
                }
                if (isset($byId[$id]) && $byId[$id] !== $asset) {
                    throw new RuntimeException('Static export received conflicting preview assets.');
                }
                $byId[$id] = $asset;
            }
        }

        $assets = [];
        $files = [];
        foreach ($byId as $id => $asset) {
            $asset['outputPath'] = null;
            $asset['publicPath'] = null;
            $declared = $this->renderer->previewAssets()->byId($id);
            if ($declared?->localSource !== null) {
                $filename = basename($declared->localSource->relative);
                $outputPath = 'assets/' . $this->safeIdentifierPath($id) . '/' . $filename;
                $contents = $this->readFile($declared->localSource->absolute(), 'declared preview asset');
                $this->addAssetFile($files, $outputPath, $contents);
                $asset['outputPath'] = $outputPath;
                $publicPath = $this->publicAssetPath($declared->uri);
                if ($publicPath !== null) {
                    $this->addAssetFile($files, $publicPath, $contents);
                    $asset['publicPath'] = $publicPath;
                }
            }
            $assets[] = $asset;
        }

        ksort($files, SORT_STRING);
        foreach (array_keys($files) as $path) {
            $parent = dirname($path);
            while ($parent !== '.') {
                if (isset($files[$parent])) {
                    throw new RuntimeException('Static export received conflicting asset output paths.');
                }
                $parent = dirname($parent);
            }
        }

        return [$assets, array_values($files)];
    }

    /** @param array<string, array{path: string, contents: string}> $files */
    private function addAssetFile(array &$files, string $path, string $contents): void
    {
        if (isset($files[$path]) && $files[$path]['contents'] !== $contents) {
            throw new RuntimeException('Static export received conflicting asset output paths.');
        }
        $files[$path] = ['path' => $path, 'contents' => $contents];
    }

    private function publicAssetPath(?string $uri): ?string
    {
        if ($uri === null || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $uri) === 1) {
            return null;
        }
        $encoded = preg_split('/[?#]/', $uri, 2)[0];
        if (preg_match('/%(?![0-9a-f]{2})|%2f|%5c/i', $encoded) === 1) {
            throw new RuntimeException('Static export received an ambiguous public asset path.');
        }
        $path = ltrim(rawurldecode($encoded), '/');
        $segments = explode('/', $path);
        if ($path === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $path) === 1
            || array_intersect($segments, ['', '.', '..']) !== []
        ) {
            throw new RuntimeException('Static export received an unsafe public asset path.');
        }
        if (in_array($segments[0], ['components', 'documentation', 'templates', 'metadata',
            self::MANIFEST_V2, self::SCHEMA_V2, self::CONTRIBUTIONS, 'manifest.schema.json'], true)
        ) {
            throw new RuntimeException('Static export public assets may not overwrite bundle artifacts.');
        }

        return $path;
    }

    private function prepareTargetDirectory(string $targetDirectory): string
    {
        $targetDirectory = rtrim($targetDirectory, DIRECTORY_SEPARATOR);
        if (trim($targetDirectory) === '') {
            throw new InvalidArgumentException('Static export target directory must not be empty.');
        }
        if (is_link($targetDirectory)) {
            throw new RuntimeException('Static export targets may not be symlinks.');
        }

        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0777, true) && !is_dir($targetDirectory)) {
            throw new RuntimeException(sprintf('Could not create static export target directory "%s".', $targetDirectory));
        }

        $realPath = realpath($targetDirectory);
        if (!is_string($realPath)) {
            throw new RuntimeException(sprintf('Could not resolve static export target directory "%s".', $targetDirectory));
        }

        return $realPath;
    }

    private function assertSafeSourcePath(string $componentIdentifier, string $relativePath, string $sourceLabel): void
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        if (
            $relativePath === ''
            || str_starts_with($relativePath, '/')
            || str_contains($relativePath, '/../')
            || str_starts_with($relativePath, '../')
            || str_ends_with($relativePath, '/..')
        ) {
            throw new RuntimeException(sprintf(
                'Component "%s" has an unsafe %s export path.',
                $componentIdentifier,
                $sourceLabel,
            ));
        }
    }

    private function declaredSourcePath(
        string $componentIdentifier,
        string $sourcePath,
        string $relativePath,
        string $sourceLabel,
    ): string {
        $resolved = realpath($sourcePath);
        $normalizedRelative = str_replace('\\', '/', $relativePath);
        $normalizedResolved = is_string($resolved) ? str_replace(DIRECTORY_SEPARATOR, '/', $resolved) : '';
        if (!is_string($resolved)
            || !is_file($sourcePath)
            || is_link($sourcePath)
            || !str_ends_with('/' . ltrim($normalizedResolved, '/'), '/' . ltrim($normalizedRelative, '/'))
        ) {
            throw new RuntimeException(sprintf(
                'Component "%s" has an unavailable or unsafe declared %s source.',
                $componentIdentifier,
                $sourceLabel,
            ));
        }

        return $resolved;
    }

    private function safeIdentifierPath(string $identifier): string
    {
        $path = preg_replace('/[^A-Za-z0-9._-]+/', '-', $identifier);
        if (!is_string($path) || trim($path, '.-_') === '') {
            throw new RuntimeException(sprintf('Component "%s" cannot be mapped to a static export path.', $identifier));
        }

        return $path;
    }

    private function targetPath(string $targetDirectory, string $relativePath): string
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        if ($relativePath === '' || str_starts_with($relativePath, '/') || str_contains($relativePath, '/../') || str_starts_with($relativePath, '../')) {
            throw new RuntimeException(sprintf('Unsafe static export path "%s".', $relativePath));
        }

        return $targetDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }

    private function readFile(string $path, string $label): string
    {
        $contents = file_get_contents($path);
        if (!is_string($contents)) {
            throw new RuntimeException(sprintf('Could not read %s "%s".', $label, $path));
        }

        return $contents;
    }

    private function writeJson(string $path, mixed $payload): void
    {
        try {
            $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(sprintf('Could not encode static export JSON for "%s".', $path), 0, $exception);
        }

        $this->writeFile($path, $json . "\n");
    }

    private function writeFile(string $path, string $contents): void
    {
        $candidate = $path;
        while ($candidate !== dirname($candidate)) {
            if (is_link($candidate)) {
                throw new RuntimeException('Static export artifact paths may not contain symlinks.');
            }
            $candidate = dirname($candidate);
        }
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Could not create static export directory "%s".', $directory));
        }

        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException(sprintf('Could not write static export file "%s".', $path));
        }
    }

    /** @return array{path: string, parent: string, name: string} */
    private function atomicTarget(string $targetDirectory): array
    {
        $targetDirectory = rtrim($targetDirectory, DIRECTORY_SEPARATOR);
        if ($targetDirectory === '' || str_contains($targetDirectory, "\0")) {
            throw new InvalidArgumentException('Static export target directory must not be empty.');
        }
        $name = basename($targetDirectory);
        if ($name === '' || $name === '.' || $name === '..') {
            throw new InvalidArgumentException('Static export targets must name a child directory.');
        }
        $parentInput = dirname($targetDirectory);
        if (!is_dir($parentInput) && !mkdir($parentInput, 0777, true) && !is_dir($parentInput)) {
            throw new RuntimeException('Could not create the static export parent directory.');
        }
        $parent = realpath($parentInput);
        if (!is_string($parent) || is_link($parentInput)) {
            throw new RuntimeException('Static export parent directories must resolve without a symlink boundary.');
        }
        $path = $parent . DIRECTORY_SEPARATOR . $name;

        return ['path' => $path, 'parent' => $parent, 'name' => $name];
    }

    private function createSiblingDirectory(string $parent, string $prefix): string
    {
        for ($attempt = 0; $attempt < 32; $attempt++) {
            $path = $this->uniqueSiblingPath($parent, $prefix);
            if (@mkdir($path, 0700)) {
                return $path;
            }
        }

        throw new RuntimeException('Could not create a unique static export staging directory.');
    }

    private function uniqueSiblingPath(string $parent, string $prefix): string
    {
        return $parent . DIRECTORY_SEPARATOR . $prefix . bin2hex(random_bytes(12));
    }

    /** @return list<string> */
    private function directoryEntries(string $directory): array
    {
        $entries = scandir($directory);
        if (!is_array($entries)) {
            throw new RuntimeException('Could not inspect the static export target directory.');
        }

        return array_values(array_diff($entries, ['.', '..']));
    }

    private function removeRelativeFile(string $root, string $relativePath): void
    {
        $path = $this->targetPath($root, $relativePath);
        if (is_file($path) || is_link($path)) {
            if (!unlink($path)) {
                throw new RuntimeException('Could not remove an excluded staging artifact.');
            }
        }
    }

    private function copyDeclaredMetadata(
        string $staging,
        ?string $sourcePath,
        ?string $relativePath,
        string $outputRoot,
        string $label,
    ): ?string {
        if ($sourcePath === null || $relativePath === null) {
            return null;
        }
        $this->assertSafeSourcePath('declared', $relativePath, $label);
        $resolved = $this->declaredSourcePath('declared', $sourcePath, $relativePath, $label);
        $output = $outputRoot . '/' . str_replace('\\', '/', $relativePath);
        $this->writeFile($this->targetPath($staging, $output), $this->readFile($resolved, 'declared ' . $label));

        return $output;
    }

    /** @return array<string, mixed> */
    private function componentContract(ComponentDefinition $component): array
    {
        return [
            'identifier' => $component->identifier,
            'templateName' => $component->templateName,
            'arguments' => array_map(
                static fn ($argument): array => [
                    'name' => $argument->name,
                    'type' => $argument->type,
                    'optional' => $argument->optional,
                    'default' => $argument->default,
                    'description' => $argument->description,
                ],
                $component->arguments,
            ),
            'slots' => array_values($component->slots),
            'dependencies' => array_values($component->dependencies),
        ];
    }

    /** @return list<array{path: string, sha256: string, bytes: int, kind: string}> */
    private function profileFiles(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->isLink()) {
                continue;
            }
            $path = $file->getPathname();
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
            if ($relative === self::MANIFEST_V2) {
                continue;
            }
            $bytes = filesize($path);
            $hash = hash_file('sha256', $path);
            if (!is_int($bytes) || !is_string($hash)) {
                throw new RuntimeException('Could not digest a static export staging artifact.');
            }
            $files[] = [
                'path' => $relative,
                'sha256' => 'sha256:' . $hash,
                'bytes' => $bytes,
                'kind' => $this->fileKind($relative),
            ];
        }
        usort($files, static fn (array $left, array $right): int => strcmp($left['path'], $right['path']));

        return $files;
    }

    private function fileKind(string $path): string
    {
        return match (true) {
            $path === self::SCHEMA_V2 => 'schema',
            str_starts_with($path, 'components/') && str_ends_with($path, '/index.html') => 'rendered',
            str_starts_with($path, 'components/') => 'preview',
            str_starts_with($path, 'assets/') => 'asset',
            str_starts_with($path, 'documentation/') => 'documentation',
            str_starts_with($path, 'templates/') => 'template',
            str_starts_with($path, 'metadata/scenarios/') => 'scenario',
            str_starts_with($path, 'metadata/policies/') => 'policy',
            default => 'artifact',
        };
    }

    private function digest(mixed $value): string
    {
        try {
            $json = json_encode($this->canonicalize($value), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Could not compute a deterministic static export digest.', 0, $exception);
        }

        return 'sha256:' . hash('sha256', $json);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    private function validateProfileBundle(string $root): void
    {
        (new ExportBundleVerifier())->verify($root);
    }

    private function pruneEmptyDirectories(string $root): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if ($item instanceof SplFileInfo && $item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            }
        }
    }

    private function removeTree(string $root): void
    {
        if (is_link($root) || is_file($root)) {
            if (!unlink($root)) {
                throw new RuntimeException('Could not remove a static export recovery artifact.');
            }
            return;
        }
        if (!is_dir($root)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            $removed = $item->isDir() && !$item->isLink() ? rmdir($path) : unlink($path);
            if (!$removed) {
                throw new RuntimeException('Could not remove a static export recovery artifact.');
            }
        }
        if (!rmdir($root)) {
            throw new RuntimeException('Could not remove a static export recovery directory.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function manifestSchema(): array
    {
        $path = [
            'type' => 'string',
            'minLength' => 1,
            'pattern' => '^(?!/)(?!.*(?:^|/)\\.\\.(?:/|$)).+$',
        ];
        $nullablePath = [
            'anyOf' => [
                $path,
                ['type' => 'null'],
            ],
        ];

        return [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            '$id' => 'https://dphillips.local/schemas/static-export-manifest.schema.json',
            'title' => 'TYPO3 Fractal static export manifest',
            'type' => 'object',
            'required' => ['schema', 'components'],
            'additionalProperties' => true,
            'properties' => [
                'schema' => [
                    'type' => 'string',
                    'const' => 'manifest.schema.json',
                    'description' => 'Path to this JSON Schema file, relative to manifest.json.',
                ],
                'portability' => [
                    'type' => 'object',
                    'required' => ['selfContained', 'runtimeRequired', 'notice'],
                    'additionalProperties' => false,
                    'properties' => [
                        'selfContained' => ['type' => 'boolean'],
                        'runtimeRequired' => ['type' => ['string', 'null']],
                        'notice' => ['type' => 'string', 'minLength' => 1],
                    ],
                ],
                'components' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => [
                            'identifier',
                            'displayName',
                            'html',
                            'preview',
                            'template',
                            'sourceTemplate',
                            'documentation',
                            'sourceDocumentation',
                            'documentationLocale',
                        ],
                        'additionalProperties' => true,
                        'properties' => [
                            'identifier' => ['type' => 'string', 'minLength' => 1],
                            'displayName' => ['type' => 'string', 'minLength' => 1],
                            'html' => $path,
                            'preview' => $path,
                            'template' => $path,
                            'sourceTemplate' => $path,
                            'documentation' => $nullablePath,
                            'sourceDocumentation' => $nullablePath,
                            'documentationLocale' => [
                                'type' => 'object',
                                'required' => ['requested', 'effective', 'available', 'fallbackUsed', 'diagnostics'],
                                'additionalProperties' => false,
                                'properties' => [
                                    'requested' => ['type' => 'string'],
                                    'effective' => ['type' => 'string'],
                                    'available' => ['type' => 'array', 'items' => ['type' => 'string']],
                                    'fallbackUsed' => ['type' => 'boolean'],
                                    'diagnostics' => ['type' => 'array'],
                                ],
                            ],
                        ],
                    ],
                ],
                'assets' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['schemaVersion', 'id', 'type', 'uri', 'outputPath', 'provenance'],
                        'additionalProperties' => true,
                        'properties' => [
                            'schemaVersion' => ['type' => 'integer', 'const' => 1],
                            'id' => ['type' => 'string', 'minLength' => 1],
                            'type' => ['type' => 'string', 'minLength' => 1],
                            'uri' => [
                                'anyOf' => [
                                    ['type' => 'string', 'minLength' => 1],
                                    ['type' => 'null'],
                                ],
                            ],
                            'outputPath' => $nullablePath,
                            'provenance' => ['type' => ['object', 'null']],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $assets */
    private function htmlDocument(ComponentDefinition $component, string $html, array $assets): string
    {
        $title = htmlspecialchars($component->displayName . ' - TYPO3 Fractal', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $assetMarkup = PreviewAssetMarkup::head(
            $assets,
            $this->includeScripts,
            uriResolver: static function (array $asset): string {
                $outputPath = $asset['publicPath'] ?? $asset['outputPath'] ?? null;
                $uri = (string)($asset['uri'] ?? '');
                $parts = parse_url($uri);
                $suffix = is_array($parts)
                    ? (isset($parts['query']) ? '?' . $parts['query'] : '')
                        . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '')
                    : '';

                return is_string($outputPath)
                    ? '../../' . implode('/', array_map(rawurlencode(...), explode('/', $outputPath))) . $suffix
                    : $uri;
            },
        );

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
{$assetMarkup}</head>
<body>
{$html}
</body>
</html>

HTML;
    }

    private function withoutPreviewInstrumentation(string $html): string
    {
        return preg_replace('/<!--t3f-component-(?:start|end):[0-9a-f]+(?::i[0-9a-f]{64})?-->/', '', $html) ?? $html;
    }
}
