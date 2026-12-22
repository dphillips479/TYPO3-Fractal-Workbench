<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use DPhillips\Typo3Fractal\Security\Typo3PreviewPolicy;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Component\MultiLibraryComponentCollection;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Renderer\ComponentInstanceState;
use Typo3Fractal\Renderer\PreviewRenderBackendInterface;
use Typo3Fractal\Renderer\PreviewRenderRequest;
use Typo3Fractal\Renderer\PreviewRenderResult;
use Typo3Fractal\Renderer\RenderCapabilities;

final readonly class Typo3NativePreviewRenderBackend implements PreviewRenderBackendInterface
{
    public const ID = 'typo3.native';

    private PreviewAssetCollection $previewAssets;

    public function __construct(
        private ViewFactoryInterface $viewFactory,
        private AssetCollector $assetCollector,
        private ServerRequestInterface $request,
        private StandaloneComponentCollection|MultiLibraryComponentCollection $components,
        ?PreviewAssetCollection $previewAssets = null,
        private ?Typo3PreviewPolicy $previewPolicy = null,
        private ?\Typo3Fractal\Renderer\PreviewArgumentResolverInterface $argumentResolver = null,
    ) {
        $this->previewAssets = $previewAssets ?? new PreviewAssetCollection([]);
    }

    public function id(): string
    {
        return self::ID;
    }

    public function capabilities(): RenderCapabilities
    {
        return new RenderCapabilities(
            coreFluidRendering: true,
            componentComposition: true,
            customNamespaces: true,
            typo3RequestContext: true,
            typo3ViewHelpers: true,
            templatePartialLayoutPaths: true,
            assetCollection: true,
            interactiveScripts: $this->previewPolicy->interactive ?? false,
            structuredSlots: true,
            staticExport: false,
            canRenderForExport: true,
            exportIsSelfContained: false,
            supportsExportEndpoint: true,
        );
    }

    public function render(PreviewRenderRequest $request): PreviewRenderResult
    {
        if ($this->request->getAttribute('applicationType') === null
            || !$this->request->getAttribute('normalizedParams') instanceof NormalizedParams
        ) {
            throw new \RuntimeException('TYPO3-native rendering is unavailable because required request context is missing.');
        }

        $assets = new NativeAssetCollectorSnapshot($this->assetCollector);
        $language = $this->request->getAttribute('language');
        $context = $language instanceof SiteLanguage ? GeneralUtility::makeInstance(Context::class) : null;
        $previousLanguage = $context?->getAspect('language');
        try {
            if ($context !== null) {
                $context->setAspect('language', LanguageAspectFactory::createFromSiteLanguage($language));
            }
            $registeredAssetIds = $assets->register($this->previewAssets);
            $view = $this->viewFactory->create(new ViewFactoryData(
                templateRootPaths: ['EXT:typo3_fractal/Resources/Private/Templates/Renderer'],
                request: $this->request,
            ));
            $instances = new ComponentInstanceState($request->instanceScope, $request->instanceOverrides);
            $view->assignMultiple([
                'componentInstanceState' => $instances,
                'componentArgumentResolver' => $this->argumentResolver,
                'componentCollection' => $this->components,
                'componentIdentifier' => $request->componentIdentifier,
                'componentArguments' => $request->arguments,
                'componentSlots' => $request->slots,
                'componentContexts' => $request->componentContexts,
                'instrumentComponentScopes' => $request->instrumentComponentScopes,
            ]);
            $html = $view->render('NativeComponent');

            $collectedAssets = $assets->descriptorCollection($registeredAssetIds);
            if ($this->previewPolicy instanceof Typo3PreviewPolicy) {
                $collectedAssets = $this->previewPolicy->authorizeAssetCollector($collectedAssets);
            }

            return new PreviewRenderResult($html, assets: $collectedAssets->toArray(), instances: $instances->inventory());
        } catch (\Typo3Fractal\Validation\ContractViolationException $exception) {
            throw $exception;
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new \RuntimeException('TYPO3-native rendering failed.', 0, $exception);
        } finally {
            // The native collector is a render-time compatibility bridge, not
            // the workbench page's asset sink. Restoring it keeps component
            // assets isolated and makes every preview response self-contained.
            $assets->restore();
            if ($context !== null && $previousLanguage !== null) {
                $context->setAspect('language', $previousLanguage);
            }
        }
    }
}
