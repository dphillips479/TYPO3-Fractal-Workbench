<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Controller;

use DPhillips\Typo3Fractal\Configuration\Typo3FractalConfigurationResolver;
use DPhillips\Typo3Fractal\Renderer\PreparedTypo3Preview;
use DPhillips\Typo3Fractal\Renderer\Typo3NativePreviewRenderBackend;
use DPhillips\Typo3Fractal\Renderer\Typo3NativePreviewRendererFactory;
use DPhillips\Typo3Fractal\Security\Typo3PreviewPolicy;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;

/**
 * Trusted surface selector. Native failures are deliberately not caught, so an
 * explicitly selected native renderer can never downgrade its fidelity.
 */
final readonly class PreviewRendererSelector
{
    public const SETTING = 'typo3Fractal.renderer.adapter';
    public const NATIVE = Typo3NativePreviewRenderBackend::ID;
    public const STANDALONE = 'standalone';

    public function __construct(
        private Typo3FractalConfigurationResolver $configurationResolver,
        private Typo3NativePreviewRendererFactory $nativeRendererFactory,
    ) {}

    public function forRequest(
        ?ServerRequestInterface $request = null,
        ?ResolvedFractalConfiguration $configuration = null,
    ): ComponentPreviewRenderer {
        return $this->prepare($request, $configuration)->renderer;
    }

    public function prepare(
        ?ServerRequestInterface $request = null,
        ?ResolvedFractalConfiguration $configuration = null,
    ): PreparedTypo3Preview {
        if (!$request instanceof ServerRequestInterface) {
            throw new DiagnosticException([new Diagnostic(
                code: 'renderer.request-missing',
                severity: DiagnosticSeverity::ERROR,
                scope: 'renderer',
                message: 'TYPO3 preview rendering requires an explicit server request.',
                remediation: 'Render through the TYPO3 frontend or backend request pipeline.',
            )]);
        }
        $request = $this->withSelectedLanguage($request);
        $configuration ??= $this->configurationResolver->resolve($request);
        $previewPolicy = Typo3PreviewPolicy::fromRequest($request, $configuration);
        $selection = $configuration->effective->renderer;

        if ($selection === self::NATIVE) {
            return $this->nativeRendererFactory->prepare($request, $previewPolicy, $configuration);
        }
        if ($selection === self::STANDALONE) {
            $prepared = $this->nativeRendererFactory->prepare($request, $previewPolicy, $configuration);
            if (count($prepared->libraries) !== 1) {
                throw new DiagnosticException([new Diagnostic(
                    code: 'renderer.standalone-multiple-libraries',
                    severity: DiagnosticSeverity::ERROR,
                    scope: 'renderer',
                    message: 'The standalone fallback in TYPO3 requires one selected library.',
                    remediation: 'Select typo3.native for a workspace with multiple component libraries.',
                )]);
            }
            $renderer = (new ComponentPreviewFactory())->forLibrary(
                $prepared->libraries[0],
                $prepared->renderer->previewAssets(),
                new StandaloneViewHelperContext($prepared->configuration->effective->viewHelpers),
            )->withAdapterRuntime($prepared->adapters);
            return new PreparedTypo3Preview($request, $prepared->configuration, $prepared->registry, $prepared->adapters, $prepared->libraries, $previewPolicy, $renderer);
        }

        throw new DiagnosticException([new Diagnostic(
            code: 'renderer.selection-invalid',
            severity: DiagnosticSeverity::ERROR,
            scope: 'renderer',
            message: 'The configured TYPO3 preview renderer is invalid.',
            remediation: 'Select the built-in typo3.native or standalone renderer in trusted Site Settings.',
        )]);
    }
    /** Apply only a declared, enabled Site language; never invent frontend context. */
    public function withSelectedLanguage(ServerRequestInterface $request): ServerRequestInterface
    {
        $selected = $request->getQueryParams()['language'] ?? null;
        $site = $request->getAttribute('site');
        if ($selected === null) {
            return $request;
        }
        if ($selected === '0' && !$site instanceof Site) {
            return $request;
        }
        if (is_string($selected) && ctype_digit($selected) && strlen($selected) <= 9 && $site instanceof Site) {
            foreach ($site->getLanguages() as $language) {
                if ($language->getLanguageId() === (int)$selected && $language->enabled()) {
                    return $request->withAttribute('language', $language);
                }
            }
        }
        throw new DiagnosticException([new Diagnostic(
            code: 'preview.language-unavailable',
            severity: DiagnosticSeverity::ERROR,
            scope: 'preview',
            message: 'The selected preview language is not enabled for this Site.',
            remediation: 'Select an enabled language declared by the current Site.',
        )]);
    }

}
