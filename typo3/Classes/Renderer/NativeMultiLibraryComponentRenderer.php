<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;
use Typo3Fractal\Component\MultiLibraryComponentCollection;
use Typo3Fractal\Renderer\ComponentInstanceState;
use Typo3Fractal\Renderer\DeferredArgumentRendererInterface;

/** @internal */
final readonly class NativeMultiLibraryComponentRenderer implements DeferredArgumentRendererInterface
{
    /** @param array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> $componentContexts */
    public function __construct(
        private MultiLibraryComponentCollection $workspace,
        private string $defaultLibraryId,
        private array $componentContexts = [],
        private bool $instrumentComponentScopes = false,
        private ?ComponentInstanceState $instances = null,
    ) {}

    public function renderComponent(
        string $viewHelperName,
        array $arguments,
        array $slots,
        RenderingContextInterface $parentRenderingContext,
    ): string {
        if (str_contains($viewHelperName, ':')) {
            $libraryId = $this->workspace->libraryIdForQualifiedIdentifier($viewHelperName);
            [, $identifier] = explode(':', $viewHelperName, 2);
        } else {
            $libraryId = $this->defaultLibraryId;
            $identifier = $viewHelperName;
        }
        $collection = $this->workspace->collectionForLibrary($libraryId);
        $collection->definitionForIdentifier($identifier);
        $native = new NativeAliasedComponentCollection(
            $collection->alias(),
            $collection,
            $this->contexts($libraryId),
            $this->instrumentComponentScopes,
            $this->instances,
            $libraryId . ':',
        );

        return $native->getComponentRenderer()->renderComponent(
            $identifier,
            $arguments,
            $slots,
            $parentRenderingContext,
        );
    }

    /** @return array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> */
    public function contexts(string $libraryId): array
    {
        $contexts = [];
        foreach ($this->componentContexts as $qualified => $context) {
            if (!is_string($qualified) || !is_array($context)) {
                continue;
            }
            if (!str_contains($qualified, ':')) {
                if ($libraryId === $this->defaultLibraryId) {
                    $contexts[$qualified] = $context;
                }
                continue;
            }
            try {
                if ($this->workspace->libraryIdForQualifiedIdentifier($qualified) !== $libraryId) {
                    continue;
                }
            } catch (\InvalidArgumentException) {
                continue;
            }
            [, $identifier] = explode(':', $qualified, 2);
            $contexts[$identifier] = $context;
        }

        return $contexts;
    }
}
