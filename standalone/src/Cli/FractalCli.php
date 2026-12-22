<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Closure;
use Composer\Autoload\ClassLoader;
use JsonException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use Typo3Fractal\Component\ComponentDiscovery;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\ExportRequest;
use Typo3Fractal\Adapter\Runtime\CompiledAdapterRuntime;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Configuration\ProjectPath;
use Typo3Fractal\Configuration\StandaloneConfigurationResolution;
use Typo3Fractal\Configuration\StandaloneExtensionSetup;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Renderer\RenderCapabilities;
use Typo3Fractal\Watch\WatchException;

final class FractalCli
{
    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     * @param Closure(list<string>, array<string, string>): int|null $serverLauncher
     * @param Closure(string, string): int|false|null $fileWriter
     */
    public function __construct(
        private mixed $stdout = null,
        private mixed $stderr = null,
        private readonly ?Closure $serverLauncher = null,
        private readonly ?Closure $fileWriter = null,
        private readonly ProjectCliService $projects = new ProjectCliService(),
        private readonly CliOutputFormatter $formatter = new CliOutputFormatter(),
    ) {
        $this->stdout ??= fopen('php://stdout', 'wb');
        $this->stderr ??= fopen('php://stderr', 'wb');
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $command = $argv[1] ?? 'help';
        $arguments = array_slice($argv, 2);
        if ($command === '--help' || $command === '-h') {
            $command = 'help';
            $arguments = [];
        }
        $format = $command === 'capabilities' ? 'json' : 'human';
        try {
            $format = $this->requestedFormat($arguments, $format);
            if ($format === 'sarif' && !in_array($command, ['doctor', 'validate'], true)) {
                throw new UnifiedCliException('SARIF output is available only for doctor and validate.');
            }
            $result = in_array('--help', $arguments, true) || in_array('-h', $arguments, true)
                ? new CliResult($this->safeCommand($command), 'ok', 0, ['usage' => $this->usage()])
                : match ($command) {
                'help' => $this->help($arguments),
                'init' => $this->init($arguments),
                'serve' => $this->serve($arguments, $format),
                'doctor' => $this->doctor($arguments),
                'validate' => $this->validate($arguments),
                'export' => $this->export($arguments),
                'capabilities' => $this->capabilities($arguments),
                'diagnostics' => $this->diagnostics($arguments),
                'make-adapter', 'make:adapter' => $this->makeAdapter($arguments),
                    default => throw new UnifiedCliException('Unknown command.'),
                };
        } catch (UnifiedCliException $exception) {
            $result = new CliResult(
                command: $this->safeCommand($command),
                status: 'error',
                exitCode: 2,
                data: ['usage' => $this->usage()],
                diagnostics: [$this->diagnostic(
                    'cli.usage',
                    DiagnosticSeverity::ERROR,
                    PublicDiagnosticText::redact($exception->getMessage()),
                    'Review the command help and provide only documented local options.',
                )],
            );
        } catch (DiagnosticException $exception) {
            $result = new CliResult(
                command: $this->safeCommand($command),
                status: 'error',
                exitCode: 1,
                diagnostics: $exception->diagnostics(),
            );
        } catch (Throwable) {
            $result = new CliResult(
                command: $this->safeCommand($command),
                status: 'error',
                exitCode: 1,
                diagnostics: [$this->diagnostic(
                    'cli.failed',
                    DiagnosticSeverity::ERROR,
                    'The command failed without promoting partial output.',
                    'Run doctor or validate for a scoped diagnostic, then retry.',
                )],
            );
        }

        try {
            $formatted = $this->formatter->format($result, $format);
        } catch (UnifiedCliException $exception) {
            $result = new CliResult(
                $this->safeCommand($command),
                'error',
                2,
                ['usage' => $this->usage()],
                [$this->diagnostic(
                    'cli.format_invalid',
                    DiagnosticSeverity::ERROR,
                    $exception->getMessage(),
                    'Use human, json, or sarif.',
                )],
            );
            $formatted = $this->formatter->format($result, 'human');
        }
        $this->write($result->exitCode === 0 ? $this->stdout : $this->stderr, $formatted);

        return $result->exitCode;
    }

    /** @param list<string> $arguments */
    private function help(array $arguments): CliResult
    {
        $options = new CliArguments($arguments, ['--format' => 'value']);

        return new CliResult('help', 'ok', 0, ['usage' => $this->usage()]);
    }

