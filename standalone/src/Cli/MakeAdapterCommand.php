<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Closure;
use RuntimeException;
use Throwable;
use Typo3Fractal\Adapter\AdapterApi;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final class MakeAdapterCommand
{
    private const KINDS = ['project', 'asset', 'value'];
    private const PROVIDERS = ['library', 'asset', 'context', 'value', 'control', 'audit', 'export'];
    private const MAX_FILES = 12;
    private const MAX_TOTAL_BYTES = 262_144;

    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     * @param Closure(string, string): int|false|null $fileWriter
     */
    public function __construct(
        private mixed $stdout = null,
        private mixed $stderr = null,
        private readonly ?Closure $fileWriter = null,
    ) {
        $this->stdout ??= fopen('php://stdout', 'wb');
        $this->stderr ??= fopen('php://stderr', 'wb');
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        try {
            $options = $this->parseArguments(array_slice($argv, 1));
            if ($options['help']) {
                $this->write($this->stdout, $this->usage());

                return 0;
            }
            $targetMode = $options['targetExtension'] !== null;
            if ($targetMode) {
                foreach (['kind', 'namespace', 'package', 'output'] as $legacyOption) {
                    if ($options[$legacyOption] !== null) {
                        throw new AdapterScaffoldCliException('Existing-extension mode cannot be combined with new-package options.');
                    }
                }
                if ($options['typo3']) {
                    throw new AdapterScaffoldCliException('Existing-extension mode is always a TYPO3 target; omit "--typo3".');
                }
                $output = $this->required($options['targetExtension'], 'target extension');
                $plan = $this->extensionPlan(
                    $output,
                    $this->required($options['adapterId'], 'adapter ID'),
                    $this->required($options['providers'], 'provider list'),
                    $options['bundle'],
                );
                if ($options['write']) {
                    $this->writeIntoExtension($output, $plan['files'], $options['confirmOverwrite']);
                }
            } else {
                if ($options['providers'] !== null || $options['bundle'] || $options['confirmOverwrite']) {
                    throw new AdapterScaffoldCliException('Provider, bundle, and overwrite options require "--target-extension".');
                }
                $plan = $this->plan(
                    $this->required($options['kind'], 'adapter kind'),
                    $this->required($options['namespace'], 'PHP namespace'),
                    $this->required($options['adapterId'], 'adapter ID'),
                    $this->required($options['package'], 'Composer package'),
                    $options['typo3'],
                );
                $output = $this->required($options['output'], 'new output directory');
                $this->validateOutput($output);
                if ($options['write']) {
                    $this->writeAtomically($output, $plan['files']);
                }
            }

            $this->writeJson([
                'schemaVersion' => 1,
                'adapterApiVersion' => AdapterApi::CURRENT,
                'dryRun' => !$options['write'],
                'written' => $options['write'],
                'kind' => $plan['kind'],
                'adapterId' => $plan['adapterId'],
                'namespace' => $plan['namespace'],
                'package' => $plan['package'],
                'typo3Registration' => $plan['typo3Registration'],
                'targetMode' => $targetMode ? 'existing-typo3-extension' : 'new-directory',
                'providers' => $plan['providers'] ?? [],
                'bundle' => $plan['bundle'] ?? false,
                'doctorManifest' => 'typo3-fractal.adapter.json',
                'files' => array_map(
                    fn (string $path, string $contents): array => [
                        'path' => $path,
                        'status' => $targetMode && file_exists(rtrim($output, '/') . '/' . $path) ? 'replace' : 'create',
                        'beforeSha256' => $targetMode && is_file(rtrim($output, '/') . '/' . $path)
                            ? hash_file('sha256', rtrim($output, '/') . '/' . $path)
                            : null,
                        'sha256' => hash('sha256', $contents),
                        ...(!$options['write'] ? ['contents' => $contents] : []),
                    ],
                    array_keys($plan['files']),
                    array_values($plan['files']),
                ),
            ]);

            return 0;
        } catch (AdapterScaffoldCliException $exception) {
            $this->write(
                $this->stderr,
                PublicDiagnosticText::redact($exception->getMessage()) . "\n\n" . $this->usage(),
            );

            return 2;
        } catch (Throwable) {
            $this->write($this->stderr, "Adapter scaffold failed; no output was promoted.\n");

            return 1;
        }
    }

    /**
     * @param list<string> $arguments
     * @return array{
     *   kind: ?string,
     *   namespace: ?string,
     *   adapterId: ?string,
     *   package: ?string,
     *   output: ?string,
     *   typo3: bool,
     *   write: bool,
     *   dryRun: bool,
     *   targetExtension: ?string,
     *   providers: ?string,
     *   bundle: bool,
     *   confirmOverwrite: bool,
     *   help: bool
     * }
     */
    private function parseArguments(array $arguments): array
    {
        $options = [
            'kind' => null,
            'namespace' => null,
            'adapterId' => null,
            'package' => null,
            'output' => null,
            'typo3' => false,
            'write' => false,
            'dryRun' => false,
            'targetExtension' => null,
            'providers' => null,
            'bundle' => false,
            'confirmOverwrite' => false,
            'help' => false,
        ];
        for ($index = 0; $index < count($arguments); ++$index) {
            $argument = $arguments[$index];
            if ($argument === '--help' || $argument === '-h') {
                $options['help'] = true;
                continue;
            }
            if ($argument === '--typo3') {
                $options['typo3'] = true;
                continue;
            }
            if ($argument === '--write') {
                $options['write'] = true;
                continue;
            }
            if ($argument === '--dry-run') {
                $options['dryRun'] = true;
                continue;
            }
            if ($argument === '--bundle') {
                $options['bundle'] = true;
                continue;
            }
            if ($argument === '--confirm-overwrite') {
                $options['confirmOverwrite'] = true;
                continue;
            }
            [$name, $value] = $this->option($argument, $arguments, $index);
            $key = match ($name) {
                '--kind' => 'kind',
                '--namespace' => 'namespace',
                '--adapter-id' => 'adapterId',
                '--package' => 'package',
                '--output' => 'output',
                '--target-extension' => 'targetExtension',
                '--providers' => 'providers',
                default => throw new AdapterScaffoldCliException(sprintf('Unknown option "%s".', $name)),
            };
            if ($options[$key] !== null) {
                throw new AdapterScaffoldCliException(sprintf('Option "%s" may be provided only once.', $name));
            }
            $options[$key] = $value;
        }
        if ($options['write'] && $options['dryRun']) {
            throw new AdapterScaffoldCliException('Options "--write" and "--dry-run" cannot be combined.');
        }
        if ($options['confirmOverwrite'] && !$options['write']) {
            throw new AdapterScaffoldCliException('Option "--confirm-overwrite" requires "--write".');
        }

        return $options;
    }

    /** @param list<string> $arguments @return array{string, string} */
    private function option(string $argument, array $arguments, int &$index): array
    {
        if (!str_starts_with($argument, '--')) {
            throw new AdapterScaffoldCliException('Unexpected positional argument.');
        }
        if (str_contains($argument, '=')) {
            [$name, $value] = explode('=', $argument, 2);
        } else {
            $name = $argument;
            $value = $arguments[$index + 1] ?? null;
            if (!is_string($value) || str_starts_with($value, '--')) {
                throw new AdapterScaffoldCliException(sprintf('Option "%s" requires a value.', $name));
            }
            ++$index;
        }
        if ($value === '') {
            throw new AdapterScaffoldCliException(sprintf('Option "%s" requires a non-empty value.', $name));
        }

        return [$name, $value];
    }

    /**
     * @return array{
     *   kind: string,
     *   adapterId: string,
     *   namespace: string,
     *   package: string,
     *   typo3Registration: bool,
     *   files: array<string, string>
     * }
     */
    private function plan(
        string $kind,
        string $namespace,
        string $adapterId,
        string $package,
        bool $typo3,
    ): array {
        if (!in_array($kind, self::KINDS, true)) {
            throw new AdapterScaffoldCliException('Adapter kind must be project, asset, or value.');
        }
        $namespace = trim($namespace, '\\');
        if (strlen($namespace) > 200
            || preg_match('/^(?:[A-Z_a-z][A-Za-z0-9_]*\\\\)*[A-Z_a-z][A-Za-z0-9_]*$/D', $namespace) !== 1
        ) {
            throw new AdapterScaffoldCliException('The PHP namespace is invalid.');
        }
        if (strlen($adapterId) > 120 || strlen($package) > 191) {
            throw new AdapterScaffoldCliException('The adapter ID or Composer package is too long.');
        }
        try {
            CapabilitySet::assertId($adapterId);
            new AdapterRegistrationSource(
                AdapterRegistrationSource::COMPOSER,
                $package,
                'Generated adapter package',
            );
        } catch (Throwable $exception) {
            throw new AdapterScaffoldCliException('The adapter ID or Composer package is invalid.', 0, $exception);
        }
        if ($typo3 && $kind === 'project') {
            throw new AdapterScaffoldCliException(
                'TYPO3 registration applies to specialist asset/value providers; project facades are standalone composition helpers.',
            );
        }

        $base = $this->classBase($adapterId);
        $files = match ($kind) {
            'project' => $this->projectFiles($namespace, $base, $adapterId, $package),
            'asset' => $this->assetFiles($namespace, $base, $adapterId, $package, $typo3),
            'value' => $this->valueFiles($namespace, $base, $adapterId, $package, $typo3),
        };
        if (count($files) > self::MAX_FILES || array_sum(array_map(strlen(...), $files)) > self::MAX_TOTAL_BYTES) {
            throw new RuntimeException('Generated adapter scaffold exceeds its fixed output bounds.');
        }

        return [
            'kind' => $kind,
            'adapterId' => $adapterId,
            'namespace' => $namespace,
            'package' => $package,
            'typo3Registration' => $typo3,
            'files' => $files,
        ];
    }

    /**
     * @return array{
     *   kind: string, adapterId: string, namespace: string, package: string,
     *   typo3Registration: bool, providers: list<string>, bundle: bool,
     *   files: array<string, string>
     * }
     */
    private function extensionPlan(string $target, string $adapterId, string $providerOption, bool $bundle): array
    {
        $root = realpath($target);
        if ($root === false || !is_dir($root) || is_link($target)) {
            throw new AdapterScaffoldCliException('The target extension must be an existing non-symlink directory.');
        }
        $composerPath = $root . '/composer.json';
        if (!is_file($composerPath) || is_link($composerPath) || filesize($composerPath) > 1_048_576) {
            throw new AdapterScaffoldCliException('The target extension must contain a bounded regular composer.json.');
        }
        try {
            $composer = json_decode((string)file_get_contents($composerPath), true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new AdapterScaffoldCliException('The target extension composer.json is invalid.', previous: $exception);
        }
        if (!is_array($composer) || array_is_list($composer)
            || ($composer['type'] ?? null) !== 'typo3-cms-extension'
            || !is_array($composer['require'] ?? null)
            || !isset($composer['require']['dphillips/typo3-fractal-typo3'])
        ) {
            throw new AdapterScaffoldCliException('The target must be a TYPO3 extension requiring dphillips/typo3-fractal-typo3.');
        }
        $package = $composer['name'] ?? null;
        $psr4 = $composer['autoload']['psr-4'] ?? null;
        if (!is_string($package) || !is_array($psr4) || $psr4 === [] || array_is_list($psr4)) {
            throw new AdapterScaffoldCliException('The target package name or PSR-4 mapping is unavailable.');
        }
        try {
            new AdapterRegistrationSource(AdapterRegistrationSource::TYPO3_DI, $package, 'Generated TYPO3 extension adapter');
            CapabilitySet::assertId($adapterId);
        } catch (Throwable $exception) {
            throw new AdapterScaffoldCliException('The adapter ID or detected Composer package is invalid.', previous: $exception);
        }

        $mappings = [];
        foreach ($psr4 as $namespace => $path) {
            if (!is_string($namespace) || !is_string($path) || !str_ends_with($namespace, '\\')) {
                continue;
            }
            $relative = trim(str_replace('\\', '/', $path), '/');
            if ($relative === '' || in_array('..', explode('/', $relative), true)) {
                continue;
            }
            $candidate = $root . '/' . $relative;
            $existingParent = $candidate;
            while (!file_exists($existingParent) && dirname($existingParent) !== $existingParent) {
                $existingParent = dirname($existingParent);
            }
            $resolvedParent = realpath($existingParent);
            if ($resolvedParent === false || ($resolvedParent !== $root && !str_starts_with($resolvedParent, $root . '/'))) {
                continue;
            }
            $mappings[] = ['namespace' => rtrim($namespace, '\\'), 'path' => $relative];
        }
        if (count($mappings) !== 1) {
            throw new AdapterScaffoldCliException('Existing-extension mode requires exactly one confined PSR-4 source mapping.');
        }
        $namespace = $mappings[0]['namespace'];
        $sourcePath = $mappings[0]['path'];
        $providers = array_values(array_filter(array_map('trim', explode(',', $providerOption)), static fn (string $kind): bool => $kind !== ''));
        if ($providers === [] || count($providers) !== count(array_unique($providers))
            || array_diff($providers, self::PROVIDERS) !== []
        ) {
            throw new AdapterScaffoldCliException('Providers must be a unique comma-separated subset of library,asset,context,value,control,audit,export.');
        }
        sort($providers, SORT_STRING);
        $base = $this->classBase($adapterId);
        $classes = [];
        $files = [];
        foreach ($providers as $kind) {
            $class = $base . ucfirst($kind) . 'Provider';
            $providerId = $adapterId . '.' . $kind;
            $classes[$kind] = $class;
            $files[$sourcePath . '/Fractal/' . $class . '.php'] = $this->extensionProviderSource(
                $namespace . '\\Fractal',
                $class,
                $providerId,
                $kind,
                $package,
                !$bundle,
            ) . "\n";
        }
        if ($bundle) {
            $bundleClass = $base . 'AdapterBundle';
            $files[$sourcePath . '/Fractal/' . $bundleClass . '.php'] = $this->extensionBundleSource(
                $namespace . '\\Fractal',
                $bundleClass,
                $adapterId,
                $package,
                $classes,
            ) . "\n";
        }
        $testClass = $base . 'AdapterContractTest';
        $files['Tests/Fractal/' . $testClass . '.php'] = $this->extensionContractTest(
            $namespace,
            $testClass,
            $classes,
            $bundle ? $base . 'AdapterBundle' : null,
        ) . "\n";
        $manifest = [
            'schemaVersion' => 1,
            'adapterApiVersion' => AdapterApi::CURRENT,
            'id' => $adapterId,
            'kind' => $bundle ? 'bundle' : 'providers',
            'package' => $package,
            'providers' => array_map(
                static fn (string $kind): array => ['kind' => $kind, 'id' => $adapterId . '.' . $kind],
                $providers,
            ),
            'standalone' => ['supported' => false, 'factory' => null, 'composerMetadata' => null],
            'typo3' => ['supported' => true, 'registration' => $bundle ? 'attribute:adapter_bundle' : 'attribute:adapter'],
            'compatibility' => [
                'php' => '^8.2',
                'adapterApi' => AdapterApi::CURRENT,
                'typo3' => ['13.4', '14.x'],
                'classic' => 'Composer mode and an autoconfigured private service are required.',
            ],
            'doctor' => ['checks' => [
                'composer-autoload', 'adapter-api-version', 'descriptor-contract',
                'deterministic-output', 'filesystem-boundary', 'diagnostic-redaction',
                'typo3-private-service-tag',
            ]],
        ];
        $files['typo3-fractal.adapter.json'] = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
        $files['Documentation/Fractal/' . $base . '.md'] = sprintf(
            "# %s adapter integration\n\nGenerated for `%s` with provider kinds `%s`%s. Classes use private TYPO3 autoconfiguration attributes and public Fractal API v1 contracts. Review the complete `make-adapter` dry-run before writing, then run the generated PHPUnit contract.\n",
            $base,
            $adapterId,
            implode('`, `', $providers),
            $bundle ? ' in one adapter bundle' : '',
        );
        ksort($files, SORT_STRING);
        if (count($files) > self::MAX_FILES || array_sum(array_map(strlen(...), $files)) > self::MAX_TOTAL_BYTES) {
            throw new RuntimeException('Generated extension scaffold exceeds its fixed output bounds.');
        }

        return [
            'kind' => $bundle ? 'bundle' : 'providers',
            'adapterId' => $adapterId,
            'namespace' => $namespace,
            'package' => $package,
            'typo3Registration' => true,
            'providers' => $providers,
            'bundle' => $bundle,
            'files' => $files,
        ];
    }

    private function extensionProviderSource(
        string $namespace,
        string $class,
        string $adapterId,
        string $kind,
        string $package,
        bool $tagged,
    ): string {
        [$imports, $methods] = match ($kind) {
            'library' => [
                "use Typo3Fractal\\Adapter\\Provider\\AdapterContext;\nuse Typo3Fractal\\Adapter\\Provider\\ComponentLibraryProviderInterface;",
                "    public function libraries(AdapterContext \$context): iterable\n    {\n        return [];\n    }",
            ],
            'asset' => [
                "use Typo3Fractal\\Adapter\\Provider\\AssetRequest;\nuse Typo3Fractal\\Adapter\\Provider\\PreviewAssetCollection;\nuse Typo3Fractal\\Adapter\\Provider\\PreviewAssetProviderInterface;",
                "    public function supports(AssetRequest \$request): bool\n    {\n        return false;\n    }\n\n    public function assets(AssetRequest \$request): PreviewAssetCollection\n    {\n        return new PreviewAssetCollection([]);\n    }",
            ],
            'context' => [
                "use Typo3Fractal\\Adapter\\Provider\\PreviewContextContribution;\nuse Typo3Fractal\\Adapter\\Provider\\PreviewContextProviderInterface;\nuse Typo3Fractal\\Adapter\\Provider\\PreviewContextRequest;",
                "    public function provide(PreviewContextRequest \$request): PreviewContextContribution\n    {\n        return new PreviewContextContribution('{$adapterId}');\n    }",
            ],
            'value' => [
                "use Typo3Fractal\\Adapter\\Provider\\PreviewValueProviderDescriptor;\nuse Typo3Fractal\\Adapter\\Provider\\PreviewValueProviderInterface;\nuse Typo3Fractal\\Adapter\\Provider\\PreviewValueRequest;\nuse Typo3Fractal\\Adapter\\Provider\\PreviewValueResult;",
                "    public function descriptor(): PreviewValueProviderDescriptor\n    {\n        return new PreviewValueProviderDescriptor('{$adapterId}', 'mixed', cache: 'none', persistable: false);\n    }\n\n    public function values(PreviewValueRequest \$request): PreviewValueResult\n    {\n        return new PreviewValueResult([]);\n    }",
            ],
            'control' => [
                "use Typo3Fractal\\Adapter\\Provider\\AdapterContext;\nuse Typo3Fractal\\Adapter\\Provider\\ControlDescriptor;\nuse Typo3Fractal\\Adapter\\Provider\\InspectorControlProviderInterface;\nuse Typo3Fractal\\Component\\ComponentArgument;",
                "    public function control(ComponentArgument \$argument, AdapterContext \$context): ?ControlDescriptor\n    {\n        return null;\n    }",
            ],
            'audit' => [
                "use Typo3Fractal\\Adapter\\Provider\\AuditDescriptor;\nuse Typo3Fractal\\Adapter\\Provider\\AuditRequest;\nuse Typo3Fractal\\Adapter\\Provider\\AuditResult;\nuse Typo3Fractal\\Adapter\\Provider\\ScenarioAuditAdapterInterface;",
                "    public function descriptor(): AuditDescriptor\n    {\n        return new AuditDescriptor('{$adapterId}', 'Generated audit adapter');\n    }\n\n    public function audit(AuditRequest \$request): AuditResult\n    {\n        return new AuditResult('unavailable');\n    }",
            ],
            'export' => [
                "use Typo3Fractal\\Adapter\\Provider\\ExportContribution;\nuse Typo3Fractal\\Adapter\\Provider\\ExportContributionProviderInterface;\nuse Typo3Fractal\\Adapter\\Provider\\ExportRequest;",
                "    public function contribute(ExportRequest \$request): ExportContribution\n    {\n        return new ExportContribution();\n    }",
            ],
        };
        $interface = match ($kind) {
            'library' => 'ComponentLibraryProviderInterface',
            'asset' => 'PreviewAssetProviderInterface',
            'context' => 'PreviewContextProviderInterface',
            'value' => 'PreviewValueProviderInterface',
            'control' => 'InspectorControlProviderInterface',
            'audit' => 'ScenarioAuditAdapterInterface',
            'export' => 'ExportContributionProviderInterface',
        };
        $tagImport = $tagged ? "use DPhillips\\Typo3Fractal\\DependencyInjection\\AsTypo3FractalAdapter;\n" : '';
        $attribute = $tagged
            ? sprintf("#[AsTypo3FractalAdapter(package: '%s', label: 'Generated %s provider')]\n", $package, $kind)
            : '';

        return $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

{{ tagImport }}use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\AdapterMetadata;
use Typo3Fractal\Adapter\Provider\ProviderKind;
{{ imports }}

{{ attribute }}final readonly class {{ class }} implements {{ interface }}
{
    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: '{{ adapterId }}',
            kind: ProviderKind::{{ kindConstant }},
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
            cache: AdapterDescriptor::CACHE_NONE,
            metadata: new AdapterMetadata(
                label: 'Generated {{ kind }} provider',
                description: 'Generated no-op {{ kind }} provider ready for project-specific behavior.',
                packageVersion: '1.2.0',
                trust: 'typo3',
            ),
        );
    }

{{ methods }}
}
PHP, [
            'namespace' => $namespace,
            'tagImport' => $tagImport,
            'imports' => $imports,
            'attribute' => $attribute,
            'class' => $class,
            'interface' => $interface,
            'adapterId' => $adapterId,
            'kindConstant' => strtoupper($kind),
            'kind' => $kind,
            'methods' => $methods,
        ]);
    }

    /** @param array<string, string> $classes */
    private function extensionBundleSource(
        string $namespace,
        string $class,
        string $adapterId,
        string $package,
        array $classes,
    ): string {
        $registrations = [];
        foreach ($classes as $kind => $providerClass) {
            $method = match ($kind) {
                'library' => 'addLibraryProvider',
                'asset' => 'addAssetProvider',
                'context' => 'addContextProvider',
                'value' => 'addValueProvider',
                'control' => 'addControlProvider',
                'audit' => 'addAuditAdapter',
                'export' => 'addExportProvider',
            };
            $registrations[] = sprintf('        $project->%s(new %s());', $method, $providerClass);
        }

        return $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use DPhillips\Typo3Fractal\DependencyInjection\AsTypo3FractalAdapterBundle;
use Typo3Fractal\Adapter\AdapterBundleMetadata;
use Typo3Fractal\Adapter\AdapterMetadata;
use Typo3Fractal\Adapter\FractalAdapterBundleInterface;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;

#[AsTypo3FractalAdapterBundle(package: '{{ package }}', label: 'Generated adapter bundle')]
final readonly class {{ class }} implements FractalAdapterBundleInterface
{
    public function metadata(): AdapterBundleMetadata
    {
        return new AdapterBundleMetadata(
            '{{ adapterId }}',
            new AdapterMetadata(
                'Generated adapter bundle',
                'Generated bundle of explicitly selected TYPO3 providers.',
                '1.2.0',
                trust: 'typo3',
            ),
        );
    }

    public function configure(ProjectAdapterBuilder $project): void
    {
{{ registrations }}
    }
}
PHP, [
            'namespace' => $namespace,
            'package' => $package,
            'class' => $class,
            'adapterId' => $adapterId,
            'registrations' => implode("\n", $registrations),
        ]);
    }

    /** @param array<string, string> $classes */
    private function extensionContractTest(string $namespace, string $testClass, array $classes, ?string $bundleClass): string
    {
        $imports = [];
        $tests = [];
        foreach ($classes as $kind => $class) {
            $imports[] = sprintf('use %s\\Fractal\\%s;', $namespace, $class);
            $tests[] = sprintf(
                "    public function test%sProviderContract(): void\n    {\n        \$this->assertAdapterDescriptorContract(new %s());\n    }",
                ucfirst($kind),
                $class,
            );
        }
        $bundleImport = '';
        $bundleTrait = '';
        if ($bundleClass !== null) {
            $bundleImport = sprintf("use %s\\Fractal\\%s;\n", $namespace, $bundleClass);
            $bundleTrait = "    use AdapterBundleTestTrait;\n";
            $tests[] = sprintf(
                "    public function testBundleContract(): void\n    {\n        \$this->assertAdapterBundleContract(new %s());\n    }",
                $bundleClass,
            );
        }

        return $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }}\Tests\Fractal;

