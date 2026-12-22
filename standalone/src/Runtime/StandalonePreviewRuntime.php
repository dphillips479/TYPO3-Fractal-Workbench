<?php

declare(strict_types=1);

namespace Typo3Fractal\Runtime;

use Closure;
use InvalidArgumentException;
use JsonException;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\ExportRequest;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterBootstrap;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterPlan;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Runtime\CompiledAdapterRuntime;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Export\ExportOptions;
use Typo3Fractal\Export\ExportProfile;
use Typo3Fractal\Http\ComponentExportHttpEndpoint;
use Typo3Fractal\Http\ComponentPreviewHttpEndpoint;
use Typo3Fractal\Http\ComponentScenarioHttpEndpoint;
use Typo3Fractal\Http\LibraryScenarioHttpEndpoint;
use Typo3Fractal\Http\PreviewHttpResponse;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewPage;
use Typo3Fractal\Preview\Document\PreviewDocumentStrategyInterface;
use Typo3Fractal\Repository\ScenarioRepository;
use Typo3Fractal\Repository\ScenarioWriter;

final readonly class StandalonePreviewRuntime
{
    public const COMPONENTS_ROOT_ENV = 'TYPO3_FRACTAL_COMPONENTS_ROOT';
    public const PREVIEW_PATH_ENV = 'TYPO3_FRACTAL_PREVIEW_PATH';
    public const UI_PATH_ENV = 'TYPO3_FRACTAL_UI_PATH';
    public const EXPORT_PATH_ENV = 'TYPO3_FRACTAL_EXPORT_PATH';
    public const EXPORT_TARGET_ENV = 'TYPO3_FRACTAL_EXPORT_TARGET';
    public const SCENARIO_PATH_ENV = 'TYPO3_FRACTAL_SCENARIO_PATH';
    public const SCENARIO_ROOT_ENV = 'TYPO3_FRACTAL_SCENARIO_ROOT';
    public const SCENARIO_WRITES_ENV = 'TYPO3_FRACTAL_SCENARIO_WRITES';

    public function __construct(
        private ComponentPreviewHttpEndpoint $endpoint,
        private ComponentPreviewPage $page,
        private ?ComponentExportHttpEndpoint $exportEndpoint = null,
        private ?string $exportPath = null,
        private string $uiPath = '/',
        private ComponentScenarioHttpEndpoint|LibraryScenarioHttpEndpoint|null $scenarioEndpoint = null,
        private ?string $scenarioPath = null,
        private ?StandaloneAdapterPlan $adapterPlan = null,
        private string $previewPath = '/preview',
        private ?CompiledAdapterRuntime $specialistRuntime = null,
    ) {}

    /**
     * @param array<string, mixed> $configuration
     */
    public static function fromConfiguration(
        array $configuration,
        ?StandaloneAdapterPlan $adapterPlan = null,
        ?EffectiveProjectConfiguration $projectConfiguration = null,
        ?PreviewAssetCollection $previewAssets = null,
        ?PreviewDocumentStrategyInterface $previewDocumentStrategy = null,
        ?ComponentLibraryDescriptor $library = null,
    ): self
    {
        $componentsRoot = self::stringValue($configuration[self::COMPONENTS_ROOT_ENV] ?? null);
        if ($componentsRoot === null) {
            throw new InvalidArgumentException(sprintf('Set %s to the Fluid component root directory.', self::COMPONENTS_ROOT_ENV));
        }

        if (!is_dir($componentsRoot)) {
            throw new InvalidArgumentException(sprintf('Configured TYPO3 Fractal components root "%s" does not exist or is not a directory.', $componentsRoot));
        }
        $adapterPlan ??= StandaloneAdapterPlan::convention();

        $previewPath = self::stringValue($configuration[self::PREVIEW_PATH_ENV] ?? null) ?? '/preview';
        $uiPath = self::stringValue($configuration[self::UI_PATH_ENV] ?? null) ?? '/';
        $exportTarget = self::stringValue($configuration[self::EXPORT_TARGET_ENV] ?? null);
        $exportPath = self::stringValue($configuration[self::EXPORT_PATH_ENV] ?? null) ?? '/export';
        $scenarioPath = self::stringValue($configuration[self::SCENARIO_PATH_ENV] ?? null) ?? '/scenarios';
        foreach (['Preview' => $previewPath, 'UI' => $uiPath, 'Export' => $exportPath, 'Scenario' => $scenarioPath] as $label => $path) {
            if ($path === '' || $path[0] !== '/') {
                throw new InvalidArgumentException(sprintf('%s path must start with "/".', $label));
            }
        }

        $viewHelpers = new \Typo3Fractal\Renderer\StandaloneViewHelperContext($projectConfiguration?->viewHelpers ?? []);
        $renderer = $library instanceof ComponentLibraryDescriptor
            ? (new ComponentPreviewFactory())->forLibrary($library, $previewAssets, $viewHelpers)
            : (new ComponentPreviewFactory())->forComponentsRoot($componentsRoot, $previewAssets, $viewHelpers);
        $adapterRuntime = CompiledAdapterRuntime::fromCompiledRegistry(
            $adapterPlan->registry,
            new AdapterContext('standalone', $adapterPlan->registry->capabilities),
        );
        $renderer = $renderer->withAdapterRuntime($adapterRuntime);
        $repository = $library instanceof ComponentLibraryDescriptor
            ? ScenarioRepository::forLibrary($library)
            : ScenarioRepository::forComponentsRoot($componentsRoot);
        $scenarioRoot = self::stringValue($configuration[self::SCENARIO_ROOT_ENV] ?? null);
        $writesEnabled = self::stringValue($configuration[self::SCENARIO_WRITES_ENV] ?? null) === '1';
        $scenarioEndpoint = $library instanceof ComponentLibraryDescriptor
            ? new LibraryScenarioHttpEndpoint(
                [$library->id => $repository],
                $scenarioRoot,
                $writesEnabled,
                $scenarioPath,
            )
            : new ComponentScenarioHttpEndpoint(
                $repository,
                new ScenarioWriter($repository, $scenarioRoot, $writesEnabled),
                $scenarioPath,
            );
        $exportProfile = self::exportProfile($projectConfiguration);
        $profileOptions = $exportTarget !== null && $projectConfiguration instanceof EffectiveProjectConfiguration
            ? new ExportOptions(
                $exportProfile,
                configurationDigest: 'sha256:' . ResolvedFractalConfiguration::fromEffective(
                    $projectConfiguration,
                    'standalone',
                )->settingsFingerprint(),
            )
            : null;

        return new self(
            endpoint: new ComponentPreviewHttpEndpoint($renderer, $previewPath),
            page: new ComponentPreviewPage(
                renderer: $renderer,
                previewPath: $previewPath,
                exportPath: $exportTarget === null ? null : $exportPath,
                scenarioPath: $scenarioPath,
                adapterPlan: $adapterPlan,
                projectConfiguration: $projectConfiguration,
                previewDocumentStrategy: $previewDocumentStrategy,
                inspectorControls: $adapterRuntime->inspectorControls(),
            ),
            exportEndpoint: $exportTarget === null ? null : new ComponentExportHttpEndpoint(
                $renderer,
                $exportTarget,
                $exportPath,
                profileOptions: $profileOptions,
                exportContributionResolver: Closure::fromCallable(static fn (array $componentIdentifiers): array =>
                    $adapterRuntime->exportContributions(new ExportRequest(
                        $adapterRuntime->context(),
                        $exportProfile->value,
                        $componentIdentifiers,
                    ))
                ),
                includeScripts: $previewDocumentStrategy?->policy($renderer->previewAssets())->mode === 'interactive',
            ),
            exportPath: $exportTarget === null ? null : $exportPath,
            uiPath: $uiPath,
            scenarioEndpoint: $scenarioEndpoint,
            scenarioPath: $scenarioPath,
            adapterPlan: $adapterPlan,
            previewPath: $previewPath,
            specialistRuntime: $adapterRuntime,
        );
    }

    /**
     * The project configuration and bootstrap are trusted local objects. HTTP
     * request data has no typed path into this factory.
     *
     * @param array<string, mixed> $runtimeConfiguration
     */
    public static function fromTrustedProjectConfiguration(
        array $runtimeConfiguration,
        EffectiveProjectConfiguration $projectConfiguration,
        StandaloneAdapterBootstrap $adapterBootstrap,
    ): self {
        return self::fromConfiguration(
            $runtimeConfiguration,
            $adapterBootstrap->compile($projectConfiguration),
            $projectConfiguration,
        );
    }

    public static function handleCurrentRequest(): PreviewHttpResponse
    {
        return self::handleConfiguredRequest(
            self::configurationFromGlobals(),
            (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            (string)($_SERVER['REQUEST_URI'] ?? '/preview'),
            self::requestBody(),
            self::requestContentType(),
        );
    }

    public static function emitCurrentRequest(): void
    {
        self::handleCurrentRequest()->emit();
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public static function handleConfiguredRequest(
        array $configuration,
        string $method,
        string $requestTarget,
        string $body,
        ?string $contentType = null,
    ): PreviewHttpResponse {
        try {
            return self::fromConfiguration($configuration)->handle($method, $requestTarget, $body, $contentType);
        } catch (InvalidArgumentException $exception) {
            return PreviewHttpResponse::json(500, [
                'error' => [
                    'code' => 'runtime_not_configured',
                    'message' => $exception->getMessage(),
                ],
            ]);
        }
    }

    public function handle(
        string $method,
        string $requestTarget,
        string $body,
        ?string $contentType = null,
    ): PreviewHttpResponse
    {
        $path = $this->normalizePath($this->pathFromTarget($requestTarget));
        if ($path === $this->normalizePath($this->uiPath)) {
            if (strtoupper($method) !== 'GET') {
                return PreviewHttpResponse::json(405, [
                    'error' => [
                        'code' => 'method_not_allowed',
                        'message' => 'The TYPO3 Fractal preview UI must be requested with GET.',
                    ],
                ], ['Allow' => 'GET']);
            }

            return PreviewHttpResponse::html(200, $this->page->render(), [
                'Content-Security-Policy' => "frame-src 'none'",
            ]);
        }

        if ($this->exportEndpoint !== null && $this->exportPath !== null && $path === $this->normalizePath($this->exportPath)) {
            return $this->exportEndpoint->handle($method, $requestTarget, $body);
        }
        if ($this->scenarioEndpoint !== null
            && $this->scenarioPath !== null
            && $path === $this->normalizePath($this->scenarioPath)
        ) {
            return $this->scenarioEndpoint->handle($method, $requestTarget, $body, $contentType)
                ->toPreviewHttpResponse();
        }

        if ($path === $this->normalizePath($this->previewPath)) {
            $activationDenial = $this->denyHttpAdapterActivation($method, $body);
            if ($activationDenial instanceof PreviewHttpResponse) {
                return $activationDenial;
            }
        }

        return $this->endpoint->handle($method, $requestTarget, $body);
    }

    public function adapterPlan(): ?StandaloneAdapterPlan
    {
        return $this->adapterPlan;
    }

    public function adapterRuntime(): ?CompiledAdapterRuntime
    {
        return $this->specialistRuntime;
    }

    private static function stringValue(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private static function exportProfile(?EffectiveProjectConfiguration $configuration): ExportProfile
    {
        $profile = $configuration?->exportProfile;

        return $profile === null || $profile === 'default'
            ? ExportProfile::SOURCE
            : ExportProfile::from($profile);
    }

    /**
     * @return array<string, string>
     */
    private static function configurationFromGlobals(): array
    {
        $configuration = [];
        foreach ([
            self::COMPONENTS_ROOT_ENV,
            self::PREVIEW_PATH_ENV,
            self::UI_PATH_ENV,
            self::EXPORT_PATH_ENV,
            self::EXPORT_TARGET_ENV,
            self::SCENARIO_PATH_ENV,
            self::SCENARIO_ROOT_ENV,
            self::SCENARIO_WRITES_ENV,
        ] as $name) {
            $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);
            if (is_string($value)) {
                $configuration[$name] = $value;
            }
        }

        return $configuration;
    }

    private static function requestBody(): string
    {
        $body = file_get_contents('php://input');

        return is_string($body) ? $body : '';
    }

    private static function requestContentType(): ?string
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? null;

        return is_string($contentType) && trim($contentType) !== '' ? $contentType : null;
    }

    private function pathFromTarget(string $requestTarget): string
    {
        $path = parse_url($requestTarget, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '/';
        }

        return $path;
    }

    private function normalizePath(string $path): string
    {
        return rtrim($path, '/') ?: '/';
    }

    private function denyHttpAdapterActivation(string $method, string $body): ?PreviewHttpResponse
    {
        if (strtoupper($method) !== 'POST' || trim($body) === '') {
            return null;
        }
        try {
            $payload = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($payload) || array_is_list($payload)) {
            return null;
        }
        $forbidden = [
            'adapter',
            'adapterId',
            'adapterClass',
            'adapterIds',
            'adapters',
            'bootstrap',
            'capabilities',
            'class',
            'command',
            'commands',
            'credentials',
            'enabledAdapters',
            'factory',
            'renderer',
            'root',
            'roots',
            'service',
            'services',
        ];
        foreach ($forbidden as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }

            return PreviewHttpResponse::json(400, [
                'error' => [
                    'code' => 'adapter_activation_forbidden',
                    'message' => 'Adapter activation fields are forbidden in HTTP requests.',
                ],
            ]);
        }

        return null;
    }
}
