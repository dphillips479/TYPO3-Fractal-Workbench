<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Composer\InstalledVersions;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use Typo3Fractal\Adapter\AdapterApi;
use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\AssetRequest;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterBootstrap;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterPlan;
use Typo3Fractal\Asset\AssetResolver;
use Typo3Fractal\Asset\SimpleJsonManifestAssetProvider;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Component\ComponentDiscovery;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Component\LibraryRootInspector;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Configuration\ConfigurationSnapshotParser;
use Typo3Fractal\Configuration\ProjectConfigurationLoader;
use Typo3Fractal\Configuration\ProjectPath;
use Typo3Fractal\Configuration\PreviewSecurityConfiguration;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Configuration\StandaloneConfigurationResolution;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Preview\Document\InteractivePreviewDocumentStrategy;
use Typo3Fractal\Preview\Document\PreviewDocumentStrategyInterface;
use Typo3Fractal\Preview\Document\StaticPreviewDocumentStrategy;

final class ProjectCliService
{
    private const MAX_INSTALLED_JSON_BYTES = 8_388_608;
    private const MAX_MANIFEST_BYTES = 1_048_576;

    public function projectRoot(?string $candidate): string
    {
        $candidate ??= getcwd() ?: '.';
        $root = realpath($candidate);
        if ($root === false || !is_dir($root) || is_link($candidate)) {
            throw new UnifiedCliException('The project root must be an existing non-symlink directory.');
        }

        return $root;
    }

    public function configuration(string $projectRoot, string $configurationFile): EffectiveProjectConfiguration
    {
        return $this->configurationResolution($projectRoot, $configurationFile)->resolved->effective;
    }

    public function configurationResolution(
        string $projectRoot,
        string $configurationFile,
        ?string $snapshotFile = null,
        ?string $expectedSnapshotFingerprint = null,
    ): StandaloneConfigurationResolution {
        if ($snapshotFile === null) {
            $effective = (new ProjectConfigurationLoader())->load(
                $projectRoot,
                ['project' => $configurationFile],
                $projectRoot,
            );

            return new StandaloneConfigurationResolution(
                ResolvedFractalConfiguration::fromEffective($effective, 'standalone'),
            );
        }

        try {
            $snapshot = (new ConfigurationSnapshotParser())->parseFile($projectRoot, $snapshotFile);
            $effective = (new ProjectConfigurationLoader())->loadWithDataLayers(
                $projectRoot,
                ['snapshot' => $snapshot->configuration()],
                ['project' => $configurationFile],
            );
            $stale = $snapshot->isStaleAgainst($expectedSnapshotFingerprint);
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            throw new DiagnosticException([$this->diagnostic(
                'configuration.snapshot_invalid',
                DiagnosticSeverity::ERROR,
                'The explicitly selected TYPO3 Site snapshot is invalid.',
                'Export a fresh schema-v1 snapshot and reference it by a project-relative path.',
            )], $exception);
        }

        return new StandaloneConfigurationResolution(
            ResolvedFractalConfiguration::fromEffective(
                $effective,
                'standalone',
                $snapshot->sourceSite,
                sourceSnapshotFingerprint: $snapshot->settingsFingerprint,
                sourceSnapshotStale: $stale,
            ),
            $snapshot,
        );
    }

    public function adapterPlan(
        string $projectRoot,
        EffectiveProjectConfiguration $configuration,
    ): StandaloneAdapterPlan {
        $bootstrap = new StandaloneAdapterBootstrap();
        $installedJson = $projectRoot . '/vendor/composer/installed.json';
        if (file_exists($installedJson)) {
            $path = ProjectPath::file($projectRoot, 'vendor/composer/installed.json');
            $size = filesize($path->absolute());
            if (!is_int($size) || $size > self::MAX_INSTALLED_JSON_BYTES) {
                throw new DiagnosticException([$this->diagnostic(
                    'cli.installed_metadata_invalid',
                    DiagnosticSeverity::ERROR,
                    'Composer installed metadata exceeds the supported size.',
                    'Regenerate a bounded vendor/composer/installed.json with Composer.',
                )]);
            }
            if (!is_readable($path->absolute())) {
                throw new DiagnosticException([$this->diagnostic(
                    'cli.installed_metadata_unreadable',
                    DiagnosticSeverity::ERROR,
                    'Composer installed metadata could not be read.',
                    'Restore readable project-local Composer metadata.',
                )]);
            }
            $bootstrap->withComposerInstalledJson($path->absolute());
        }

        return $bootstrap->compile($configuration);
    }

