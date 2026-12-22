<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use RuntimeException;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;

use const DIRECTORY_SEPARATOR;

final readonly class Typo3ExtensionComponentAdapter
{
    private string $extensionKey;
    private string $extensionRoot;
    private string $relativeComponentsPath;

    public function __construct(
        string $extensionKey,
        string $extensionRoot,
        string $relativeComponentsPath = 'Resources/Private/Components',
        private ComponentDiscovery $componentDiscovery = new ComponentDiscovery(),
    ) {
        $extensionKey = trim($extensionKey);
        if ($extensionKey === '') {
            throw new InvalidArgumentException('The TYPO3 extension key must not be empty.');
        }
        if (!preg_match('/^[a-z0-9_]+$/', $extensionKey)) {
            throw new InvalidArgumentException('The TYPO3 extension key must contain only lowercase letters, numbers, and underscores.');
        }

        $extensionRoot = rtrim($extensionRoot, DIRECTORY_SEPARATOR);
        if (!is_dir($extensionRoot)) {
            throw new InvalidArgumentException(sprintf('The TYPO3 extension root "%s" does not exist or is not a directory.', $extensionRoot));
        }

        $relativeComponentsPath = trim(str_replace('\\', '/', $relativeComponentsPath), '/');
        if ($relativeComponentsPath === '') {
            throw new InvalidArgumentException('The component path inside the extension must not be empty.');
        }

        $this->extensionKey = $extensionKey;
        $this->extensionRoot = $extensionRoot;
        $this->relativeComponentsPath = $relativeComponentsPath;
    }

    public function componentsRoot(): string
    {
        return $this->extensionRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $this->relativeComponentsPath);
    }

    /**
     * @return list<ComponentDefinition>
     */
    public function discover(): array
    {
        return $this->componentDiscovery->discover($this->componentsRoot());
    }

    public function v14Configuration(
        string $collectionNamespace,
        int $priority = 10,
        ?string $templateNamePattern = null,
        bool $additionalArgumentsAllowed = false,
    ): Typo3ComponentCollectionConfiguration {
        return Typo3ComponentCollectionConfiguration::forExtension(
            collectionNamespace: $collectionNamespace,
            extensionKey: $this->extensionKey,
            relativeComponentsPath: $this->relativeComponentsPath,
            priority: $priority,
            templateNamePattern: $templateNamePattern,
            additionalArgumentsAllowed: $additionalArgumentsAllowed,
        );
    }

    /**
     * @return array<string, string>
     */
    public function componentCollectionFiles(
        string $collectionNamespace,
        string $classNamespace,
        string $className = 'FractalComponentCollection',
        int $priority = 10,
        ?string $templateNamePattern = null,
        bool $additionalArgumentsAllowed = false,
    ): array {
        $className = trim($className);

        return [
            'Configuration/Fluid/ComponentCollections.php' => $this->v14Configuration(
                collectionNamespace: $collectionNamespace,
                priority: $priority,
                templateNamePattern: $templateNamePattern,
                additionalArgumentsAllowed: $additionalArgumentsAllowed,
            )->toPhpFile(),
            sprintf('Classes/Component/%s.php', $className) => $this->v13CollectionClassPhp($classNamespace, $className),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function writeComponentCollectionFiles(
        string $collectionNamespace,
        string $classNamespace,
        string $className = 'FractalComponentCollection',
        int $priority = 10,
        ?string $templateNamePattern = null,
        bool $additionalArgumentsAllowed = false,
    ): array {
        return $this->writeFiles($this->componentCollectionFiles(
            collectionNamespace: $collectionNamespace,
            classNamespace: $classNamespace,
            className: $className,
            priority: $priority,
            templateNamePattern: $templateNamePattern,
            additionalArgumentsAllowed: $additionalArgumentsAllowed,
        ));
    }

    /**
     * @return array<string, string>
     */
    public function backendModuleFiles(
        string $classNamespace,
        string $className = 'FractalPreviewModuleController',
        string $moduleIdentifier = 'web_typo3_fractal',
        string $modulePath = '/module/web/dphillips',
        string $parent = 'web',
        string $previewRoute = 'preview',
        string $exportRoute = 'export',
        string $documentationRoute = 'documentation',
        string $scenarioRoute = 'scenario',
        bool $scenarioWritesEnabled = false,
    ): array {
        $classNamespace = $this->validatedClassNamespace($classNamespace);
        $className = $this->validatedClassName($className);
        $moduleIdentifier = $this->validatedIdentifier($moduleIdentifier, 'TYPO3 backend module identifier');
        $parent = $this->validatedIdentifier($parent, 'TYPO3 backend module parent');
        $previewRoute = $this->validatedIdentifier($previewRoute, 'TYPO3 backend module preview route');
        $exportRoute = $this->validatedIdentifier($exportRoute, 'TYPO3 backend module export route');
        $documentationRoute = $this->validatedIdentifier($documentationRoute, 'TYPO3 backend module documentation route');
        $scenarioRoute = $this->validatedIdentifier($scenarioRoute, 'TYPO3 backend module scenario route');
        if (count(array_unique([$previewRoute, $exportRoute, $documentationRoute, $scenarioRoute])) !== 4) {
            throw new InvalidArgumentException('The TYPO3 backend module preview, export, documentation, and scenario routes must be unique.');
        }
        if ($modulePath === '' || $modulePath[0] !== '/') {
            throw new InvalidArgumentException('The TYPO3 backend module path must start with "/".');
        }

        return [
            'Configuration/Backend/Modules.php' => $this->backendModulesConfigurationPhp(
                classNamespace: $classNamespace,
                className: $className,
                moduleIdentifier: $moduleIdentifier,
                modulePath: $modulePath,
                parent: $parent,
                previewRoute: $previewRoute,
                exportRoute: $exportRoute,
                documentationRoute: $documentationRoute,
                scenarioRoute: $scenarioRoute,
            ),
            'Resources/Private/Language/locallang_fractal.xlf' => $this->previewLabelsXlf(),
            'Resources/Private/Language/de.locallang_fractal.xlf' => $this->previewLabelsXlf('de'),
            ...$this->iconFiles(),
            sprintf('Classes/Controller/%s.php', $className) => $this->backendModuleControllerPhp(
                classNamespace: $classNamespace,
                className: $className,
                moduleIdentifier: $moduleIdentifier,
                previewRoute: $previewRoute,
                exportRoute: $exportRoute,
                documentationRoute: $documentationRoute,
                scenarioRoute: $scenarioRoute,
                scenarioWritesEnabled: $scenarioWritesEnabled,
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function writeBackendModuleFiles(
        string $classNamespace,
        string $className = 'FractalPreviewModuleController',
        string $moduleIdentifier = 'web_typo3_fractal',
        string $modulePath = '/module/web/dphillips',
        string $parent = 'web',
        string $previewRoute = 'preview',
        string $exportRoute = 'export',
        string $documentationRoute = 'documentation',
        string $scenarioRoute = 'scenario',
        bool $scenarioWritesEnabled = false,
    ): array {
        return $this->writeFiles($this->backendModuleFiles(
            classNamespace: $classNamespace,
            className: $className,
            moduleIdentifier: $moduleIdentifier,
            modulePath: $modulePath,
            parent: $parent,
            previewRoute: $previewRoute,
            exportRoute: $exportRoute,
            documentationRoute: $documentationRoute,
            scenarioRoute: $scenarioRoute,
            scenarioWritesEnabled: $scenarioWritesEnabled,
        ));
    }

    /**
     * @return array<string, string>
     */
    public function frontendPluginFiles(
        string $classNamespace,
        string $className = 'FractalFrontendPluginController',
        string $pluginType = '',
        string $pluginTypoScriptKey = '',
        string $previewTypoScriptKey = '',
        string $exportTypoScriptKey = '',
        int $previewTypeNum = 1739001,
        int $exportTypeNum = 1739002,
    ): array {
        $classNamespace = $this->validatedClassNamespace($classNamespace);
        $className = $this->validatedClassName($className);
        $pluginType = $pluginType === '' ? $this->extensionKey . '_fractal_preview' : $this->validatedIdentifier($pluginType, 'TYPO3 frontend plugin CType');
        $pluginTypoScriptKey = $pluginTypoScriptKey === '' ? sprintf('tx_%s_fractalpreview', $this->extensionKey) : $this->validatedTypoScriptIdentifier($pluginTypoScriptKey, 'TYPO3 frontend plugin TypoScript key');
        $previewTypoScriptKey = $previewTypoScriptKey === '' ? sprintf('%s_preview', $pluginTypoScriptKey) : $this->validatedTypoScriptIdentifier($previewTypoScriptKey, 'TYPO3 frontend preview TypoScript key');
        $exportTypoScriptKey = $exportTypoScriptKey === '' ? sprintf('%s_export', $pluginTypoScriptKey) : $this->validatedTypoScriptIdentifier($exportTypoScriptKey, 'TYPO3 frontend export TypoScript key');
        $previewTypeNum = $this->validatedTypeNum($previewTypeNum, 'TYPO3 frontend preview typeNum');
        $exportTypeNum = $this->validatedTypeNum($exportTypeNum, 'TYPO3 frontend export typeNum');

        return [
            'Configuration/TCA/Overrides/tt_content.php' => $this->frontendPluginTcaOverridePhp($pluginType),
            'Configuration/TypoScript/setup.typoscript' => $this->frontendPluginTypoScript(
                classNamespace: $classNamespace,
                className: $className,
                pluginType: $pluginType,
                pluginTypoScriptKey: $pluginTypoScriptKey,
                previewTypoScriptKey: $previewTypoScriptKey,
                exportTypoScriptKey: $exportTypoScriptKey,
                previewTypeNum: $previewTypeNum,
                exportTypeNum: $exportTypeNum,
            ),
            ...$this->iconFiles(),
            sprintf('Classes/Controller/%s.php', $className) => $this->frontendPluginControllerPhp($classNamespace, $className, $previewTypeNum, $exportTypeNum),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function writeFrontendPluginFiles(
        string $classNamespace,
        string $className = 'FractalFrontendPluginController',
        string $pluginType = '',
        string $pluginTypoScriptKey = '',
        string $previewTypoScriptKey = '',
        string $exportTypoScriptKey = '',
        int $previewTypeNum = 1739001,
        int $exportTypeNum = 1739002,
    ): array {
        return $this->writeFiles($this->frontendPluginFiles(
            classNamespace: $classNamespace,
            className: $className,
            pluginType: $pluginType,
            pluginTypoScriptKey: $pluginTypoScriptKey,
            previewTypoScriptKey: $previewTypoScriptKey,
            exportTypoScriptKey: $exportTypoScriptKey,
            previewTypeNum: $previewTypeNum,
            exportTypeNum: $exportTypeNum,
        ));
    }

    /**
     * @param array<string, string> $files
     * @return array<string, string>
     */
    private function writeFiles(array $files): array
    {
        $writtenFiles = [];
        foreach ($files as $relativePath => $contents) {
            $path = $this->extensionRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $directory = dirname($path);

            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Could not create TYPO3 extension scaffold directory "%s".', $directory));
            }

            if (file_put_contents($path, $contents) === false) {
                throw new RuntimeException(sprintf('Could not write TYPO3 extension scaffold file "%s".', $path));
            }

            $writtenFiles[$relativePath] = $path;
        }

        return $writtenFiles;
    }

    public function v13CollectionClassPhp(
        string $classNamespace,
        string $className = 'FractalComponentCollection',
    ): string {
        $classNamespace = $this->validatedClassNamespace($classNamespace);
        $className = $this->validatedClassName($className);

        $extensionPath = sprintf('EXT:%s/%s', $this->extensionKey, $this->relativeComponentsPath);

        return <<<PHP
<?php

declare(strict_types=1);

namespace {$classNamespace};

use Typo3Fractal\Component\DiscoveredComponentCollection;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class {$className} extends DiscoveredComponentCollection
{
    protected function componentsRoot(): string
    {
        return (string)GeneralUtility::getFileAbsFileName('{$extensionPath}');
    }
}

PHP;
    }

    private function backendModulesConfigurationPhp(
        string $classNamespace,
        string $className,
        string $moduleIdentifier,
        string $modulePath,
        string $parent,
        string $previewRoute,
        string $exportRoute,
        string $documentationRoute,
        string $scenarioRoute,
    ): string {
        $controller = sprintf('%s\\%s', $classNamespace, $className);
        $labelFile = sprintf(
            'LLL:EXT:%s/Resources/Private/Language/locallang_fractal.xlf:',
            $this->extensionKey,
        );
        $configuration = [
            $moduleIdentifier => [
                'parent' => $parent,
                'position' => ['after' => 'web_info'],
                'access' => 'user',
                'workspaces' => 'live',
                'path' => $modulePath,
                'iconIdentifier' => $this->moduleIconIdentifier(),
                'labels' => [
                    'title' => $labelFile . 'module.title',
                    'description' => $labelFile . 'module.description',
                    'shortDescription' => $labelFile . 'module.shortDescription',
                ],
                'routes' => [
                    '_default' => [
                        'target' => $controller . '::handleRequest',
                    ],
                    $previewRoute => [
                        'target' => $controller . '::preview',
                        'methods' => ['POST'],
                    ],
                    $exportRoute => [
                        'target' => $controller . '::export',
                        'methods' => ['POST'],
                    ],
                    $documentationRoute => [
                        'target' => $controller . '::documentation',
                    ],
                    $scenarioRoute => [
                        'target' => $controller . '::scenario',
                        'methods' => ['GET', 'PUT'],
                    ],
                ],
            ],
        ];

        $php = "<?php\n\n"
            . "declare(strict_types=1);\n\n"
            . 'return ' . var_export($configuration, true) . ";\n";

        return str_replace("=> \n", "=>\n", $php);
    }

    private function backendModuleControllerPhp(
        string $classNamespace,
        string $className,
        string $moduleIdentifier,
        string $previewRoute,
        string $exportRoute,
        string $documentationRoute,
        string $scenarioRoute,
        bool $scenarioWritesEnabled,
    ): string {
        $extensionPath = sprintf('EXT:%s/%s', $this->extensionKey, $this->relativeComponentsPath);
        $extensionRootDepth = substr_count($this->relativeComponentsPath, '/') + 1;
        $defaultRouteIdentifier = $moduleIdentifier;
        $previewRouteIdentifier = sprintf('%s.%s', $moduleIdentifier, $previewRoute);
        $exportRouteIdentifier = sprintf('%s.%s', $moduleIdentifier, $exportRoute);
        $documentationRouteIdentifier = sprintf('%s.%s', $moduleIdentifier, $documentationRoute);
        $scenarioRouteIdentifier = sprintf('%s.%s', $moduleIdentifier, $scenarioRoute);
        $scenarioWritesEnabledLiteral = $scenarioWritesEnabled ? 'true' : 'false';

        return <<<PHP
<?php

declare(strict_types=1);

namespace {$classNamespace};

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Typo3Fractal\Documentation\ExtensionReadmeBrowser;
use Typo3Fractal\Documentation\ExtensionReadmeBrowserPage;
use Typo3Fractal\Http\ComponentExportHttpEndpoint;
use Typo3Fractal\Http\ComponentPreviewHttpEndpoint;
use Typo3Fractal\Http\ComponentScenarioHttpEndpoint;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewPage;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;
use Typo3Fractal\Repository\ScenarioRepository;
use Typo3Fractal\Repository\ScenarioWriter;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\ConsumableNonce;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsController]
final readonly class {$className}
{
    public function handleRequest(ServerRequestInterface \$request): ResponseInterface
    {
        \$previewUri = (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('{$previewRouteIdentifier}');
        \$exportUri = (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('{$exportRouteIdentifier}');
        \$scenarioUri = (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('{$scenarioRouteIdentifier}');
        \$documentationUri = \$this->isAdminBackendUser() ? (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('{$documentationRouteIdentifier}') : null;
        [\$scriptNonce, \$styleNonce] = \$this->nonceAttributes(\$request);

        return new HtmlResponse((new ComponentPreviewPage(
            renderer: \$this->renderer(),
            previewPath: \$previewUri,
            exportPath: \$exportUri,
            scriptNonce: \$scriptNonce,
            styleNonce: \$styleNonce,
            documentationPath: \$documentationUri,
            scenarioPath: \$scenarioUri,
            labels: \$this->previewLabels(),
        ))->render());
    }

    public function preview(ServerRequestInterface \$request): ResponseInterface
    {
        \$preview = (new ComponentPreviewHttpEndpoint(\$this->renderer(), '/preview'))->handle(
            (string)\$request->getMethod(),
            '/preview',
            (string)\$request->getBody(),
        );

        return new JsonResponse(\$preview->payload, \$preview->statusCode, \$preview->headers);
    }

    public function export(ServerRequestInterface \$request): ResponseInterface
    {
        \$export = (new ComponentExportHttpEndpoint(\$this->renderer(), \$this->exportTargetDirectory(), '/export'))->handle(
            (string)\$request->getMethod(),
            '/export',
            (string)\$request->getBody(),
        );

        return new JsonResponse(\$export->payload, \$export->statusCode, \$export->headers);
    }

    public function scenario(ServerRequestInterface \$request): ResponseInterface
    {
        \$scenario = \$this->scenarioEndpoint()->handle(
            (string)\$request->getMethod(),
            \$this->scenarioRequestTarget(\$request),
            (string)\$request->getBody(),
            \$request->getHeaderLine('Content-Type'),
        );

        return new JsonResponse(\$scenario->payload, \$scenario->statusCode, \$scenario->headers);
    }

    public function documentation(ServerRequestInterface \$request): ResponseInterface
    {
        [\$scriptNonce, \$styleNonce] = \$this->nonceAttributes(\$request);
        if (!\$this->isAdminBackendUser()) {
            return new HtmlResponse(\$this->forbiddenDocumentationPage(\$styleNonce, \$this->previewLabels()), 403);
        }

        \$previewUri = (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('{$defaultRouteIdentifier}');
        \$documents = (new ExtensionReadmeBrowser(\$this->extensionRoot()))->documents();

        return new HtmlResponse((new ExtensionReadmeBrowserPage(\$documents, \$previewUri, \$scriptNonce, \$styleNonce))->render());
    }

    private function renderer(): ComponentPreviewRenderer
    {
        return (new ComponentPreviewFactory())->forComponentsRoot(
            \$this->componentsRoot(),
        );
    }

    private function scenarioEndpoint(): ComponentScenarioHttpEndpoint
    {
        \$repository = ScenarioRepository::forComponentsRoot(\$this->componentsRoot());

        return new ComponentScenarioHttpEndpoint(
            \$repository,
            new ScenarioWriter(\$repository, \$this->componentsRoot(), {$scenarioWritesEnabledLiteral}),
            '/scenarios',
        );
    }

    private function componentsRoot(): string
    {
        return (string)GeneralUtility::getFileAbsFileName('{$extensionPath}');
    }

    private function scenarioRequestTarget(ServerRequestInterface \$request): string
    {
        \$query = parse_url((string)\$request->getRequestTarget(), PHP_URL_QUERY);
        if (!is_string(\$query) || \$query === '') {
            return '/scenarios';
        }

        \$endpointParts = [];
        foreach (explode('&', \$query) as \$part) {
            [\$encodedName] = array_pad(explode('=', \$part, 2), 1, '');
            if (urldecode(\$encodedName) === 'token') {
                continue;
            }
            \$endpointParts[] = \$part;
        }

        return '/scenarios' . (\$endpointParts !== [] ? '?' . implode('&', \$endpointParts) : '');
    }

    private function extensionRoot(): string
    {
        return dirname(\$this->componentsRoot(), {$extensionRootDepth});
    }

    private function exportTargetDirectory(): string
    {
        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dphillips-export';
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function nonceAttributes(ServerRequestInterface \$request): array
    {
        \$nonce = \$request->getAttribute('nonce');

        return [
            \$nonce instanceof ConsumableNonce ? \$nonce->consumeInline(Directive::ScriptSrcElem) : null,
            \$nonce instanceof ConsumableNonce ? \$nonce->consumeInline(Directive::StyleSrcElem) : null,
        ];
    }

    private function isAdminBackendUser(): bool
    {
        \$backendUser = \$GLOBALS['BE_USER'] ?? null;
        if (!is_object(\$backendUser)) {
            return false;
        }
        if (method_exists(\$backendUser, 'isAdmin')) {
            return (bool)\$backendUser->isAdmin();
        }
        \$user = \$backendUser->user ?? null;

        return is_array(\$user) && !empty(\$user['admin']);
    }

    private function previewLabels(): PreviewLabelCatalog
    {
        \$languageService = \$GLOBALS['LANG'] ?? null;
        if (!is_object(\$languageService) || !method_exists(\$languageService, 'sL')) {
            return new PreviewLabelCatalog();
        }

        \$translations = [];
        \$labelPrefix = 'LLL:EXT:{$this->extensionKey}/Resources/Private/Language/locallang_fractal.xlf:';
        foreach (PreviewLabelCatalog::englishLabels() as \$key => \$fallback) {
            \$translation = trim((string)\$languageService->sL(\$labelPrefix . \$key));
            if (\$translation !== '' && \$translation !== \$labelPrefix . \$key) {
                \$translations[\$key] = \$translation;
            }
        }

        return new PreviewLabelCatalog(\$this->backendLanguageTag(), \$translations);
    }

    private function backendLanguageTag(): string
    {
        \$backendUser = \$GLOBALS['BE_USER'] ?? null;
        \$configuration = is_object(\$backendUser) ? (\$backendUser->uc ?? null) : null;
        \$languageTag = is_array(\$configuration) && is_string(\$configuration['lang'] ?? null)
            ? str_replace('_', '-', \$configuration['lang'])
            : 'en';

        return \$languageTag !== ''
            && \$languageTag !== 'default'
            && preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\$/D', \$languageTag) === 1
                ? \$languageTag
                : 'en';
    }

    private function forbiddenDocumentationPage(?string \$styleNonce, PreviewLabelCatalog \$labels): string
    {
        \$nonceAttribute = \$styleNonce !== null && \$styleNonce !== ''
            ? ' nonce="' . htmlspecialchars(\$styleNonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            : '';
        \$languageTag = htmlspecialchars(\$labels->languageTag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        \$title = htmlspecialchars(\$labels->label('documentation.unavailable'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        \$message = htmlspecialchars(\$labels->label('documentation.adminOnly'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="' . \$languageTag . '"><head><meta charset="utf-8"><title>' . \$title . '</title><style' . \$nonceAttribute . '>body{margin:0;padding:24px;font:14px system-ui,sans-serif;color:#18212b;background:#f7f8fa}.message{max-width:680px;padding:18px;border:1px solid #d8dde3;border-radius:6px;background:#fff}</style></head><body><div class="message"><h1>' . \$title . '</h1><p>' . \$message . '</p></div></body></html>';
    }
}

PHP;
    }

    private function previewLabelsXlf(?string $targetLanguage = null): string
    {
        $sourceLabels = PreviewLabelCatalog::englishLabels();
        $targetLabels = $targetLanguage === 'de' ? PreviewLabelCatalog::germanLabels() : null;
        $targetAttribute = $targetLanguage !== null
            ? sprintf(' target-language="%s"', $this->xml($targetLanguage))
            : '';
        $units = [];

        foreach ($sourceLabels as $key => $source) {
            $id = $this->xml($key);
            $lines = [
                sprintf('      <trans-unit id="%s" resname="%s"%s>', $id, $id, $targetLabels !== null ? ' approved="yes"' : ''),
                sprintf('        <source>%s</source>', $this->xml($source)),
            ];
            if ($targetLabels !== null) {
                $lines[] = sprintf('        <target state="translated">%s</target>', $this->xml($targetLabels[$key]));
            }
            $lines[] = '      </trans-unit>';
            $units[] = implode("\n", $lines);
        }

        return sprintf(
            "<?xml version=\"1.0\" encoding=\"utf-8\" standalone=\"yes\" ?>\n"
            . "<xliff version=\"1.2\" xmlns=\"urn:oasis:names:tc:xliff:document:1.2\">\n"
            . "  <file source-language=\"en\"%s datatype=\"plaintext\" original=\"EXT:%s/Resources/Private/Language/locallang_fractal.xlf\" product-name=\"%s\">\n"
            . "    <header/>\n"
            . "    <body>\n%s\n    </body>\n"
            . "  </file>\n"
            . "</xliff>\n",
            $targetAttribute,
            $this->xml($this->extensionKey),
            $this->xml($this->extensionKey),
            implode("\n", $units),
        );
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function frontendPluginTcaOverridePhp(string $pluginType): string
    {
        $label = 'TYPO3 Fractal Preview';

        return <<<PHP
<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

\$pluginType = '{$pluginType}';

ExtensionManagementUtility::addPlugin(
    [
        'label' => '{$label}',
        'value' => \$pluginType,
        'group' => 'plugins',
        'icon' => '{$this->contentIconIdentifier()}',
        'description' => 'Render a TYPO3 Fractal component preview in the frontend.',
    ],
    'CType',
    '{$this->extensionKey}',
);

\$GLOBALS['TCA']['tt_content']['types'][\$pluginType] = [
    'showitem' => '
        --palette--;;headers,
    ',
];
\$GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes'][\$pluginType] = '{$this->contentIconIdentifier()}';

PHP;
    }

    /**
     * @return array<string, string>
     */
    private function iconFiles(): array
    {
        return [
            'Configuration/Icons.php' => $this->iconsConfigurationPhp(),
            'Resources/Public/Icons/Fractal.svg' => $this->fractalIconSvg(),
        ];
    }

    private function iconsConfigurationPhp(): string
    {
        $moduleIconIdentifier = $this->moduleIconIdentifier();
        $contentIconIdentifier = $this->contentIconIdentifier();
        $source = sprintf('EXT:%s/Resources/Public/Icons/Fractal.svg', $this->extensionKey);

        return <<<PHP
<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    '{$moduleIconIdentifier}' => [
        'provider' => SvgIconProvider::class,
        'source' => '{$source}',
    ],
    '{$contentIconIdentifier}' => [
        'provider' => SvgIconProvider::class,
        'source' => '{$source}',
    ],
];

PHP;
    }

    private function fractalIconSvg(): string
    {
        $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" role="img" aria-label="TYPO3 Fractal">
  <path fill="#0f766e" d="M16 2 30 28H2L16 2Z"/>
  <path fill="#fff" d="m16 8 4.2 8h-8.4L16 8Zm-7 7 4.2 8H4.8L9 15Zm14 0 4.2 8h-8.4L23 15Z"/>
</svg>
SVG;

        return $svg . "\n";
    }

    private function moduleIconIdentifier(): string
    {
        return 'module-' . str_replace('_', '-', $this->extensionKey) . '-fractal';
    }

    private function contentIconIdentifier(): string
    {
        return 'content-' . str_replace('_', '-', $this->extensionKey) . '-fractal-preview';
    }

    private function frontendPluginTypoScript(
        string $classNamespace,
        string $className,
        string $pluginType,
        string $pluginTypoScriptKey,
        string $previewTypoScriptKey,
        string $exportTypoScriptKey,
        int $previewTypeNum,
        int $exportTypeNum,
    ): string {
        $controller = sprintf('%s\\%s', $classNamespace, $className);
        $previewPageTypoScriptKey = str_replace('.', '_', $previewTypoScriptKey) . '_page';
        $exportPageTypoScriptKey = str_replace('.', '_', $exportTypoScriptKey) . '_page';

        return <<<TYPOSCRIPT
plugin.{$pluginTypoScriptKey} = USER_INT
plugin.{$pluginTypoScriptKey} {
    userFunc = {$controller}->render
    previewPath = ?type={$previewTypeNum}
    exportPath = ?type={$exportTypeNum}
    exportTarget = /tmp/dphillips-export
}

plugin.{$previewTypoScriptKey} = USER_INT
plugin.{$previewTypoScriptKey} {
    userFunc = {$controller}->preview
}

plugin.{$exportTypoScriptKey} = USER_INT
plugin.{$exportTypoScriptKey} {
    userFunc = {$controller}->export
    exportTarget = /tmp/dphillips-export
}

{$previewPageTypoScriptKey} = PAGE
{$previewPageTypoScriptKey} {
    typeNum = {$previewTypeNum}
    config {
        disableAllHeaderCode = 1
        admPanel = 0
        no_cache = 1
        additionalHeaders.10.header = Content-Type: application/json; charset=utf-8
    }
    10 < plugin.{$previewTypoScriptKey}
}

{$exportPageTypoScriptKey} = PAGE
{$exportPageTypoScriptKey} {
    typeNum = {$exportTypeNum}
    config {
        disableAllHeaderCode = 1
        admPanel = 0
        no_cache = 1
        additionalHeaders.10.header = Content-Type: application/json; charset=utf-8
    }
    10 < plugin.{$exportTypoScriptKey}
}

tt_content.{$pluginType} < plugin.{$pluginTypoScriptKey}

TYPOSCRIPT;
    }

    private function frontendPluginControllerPhp(string $classNamespace, string $className, int $previewTypeNum, int $exportTypeNum): string
    {
        $extensionPath = sprintf('EXT:%s/%s', $this->extensionKey, $this->relativeComponentsPath);

        return <<<PHP
<?php

declare(strict_types=1);

namespace {$classNamespace};

use Typo3Fractal\Http\ComponentPreviewHttpEndpoint;
use Typo3Fractal\Http\ComponentExportHttpEndpoint;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewPage;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class {$className}
{
    /**
     * @param array<string, mixed> \$configuration
     */
    #[AsAllowedCallable]
    public function render(string \$content = '', array \$configuration = []): string
    {
        \$previewPath = isset(\$configuration['previewPath']) && is_string(\$configuration['previewPath'])
            ? \$configuration['previewPath']
            : '?type={$previewTypeNum}';
        \$exportPath = isset(\$configuration['exportPath']) && is_string(\$configuration['exportPath'])
            ? \$configuration['exportPath']
            : '?type={$exportTypeNum}';

        return (new ComponentPreviewPage(\$this->renderer(), \$previewPath, \$exportPath))->render();
    }

    /**
     * @param array<string, mixed> \$configuration
     */
    #[AsAllowedCallable]
    public function preview(string \$content = '', array \$configuration = []): string
    {
        \$method = isset(\$configuration['requestMethod']) && is_string(\$configuration['requestMethod'])
            ? \$configuration['requestMethod']
            : (string)(\$_SERVER['REQUEST_METHOD'] ?? 'POST');
        \$body = isset(\$configuration['requestBody']) && is_string(\$configuration['requestBody'])
            ? \$configuration['requestBody']
            : (string)file_get_contents('php://input');

        \$preview = (new ComponentPreviewHttpEndpoint(\$this->renderer(), '/preview'))->handle(
            \$method,
            '/preview',
            \$body,
        );

        if (!headers_sent()) {
            http_response_code(\$preview->statusCode);
            foreach (\$preview->headers as \$name => \$value) {
                header(\$name . ': ' . \$value);
            }
        }

        return json_encode(\$preview->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<string, mixed> \$configuration
     */
    #[AsAllowedCallable]
    public function export(string \$content = '', array \$configuration = []): string
    {
        \$method = isset(\$configuration['requestMethod']) && is_string(\$configuration['requestMethod'])
            ? \$configuration['requestMethod']
            : (string)(\$_SERVER['REQUEST_METHOD'] ?? 'POST');
        \$body = isset(\$configuration['requestBody']) && is_string(\$configuration['requestBody'])
            ? \$configuration['requestBody']
            : (string)file_get_contents('php://input');
        \$target = isset(\$configuration['exportTarget']) && is_string(\$configuration['exportTarget'])
            ? \$configuration['exportTarget']
            : rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dphillips-export';

        \$export = (new ComponentExportHttpEndpoint(\$this->renderer(), \$target, '/export'))->handle(
            \$method,
            '/export',
            \$body,
        );

        if (!headers_sent()) {
            http_response_code(\$export->statusCode);
            foreach (\$export->headers as \$name => \$value) {
                header(\$name . ': ' . \$value);
            }
        }

        return json_encode(\$export->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function renderer(): ComponentPreviewRenderer
    {
        return (new ComponentPreviewFactory())->forComponentsRoot(
            (string)GeneralUtility::getFileAbsFileName('{$extensionPath}'),
        );
    }
}

PHP;
    }

    private function validatedClassNamespace(string $classNamespace): string
    {
        $classNamespace = trim($classNamespace, '\\ ');
        if ($classNamespace === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $classNamespace)) {
            throw new InvalidArgumentException('The generated class Typo3ExtensionComponentAdapter is invalid.');
        }

        return $classNamespace;
    }

    private function validatedClassName(string $className): string
    {
        $className = trim($className);
        if ($className === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $className)) {
            throw new InvalidArgumentException('The generated class Typo3ExtensionComponentAdapter is invalid.');
        }

        return $className;
    }

    private function validatedIdentifier(string $identifier, string $label): string
    {
        $identifier = trim($identifier);
        if ($identifier === '' || !preg_match('/^[a-z][a-z0-9_]*$/', $identifier)) {
            throw new InvalidArgumentException(sprintf('The %s must contain lowercase letters, numbers, and underscores, and start with a letter.', $label));
        }

        return $identifier;
    }

    private function validatedTypoScriptIdentifier(string $identifier, string $label): string
    {
        $identifier = trim($identifier);
        if ($identifier === '' || !preg_match('/^[a-z][a-z0-9_\.]*$/', $identifier)) {
            throw new InvalidArgumentException(sprintf('The %s must contain lowercase letters, numbers, dots, and underscores, and start with a letter.', $label));
        }

        return $identifier;
    }

    private function validatedTypeNum(int $typeNum, string $label): int
    {
        if ($typeNum < 1) {
            throw new InvalidArgumentException(sprintf('The %s must be a positive integer.', $label));
        }

        return $typeNum;
    }
}
