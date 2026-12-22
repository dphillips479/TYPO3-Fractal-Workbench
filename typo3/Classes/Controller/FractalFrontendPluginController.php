<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Controller;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Typo3Fractal\Adapter\Provider\ExportRequest;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterPlan;
use Typo3Fractal\Export\ExportOptions;
use Typo3Fractal\Export\ExportProfile;
use Typo3Fractal\Http\ComponentExportHttpEndpoint;
use Typo3Fractal\Http\ComponentPreviewHttpEndpoint;
use Typo3Fractal\Preview\ComponentPreviewPage;
use Typo3Fractal\Preview\ComponentPreviewRenderer;

final readonly class FractalFrontendPluginController
{
    public function __construct(
        private PreviewRendererSelector $previewRendererSelector,
        private HashService $hashService,
    ) {}

    /**
     * @param array<string, mixed> $configuration
     */
    #[AsAllowedCallable]
    public function render(
        string $content = '',
        array $configuration = [],
        ?ServerRequestInterface $request = null,
    ): string {
        if (!$request instanceof ServerRequestInterface
            || !($site = $request->getAttribute('site')) instanceof Site
            || !($language = $request->getAttribute('language')) instanceof SiteLanguage
            || ($routing = $request->getAttribute('routing')) === null
            || (int)$routing->getPageId() <= 0
        ) {
            throw new \RuntimeException('The Fractal workbench requires a real TYPO3 frontend request.');
        }
        $previewPath = isset($configuration['previewPath']) && is_string($configuration['previewPath'])
            ? $configuration['previewPath']
            : '?type=1739001';
        $exportPath = isset($configuration['exportPath']) && is_string($configuration['exportPath'])
            ? $configuration['exportPath']
            : '?type=1739002';

        if (strlen($previewPath) > 2048 || strlen($exportPath) > 2048) {
            throw new \RuntimeException('The configured workbench route is too long.');
        }
        $payload = json_encode([
            'page' => (int)$routing->getPageId(), 'site' => $site->getIdentifier(),
            'language' => $language->getLanguageId(), 'preview' => $previewPath,
            'export' => $exportPath, 'expires' => time() + 3600,
        ], JSON_THROW_ON_ERROR);
        $ticket = $this->hashService->appendHmac(rtrim(strtr(base64_encode($payload), '+/', '-_'), '='), self::class);
        $uri = $site->getRouter()->generateUri((int)$routing->getPageId(), [
            '_language' => $language, 'type' => 1739003, 'fractalWorkbench' => $ticket,
        ]);
        return '<iframe title="TYPO3 Fractal" src="' . htmlspecialchars((string)$uri, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '" width="100%" height="900"></iframe>';
    }

    /** @param array<string, mixed> $configuration */
    #[AsAllowedCallable]
    public function workbench(string $content = '', array $configuration = [], ?ServerRequestInterface $request = null): string
    {
        try {
            $site = $request?->getAttribute('site');
            $language = $request?->getAttribute('language');
            $routing = $request?->getAttribute('routing');
            $ticket = $request?->getQueryParams()['fractalWorkbench'] ?? null;
            if (!$site instanceof Site || !$language instanceof SiteLanguage || $routing === null
                || (string)$routing->getPageType() !== '1739003' || !is_string($ticket) || strlen($ticket) > 8192
            ) {
                throw new \RuntimeException();
            }
            $encoded = $this->hashService->validateAndStripHmac($ticket, self::class);
            $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
            $data = is_string($decoded) ? json_decode($decoded, true, 8, JSON_THROW_ON_ERROR) : null;
            if (!is_array($data) || ($data['page'] ?? null) !== (int)$routing->getPageId()
                || ($data['site'] ?? null) !== $site->getIdentifier()
                || ($data['language'] ?? null) !== $language->getLanguageId()
                || !is_int($data['expires'] ?? null) || $data['expires'] < time() || $data['expires'] > time() + 3600
                || !is_string($data['preview'] ?? null) || strlen($data['preview']) > 2048
                || !is_string($data['export'] ?? null) || strlen($data['export']) > 2048
            ) {
                throw new \RuntimeException();
            }
        } catch (\Throwable) {
            http_response_code(403);
            return 'The preview workbench is unavailable.';
        }

        $prepared = $this->previewRendererSelector->prepare($request);
        return (new ComponentPreviewPage(
            renderer: $prepared->renderer,
            previewPath: $data['preview'],
            exportPath: $data['export'],
            adapterPlan: new StandaloneAdapterPlan($prepared->registry, [], [], $prepared->configuration->effective->provenance),
            projectConfiguration: $prepared->configuration->effective,
            inspectorControls: $prepared->adapters->inspectorControls(),
            previewDocumentStrategy: $prepared->policy->strategy,
        ))->render();
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[AsAllowedCallable]
    public function preview(
        string $content = '',
        array $configuration = [],
        ?ServerRequestInterface $request = null,
    ): string {
        $method = isset($configuration['requestMethod']) && is_string($configuration['requestMethod'])
            ? $configuration['requestMethod']
            : (string)($_SERVER['REQUEST_METHOD'] ?? 'POST');
        $body = isset($configuration['requestBody']) && is_string($configuration['requestBody'])
            ? $configuration['requestBody']
            : (string)file_get_contents('php://input');

        $preview = (new ComponentPreviewHttpEndpoint($this->renderer($request), '/preview'))->handle(
            $method,
            '/preview',
            $body,
        );

        if (!headers_sent()) {
            http_response_code($preview->statusCode);
            foreach ($preview->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        return json_encode($preview->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[AsAllowedCallable]
    public function export(
        string $content = '',
        array $configuration = [],
        ?ServerRequestInterface $request = null,
    ): string {
        $method = isset($configuration['requestMethod']) && is_string($configuration['requestMethod'])
            ? $configuration['requestMethod']
            : (string)($_SERVER['REQUEST_METHOD'] ?? 'POST');
        $body = isset($configuration['requestBody']) && is_string($configuration['requestBody'])
            ? $configuration['requestBody']
            : (string)file_get_contents('php://input');
        $target = isset($configuration['exportTarget']) && is_string($configuration['exportTarget'])
            ? $configuration['exportTarget']
            : Environment::getVarPath() . '/transient/typo3-fractal-exports';

        $prepared = $this->previewRendererSelector->prepare($request);
        $effective = $prepared->configuration->effective;
        $export = (new ComponentExportHttpEndpoint(
            $prepared->renderer,
            $target,
            '/export',
            new ExportOptions(ExportProfile::from($effective->exportProfile === 'default' ? 'source' : $effective->exportProfile), configurationDigest: 'sha256:' . $prepared->configuration->settingsFingerprint()),
            exportContributionResolver: static fn(array $ids): array => $prepared->adapters->exportContributions(
                new ExportRequest($prepared->adapters->context(), $effective->exportProfile === 'default' ? 'source' : $effective->exportProfile, $ids),
            ),
        ))->handle(
            $method,
            '/export',
            $body,
        );

        if (!headers_sent()) {
            http_response_code($export->statusCode);
            foreach ($export->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        return json_encode($export->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function renderer(?ServerRequestInterface $request): ComponentPreviewRenderer
    {
        return $this->previewRendererSelector->forRequest($request);
    }
}