use PHPUnit\Framework\TestCase;
{{ imports }}
{{ bundleImport }}use Typo3Fractal\Adapter\TestKit\AdapterBundleTestTrait;
use Typo3Fractal\Adapter\TestKit\AdapterDescriptorTestTrait;

final class {{ testClass }} extends TestCase
{
    use AdapterDescriptorTestTrait;
{{ bundleTrait }}
{{ tests }}
}
PHP, [
            'namespace' => $namespace,
            'imports' => implode("\n", $imports),
            'bundleImport' => $bundleImport,
            'testClass' => $testClass,
            'bundleTrait' => $bundleTrait,
            'tests' => implode("\n\n", $tests),
        ]);
    }

    /** @return array<string, string> */
    private function projectFiles(string $namespace, string $base, string $adapterId, string $package): array
    {
        $adapterClass = $base . 'ProjectAdapter';
        $factoryClass = $base . 'StandaloneAdapterFactory';
        $adapter = $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Typo3Fractal\Adapter\FractalProjectAdapterInterface;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;

final readonly class {{ adapterClass }} implements FractalProjectAdapterInterface
{
    public function configure(ProjectAdapterBuilder $project): void
    {
        // Register typed library, asset, context, value, control, audit, or export providers here.
    }
}
PHP, compact('namespace', 'adapterClass'));
        $factory = $this->projectFactory($namespace, $adapterClass, $factoryClass);
        $test = $this->projectTest($namespace, $adapterClass);

        return $this->commonFiles(
            $namespace,
            $adapterId,
            $package,
            'project',
            $factoryClass,
            false,
            [
                'src/Fractal/' . $adapterClass . '.php' => $adapter . "\n",
                'src/Fractal/' . $factoryClass . '.php' => $factory . "\n",
                'tests/Fractal/' . $adapterClass . 'Test.php' => $test . "\n",
            ],
        );
    }

    /** @return array<string, string> */
    private function assetFiles(
        string $namespace,
        string $base,
        string $adapterId,
        string $package,
        bool $typo3,
    ): array {
        $providerClass = $base . 'AssetProvider';
        $factoryClass = $base . 'StandaloneAdapterFactory';
        $provider = $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AssetRequest;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;
use Typo3Fractal\Adapter\Provider\ProviderKind;

final readonly class {{ providerClass }} implements PreviewAssetProviderInterface
{
    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: '{{ adapterId }}',
            kind: ProviderKind::ASSET,
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
        );
    }

    public function supports(AssetRequest $request): bool
    {
        return false;
    }

    public function assets(AssetRequest $request): PreviewAssetCollection
    {
        return new PreviewAssetCollection([]);
    }
}
PHP, compact('namespace', 'providerClass', 'adapterId'));
        $factory = $this->providerFactory($namespace, $providerClass, $factoryClass);
        $test = $this->providerTest($namespace, $providerClass, $factoryClass);

        return $this->commonFiles(
            $namespace,
            $adapterId,
            $package,
            'asset',
            $factoryClass,
            $typo3,
            [
                'src/Fractal/' . $providerClass . '.php' => $provider . "\n",
                'src/Fractal/' . $factoryClass . '.php' => $factory . "\n",
                'tests/Fractal/' . $providerClass . 'Test.php' => $test . "\n",
                ...($typo3 ? ['Configuration/Typo3Fractal/Services.yaml' => $this->typo3Service($namespace, $providerClass)] : []),
            ],
        );
    }

    /** @return array<string, string> */
    private function valueFiles(
        string $namespace,
        string $base,
        string $adapterId,
        string $package,
        bool $typo3,
    ): array {
        $providerClass = $base . 'ValueProvider';
        $factoryClass = $base . 'StandaloneAdapterFactory';
        $provider = $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Adapter\Provider\PreviewValueResult;
use Typo3Fractal\Adapter\Provider\ProviderKind;

final readonly class {{ providerClass }} implements PreviewValueProviderInterface
{
    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: '{{ adapterId }}',
            kind: ProviderKind::VALUE,
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
            cache: AdapterDescriptor::CACHE_NONE,
        );
    }

    public function descriptor(): PreviewValueProviderDescriptor
    {
        return new PreviewValueProviderDescriptor(
            id: '{{ adapterId }}',
            outputType: 'mixed',
            cache: 'none',
            persistable: false,
        );
    }

    public function values(PreviewValueRequest $request): PreviewValueResult
    {
        return new PreviewValueResult([]);
    }
}
PHP, compact('namespace', 'providerClass', 'adapterId'));
        $factory = $this->providerFactory($namespace, $providerClass, $factoryClass);
        $test = $this->providerTest($namespace, $providerClass, $factoryClass);

        return $this->commonFiles(
            $namespace,
            $adapterId,
            $package,
            'value',
            $factoryClass,
            $typo3,
            [
                'src/Fractal/' . $providerClass . '.php' => $provider . "\n",
                'src/Fractal/' . $factoryClass . '.php' => $factory . "\n",
                'tests/Fractal/' . $providerClass . 'Test.php' => $test . "\n",
                ...($typo3 ? ['Configuration/Typo3Fractal/Services.yaml' => $this->typo3Service($namespace, $providerClass)] : []),
            ],
        );
    }

    /** @param array<string, string> $kindFiles @return array<string, string> */
    private function commonFiles(
        string $namespace,
        string $adapterId,
        string $package,
        string $kind,
        string $factoryClass,
        bool $typo3,
        array $kindFiles,
    ): array {
        $factoryFqcn = $namespace . '\\' . $factoryClass;
        $composer = [
            'autoload' => ['psr-4' => [$namespace . '\\' => 'src/Fractal/']],
            'autoload-dev' => ['psr-4' => [$namespace . '\\Tests\\' => 'tests/Fractal/']],
            'extra' => ['typo3-fractal' => ['adapters' => [$adapterId => $factoryFqcn]]],
        ];
        $manifest = [
            'schemaVersion' => 1,
            'adapterApiVersion' => AdapterApi::CURRENT,
            'id' => $adapterId,
            'kind' => $kind,
            'package' => $package,
            'standalone' => [
                'supported' => true,
                'factory' => $factoryFqcn,
                'composerMetadata' => 'composer.typo3-fractal.json',
            ],
            'typo3' => [
                'supported' => $typo3,
                'registration' => $typo3 ? 'Configuration/Typo3Fractal/Services.yaml' : null,
            ],
            'compatibility' => [
                'php' => '^8.2',
                'adapterApi' => 1,
                'typo3' => $typo3 ? ['13.4', '14.x'] : [],
                'classic' => 'Shared contracts are prepared; Composer metadata discovery is unavailable.',
            ],
            'doctor' => [
                'checks' => [
                    'composer-autoload',
                    'adapter-api-version',
                    $kind === 'project' ? 'project-plan-contract' : 'descriptor-contract',
                    'standalone-factory',
                    ...($typo3 ? ['typo3-private-service-tag'] : []),
                ],
            ],
        ];
        $readme = $this->readme($kind, $adapterId, $package, $typo3);
        $files = [
            ...$kindFiles,
            'composer.typo3-fractal.json' => json_encode(
                $composer,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ) . "\n",
            'typo3-fractal.adapter.json' => json_encode(
                $manifest,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ) . "\n",
            'README.md' => $readme,
        ];
        ksort($files, SORT_STRING);

        return $files;
    }

    private function projectFactory(string $namespace, string $adapterClass, string $factoryClass): string
    {
        return $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;
use Typo3Fractal\Adapter\Provider\ProjectAdapterPlan;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterFactoryInterface;

final readonly class {{ factoryClass }} implements StandaloneAdapterFactoryInterface
{
    public function create(AdapterRegistrationSource $source): ProjectAdapterPlan
    {
        return ProjectAdapterBuilder::fromAdapter(new {{ adapterClass }}(), $source);
    }
}
PHP, compact('namespace', 'adapterClass', 'factoryClass'));
    }

    private function providerFactory(string $namespace, string $providerClass, string $factoryClass): string
    {
        return $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\Provider\ProjectAdapterPlan;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterFactoryInterface;

final readonly class {{ factoryClass }} implements StandaloneAdapterFactoryInterface
{
    public function create(AdapterRegistrationSource $source): ProjectAdapterPlan
    {
        $provider = new {{ providerClass }}();

        return new ProjectAdapterPlan([
            new AdapterRegistration($provider->adapterDescriptor(), $provider, $source),
        ]);
    }
}
PHP, compact('namespace', 'providerClass', 'factoryClass'));
    }

    private function projectTest(string $namespace, string $adapterClass): string
    {
        return $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }}\Tests;

