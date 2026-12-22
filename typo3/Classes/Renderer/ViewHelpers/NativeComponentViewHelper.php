<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer\ViewHelpers;

use DPhillips\Typo3Fractal\Renderer\NativeAliasedComponentCollection;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use Typo3Fractal\Component\MultiLibraryComponentCollection;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Composition\StructuredCompositionRenderer;

final class NativeComponentViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('collection', 'object', 'Selected component collection.', true);
        $this->registerArgument('identifier', 'string', 'Stable component identifier.', true);
        $this->registerArgument('arguments', 'array', 'Validated component arguments.', true);
        $this->registerArgument('slots', 'array', 'Validated component slots.', true);
        $this->registerArgument('contexts', 'array', 'Nested component contexts.', false, []);
        $this->registerArgument('instrumentScopes', 'boolean', 'Whether to instrument component boundaries.', false, false);
    }

    public function render(): string
    {
        $collection = $this->arguments['collection'];
        if (!$collection instanceof StandaloneComponentCollection && !$collection instanceof MultiLibraryComponentCollection) {
            throw new \RuntimeException('TYPO3-native rendering requires a component collection.');
        }
        $identifier = $this->arguments['identifier'];
        $arguments = $this->arguments['arguments'];
        $slots = $this->arguments['slots'];
        $contexts = $this->arguments['contexts'];
        $instrumentScopes = $this->arguments['instrumentScopes'];
        $instances = $this->renderingContext->getVariableProvider()->get('componentInstanceState');
        if (!$instances instanceof \Typo3Fractal\Renderer\ComponentInstanceState) {
            $instances = null;
        }

        $argumentResolver = $this->renderingContext->getVariableProvider()->get('componentArgumentResolver');
        if ($argumentResolver instanceof \Typo3Fractal\Renderer\PreviewArgumentResolverInterface) {
            $this->renderingContext->setAttribute(\Typo3Fractal\Renderer\PreviewArgumentResolverInterface::class, $argumentResolver);
        }
        $resolver = $this->renderingContext->getViewHelperResolver();
        if ($collection instanceof StandaloneComponentCollection) {
            $nativeCollection = new NativeAliasedComponentCollection(
                $collection->alias(),
                $collection,
                $contexts,
                $instrumentScopes,
                $instances,
            );
            $resolver->addNamespace($collection->alias(), $nativeCollection);
            foreach ($collection->fluidNamespaces() as $alias => $phpNamespace) {
                $resolver->addNamespace($alias, $phpNamespace);
            }

            return (new StructuredCompositionRenderer(
                $collection,
                $nativeCollection->getComponentRenderer(),
                $this->renderingContext,
            ))->render(
                $collection->definitionForIdentifier($identifier),
                $arguments,
                $slots,
            );
        }

        $libraryId = $collection->libraryIdForQualifiedIdentifier($identifier);
        $selected = $collection->collectionForLibrary($libraryId);
        [, $localIdentifier] = explode(':', $identifier, 2);
        $multiRenderer = new \DPhillips\Typo3Fractal\Renderer\NativeMultiLibraryComponentRenderer(
            $collection,
            $libraryId,
            $contexts,
            $instrumentScopes,
            $instances,
        );
        foreach ($collection->libraries() as $registeredLibraryId => $library) {
            $registered = $collection->collectionForLibrary($registeredLibraryId);
            $resolver->addNamespace(
                $library->alias,
                new NativeAliasedComponentCollection(
                    $library->alias,
                    $registered,
                    $multiRenderer->contexts($registeredLibraryId),
                    $instrumentScopes,
                    $instances,
                    $registeredLibraryId . ':',
                ),
            );
            foreach ($library->namespaces as $alias => $phpNamespace) {
                $resolver->addNamespace($alias, $phpNamespace);
            }
        }

        return (new StructuredCompositionRenderer(
            $selected,
            $multiRenderer,
            $this->renderingContext,
        ))->render(
            $selected->definitionForIdentifier($localIdentifier),
            $arguments,
            $slots,
        );
    }
}