    /**
     * @return array{components: int, libraries: array<string, int>, diagnostics: list<Diagnostic>}
     */
    public function validateWorkspace(EffectiveProjectConfiguration $configuration): array
    {
        $aliases = array_fill_keys(
            array_map(static fn ($library): string => $library->alias, $configuration->libraries),
            null,
        );
        $helperNamespaces = ComponentDiscovery::mergeHelperNamespaces(...array_values(array_map(static fn ($library): array => $library->namespaces, $configuration->libraries)));
        $discovery = new ComponentDiscovery(componentAliases: $aliases, helperNamespaces: $helperNamespaces);
        $diagnostics = [];
        $libraryCounts = [];
        $total = 0;
        foreach ($configuration->libraries as $library) {
            $descriptor = ComponentLibraryDescriptor::fromConfiguration($library);
            $definitions = [];
            foreach ($library->templatePaths as $templatePath) {
                try {
                    (new LibraryRootInspector())->assertSafe($templatePath->absolute(), $library->discoveryPolicy);
                } catch (DiagnosticException $exception) {
                    array_push($diagnostics, ...$exception->diagnostics());
                    continue 2;
                }
                $result = $discovery->discoverTolerantly($templatePath->absolute());
                array_push($definitions, ...$result->components);
                array_push($diagnostics, ...$result->diagnostics);
            }
            try {
                $collection = StandaloneComponentCollection::fromLibraryDefinitions($descriptor, $definitions);
                $count = count($collection->getAvailableComponents());
                $libraryCounts[$library->id] = $count;
                $total += $count;
            } catch (DiagnosticException $exception) {
                array_push($diagnostics, ...$exception->diagnostics());
            } catch (Throwable $exception) {
                $diagnostics[] = $this->diagnostic(
                    'cli.library_invalid',
                    DiagnosticSeverity::ERROR,
                    sprintf('Configured library "%s" could not be validated.', $library->id),
                    'Correct its roots, aliases, or component collisions.',
                );
            }
        }
        ksort($libraryCounts, SORT_STRING);

        return ['components' => $total, 'libraries' => $libraryCounts, 'diagnostics' => $diagnostics];
    }

