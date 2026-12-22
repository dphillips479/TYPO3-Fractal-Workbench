<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use TYPO3Fluid\Fluid\View\TemplatePaths;

/** @internal Separates compiled templates by resolver and source content. */
class ComponentTemplatePaths extends TemplatePaths
{
    public function __construct(private readonly string $cacheScope, ?TemplatePaths $paths = null)
    {
        if ($paths !== null) {
            $this->setTemplateRootPaths($paths->getTemplateRootPaths());
            $this->setPartialRootPaths($paths->getPartialRootPaths());
            $this->setLayoutRootPaths($paths->getLayoutRootPaths());
            $this->setFormat($paths->getFormat());
        }
    }

    public function getTemplateIdentifier(?string $controller = 'Default', ?string $action = 'Default'): string
    {
        return $this->scoped(
            parent::getTemplateIdentifier($controller, $action),
            $this->templateSource === null
                ? $this->resolveTemplateFileForControllerAndActionAndFormat($controller ?? '', $action ?? '')
                : null,
        );
    }

    public function getPartialIdentifier(string $partialName): string
    {
        return $this->scoped(parent::getPartialIdentifier($partialName), $this->getPartialPathAndFilename($partialName));
    }

    public function getLayoutIdentifier(string $layoutName = 'Default'): string
    {
        return $this->scoped(parent::getLayoutIdentifier($layoutName), $this->getLayoutPathAndFilename($layoutName));
    }

    private function scoped(string $identifier, ?string $file): string
    {
        // Fluid can reuse an already loaded PHP class even without a file cache.
        // Its path and second-resolution mtime alone miss rapid or timestamp-preserving edits.
        $hash = hash_init('sha256');
        hash_update($hash, $this->cacheScope . "\0");
        if ($file !== null && $file !== 'php://stdin' && is_file($file) && !hash_update_file($hash, $file)) {
            throw new \RuntimeException('Could not hash the resolved Fluid source.');
        }

        return 'fractal_' . hash_final($hash) . '_' . $identifier;
    }
}