    /** @param list<string> $arguments */
    private function init(array $arguments): CliResult
    {
        $options = new CliArguments($arguments, [
            '--project-root' => 'value',
            '--components-root' => 'value',
            '--output' => 'value',
            '--write' => 'flag',
            '--dry-run' => 'flag',
            '--format' => 'value',
        ]);
        if ($options->flag('--write') && $options->flag('--dry-run')) {
            throw new UnifiedCliException('Options "--write" and "--dry-run" cannot be combined.');
        }
        $projectRoot = $this->projects->projectRoot($options->value('--project-root'));
        $componentsRoot = $options->value('--components-root') ?? $this->detectComponentsRoot($projectRoot);
        $componentsPath = ProjectPath::directory($projectRoot, $componentsRoot);
        $output = ProjectPath::output($projectRoot, $options->value('--output', 'fractal.yaml') ?? 'fractal.yaml');
        try {
            $library = (new StandaloneExtensionSetup())->detect($projectRoot, $componentsPath->relative);
        } catch (InvalidArgumentException $exception) {
            throw new DiagnosticException([$this->diagnostic(
                'configuration.setup_ambiguous',
                DiagnosticSeverity::ERROR,
                PublicDiagnosticText::redact($exception->getMessage()),
                'Declare the component alias, template paths and ViewHelper namespaces explicitly in fractal.yaml.',
            )], $exception);
        }
        $contents = Yaml::dump([
            'schemaVersion' => 1,
            'libraries' => ['default' => $library],
        ], 8, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
        if ($options->flag('--write')) {
            $this->writeNewFileAtomically($projectRoot, $output, $contents);
        }

        return new CliResult('init', 'ok', 0, [
            'dryRun' => !$options->flag('--write'),
            'written' => $options->flag('--write'),
            'detectedComponentsRoot' => $componentsPath->relative,
            'files' => [[
                'path' => $output->relative,
                'sha256' => hash('sha256', $contents),
                ...(!$options->flag('--write') ? ['contents' => $contents] : []),
            ]],
        ]);
    }

    /** @param list<string> $arguments */
    private function serve(array $arguments, string $format): CliResult
    {
        $options = new CliArguments($arguments, [
            '--project-root' => 'value',
            '--config' => 'value',
            '--snapshot' => 'value',
            '--snapshot-fingerprint' => 'value',
            '--bind' => 'value',
            '--mode' => 'value',
            '--dry-run' => 'flag',
            '--watch' => 'flag',
            '--build-status' => 'value',
            '--allow-scenario-writes' => 'flag',
            '--scenario-root' => 'value',
            '--format' => 'value',
        ]);
        $projectRoot = $this->projects->projectRoot($options->value('--project-root'));
        $configurationFile = $options->value('--config', 'fractal.yaml') ?? 'fractal.yaml';
        $resolution = $this->configurationResolution($options, $projectRoot, $configurationFile);
        $configuration = $resolution->resolved->effective;
        $bind = $options->value('--bind', '127.0.0.1:8080') ?? '127.0.0.1:8080';
        $mode = $options->value('--mode', $configuration->previewMode) ?? $configuration->previewMode;
        $this->projects->assertLoopbackBind($bind);
        $this->projects->assertServeable($configuration, $mode, $options->provided('--mode'));
        $scenarioWrites = $options->flag('--allow-scenario-writes');
        if ($scenarioWrites !== $options->provided('--scenario-root')) {
            throw new UnifiedCliException('Scenario authoring requires both --allow-scenario-writes and a project-relative --scenario-root.');
        }
        $scenarioRoot = $scenarioWrites
            ? ProjectPath::directory($projectRoot, $options->value('--scenario-root') ?? '')->relative
            : null;
        $plan = $this->projects->adapterPlan($projectRoot, $configuration);
        $assets = $this->projects->previewAssets($projectRoot, $configuration, $plan, $mode);
        $strategy = $this->projects->previewStrategy($mode, $bind, getenv('TYPO3_FRACTAL_PUBLIC_ORIGIN') ?: null, $configuration->previewAssetOrigin);
        $policy = $strategy->policy($assets);
        try {
            $watch = (new ServeCommand())->watchPlan(
                $projectRoot,
                $configurationFile,
                $configuration,
                $options->flag('--watch'),
                $options->value('--build-status'),
            );
        } catch (WatchException $exception) {
            throw new DiagnosticException([$this->diagnostic(
                $exception->errorCode,
                DiagnosticSeverity::ERROR,
                $exception->getMessage(),
                'Correct the project-local watch input or serve without --watch.',
            )], $exception);
        }
        $data = [
            'dryRun' => $options->flag('--dry-run'),
            'bind' => $bind,
            'mode' => $mode,
            'library' => array_key_first($configuration->libraries),
            'libraries' => $this->projects->serveRoutes($configuration, 'http://' . $bind),
            'assets' => $assets->toArray(),
            'previewPolicy' => $policy->toArray(),
            'activeAdapters' => $plan->ids(),
            'watch' => $watch,
            'authoring' => ['enabled' => $scenarioWrites, 'scenarioRoot' => $scenarioRoot],
            'launcher' => ['php', '-S', $bind, '-t', 'public', 'typo3-fractal-router.php'],
        ];
        $snapshotDiagnostics = $this->snapshotDiagnostics($resolution, $plan->registry->capabilities->ids());
        $preflightResult = $this->resultForDiagnostics(
            'serve',
            [...$data, 'resolvedConfiguration' => $resolution->resolved->toArray()],
            $snapshotDiagnostics,
        );
        if ($preflightResult->exitCode !== 0) {
            return $preflightResult;
        }
        if ($options->flag('--dry-run')) {
            return $preflightResult;
        }
        if ($format === 'human') {
            $this->write($this->stdout, sprintf(
                "Starting %s TYPO3 Fractal workbench at http://%s/ (Ctrl-C to stop).\n",
                $mode,
                $bind,
            ));
        }
        $command = [
            PHP_BINARY,
            '-S',
            str_starts_with($bind, 'localhost:') ? str_replace('localhost:', '127.0.0.1:', $bind) : $bind,
            '-t',
            dirname(__DIR__, 2) . '/public',
            dirname(__DIR__, 2) . '/bin/typo3-fractal-router.php',
        ];
        $environment = $this->serverEnvironment(
            $projectRoot,
            $configurationFile,
            $options->value('--snapshot'),
            $options->value('--snapshot-fingerprint'),
            $mode,
            $bind,
            $scenarioWrites,
            $scenarioRoot,
        );
        $exitCode = $this->serverLauncher instanceof Closure
            ? ($this->serverLauncher)($command, $environment)
            : $this->launchServer($command, $environment);
        if ($exitCode !== 0) {
            throw new DiagnosticException([$this->diagnostic(
                'cli.server_failed',
                DiagnosticSeverity::ERROR,
                'The fixed local PHP workbench server exited unsuccessfully.',
                'Check the loopback port and run doctor before retrying.',
            )]);
        }

        return $this->resultForDiagnostics(
            'serve',
            [...$data, 'serverExitCode' => 0, 'resolvedConfiguration' => $resolution->resolved->toArray()],
            $snapshotDiagnostics,
        );
    }

    /** @param list<string> $arguments */
    private function doctor(array $arguments): CliResult
    {
        $options = new CliArguments($arguments, [
            '--project-root' => 'value',
            '--config' => 'value',
            '--snapshot' => 'value',
            '--snapshot-fingerprint' => 'value',
            '--bind' => 'value',
            '--adapter-manifest' => 'repeat',
            '--adapters' => 'flag',
            '--adapter-resolution' => 'flag',
            '--format' => 'value',
        ]);
        $projectRoot = $this->projects->projectRoot($options->value('--project-root'));
        $resolution = $this->configurationResolution($options, $projectRoot);
        $configuration = $resolution->resolved->effective;
        $workspace = $this->projects->validateWorkspace($configuration);
        $plan = $this->projects->adapterPlan($projectRoot, $configuration);
        $manifests = $this->projects->doctorManifests(
            $projectRoot,
            $options->repeated('--adapter-manifest'),
        );
        $port = $this->projects->portAvailability(
            $options->value('--bind', '127.0.0.1:8080') ?? '127.0.0.1:8080',
        );
        $diagnostics = [
            ...$workspace['diagnostics'],
            ...$plan->registry->diagnostics,
            ...$manifests['diagnostics'],
            ...($port['diagnostic'] instanceof Diagnostic ? [$port['diagnostic']] : []),
            ...$this->snapshotDiagnostics($resolution, $plan->registry->capabilities->ids()),
        ];
        $data = [
            'versions' => $this->projects->versions(),
            'checks' => [
                'configuration' => true,
                'libraries' => $workspace['libraries'],
                'components' => $workspace['components'],
                'assetManifests' => count($configuration->assetManifests),
                'loopbackPortAvailable' => $port['available'],
                'adapterManifests' => $manifests['manifests'],
            ],
            'effectiveConfiguration' => $configuration->toArray(),
            'resolvedConfiguration' => $resolution->resolved->toArray(),
            'capabilities' => $plan->registry->capabilities->ids(),
            'adapterPackages' => $this->projects->adapterPackages($projectRoot, $plan),
            'adapterCatalog' => $this->projects->adapterCatalog($projectRoot, $plan),
            ...($options->flag('--adapters') ? ['adapterPlan' => $plan->toArray()] : [
                'adapters' => ['active' => $plan->ids(), 'enabledBundles' => $plan->enabledBundles],
            ]),
            ...($options->flag('--adapter-resolution') ? [
                'adapterResolution' => array_map(
                    static fn ($resolution): array => $resolution->toArray(),
                    $plan->registry->resolutions,
                ),
            ] : []),
        ];

        return $this->resultForDiagnostics('doctor', $data, $diagnostics);
    }

    /** @param list<string> $arguments */
    private function validate(array $arguments): CliResult
    {
        $options = new CliArguments($arguments, [
            '--project-root' => 'value',
            '--config' => 'value',
            '--snapshot' => 'value',
            '--snapshot-fingerprint' => 'value',
            '--adapter-manifest' => 'repeat',
            '--format' => 'value',
        ]);
        $projectRoot = $this->projects->projectRoot($options->value('--project-root'));
        $resolution = $this->configurationResolution($options, $projectRoot);
        $configuration = $resolution->resolved->effective;
        $workspace = $this->projects->validateWorkspace($configuration);
        $plan = $this->projects->adapterPlan($projectRoot, $configuration);
        $manifests = $this->projects->doctorManifests(
            $projectRoot,
            $options->repeated('--adapter-manifest'),
        );
        $diagnostics = [
            ...$workspace['diagnostics'],
            ...$plan->registry->diagnostics,
            ...$manifests['diagnostics'],
            ...$this->snapshotDiagnostics($resolution, $plan->registry->capabilities->ids()),
        ];

        return $this->resultForDiagnostics('validate', [
            'validComponents' => $workspace['components'],
            'libraries' => $workspace['libraries'],
            'effectiveConfiguration' => $configuration->toArray(),
            'resolvedConfiguration' => $resolution->resolved->toArray(),
            'adapterPlan' => $plan->toArray(),
            'adapterManifests' => $manifests['manifests'],
        ], $diagnostics);
    }

    /** @param list<string> $arguments */
    private function capabilities(array $arguments): CliResult
    {
        $options = new CliArguments($arguments, [
            '--project-root' => 'value',
            '--config' => 'value',
            '--snapshot' => 'value',
            '--snapshot-fingerprint' => 'value',
            '--format' => 'value',
        ]);
        $projectRoot = $this->projects->projectRoot($options->value('--project-root'));
        $resolution = $this->configurationResolution($options, $projectRoot);
        $configuration = $resolution->resolved->effective;
        $plan = $this->projects->adapterPlan($projectRoot, $configuration);

        return $this->resultForDiagnostics('capabilities', [
            'versions' => $this->projects->versions(),
            'runtime' => 'standalone',
            'previewMode' => $configuration->previewMode,
            'renderer' => $configuration->renderer,
            'libraries' => array_keys($configuration->libraries),
            'capabilities' => $plan->registry->capabilities->ids(),
            'renderCapabilities' => RenderCapabilities::standalone()->toArray(),
            'adapterPackages' => $this->projects->adapterPackages($projectRoot, $plan),
            'adapterCatalog' => $this->projects->adapterCatalog($projectRoot, $plan),
            'adapterPlan' => $plan->toArray(),
            'effectiveConfigurationProvenance' => $configuration->provenance->toArray(),
            'resolvedConfiguration' => $resolution->resolved->toArray(),
            'snapshot' => $resolution->snapshot?->toArray(),
        ], [
            ...$plan->registry->diagnostics,
            ...$this->snapshotDiagnostics($resolution, $plan->registry->capabilities->ids()),
        ]);
    }

    /** @param list<string> $arguments */
    private function diagnostics(array $arguments): CliResult
    {
        return new CliResult(
            command: 'diagnostics',
            status: 'ok',
            exitCode: 0,
            data: (new DiagnosticsBundleCommand($this->projects, $this->fileWriter))->run($arguments),
        );
    }

    /** @param list<string> $arguments */
    private function export(array $arguments): CliResult
    {
        $this->assertDelegatedArguments($arguments);
        [$arguments, $projectRootOption, $configOption, $snapshotOption, $snapshotFingerprint, $libraryOption] = $this->stripDelegatedOptions($arguments, true);
        $dryRunPosition = array_search('--dry-run', $arguments, true);
        $dryRun = is_int($dryRunPosition);
        if ($dryRun) {
            unset($arguments[$dryRunPosition]);
            $arguments = array_values($arguments);
        }
        $verify = $this->hasOption($arguments, '--verify');
        if ($verify && $dryRun) {
            throw new UnifiedCliException('Export verification is already read-only and cannot be combined with --dry-run.');
        }
        $missingRoot = !$this->hasOption($arguments, '--components-root');
        $missingTarget = !$this->hasOption($arguments, '--target');
        $renderer = null;
        $adapterRuntime = null;
        if (!$verify && ($missingRoot || $missingTarget || $projectRootOption !== null || $configOption !== null
            || $snapshotOption !== null || $snapshotFingerprint !== null || $libraryOption !== null
        )) {
            $projectRoot = $this->projects->projectRoot($projectRootOption);
            $resolution = $this->projects->configurationResolution(
                $projectRoot,
                $configOption ?? 'fractal.yaml',
                $snapshotOption,
                $snapshotFingerprint,
            );
            $configuration = $resolution->resolved->effective;
            $this->projects->assertServeable($configuration, $configuration->previewMode);
            $libraries = array_values($configuration->libraries);
            if ($libraryOption !== null) {
                $libraries = array_values(array_filter($libraries, static fn ($library): bool => $library->id === $libraryOption));
            }
            $requestedRoot = $this->optionValue($arguments, '--components-root');
            if ($requestedRoot !== null) {
                $root = realpath($requestedRoot);
                $libraries = array_values(array_filter($libraries, static fn ($library): bool =>
                    count($library->templatePaths) === 1 && $library->templatePaths[0]->absolute() === $root
                ));
            }
            if (count($libraries) !== 1) {
                throw new DiagnosticException([$this->diagnostic(
                    'cli.export_scope_required',
                    DiagnosticSeverity::ERROR,
                    'The configured export must select exactly one declared library.',
                    'Use --library <id> for a complete library, or --components-root for a matching single-root library.',
                )]);
            }
            $library = $libraries[0];
            if ($missingRoot) {
                array_push($arguments, '--components-root', $library->templatePaths[0]->absolute());
            }
            if ($missingTarget) {
                array_push($arguments, '--target', $configuration->exportTarget->absolute());
            }
            if (!$this->hasOption($arguments, '--configuration-digest')) {
                array_push($arguments, '--configuration-digest', 'sha256:' . $resolution->resolved->settingsFingerprint());
            }
            $plan = $this->projects->adapterPlan($projectRoot, $configuration);
            $snapshotStatus = $this->resultForDiagnostics('export', [], $this->snapshotDiagnostics($resolution, $plan->registry->capabilities->ids()));
            if ($snapshotStatus->exitCode !== 0) {
                return $snapshotStatus;
            }
            $assets = $this->projects->previewAssets(
                $projectRoot, $configuration, $plan,
                $this->hasOption($arguments, '--include-scripts') ? 'interactive' : 'static',
            );
            $adapterRuntime = CompiledAdapterRuntime::fromCompiledRegistry(
                $plan->registry,
                new AdapterContext('standalone', $plan->registry->capabilities),
            );
            $renderer = (new ComponentPreviewFactory())->forLibrary(
                ComponentLibraryDescriptor::fromConfiguration($library), $assets,
                new \Typo3Fractal\Renderer\StandaloneViewHelperContext($configuration->viewHelpers),
            )
                ->withAdapterRuntime($adapterRuntime);
        }
        if ($dryRun) {
            $root = $this->optionValue($arguments, '--components-root');
            $target = $this->optionValue($arguments, '--target');
            if ($root === null || $target === null) {
                throw new UnifiedCliException('Export dry-run requires a components root and target.');
            }
            if ($renderer === null) {
                $result = (new ComponentDiscovery())->discoverTolerantly($root);
                $result->requireSuccess();
            }
            $components = $this->exportDryRunComponents($arguments, $renderer?->components() ?? $result->components);
            $profile = $this->optionValue($arguments, '--profile');
            $schema = $profile === null ? 'manifest.schema.json' : 'export-manifest-v2.schema.json';

            return new CliResult('export', 'ok', 0, [
                'dryRun' => true,
                'written' => false,
                'target' => $target,
                'profile' => $profile ?? 'legacy-v1',
                'includeScripts' => $this->hasOption($arguments, '--include-scripts'),
                'assets' => $renderer?->previewAssets()->toArray() ?? [],
                'components' => array_map(static fn ($component): string => $component->identifier, $components),
                'plannedFiles' => [
                    'manifest.json',
                    $schema,
                    ...array_map(
                        static fn ($component): string => 'components/' . $component->identifier . '/index.html',
                        $components,
                    ),
                    ...array_map(
                        static fn ($component): string => 'components/' . $component->identifier . '/preview.json',
                        $components,
                    ),
                ],
                'sourceArtifacts' => array_map(static fn ($component): array => array_filter([
                    'template' => $component->relativeTemplatePath,
                    'documentation' => $component->relativeDocumentationPath,
                    'scenario' => $component->relativeScenarioPath,
                    'policy' => $component->relativeSlotPolicyPath,
                ], static fn (mixed $path): bool => is_string($path)), $components),
            ]);
        }

        return $this->delegate(
            'export',
            static fn ($stdout, $stderr): int => (new StaticExportCommand(
                $stdout, $stderr, $renderer,
                $adapterRuntime === null ? null : static fn (array $identifiers, string $profile): array =>
                    $adapterRuntime->exportContributions(new ExportRequest($adapterRuntime->context(), $profile, $identifiers)),
            ))->run([
                'typo3-fractal',
                ...$arguments,
            ]),
        );
    }

    /** @param list<string> $arguments */
    private function makeAdapter(array $arguments): CliResult
    {
        $this->assertDelegatedArguments($arguments);
        [$arguments] = $this->stripDelegatedOptions($arguments, false);

        return $this->delegate(
            'make-adapter',
            fn ($stdout, $stderr): int => (new MakeAdapterCommand($stdout, $stderr, $this->fileWriter))->run([
                'typo3-fractal',
                ...$arguments,
            ]),
        );
    }

    /**
     * @param Closure(resource, resource): int $command
     */
    private function delegate(string $commandId, Closure $command): CliResult
    {
        $stdout = fopen('php://temp', 'w+b');
        $stderr = fopen('php://temp', 'w+b');
        if (!is_resource($stdout) || !is_resource($stderr)) {
            throw new RuntimeException('Could not allocate command output streams.');
        }
        $exitCode = $command($stdout, $stderr);
        $output = $this->streamContents($stdout);
        $error = $this->streamContents($stderr);
        if ($exitCode === 0) {
            try {
                $data = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
                if (!is_array($data)) {
                    $data = ['output' => $output];
                }
            } catch (JsonException) {
                $data = ['output' => $output];
            }

            return new CliResult($commandId, 'ok', 0, $data);
        }
        if ($exitCode === 2) {
            throw new UnifiedCliException($error !== '' ? $error : 'The delegated command options are invalid.');
        }

        return new CliResult(
            $commandId,
            'error',
            1,
            diagnostics: [$this->diagnostic(
                'cli.delegated_command_failed',
                DiagnosticSeverity::ERROR,
                sprintf('The %s command failed.', $commandId),
                'Review the scoped command diagnostics and retry without changing fidelity.',
                $error !== '' ? $error : null,
            )],
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param list<Diagnostic> $diagnostics
     */
    private function resultForDiagnostics(string $command, array $data, array $diagnostics): CliResult
    {
        $hasErrors = false;
        foreach ($diagnostics as $diagnostic) {
            $hasErrors = $hasErrors || $diagnostic->isError();
        }

        return new CliResult(
            command: $command,
            status: $hasErrors ? 'error' : ($diagnostics !== [] ? 'warning' : 'ok'),
            exitCode: $hasErrors ? 1 : 0,
            data: $data,
            diagnostics: $diagnostics,
        );
    }

    /**
     * @param list<string> $arguments
     * @return array{list<string>, ?string, ?string, ?string, ?string, ?string}
     */
    private function stripDelegatedOptions(array $arguments, bool $projectOptions): array
    {
        $filtered = [];
        $projectRoot = null;
        $configuration = null;
        $snapshot = null;
        $snapshotFingerprint = null;
        $library = null;
        for ($index = 0; $index < count($arguments); ++$index) {
            $argument = $arguments[$index];
            $matched = false;
            foreach ([
                '--format' => null,
                ...($projectOptions ? [
                    '--project-root' => 'project',
                    '--config' => 'config',
                    '--snapshot' => 'snapshot',
                    '--snapshot-fingerprint' => 'snapshot-fingerprint',
                    '--library' => 'library',
                ] : []),
            ] as $option => $destination) {
                if ($argument === $option || str_starts_with($argument, $option . '=')) {
                    $value = str_contains($argument, '=')
                        ? explode('=', $argument, 2)[1]
                        : ($arguments[++$index] ?? null);
                    if (!is_string($value) || $value === '') {
                        throw new UnifiedCliException(sprintf('Option "%s" requires a value.', $option));
                    }
                    if ($destination === 'project') {
                        $projectRoot = $value;
                    } elseif ($destination === 'config') {
                        $configuration = $value;
                    } elseif ($destination === 'snapshot') {
                        $snapshot = $value;
                    } elseif ($destination === 'snapshot-fingerprint') {
                        $snapshotFingerprint = $value;
                    } elseif ($destination === 'library') {
                        $library = $value;
                    }
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                $filtered[] = $argument;
            }
        }

        return [$filtered, $projectRoot, $configuration, $snapshot, $snapshotFingerprint, $library];
    }

    /** @param list<string> $arguments */
    private function hasOption(array $arguments, string $option): bool
    {
        foreach ($arguments as $argument) {
            if ($argument === $option || str_starts_with($argument, $option . '=')) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $arguments */
    private function optionValue(array $arguments, string $option): ?string
    {
        foreach ($arguments as $index => $argument) {
            if (str_starts_with($argument, $option . '=')) {
                return explode('=', $argument, 2)[1];
            }
            if ($argument === $option) {
                return is_string($arguments[$index + 1] ?? null) ? $arguments[$index + 1] : null;
            }
        }

        return null;
    }

    /**
     * @param list<string> $arguments
     * @param list<\Typo3Fractal\Component\ComponentDefinition> $components
     * @return list<\Typo3Fractal\Component\ComponentDefinition>
     */
    private function exportDryRunComponents(array $arguments, array $components): array
    {
        $selected = $this->optionValues($arguments, '--component');
        foreach ($this->optionValues($arguments, '--request') as $requestFile) {
            $size = @filesize($requestFile);
            if (!is_int($size) || $size > 1_048_576) {
                throw new UnifiedCliException('An export request file exceeds the one MiB dry-run limit.');
            }
            try {
                $contents = @file_get_contents($requestFile);
                if (!is_string($contents)) {
                    throw new RuntimeException('Request file is unreadable.');
                }
                $payload = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($payload)) {
                    throw new RuntimeException('Request payload must be an object or list.');
                }
                $requests = $payload['requests'] ?? $payload;
                if (!is_array($requests)) {
                    throw new RuntimeException('Request payload is invalid.');
                }
                if (!array_is_list($requests)) {
                    $requests = [$requests];
                }
                foreach ($requests as $request) {
                    if (!is_array($request)) {
                        throw new RuntimeException('Request entry is invalid.');
                    }
                    $selected[] = ComponentPreviewRequest::fromArray($request)->componentIdentifier;
                }
            } catch (Throwable $exception) {
                throw new UnifiedCliException('An export request file is invalid.', 0, $exception);
            }
        }
        if ($selected === []) {
            return $components;
        }
        $byId = [];
        foreach ($components as $component) {
            $byId[$component->identifier] = $component;
        }
        $result = [];
        foreach ($selected as $identifier) {
            $component = $byId[$identifier] ?? null;
            if ($component === null) {
                throw new UnifiedCliException('An explicitly requested export component is unknown.');
            }
            $result[$identifier] = $component;
        }

        return array_values($result);
    }

    /** @param list<string> $arguments @return list<string> */
    private function optionValues(array $arguments, string $option): array
    {
        $values = [];
        for ($index = 0; $index < count($arguments); ++$index) {
            $argument = $arguments[$index];
            if (str_starts_with($argument, $option . '=')) {
                $values[] = explode('=', $argument, 2)[1];
            } elseif ($argument === $option && is_string($arguments[$index + 1] ?? null)) {
                $values[] = $arguments[++$index];
            }
        }

        return $values;
    }

    private function detectComponentsRoot(string $projectRoot): string
    {
        foreach (['components', 'Resources/Private/Components', 'Resources/Private/Templates/Components'] as $candidate) {
            if (is_dir($projectRoot . '/' . $candidate) && !is_link($projectRoot . '/' . $candidate)) {
                return $candidate;
            }
        }

        return '.';
    }

    /** @param list<string> $arguments */
    private function assertDelegatedArguments(array $arguments): void
    {
        if (count($arguments) > 256) {
            throw new UnifiedCliException('The command contains too many arguments.');
        }
        foreach ($arguments as $argument) {
            if (strlen($argument) > 4096 || preg_match('/[\x00-\x1F\x7F]/', $argument) === 1) {
                throw new UnifiedCliException('A command argument is invalid.');
            }
        }
    }

    private function writeNewFileAtomically(string $projectRoot, ProjectPath $output, string $contents): void
    {
        $target = $output->absolute();
        $parent = realpath(dirname($target));
        if ($parent === false || ($parent !== $projectRoot && !str_starts_with($parent, $projectRoot . '/'))) {
            throw new UnifiedCliException('The init output parent must already exist inside the project.');
        }
        if (file_exists($target) || is_link($target)) {
            throw new UnifiedCliException('The init output already exists and will not be overwritten.');
        }
        $stage = $parent . '/.typo3-fractal-init-' . bin2hex(random_bytes(12));
        try {
            $written = $this->fileWriter instanceof Closure
                ? ($this->fileWriter)($stage, $contents)
                : file_put_contents($stage, $contents, LOCK_EX);
            if ($written !== strlen($contents)) {
                throw new RuntimeException('Could not write the complete staged configuration.');
            }
            $check = file_get_contents($stage);
            if (!is_string($check) || !hash_equals(hash('sha256', $contents), hash('sha256', $check))) {
                throw new RuntimeException('The staged configuration failed digest verification.');
            }
            if (file_exists($target) || is_link($target) || !rename($stage, $target)) {
                throw new RuntimeException('The new configuration could not be atomically promoted.');
            }
        } catch (Throwable $exception) {
            if (is_file($stage) && !is_link($stage)) {
                unlink($stage);
            }
            throw $exception;
        }
    }

    /** @return array<string, string> */
    private function serverEnvironment(
        string $projectRoot,
        string $configurationFile,
        ?string $snapshotFile = null,
        ?string $snapshotFingerprint = null,
        ?string $mode = null,
        ?string $bind = null,
        bool $scenarioWrites = false,
        ?string $scenarioRoot = null,
    ): array
    {
        return array_filter([
            'TYPO3_FRACTAL_AUTOLOAD_PATH' => $this->composerAutoloadPath(),
            'TYPO3_FRACTAL_PROJECT_ROOT' => $projectRoot,
            'TYPO3_FRACTAL_CONFIG' => $configurationFile,
            'TYPO3_FRACTAL_SNAPSHOT' => $snapshotFile,
            'TYPO3_FRACTAL_SNAPSHOT_FINGERPRINT' => $snapshotFingerprint,
            'TYPO3_FRACTAL_PREVIEW_MODE' => $mode,
            'TYPO3_FRACTAL_BIND' => $bind,
            'TYPO3_FRACTAL_PUBLIC_ORIGIN' => getenv('TYPO3_FRACTAL_PUBLIC_ORIGIN') ?: null,
            'TYPO3_FRACTAL_SERVE_SCENARIO_WRITES' => $scenarioWrites ? '1' : '0',
            'TYPO3_FRACTAL_SERVE_SCENARIO_ROOT' => $scenarioRoot,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }

    private function composerAutoloadPath(): string
    {
        // Composer's proxy global is absent for API callers. The registered loader
        // also handles custom vendor directories and symlinked path packages.
        foreach (ClassLoader::getRegisteredLoaders() as $vendorDirectory => $loader) {
            $classFile = $loader->findFile(self::class);
            if (is_string($classFile) && realpath($classFile) === __FILE__) {
                return $vendorDirectory . '/autoload.php';
            }
        }

        throw new RuntimeException('The Fractal Composer autoloader is unavailable.');
    }

    private function configurationResolution(
        CliArguments $options,
        string $projectRoot,
        ?string $configurationFile = null,
    ): StandaloneConfigurationResolution {
        return $this->projects->configurationResolution(
            $projectRoot,
            $configurationFile ?? ($options->value('--config', 'fractal.yaml') ?? 'fractal.yaml'),
            $options->value('--snapshot'),
            $options->value('--snapshot-fingerprint'),
        );
    }

    /**
     * @param list<string> $availableCapabilities
     * @return list<Diagnostic>
     */
    private function snapshotDiagnostics(
        StandaloneConfigurationResolution $resolution,
        array $availableCapabilities,
    ): array {
        $snapshot = $resolution->snapshot;
        if ($snapshot === null) {
            return [];
        }
        $diagnostics = [];
        if ($resolution->resolved->sourceSnapshotStale) {
            $diagnostics[] = $this->diagnostic(
                'configuration.snapshot_stale',
                DiagnosticSeverity::WARNING,
                'The selected TYPO3 Site snapshot fingerprint is stale.',
                'Export a new snapshot from the selected TYPO3 Site before relying on it.',
            );
        }
        if ($snapshot->unavailableCapabilities !== []) {
            $diagnostics[] = $this->diagnostic(
                'configuration.snapshot_capabilities_unavailable',
                DiagnosticSeverity::WARNING,
                'The snapshot declares TYPO3-only capabilities unavailable in Standalone.',
                'Use TYPO3 for those capabilities or select a Standalone-capable adapter profile.',
                implode(', ', $snapshot->unavailableCapabilities),
            );
        }
        $missing = array_values(array_diff($snapshot->capabilityRequirements, $availableCapabilities));
        if ($missing !== []) {
            $diagnostics[] = $this->diagnostic(
                'configuration.snapshot_requirements_missing',
                DiagnosticSeverity::ERROR,
                'The selected snapshot requires unavailable Standalone capabilities.',
                'Install or select adapters that provide every declared capability.',
                implode(', ', $missing),
            );
        }

        return $diagnostics;
    }

    /** @param list<string> $command @param array<string, string> $environment */
    private function launchServer(array $command, array $environment): int
    {
        $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, null, $environment);
        if (!is_resource($process)) {
            return 1;
        }

        return proc_close($process);
    }

    /** @param list<string> $arguments */
    private function requestedFormat(array $arguments, string $default): string
    {
        $selected = null;
        foreach ($arguments as $index => $argument) {
            if (str_starts_with($argument, '--format=')) {
                $value = explode('=', $argument, 2)[1];
                if (!in_array($value, CliOutputFormatter::FORMATS, true)) {
                    throw new UnifiedCliException('Output format must be human, json, or sarif.');
                }

                if ($selected !== null) {
                    throw new UnifiedCliException('Option "--format" may be provided only once.');
                }
                $selected = $value;
                continue;
            }
            if ($argument === '--format' && is_string($arguments[$index + 1] ?? null)) {
                $value = $arguments[$index + 1];
                if (!in_array($value, CliOutputFormatter::FORMATS, true)) {
                    throw new UnifiedCliException('Output format must be human, json, or sarif.');
                }

                if ($selected !== null) {
                    throw new UnifiedCliException('Option "--format" may be provided only once.');
                }
                $selected = $value;
            }
        }

        return $selected ?? $default;
    }

    private function safeCommand(string $command): string
    {
        return preg_match('/^[a-z][a-z0-9]*(?:[:-][a-z0-9-]+)*$/D', $command) === 1 ? $command : 'help';
    }

    private function diagnostic(
        string $code,
        string $severity,
        string $message,
        string $remediation,
        ?string $detail = null,
    ): Diagnostic {
        return new Diagnostic(
            code: $code,
            severity: $severity,
            scope: 'cli',
            message: $message,
            detail: $detail,
            remediation: $remediation,
        );
    }

    /** @param resource $stream */
    private function streamContents(mixed $stream): string
    {
        rewind($stream);

        return (string)stream_get_contents($stream);
    }

    /** @param resource $stream */
    private function write(mixed $stream, string $message): void
    {
        fwrite($stream, $message);
    }

    private function usage(): string
    {
        return <<<'TXT'
Usage:
  typo3-fractal init [--project-root <path>] [--components-root <relative>] [--output <relative>] [--dry-run|--write]
  typo3-fractal serve [--project-root <path>] [--config <relative>] [--snapshot <relative-json>] [--snapshot-fingerprint <sha256>] [--bind 127.0.0.1:8080] [--mode static] [--watch] [--build-status <relative-json>] [--allow-scenario-writes --scenario-root <relative-directory>] [--dry-run]
  typo3-fractal doctor [--project-root <path>] [--config <relative>] [--snapshot <relative-json>] [--snapshot-fingerprint <sha256>] [--bind <loopback:port>] [--adapters] [--adapter-resolution] [--adapter-manifest <relative> ...]
  typo3-fractal validate [--project-root <path>] [--config <relative>] [--snapshot <relative-json>] [--snapshot-fingerprint <sha256>] [--adapter-manifest <relative> ...]
  typo3-fractal export [existing export options] [--project-root <path>] [--config <relative>] [--library <id>] [--include-scripts] [--snapshot <relative-json>] [--snapshot-fingerprint <sha256>] [--dry-run]
  typo3-fractal capabilities [--project-root <path>] [--config <relative>] [--snapshot <relative-json>] [--snapshot-fingerprint <sha256>]
  typo3-fractal diagnostics [--project-root <path>] [--config <relative>] [--output <relative-json>] [--dry-run|--write --confirm <sha256>]
  typo3-fractal make-adapter|make:adapter [adapter scaffold options]

Shared options:
  --format human|json        Human is default; capabilities defaults to JSON.
  doctor/validate also accept --format sarif for CI annotations.

Exit codes:
  0 success (including warnings), 1 validation/runtime failure, 2 invalid command usage.

Legacy dphillips-export and typo3-fractal-export binaries remain available throughout 1.x; use typo3-fractal export before their earliest removal in 2.0.0.
TXT;
    }
}