use PHPUnit\Framework\TestCase;
use {{ namespace }}\{{ adapterClass }};
use Typo3Fractal\Adapter\TestKit\ProjectAdapterTestTrait;

final class {{ adapterClass }}Test extends TestCase
{
    use ProjectAdapterTestTrait;

    public function testAdapterApiV1Contract(): void
    {
        $this->assertProjectAdapterContract(new {{ adapterClass }}());
    }
}
PHP, compact('namespace', 'adapterClass'));
    }

    private function providerTest(string $namespace, string $providerClass, string $factoryClass): string
    {
        return $this->render(<<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }}\Tests;

use PHPUnit\Framework\TestCase;
use {{ namespace }}\{{ factoryClass }};
use {{ namespace }}\{{ providerClass }};
use Typo3Fractal\Adapter\TestKit\AdapterDescriptorTestTrait;
use Typo3Fractal\Adapter\TestKit\StandaloneAdapterFactoryTestTrait;

final class {{ providerClass }}Test extends TestCase
{
    use AdapterDescriptorTestTrait;
    use StandaloneAdapterFactoryTestTrait;

    public function testAdapterApiV1DescriptorContract(): void
    {
        $this->assertAdapterDescriptorContract(new {{ providerClass }}());
    }

    public function testStandaloneFactoryContract(): void
    {
        $this->assertStandaloneAdapterFactoryContract(new {{ factoryClass }}());
    }
}
PHP, compact('namespace', 'providerClass', 'factoryClass'));
    }

    private function typo3Service(string $namespace, string $providerClass): string
    {
        return $this->render(<<<'YAML'
# Import this file from the package's Configuration/Services.yaml.
services:
  {{ namespace }}\{{ providerClass }}:
    autowire: true
    autoconfigure: true
    public: false
    tags:
      - name: 'typo3_fractal.adapter'
YAML, compact('namespace', 'providerClass')) . "\n";
    }

    private function readme(string $kind, string $adapterId, string $package, bool $typo3): string
    {
        $typo3Text = $typo3
            ? 'Import Configuration/Typo3Fractal/Services.yaml from the package Services.yaml; the provider remains private.'
            : 'TYPO3 registration was not generated. Generate a specialist asset/value scaffold with --typo3 when needed.';

        return sprintf(
            "# Adapter scaffold\n\n"
            . "- Adapter API: 1\n"
            . "- Stable ID: %s\n"
            . "- Kind: %s\n"
            . "- Package: %s\n\n"
            . "Merge composer.typo3-fractal.json into the package composer.json, run Composer's normal autoload refresh, and enable the stable bundle ID in trusted fractal.yaml configuration. Do not copy class names into HTTP or Site Settings.\n\n"
            . "%s\n\n"
            . "Run the generated PHPUnit contract test and use typo3-fractal.adapter.json as the input for the doctor command. Replace the neutral no-op provider behavior with project logic while retaining immutable descriptors, declared capabilities, deterministic output, and redacted failures.\n",
            $adapterId,
            $kind,
            $package,
            $typo3Text,
        );
    }

    /** @param array<string, string> $values */
    private function render(string $template, array $values): string
    {
        $replace = [];
        foreach ($values as $key => $value) {
            $replace['{{ ' . $key . ' }}'] = $value;
        }

        return str_replace(array_keys($replace), array_values($replace), $template);
    }

    private function classBase(string $adapterId): string
    {
        $parts = preg_split('/[._-]+/', $adapterId) ?: [];
        $base = implode('', array_map(static fn (string $part): string => ucfirst($part), $parts));

        return $base !== '' && !ctype_digit($base[0]) ? $base : 'GeneratedAdapter';
    }

    /** @param array<string, string> $files */
    private function writeAtomically(string $output, array $files): void
    {
        $parent = realpath(dirname($output));
        if ($parent === false || !is_dir($parent) || is_link(dirname($output))) {
            throw new AdapterScaffoldCliException('The output parent directory must exist and must not be a symlink.');
        }
        $target = $parent . '/' . basename($output);
        if (file_exists($target) || is_link($target)) {
            throw new AdapterScaffoldCliException('The output directory already exists; existing projects are never overwritten.');
        }
        $stage = $parent . '/.typo3-fractal-adapter-' . bin2hex(random_bytes(12));
        if (!mkdir($stage, 0700)) {
            throw new RuntimeException('Could not create the private scaffold staging directory.');
        }
        try {
            foreach ($files as $relative => $contents) {
                $directory = dirname($stage . '/' . $relative);
                if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                    throw new RuntimeException('Could not create a scaffold directory.');
                }
                $written = $this->fileWriter instanceof Closure
                    ? ($this->fileWriter)($stage . '/' . $relative, $contents)
                    : file_put_contents($stage . '/' . $relative, $contents, LOCK_EX);
                if ($written !== strlen($contents)) {
                    throw new RuntimeException('Could not write a complete scaffold file.');
                }
                $check = file_get_contents($stage . '/' . $relative);
                if (!is_string($check) || !hash_equals(hash('sha256', $contents), hash('sha256', $check))) {
                    throw new RuntimeException('A staged scaffold file failed verification.');
                }
            }
            if (file_exists($target) || is_link($target)) {
                throw new AdapterScaffoldCliException(
                    'The output directory appeared during generation; no scaffold was promoted.',
                );
            }
            if (!rename($stage, $target)) {
                throw new RuntimeException('Could not atomically promote the scaffold directory.');
            }
        } catch (Throwable $exception) {
            if (is_dir($stage)) {
                $this->removeStage($stage, $parent);
            }
            throw $exception;
        }
    }

    /** @param array<string, string> $files */
    private function writeIntoExtension(string $target, array $files, bool $confirmOverwrite): void
    {
        $root = realpath($target);
        if ($root === false || !is_dir($root) || is_link($target)) {
            throw new AdapterScaffoldCliException('The target extension became unavailable before writing.');
        }
        $existing = [];
        foreach ($files as $relative => $contents) {
            $segments = explode('/', $relative);
            if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, '\\')
                || in_array('..', $segments, true) || in_array('.', $segments, true)
            ) {
                throw new RuntimeException('A generated extension path escaped its target boundary.');
            }
            $path = $root . '/' . $relative;
            if (is_link($path) || (file_exists($path) && !is_file($path))) {
                throw new AdapterScaffoldCliException('A generated target path is not a replaceable regular file.');
            }
            if (is_file($path)) {
                $existing[$relative] = (string)file_get_contents($path);
            }
        }
        if ($existing !== [] && !$confirmOverwrite) {
            throw new AdapterScaffoldCliException('The plan replaces existing files; rerun with "--confirm-overwrite" after reviewing the dry-run diff.');
        }

        $stage = $root . '/.typo3-fractal-extension-' . bin2hex(random_bytes(12));
        if (!mkdir($stage, 0700)) {
            throw new RuntimeException('Could not create the private extension staging directory.');
        }
        $promoted = [];
        try {
            foreach ($files as $relative => $contents) {
                $staged = $stage . '/' . $relative;
                $directory = dirname($staged);
                if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                    throw new RuntimeException('Could not create a scaffold staging directory.');
                }
                $written = $this->fileWriter instanceof Closure
                    ? ($this->fileWriter)($staged, $contents)
                    : file_put_contents($staged, $contents, LOCK_EX);
                if ($written !== strlen($contents)
                    || !hash_equals(hash('sha256', $contents), hash_file('sha256', $staged) ?: '')
                ) {
                    throw new RuntimeException('A staged extension file failed verification.');
                }
            }
            foreach (array_keys($files) as $relative) {
                $destination = $root . '/' . $relative;
                $directory = dirname($destination);
                if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                    throw new RuntimeException('Could not create an extension target directory.');
                }
                if (!rename($stage . '/' . $relative, $destination)) {
                    throw new RuntimeException('Could not atomically promote an extension scaffold file.');
                }
                $promoted[] = $relative;
            }
            $this->removeExtensionStage($stage, $root);
        } catch (Throwable $exception) {
            foreach (array_reverse($promoted) as $relative) {
                $destination = $root . '/' . $relative;
                if (array_key_exists($relative, $existing)) {
                    file_put_contents($destination, $existing[$relative], LOCK_EX);
                } elseif (is_file($destination) && !is_link($destination)) {
                    unlink($destination);
                }
            }
            if (is_dir($stage)) {
                $this->removeExtensionStage($stage, $root);
            }
            throw $exception;
        }
    }

    private function removeExtensionStage(string $stage, string $root): void
    {
        $resolvedRoot = realpath($root);
        $resolvedStage = realpath($stage);
        if ($resolvedRoot === false || $resolvedStage === false
            || dirname($resolvedStage) !== $resolvedRoot
            || !str_starts_with(basename($resolvedStage), '.typo3-fractal-extension-')
        ) {
            throw new RuntimeException('Refusing to clean an unexpected extension staging directory.');
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($resolvedStage, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($resolvedStage);
    }

    private function validateOutput(string $output): void
    {
        $basename = basename($output);
        if (strlen($output) > 4096
            || preg_match('/[\x00-\x1F\x7F]/', $output) === 1
            || $basename === ''
            || $basename === '.'
            || $basename === '..'
        ) {
            throw new AdapterScaffoldCliException('The output directory is invalid.');
        }
    }

    private function removeStage(string $stage, string $parent): void
    {
        $resolvedParent = realpath($parent);
        $resolvedStage = realpath($stage);
        if ($resolvedParent === false
            || $resolvedStage === false
            || dirname($resolvedStage) !== $resolvedParent
            || !str_starts_with(basename($resolvedStage), '.typo3-fractal-adapter-')
        ) {
            throw new RuntimeException('Refusing to clean an unexpected scaffold staging directory.');
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($resolvedStage, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($resolvedStage);
    }

    private function required(?string $value, string $label): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new AdapterScaffoldCliException(sprintf('The %s is required.', $label));
        }

        return trim($value);
    }

    /** @param resource $stream */
    private function write(mixed $stream, string $message): void
    {
        fwrite($stream, $message);
    }

    /** @param array<string, mixed> $payload */
    private function writeJson(array $payload): void
    {
        $this->write(
            $this->stdout,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
        );
    }

    private function usage(): string
    {
        return <<<'TXT'
Usage:
  typo3-fractal make-adapter --kind project|asset|value --namespace <Vendor\Package\Fractal> --adapter-id <stable.id> --package <vendor/package> --output <new-directory> [--typo3] [--write]
  typo3-fractal make-adapter --target-extension <existing-extension> --adapter-id <stable.id> --providers <library,asset,context,value,control,audit,export> [--bundle] [--write] [--confirm-overwrite]

The command is a dry-run by default and prints every proposed file plus create/replace hashes. New-directory mode promotes one new directory atomically. Existing-extension mode reads only its explicit composer.json, generates only selected providers, and requires --confirm-overwrite for every replacement.
TXT;
    }
}

final class AdapterScaffoldCliException extends RuntimeException {}