    /**
     * @param list<string> $relativeManifests
     * @return array{manifests: list<array<string, mixed>>, diagnostics: list<Diagnostic>}
     */
    public function doctorManifests(string $projectRoot, array $relativeManifests): array
    {
        $manifests = [];
        $diagnostics = [];
        foreach ($relativeManifests as $relativeManifest) {
            try {
                $path = ProjectPath::file($projectRoot, $relativeManifest);
                $size = filesize($path->absolute());
                if (!is_int($size) || $size > self::MAX_MANIFEST_BYTES) {
                    throw new InvalidArgumentException('Manifest exceeds the one MiB limit.');
                }
                $contents = file_get_contents($path->absolute());
                if (!is_string($contents)) {
                    throw new InvalidArgumentException('Manifest is unreadable.');
                }
                $manifest = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($manifest) || array_is_list($manifest)
                    || ($manifest['schemaVersion'] ?? null) !== 1
                    || ($manifest['adapterApiVersion'] ?? null) !== AdapterApi::CURRENT
                    || !is_string($manifest['id'] ?? null)
                    || !is_array($manifest['doctor']['checks'] ?? null)
                ) {
                    throw new InvalidArgumentException('Manifest does not satisfy adapter doctor schema v1.');
                }
                if (!is_array($manifest['doctor'])
                    || !is_array($manifest['standalone'] ?? null)
                    || !is_array($manifest['typo3'] ?? null)
                ) {
                    throw new InvalidArgumentException('Manifest environment metadata must use mappings.');
                }
                CapabilitySet::assertId($manifest['id']);
                foreach ($manifest['doctor']['checks'] as $check) {
                    if (!is_string($check) || preg_match('/^[a-z][a-z0-9-]*$/D', $check) !== 1) {
                        throw new InvalidArgumentException('Manifest contains an invalid doctor check.');
                    }
                }
                $base = dirname($path->relative);
                $standaloneSupported = ($manifest['standalone']['supported'] ?? false) === true;
                $typo3Supported = ($manifest['typo3']['supported'] ?? false) === true;
                $composerMetadata = $manifest['standalone']['composerMetadata'] ?? null;
                $typo3Registration = $manifest['typo3']['registration'] ?? null;
                $factory = $manifest['standalone']['factory'] ?? null;
                if (($standaloneSupported && !is_string($composerMetadata))
                    || ($standaloneSupported && (!is_string($factory)
                        || preg_match('/^[A-Z_a-z][A-Za-z0-9_]*(?:\\\\[A-Z_a-z][A-Za-z0-9_]*)+$/D', $factory) !== 1))
                    || ($typo3Supported && !is_string($typo3Registration))
                ) {
                    throw new InvalidArgumentException('A supported environment requires its declared registration file.');
                }
                foreach ([
                    'composer' => $standaloneSupported ? $composerMetadata : null,
                    'typo3' => $typo3Supported ? $typo3Registration : null,
                ] as $fileKind => $declaredFile) {
                    if ($declaredFile === null) {
                        continue;
                    }
                    if (!is_string($declaredFile) || $declaredFile === '') {
                        throw new InvalidArgumentException('Manifest contains an invalid declared file.');
                    }
                    $declaredPath = ProjectPath::file(
                        $projectRoot,
                        ($base === '.' ? '' : $base . '/') . $declaredFile,
                    );
                    if ($fileKind === 'composer') {
                        $composerFragment = json_decode(
                            (string)file_get_contents($declaredPath->absolute()),
                            false,
                            32,
                            JSON_THROW_ON_ERROR,
                        );
                        if (!is_object($composerFragment)) {
                            throw new InvalidArgumentException('Composer adapter metadata must be a JSON object.');
                        }
                    } else {
                        $services = Yaml::parseFile($declaredPath->absolute());
                        if (!is_array($services) || !is_array($services['services'] ?? null)) {
                            throw new InvalidArgumentException('TYPO3 adapter registration must define services.');
                        }
                    }
                }
                if ($standaloneSupported && !class_exists($factory)) {
                    throw new InvalidArgumentException('The declared standalone factory is not autoloadable.');
                }
                $manifests[] = [
                    'source' => $path->relative,
                    'id' => $manifest['id'],
                    'kind' => is_string($manifest['kind'] ?? null) ? $manifest['kind'] : null,
                    'adapterApiVersion' => $manifest['adapterApiVersion'],
                    'checks' => array_values(array_filter(
                        $manifest['doctor']['checks'],
                        static fn (mixed $check): bool => is_string($check),
                    )),
                    'standaloneSupported' => ($manifest['standalone']['supported'] ?? false) === true,
                    'typo3Supported' => ($manifest['typo3']['supported'] ?? false) === true,
                ];
            } catch (JsonException|InvalidArgumentException $exception) {
                $diagnostics[] = $this->diagnostic(
                    'cli.adapter_manifest_invalid',
                    DiagnosticSeverity::ERROR,
                    'An adapter doctor manifest is invalid.',
                    'Regenerate a schema-v1 manifest with the make-adapter command.',
                );
            }
        }

