<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Vite;

use InvalidArgumentException;
use Typo3Fractal\Renderer\PortableAssetRequests;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** Portable built-manifest subset of the optional Praetorius Vite integration. */
class AssetViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('entry', 'string', 'Exact entry identifier from the trusted selected manifest.');
        $this->registerArgument('manifest', 'string', 'Manifests are selected by trusted server configuration.');
        foreach (['scriptTagAttributes', 'cssTagAttributes', 'devTagAttributes'] as $name) $this->registerArgument($name, 'array', 'Native Vite-only customization.', false, []);
        $this->registerArgument('priority', 'bool', 'Use declared preview asset ordering.', false, false);
        $this->registerArgument('addCss', 'bool', 'Include declared styles.', false, true);
        $this->registerArgument('inlineCss', 'bool', 'Native Vite-only inline CSS.', false, false);
        $this->registerArgument('useNonce', 'bool', 'CSP is selected by the trusted preview strategy.');
        $this->registerArgument('csp', 'bool', 'CSP is selected by the trusted preview strategy.');
    }

    public function render(): string
    {
        if (($this->arguments['manifest'] ?? null) !== null && $this->arguments['manifest'] !== '') {
            throw new InvalidArgumentException('Portable Vite helpers cannot select manifest paths; select the manifest in trusted Fractal asset configuration.');
        }
        if ($this->arguments['priority'] || !$this->arguments['addCss'] || $this->arguments['inlineCss']
            || $this->arguments['scriptTagAttributes'] !== [] || $this->arguments['cssTagAttributes'] !== [] || $this->arguments['devTagAttributes'] !== []
            || $this->arguments['useNonce'] !== null || $this->arguments['csp'] !== null
        ) {
            throw new InvalidArgumentException('Portable Vite helpers use declared asset attributes, ordering and trusted preview CSP; configure native-only Vite overrides through a preview asset provider instead.');
        }
        if (!$this->renderingContext->hasAttribute(PortableAssetRequests::class)) {
            throw new InvalidArgumentException('Portable Vite assets require a manifest-backed preview asset collector; configure built assets before rendering this template.');
        }
        $collector = $this->renderingContext->getAttribute(PortableAssetRequests::class);
        if (!$collector instanceof PortableAssetRequests) throw new InvalidArgumentException('Invalid portable preview asset collector.');
        $collector->request($this->arguments['entry']);
        return '';
    }
}
