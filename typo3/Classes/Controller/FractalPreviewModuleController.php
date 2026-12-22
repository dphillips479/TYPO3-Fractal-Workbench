<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Controller;

use DPhillips\Typo3Fractal\Configuration\Typo3FractalConfigurationResolver;
use DPhillips\Typo3Fractal\EventListener\PreviewAssetCspListener;
use DPhillips\Typo3Fractal\Security\Typo3PreviewPolicy;
use DPhillips\Typo3Fractal\Service\ComponentRootResolver;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\ConsumableNonce;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Typo3Fractal\Accessibility\AccessibilityWorkspace;
use Typo3Fractal\Adapter\Provider\ExportRequest;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterPlan;
use Typo3Fractal\Cli\ConfigurationSnapshotCommand;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Documentation\ExtensionReadmeBrowser;
use Typo3Fractal\Documentation\ExtensionReadmeBrowserPage;
use Typo3Fractal\Export\ExportOptions;
use Typo3Fractal\Export\ExportProfile;
use Typo3Fractal\Http\ComponentExportHttpEndpoint;
use Typo3Fractal\Http\ComponentPreviewHttpEndpoint;
use Typo3Fractal\Http\LibraryScenarioHttpEndpoint;
use Typo3Fractal\Preview\Accessibility\AccessibilityReviewPage;
use Typo3Fractal\Preview\ComponentPreviewPage;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\Editorial\EditorReviewPage;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;
use Typo3Fractal\Preview\Selection\AdapterChoice;
use Typo3Fractal\Preview\Selection\ReviewSelection;
use Typo3Fractal\Preview\Selection\SelectionDimension;
use Typo3Fractal\Preview\Selection\SelectionOption;
use Typo3Fractal\Repository\ScenarioRepository;