        return ['manifests' => $manifests, 'diagnostics' => $diagnostics];
    }

    /** @return list<array{package: string, version: ?string, registration: string}> */
    public function adapterPackages(string $projectRoot, StandaloneAdapterPlan $plan): array
    {
        $projectVersions = $this->projectPackageVersions($projectRoot);
        $packages = [];
        foreach ($plan->registry->registrations as $registration) {
            $package = $registration->source->package;
            $packages[$package] = [
                'package' => $package,
                'version' => $projectVersions[$package]
                    ?? (InstalledVersions::isInstalled($package)
                        ? InstalledVersions::getPrettyVersion($package)
                        : null),
                'registration' => $registration->source->origin,
            ];
        }
        ksort($packages, SORT_STRING);

        return array_values($packages);
    }

    /** @return list<array{id: string, package: string, version: ?string, registration: string, enabled: bool}> */
    public function adapterCatalog(string $projectRoot, StandaloneAdapterPlan $plan): array
    {
        $installedJson = $projectRoot . '/vendor/composer/installed.json';
        if (!is_file($installedJson)) {
            return [];
        }
        try {
            $path = ProjectPath::file($projectRoot, 'vendor/composer/installed.json');
            $decoded = json_decode((string)file_get_contents($path->absolute()), true, 64, JSON_THROW_ON_ERROR);
            $records = is_array($decoded) && array_is_list($decoded)
                ? $decoded
                : (is_array($decoded) ? ($decoded['packages'] ?? []) : []);
            if (!is_array($records)) {
                return [];
            }
            $catalog = [];
            foreach ($records as $record) {
                if (!is_array($record) || !is_string($record['name'] ?? null)) {
                    continue;
                }
                $version = $record['pretty_version'] ?? $record['version'] ?? null;
                $adapters = $record['extra']['typo3-fractal']['adapters'] ?? [];
                if (!is_array($adapters)) {
                    continue;
                }
                foreach (array_keys($adapters) as $id) {
                    if (!is_string($id)) {
                        continue;
                    }
                    $catalog[$id] = [
                        'id' => $id,
                        'package' => $record['name'],
                        'version' => is_string($version) ? $version : null,
                        'registration' => 'composer',
                        'enabled' => in_array($id, $plan->enabledBundles, true),
                    ];
                }
            }
            ksort($catalog, SORT_STRING);

            return array_values($catalog);
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string, string> */
    private function projectPackageVersions(string $projectRoot): array
    {
        $installedJson = $projectRoot . '/vendor/composer/installed.json';
        if (!is_file($installedJson)) {
            return [];
        }
        try {
            $path = ProjectPath::file($projectRoot, 'vendor/composer/installed.json');
            $contents = file_get_contents($path->absolute());
            $decoded = is_string($contents)
                ? json_decode($contents, true, 64, JSON_THROW_ON_ERROR)
                : null;
            $packageRecords = is_array($decoded) && array_is_list($decoded)
                ? $decoded
                : (is_array($decoded) ? ($decoded['packages'] ?? []) : []);
            if (!is_array($packageRecords)) {
                return [];
            }
            $versions = [];
            foreach ($packageRecords as $packageRecord) {
                if (!is_array($packageRecord)
                    || !is_string($packageRecord['name'] ?? null)
                    || !is_string($packageRecord['pretty_version'] ?? $packageRecord['version'] ?? null)
                ) {
                    continue;
                }
                $versions[$packageRecord['name']] = $packageRecord['pretty_version'] ?? $packageRecord['version'];
            }

            return $versions;
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string, mixed> */
    public function versions(): array
    {
        return [
            'php' => PHP_VERSION,
            'fluid' => InstalledVersions::isInstalled('typo3fluid/fluid')
                ? InstalledVersions::getPrettyVersion('typo3fluid/fluid')
                : null,
            'typo3' => null,
            'adapterApi' => AdapterApi::CURRENT,
        ];
    }

    /**
     * @return array{available: bool, diagnostic: ?Diagnostic}
     */
    public function portAvailability(string $bind): array
    {
        $this->assertLoopbackBind($bind, true);
        $server = @stream_socket_server('tcp://' . $bind, $errorCode, $errorMessage);
        if (is_resource($server)) {
            fclose($server);

            return ['available' => true, 'diagnostic' => null];
        }

        return [
            'available' => false,
            'diagnostic' => $this->diagnostic(
                'cli.port_unavailable',
                DiagnosticSeverity::ERROR,
                'The requested loopback port is unavailable.',
                'Choose another loopback port or stop the process currently using it.',
            ),
        ];
    }

    public function assertLoopbackBind(string $bind, bool $allowZero = false): void
    {
        if (preg_match('/^(127\.0\.0\.1|localhost):([0-9]{1,5})$/D', $bind, $matches) !== 1) {
            throw new UnifiedCliException('Bind must use 127.0.0.1:<port> or localhost:<port>.');
        }
        $port = (int)$matches[2];
        if ($port < ($allowZero ? 0 : 1) || $port > 65535) {
            throw new UnifiedCliException('Bind port must be between 1 and 65535.');
        }
    }

    public function assertServeable(
        EffectiveProjectConfiguration $configuration,
        string $mode,
        bool $modeExplicit = true,
    ): void
    {
        if ($configuration->renderer !== 'standalone') {
            throw new DiagnosticException([$this->diagnostic(
                'cli.renderer_unavailable',
                DiagnosticSeverity::ERROR,
                'The selected renderer is unavailable in the Standalone server.',
                'Select the standalone renderer in project-local configuration or run the preview through TYPO3.',
            )]);
        }
        if (!in_array($mode, [PreviewSecurityConfiguration::STATIC, PreviewSecurityConfiguration::INTERACTIVE], true)) {
            throw new DiagnosticException([$this->diagnostic(
                'cli.preview_mode_invalid',
                DiagnosticSeverity::ERROR,
                'The selected preview mode is unsupported.',
                'Select static or interactive explicitly.',
            )]);
        }
        if ($mode !== $configuration->previewMode) {
            throw new DiagnosticException([$this->diagnostic(
                'cli.preview_mode_not_authorized',
                DiagnosticSeverity::ERROR,
                'The requested preview mode is not authorized by project configuration.',
                'Select the same explicit mode in trusted project configuration and on the command line.',
            )]);
        }
        $legacyStatic = $mode === PreviewSecurityConfiguration::STATIC
            && count($configuration->libraries) === 1
            && count(array_values($configuration->libraries)[0]->templatePaths) === 1
            && $configuration->assetManifests === [];
        if (!$modeExplicit && !$legacyStatic) {
            throw new DiagnosticException([$this->diagnostic(
                'cli.preview_mode_explicit_required',
                DiagnosticSeverity::ERROR,
                'This preview workspace requires an explicit mode selection.',
                'Pass --mode=static or --mode=interactive; discovered scripts never enable interactivity.',
            )]);
        }
        if ($mode === PreviewSecurityConfiguration::INTERACTIVE && !$modeExplicit) {
            throw new DiagnosticException([$this->diagnostic(
                'cli.interactive_mode_not_explicit',
                DiagnosticSeverity::ERROR,
                'Interactive preview was not selected explicitly.',
                'Authorize interactive mode in trusted configuration and pass --mode=interactive.',
            )]);
        }
    }

    /** @return list<array{id: string, alias: string, url: string, previewUrl: string}> */
    public function serveRoutes(EffectiveProjectConfiguration $configuration, ?string $origin = null): array
    {
        $routes = [];
        foreach ($configuration->libraries as $library) {
            $base = '/libraries/' . rawurlencode($library->id);
            $routes[] = [
                'id' => $library->id,
                'alias' => $library->alias,
                'url' => ($origin ?? '') . $base . '/',
                'previewUrl' => ($origin ?? '') . $base . '/preview',
            ];
        }

        return $routes;
    }

    public function previewAssets(
        string $projectRoot,
        EffectiveProjectConfiguration $configuration,
        StandaloneAdapterPlan $plan,
        string $mode,
    ): PreviewAssetCollection {
        $providers = [];
        foreach ($plan->registry->registrations as $registration) {
            if ($registration->adapter instanceof PreviewAssetProviderInterface) {
                $providers[] = $registration->adapter;
            }
        }
        foreach ($configuration->assetManifests as $manifest) {
            $providers[] = new SimpleJsonManifestAssetProvider(
                new AdapterDescriptor(
                    id: 'manifest.' . substr(hash('sha256', $manifest->relative), 0, 16),
                    kind: ProviderKind::ASSET,
                    priority: -1000,
                    multiple: true,
                ),
                $projectRoot,
                $manifest->relative,
                $configuration->viteBase,
                $configuration->assetEntryPrefixes,
            );
        }

        return (new AssetResolver($providers))->resolve(new AssetRequest(
            new AdapterContext('standalone', $plan->registry->capabilities),
            [],
            $mode === PreviewSecurityConfiguration::INTERACTIVE,
        ));
    }

    public function previewStrategy(string $mode, string $bind, ?string $publicOrigin = null, ?string $assetOrigin = null): PreviewDocumentStrategyInterface
    {
        $this->assertLoopbackBind($bind);
        $origin = $publicOrigin ?? 'http://' . $bind;
        if ($mode === PreviewSecurityConfiguration::INTERACTIVE) {
            return new InteractivePreviewDocumentStrategy(PreviewSecurityConfiguration::fromArray([
                'mode' => PreviewSecurityConfiguration::INTERACTIVE,
                'development' => true,
                'parentOrigin' => $origin,
                'interactiveOrigin' => $assetOrigin,
            ]));
        }

        return new StaticPreviewDocumentStrategy(PreviewSecurityConfiguration::fromArray([
            'mode' => PreviewSecurityConfiguration::STATIC,
            'parentOrigin' => $origin,
        ]));
    }

    private function diagnostic(
        string $code,
        string $severity,
        string $message,
        string $remediation,
    ): Diagnostic {
        return new Diagnostic(
            code: $code,
            severity: $severity,
            scope: 'cli',
            message: $message,
            remediation: $remediation,
        );
    }
}
