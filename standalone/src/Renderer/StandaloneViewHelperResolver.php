<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolver;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolverDelegateInterface;

/** Never accidentally instantiate CMS helpers when a consuming project has TYPO3 installed. */
final class StandaloneViewHelperResolver extends ViewHelperResolver
{
    public const SUPPORTED = [
        'format.bytes', 'format.crop', 'format.currency', 'format.date', 'format.html',
        'format.htmlentities', 'format.htmlentitiesDecode', 'format.padding',
        'image', 'image.srcset', 'link.action', 'link.email', 'link.external', 'link.file',
        'link.page', 'link.typolink', 'media', 'translate', 'uri.action', 'uri.external',
        'uri.image', 'uri.page', 'uri.resource', 'uri.typolink',
    ];

    /** Fluid 4.3 compiled components must retain their registered request-local delegate. */
    public function createResolverDelegateInstanceFromClassName(string $delegateClassName): ViewHelperResolverDelegateInterface
    {
        return $this->resolverDelegates[$delegateClassName] ?? parent::createResolverDelegateInstanceFromClassName($delegateClassName);
    }

    public function resolveViewHelperClassName(string $namespaceIdentifier, string $methodIdentifier): string
    {
        if ($namespaceIdentifier === 'f' && in_array($methodIdentifier, self::SUPPORTED, true)) {
            return 'Typo3Fractal\\ViewHelpers\\' . implode('\\', array_map(ucfirst(...), explode('.', $methodIdentifier))) . 'ViewHelper';
        }
        $namespaces = $this->getNamespaces()[$namespaceIdentifier] ?? [];
        if (is_array($namespaces) && in_array('Praetorius\\ViteAssetCollector\\ViewHelpers', $namespaces, true)
            && in_array($methodIdentifier, ['asset', 'asset.vite'], true)) {
            return 'Typo3Fractal\\ViewHelpers\\Vite\\' . ($methodIdentifier === 'asset' ? 'AssetViewHelper' : 'Asset\\ViteViewHelper');
        }
        if (is_array($namespaces) && in_array('TYPO3\\CMS\\ContentBlocks\\ViewHelpers', $namespaces, true) && $methodIdentifier === 'assetPath') {
            return 'Typo3Fractal\\ViewHelpers\\ContentBlocks\\AssetPathViewHelper';
        }
        return parent::resolveViewHelperClassName($namespaceIdentifier, $methodIdentifier);
    }
}