#[AsController]
final readonly class FractalPreviewModuleController
{
    public function __construct(
        private ComponentRootResolver $componentRootResolver,
        private UriBuilder $uriBuilder,
        private PreviewRendererSelector $previewRendererSelector,
        private Typo3FractalConfigurationResolver $configurationResolver,
        private ConfigurationSnapshotCommand $configurationSnapshotCommand,
        private SiteFinder $siteFinder,
        private ?PreviewAssetCspListener $previewAssetCspListener = null,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $request = $this->requestWithSite($request);
        $configuration = $this->configurationResolver->resolve($request, $this->runtimeSelection($request));
        $prepared = $this->previewRendererSelector->prepare($request, $configuration);
        $request = $prepared->request;
        $configuration = $prepared->configuration;
        $routeArguments = $this->siteRouteArguments($request);
        $previewUri = (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal.preview', $routeArguments);
        $exportUri = (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal.export', $routeArguments);
        $scenarioUri = (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal.scenario', $routeArguments);
        $configurationSnapshotUri = $configuration->sourceSite !== null
            ? (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal.configuration-snapshot', $routeArguments)
            : null;
        $documentationUri = $this->isAdminBackendUser()
            ? (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal.documentation', $routeArguments)
            : null;
        [$scriptNonce, $styleNonce] = $this->nonceAttributes($request);
        if (($request->getQueryParams()['view'] ?? null) === 'editor') {
            $developerArguments = $routeArguments;
            $editorArguments = [...$developerArguments, 'view' => 'editor'];

            return new HtmlResponse((new EditorReviewPage(
                renderer: $prepared->renderer,
                developerPath: (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal', $developerArguments),
                editorPath: (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal', $editorArguments),
                selectedComponent: $this->selectedComponent($request),
                styleNonce: $styleNonce,
                labels: $this->previewLabels(),
            ))->render());
        }
        if (($request->getQueryParams()['view'] ?? null) === 'accessibility') {
            $developerArguments = $routeArguments;
            $workspaceArguments = [...$developerArguments, 'view' => 'accessibility'];
            return new HtmlResponse((new AccessibilityReviewPage(
                workspace: new AccessibilityWorkspace([]),
                developerPath: (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal', $developerArguments),
                workspacePath: (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal', $workspaceArguments),
                filter: $this->accessibilityFilter($request),
                styleNonce: $styleNonce,
                labels: $this->previewLabels(),
            ))->render());
        }
        $previewPolicy = Typo3PreviewPolicy::fromRequest($request, $configuration);
        $this->previewAssetCspListener?->remember(
            $request,
            $previewPolicy->strategy->policy($prepared->renderer->previewAssets()),
            $previewPolicy->allowedOrigins,
        );
        $adapterPlan = new StandaloneAdapterPlan(
            $prepared->registry,
            [],
            [],
            $configuration->effective->provenance,
        );

        return (new HtmlResponse((new ComponentPreviewPage(
            renderer: $prepared->renderer,
            previewPath: $previewUri,
            exportPath: $exportUri,
            scriptNonce: $scriptNonce,
            styleNonce: $styleNonce,
            documentationPath: $documentationUri,
            scenarioPath: $scenarioUri,
            labels: $this->previewLabels(),
            resolvedConfiguration: $configuration,
            configurationSnapshotPath: $configurationSnapshotUri,
            previewDocumentStrategy: $previewPolicy->strategy,
            adapterPlan: $adapterPlan,
            projectConfiguration: $configuration->effective,
            reviewSelection: $this->reviewSelection($request, $configuration, $adapterPlan, $prepared->libraries),
            inspectorControls: $prepared->adapters->inspectorControls(),
            initialComponent: $this->selectedComponent($request),
            editorReviewPath: (string)$this->uriBuilder->buildUriFromRoute(
                'web_typo3_fractal',
                [...$routeArguments, 'view' => 'editor'],
            ),
            documentationLocale: $this->documentationLocale($request),
            nativeContentPath: isset($routeArguments['id'])
                ? (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal.native-content', $routeArguments)
                : null,
            accessibilityReviewPath: (string)$this->uriBuilder->buildUriFromRoute(
                'web_typo3_fractal',
                [...$routeArguments, 'view' => 'accessibility'],
            ),
        ))->render()))->withAddedHeader('Content-Security-Policy', "frame-src 'none'");
    }

    public function preview(ServerRequestInterface $request): ResponseInterface
    {
        $request = $this->requestWithSite($request);
        $preview = (new ComponentPreviewHttpEndpoint($this->renderer($request), '/preview'))->handle(
            (string)$request->getMethod(),
            '/preview',
            (string)$request->getBody(),
        );

        return new JsonResponse($preview->payload, $preview->statusCode, $preview->headers);
    }

    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $request = $this->requestWithSite($request);
        $configuration = $this->configurationResolver->resolve($request, $this->runtimeSelection($request));
        $prepared = $this->previewRendererSelector->prepare($request, $configuration);
        $configuration = $prepared->configuration;
        $export = (new ComponentExportHttpEndpoint(
            $prepared->renderer,
            $this->exportTargetDirectory(),
            '/export',
            new ExportOptions(ExportProfile::from($configuration->effective->exportProfile === 'default' ? 'source' : $configuration->effective->exportProfile), configurationDigest: 'sha256:' . $configuration->settingsFingerprint()),
            exportContributionResolver: static fn(array $ids): array => $prepared->adapters->exportContributions(
                new ExportRequest($prepared->adapters->context(), $configuration->effective->exportProfile === 'default' ? 'source' : $configuration->effective->exportProfile, $ids),
            ),
            includeScripts: Typo3PreviewPolicy::fromRequest($request, $configuration)->strategy
                ->policy($prepared->renderer->previewAssets())->mode === 'interactive',
        ))->handle(
            (string)$request->getMethod(),
            '/export',
            (string)$request->getBody(),
        );

        return new JsonResponse($export->payload, $export->statusCode, $export->headers);
    }

    public function scenario(ServerRequestInterface $request): ResponseInterface
    {
        $request = $this->requestWithSite($request);
        $scenario = $this->scenarioEndpoint($request)->handle(
            (string)$request->getMethod(),
            $this->scenarioRequestTarget($request),
            (string)$request->getBody(),
            $request->getHeaderLine('Content-Type'),
        );

        return new JsonResponse($scenario->payload, $scenario->statusCode, $scenario->headers);
    }

    public function documentation(ServerRequestInterface $request): ResponseInterface
    {
        $request = $this->requestWithSite($request);
        [$scriptNonce, $styleNonce] = $this->nonceAttributes($request);
        if (!$this->isAdminBackendUser()) {
            return new HtmlResponse($this->forbiddenDocumentationPage($styleNonce, $this->previewLabels()), 403);
        }

        $previewUri = (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal', $this->siteRouteArguments($request));
        $documents = (new ExtensionReadmeBrowser($this->extensionRoot()))->documents();

        return new HtmlResponse((new ExtensionReadmeBrowserPage($documents, $previewUri, $scriptNonce, $styleNonce))->render());
    }

    public function configurationSnapshot(ServerRequestInterface $request): ResponseInterface
    {
        $request = $this->requestWithSite($request);
        try {
            $configuration = $this->configurationResolver->resolve($request, $this->runtimeSelection($request));
            $json = $this->configurationSnapshotCommand->render(
                $configuration,
                ['fluid.core'],
                $this->unavailableSnapshotCapabilities($configuration),
            );
        } catch (\Throwable) {
            return new JsonResponse([
                'error' => [
                    'code' => 'configuration.snapshot-export-failed',
                    'message' => 'The selected TYPO3 Site configuration snapshot could not be exported.',
                ],
            ], 400);
        }

        $filename = sprintf('typo3-fractal-%s.json', $configuration->sourceSite);

        return (new HtmlResponse($json))
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Content-Disposition', sprintf('attachment; filename="%s"', $filename))
            ->withHeader('Cache-Control', 'private, no-store');
    }

    private function renderer(
        ServerRequestInterface $request,
        ?ResolvedFractalConfiguration $configuration = null,
    ): ComponentPreviewRenderer {
        $configuration ??= $this->configurationResolver->resolve($request, $this->runtimeSelection($request));

        return $this->previewRendererSelector->forRequest($request, $configuration);
    }

    /** @return list<string> */
    private function unavailableSnapshotCapabilities(ResolvedFractalConfiguration $configuration): array
    {
        $capabilities = ['runtime.typo3', 'typo3.request'];
        if ($configuration->effective->renderer === PreviewRendererSelector::NATIVE) {
            $capabilities[] = 'renderer.typo3-native';
        }
        sort($capabilities, SORT_STRING);

        return $capabilities;
    }

    private function scenarioEndpoint(ServerRequestInterface $request): LibraryScenarioHttpEndpoint
    {
        $configuration = $this->configurationResolver->resolve($request, $this->runtimeSelection($request));
        $prepared = $this->previewRendererSelector->prepare($request, $configuration);
        $repositories = [];
        foreach ($prepared->libraries as $library) {
            $repositories[$library->id] = ScenarioRepository::forLibrary($library);
        }

        return new LibraryScenarioHttpEndpoint(
            $repositories,
            $this->componentsRoot($prepared->request),
            $this->componentRootResolver->scenarioWritesEnabled(),
            '/scenarios',
        );
    }

    private function componentsRoot(ServerRequestInterface $request): string
    {
        return $this->componentRootResolver->componentsRoot($request);
    }

    private function scenarioRequestTarget(ServerRequestInterface $request): string
    {
        $query = parse_url((string)$request->getRequestTarget(), PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return '/scenarios';
        }

        $endpointParts = [];
        foreach (explode('&', $query) as $part) {
            [$encodedName] = array_pad(explode('=', $part, 2), 1, '');
            // These dimensions already govern request-local preparation; they
            // are not parameters of the neutral scenario resource contract.
            if (in_array(urldecode($encodedName), ['token', 'id', 'library', 'language', 'theme', 'adapterProfile', 'view', 'filter'], true)) {
                continue;
            }
            $endpointParts[] = $part;
        }

        return '/scenarios' . ($endpointParts !== [] ? '?' . implode('&', $endpointParts) : '');
    }

    private function extensionRoot(): string
    {
        return $this->componentRootResolver->extensionRoot();
    }

    /**
     * @return array{id: positive-int}|array{}
     */
    private function siteRouteArguments(ServerRequestInterface $request): array
    {
        $parsedBody = $request->getParsedBody();
        $pageId = $request->getQueryParams()['id'] ?? (is_array($parsedBody) ? ($parsedBody['id'] ?? null) : null);
        $pageId = is_int($pageId) || (is_string($pageId) && ctype_digit($pageId)) ? (int)$pageId : 0;

        $arguments = $pageId > 0 ? ['id' => $pageId] : [];
        foreach (['library', 'language', 'theme', 'adapterProfile', 'component', 'view', 'filter'] as $key) {
            $value = $request->getQueryParams()[$key] ?? null;
            if (is_string($value) && $value !== '' && strlen($value) <= 180
                && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $value) === 1
            ) {
                $arguments[$key] = $value;
            }
        }

        return $arguments;
    }

    /**
     * TYPO3 14 backend sub-routes do not always carry the resolved Site even
     * when the trusted module page id is present. Resolve it explicitly so
     * every endpoint uses the same Site settings as the module document.
     */
    private function requestWithSite(ServerRequestInterface $request): ServerRequestInterface
    {
        if ($request->getAttribute('site') instanceof Site) {
            return $request;
        }
        $arguments = $this->siteRouteArguments($request);
        $pageId = $arguments['id'] ?? null;
        if (!is_int($pageId) || $pageId <= 0) {
            return $request;
        }
        try {
            return $request->withAttribute('site', $this->siteFinder->getSiteByPageId($pageId));
        } catch (\Throwable) {
            return $request;
        }
    }

    /** @return array<string, string|null> */
    private function runtimeSelection(ServerRequestInterface $request): array
    {
        $profile = $request->getQueryParams()['adapterProfile'] ?? null;
        if (!is_string($profile) || $profile === '') {
            return [];
        }

        return ['adapterProfile' => $profile];
    }

    /** @param list<\Typo3Fractal\Component\ComponentLibraryDescriptor> $runtimeLibraries */
    private function reviewSelection(
        ServerRequestInterface $request,
        ResolvedFractalConfiguration $configuration,
        StandaloneAdapterPlan $adapterPlan,
        array $runtimeLibraries = [],
    ): ReviewSelection {
        $labels = $this->previewLabels();
        $query = $request->getQueryParams();
        $site = $request->getAttribute('site');
        $currentSite = is_object($site) && method_exists($site, 'getIdentifier')
            ? (string)$site->getIdentifier()
            : ($configuration->sourceSite ?? 'site');
        $sites = [];
        try {
            foreach ($this->siteFinder->getAllSites() as $candidate) {
                $rootPageId = $candidate->getRootPageId();
                if ($rootPageId <= 0 || isset($sites[$rootPageId])) {
                    continue;
                }
                try {
                    // Page IDs are the transport identity. Multiple Site records
                    // can share one root; show the same Site Core will resolve.
                    $resolvedSite = $this->siteFinder->getSiteByPageId($rootPageId);
                } catch (\TYPO3\CMS\Core\Exception\SiteNotFoundException) {
                    continue;
                }
                $sites[$rootPageId] = [
                    'value' => (string)$rootPageId,
                    'label' => (string)$resolvedSite->getIdentifier(),
                    'selected' => (string)$resolvedSite->getIdentifier() === $currentSite,
                ];
            }
        } catch (\Throwable) {
            // A request may legitimately have no persisted Site registry yet.
        }
        if (!in_array(true, array_column($sites, 'selected'), true)) {
            // Opening the module without a page uses installation defaults.
            // Do not silently borrow a different Site's configuration.
            $pageId = (string)($this->siteRouteArguments($request)['id'] ?? 0);
            $sites[$pageId] = ['value' => $pageId, 'label' => $this->previewLabels()->label('selection.noSite'), 'selected' => true];
        }
        usort($sites, static fn(array $left, array $right): int => $left['label'] <=> $right['label']);

        $availableLibraries = $runtimeLibraries === [] ? $configuration->effective->libraries : array_column($runtimeLibraries, null, 'id');
        $libraryIds = array_keys($availableLibraries);
        $allLibraries = count($libraryIds) > 1;
        $librarySelection = $this->selectedQueryValue($query, 'library', $allLibraries ? ['workspace', ...$libraryIds] : $libraryIds, $allLibraries ? 'workspace' : $libraryIds[0]);
        $libraries = $allLibraries ? [new SelectionOption('workspace', $labels->label('dashboard.allLibraries'), $librarySelection === 'workspace')] : [];
        foreach ($availableLibraries as $id => $library) {
            $libraries[] = new SelectionOption($id, strtoupper($library->alias) . ' — ' . $id, $id === $librarySelection);
        }

        $languages = [];
        if (is_object($site) && method_exists($site, 'getLanguages')) {
            foreach ($site->getLanguages() as $language) {
                if (!$language->enabled()) {
                    continue;
                }
                $languageId = (string)$language->getLanguageId();
                $languages[$languageId] = method_exists($language, 'getTitle')
                    ? (string)$language->getTitle()
                    : $languageId;
            }
        }
        if ($languages === []) {
            $languages['0'] = $labels->label('selection.default');
        }
        $languageSelection = $this->selectedQueryValue($query, 'language', array_map('strval', array_keys($languages)), (string)($request->getAttribute('language')?->getLanguageId() ?? array_key_first($languages)));

        $themes = ['system' => $labels->label('theme.system'), 'light' => $labels->label('theme.light'), 'dark' => $labels->label('theme.dark')];
        $themeSelection = $this->selectedQueryValue($query, 'theme', array_keys($themes), 'system');

        $profiles = $configuration->effective->adapterProfiles;
        $profileSelection = $configuration->effective->adapterProfile;
        if ($profiles === [] || $profileSelection === null) {
            $profileOptions = [new SelectionOption('none', $labels->label('selection.noAdapterProfile'), true)];
        } else {
            $profileOptions = [];
            foreach ($profiles as $id => $profile) {
                $profileOptions[] = new SelectionOption($id, $profile->label, $id === $profileSelection);
            }
        }

        $dimensions = [
            new SelectionDimension('id', $labels->label('selection.site'), array_map(
                static fn(array $candidate): SelectionOption => new SelectionOption(
                    $candidate['value'],
                    $candidate['label'],
                    $candidate['selected'],
                ),
                $sites,
            ), source: 'TYPO3 Site registry'),
            new SelectionDimension('library', $labels->label('selection.library'), $libraries, $this->inherited($configuration, '/libraries'), $this->source($configuration, '/libraries')),
            new SelectionDimension('language', $labels->label('selection.language'), array_map(
                static fn(string $label, int|string $id): SelectionOption => new SelectionOption((string)$id, $label, (string)$id === $languageSelection),
                $languages,
                array_keys($languages),
            ), source: 'TYPO3 Site languages'),
            new SelectionDimension('theme', $labels->label('selection.theme'), array_map(
                static fn(string $label, string $id): SelectionOption => new SelectionOption($id, $label, $id === $themeSelection),
                $themes,
                array_keys($themes),
            ), source: 'Review link'),
            new SelectionDimension('adapterProfile', $labels->label('selection.adapterProfile'), $profileOptions, $this->inherited($configuration, '/adapters/profile'), $this->source($configuration, '/adapters/profile')),
        ];

        return new ReviewSelection($dimensions, $this->adapterChoices($adapterPlan));
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string> $allowed
     */
    private function selectedQueryValue(array $query, string $key, array $allowed, string $fallback): string
    {
        $candidate = $query[$key] ?? $fallback;

        return is_string($candidate) && in_array($candidate, $allowed, true) ? $candidate : $fallback;
    }

    private function selectedComponent(ServerRequestInterface $request): ?string
    {
        $component = $request->getQueryParams()['component'] ?? null;

        return is_string($component) && strlen($component) <= 180
            && preg_match('/^[A-Za-z][A-Za-z0-9]*(?:[._:-][A-Za-z0-9]+)*$/D', $component) === 1
                ? $component
                : null;
    }

    private function documentationLocale(ServerRequestInterface $request): string
    {
        $site = $request->getAttribute('site');
        $requestedId = (string)($request->getQueryParams()['language'] ?? '0');
        if (is_object($site) && method_exists($site, 'getLanguages')) {
            foreach ($site->getLanguages() as $language) {
                if ((string)$language->getLanguageId() !== $requestedId || !method_exists($language, 'getLocale')) {
                    continue;
                }
                $locale = $language->getLocale();
                $name = is_object($locale) && method_exists($locale, 'getName')
                    ? (string)$locale->getName()
                    : (string)$locale;
                $normalized = str_replace('_', '-', $name);
                if (preg_match('/^([a-z]{2,3})(?:-([A-Za-z]{2}))?/D', $normalized, $matches) === 1) {
                    return isset($matches[2]) ? $matches[1] . '-' . strtoupper($matches[2]) : $matches[1];
                }
            }
        }

        return 'en';
    }

    private function accessibilityFilter(ServerRequestInterface $request): string
    {
        $filter = $request->getQueryParams()['filter'] ?? 'all';

        return is_string($filter) && in_array($filter, ['all', 'failed', 'unreviewed', 'automated-only', 'manually-confirmed'], true)
            ? $filter
            : 'all';
    }

    /** @return list<AdapterChoice> */
    private function adapterChoices(StandaloneAdapterPlan $plan): array
    {
        $registry = $plan->registry->toArray();
        $selected = array_values($registry['selection']);
        $choices = [];
        $known = [];
        foreach ($registry['active'] as $active) {
            $descriptor = $active['descriptor'];
            $metadata = $descriptor['metadata'];
            $id = $descriptor['id'];
            $known[$id] = true;
            $choices[] = new AdapterChoice(
                id: $id,
                label: $metadata['label'],
                description: $metadata['description'],
                packageVersion: $metadata['packageVersion'],
                apiVersion: $descriptor['apiVersion'],
                capabilities: $descriptor['provides'],
                requiredOptions: $metadata['requiredOptions'],
                trust: $metadata['trust'],
                supportedPhp: $metadata['compatibility']['php'],
                supportedTypo3: $metadata['compatibility']['typo3'],
                selected: in_array($id, $selected, true),
            );
        }
        foreach ($registry['diagnostics'] as $diagnostic) {
            $id = $diagnostic['adapterId'] ?? null;
            if (!is_string($id) || isset($known[$id])) {
                continue;
            }
            $choices[] = new AdapterChoice(
                id: $id,
                label: ucwords(str_replace(['.', '_', '-'], ' ', $id)),
                description: $this->previewLabels()->label('adapter.unavailableDescription'),
                packageVersion: 'unknown',
                apiVersion: 1,
                capabilities: [],
                requiredOptions: [],
                trust: 'project',
                supportedPhp: 'unknown',
                supportedTypo3: [],
                selected: false,
                compatible: false,
                reason: trim(implode(' ', array_filter([$diagnostic['message'] ?? null, $diagnostic['detail'] ?? null]))),
            );
        }
        usort($choices, static fn(AdapterChoice $left, AdapterChoice $right): int => $left->label <=> $right->label);

        return $choices;
    }

    private function source(ResolvedFractalConfiguration $configuration, string $pointer): string
    {
        foreach ($configuration->values() as $value) {
            if ($value->pointer === $pointer || str_starts_with($value->pointer, $pointer . '/')) {
                return $value->origin->label;
            }
        }

        return 'Effective configuration';
    }

    private function inherited(ResolvedFractalConfiguration $configuration, string $pointer): bool
    {
        return !str_starts_with($this->source($configuration, $pointer), 'TYPO3 Site');
    }

    private function exportTargetDirectory(): string
    {
        return Environment::getVarPath() . '/transient/typo3-fractal-exports';
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function nonceAttributes(ServerRequestInterface $request): array
    {
        $nonce = $request->getAttribute('nonce');

        return [
            $nonce instanceof ConsumableNonce ? $nonce->consumeInline(Directive::ScriptSrcElem) : null,
            $nonce instanceof ConsumableNonce ? $nonce->consumeInline(Directive::StyleSrcElem) : null,
        ];
    }

    private function isAdminBackendUser(): bool
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!is_object($backendUser)) {
            return false;
        }
        if (method_exists($backendUser, 'isAdmin')) {
            return (bool)$backendUser->isAdmin();
        }
        $user = $backendUser->user ?? null;

        return is_array($user) && !empty($user['admin']);
    }

    private function previewLabels(): PreviewLabelCatalog
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        if (!is_object($languageService) || !method_exists($languageService, 'sL')) {
            return new PreviewLabelCatalog();
        }

        $languageTag = $this->backendLanguageTag();
        $german = str_starts_with(strtolower($languageTag), 'de');
        $translations = $german ? PreviewLabelCatalog::germanLabels() : [];
        $translated = false;
        $labelPrefix = 'LLL:EXT:typo3_fractal/Resources/Private/Language/locallang_fractal.xlf:';
        foreach (PreviewLabelCatalog::englishLabels() as $key => $fallback) {
            $translation = (string)$languageService->sL($labelPrefix . $key);
            if (trim($translation) !== '' && $translation !== $labelPrefix . $key && $translation !== $fallback) {
                try {
                    // An installed language pack can lag behind the extension's
                    // message contract. Keep the shipped label in that case.
                    new PreviewLabelCatalog($languageTag, [$key => $translation]);
                } catch (\InvalidArgumentException) {
                    continue;
                }
                $translations[$key] = $translation;
                $translated = true;
            }
        }

        // The shipped German catalogue also works before a TYPO3 language pack
        // is installed. Unsupported untranslated locales describe English output.
        return new PreviewLabelCatalog($german || $translated ? $languageTag : 'en', $translations);
    }

    private function backendLanguageTag(): string
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        $locale = is_object($languageService) && method_exists($languageService, 'getLocale')
            ? $languageService->getLocale()
            : null;
        $languageTag = is_object($locale) && method_exists($locale, 'getName')
            ? str_replace('_', '-', (string)$locale->getName())
            : 'en';

        return preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $languageTag) === 1
            ? $languageTag
            : 'en';
    }

    private function forbiddenDocumentationPage(?string $styleNonce, PreviewLabelCatalog $labels): string
    {
        $nonceAttribute = $styleNonce !== null && $styleNonce !== ''
            ? ' nonce="' . htmlspecialchars($styleNonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            : '';
        $languageTag = htmlspecialchars($labels->languageTag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = htmlspecialchars($labels->label('documentation.unavailable'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $message = htmlspecialchars($labels->label('documentation.adminOnly'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="' . $languageTag . '"><head><meta charset="utf-8"><title>' . $title . '</title><style' . $nonceAttribute . '>body{margin:0;padding:24px;font:14px system-ui,sans-serif;color:#18212b;background:#f7f8fa}.message{max-width:680px;padding:18px;border:1px solid #d8dde3;border-radius:6px;background:#fff}</style></head><body><div class="message"><h1>' . $title . '</h1><p>' . $message . '</p></div></body></html>';
    }
}
