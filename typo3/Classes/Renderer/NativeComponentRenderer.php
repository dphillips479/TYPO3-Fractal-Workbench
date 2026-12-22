<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use Typo3Fractal\Component\ComponentTemplatePaths;
use Typo3Fractal\Component\StandaloneComponentCollection;

/**
 * Resolves discovered components to their canonical files inside TYPO3 Fluid.
 *
 * The historical class name is retained because the class is an internal
 * compatibility boundary. Rendering itself remains owned by Fluid's component
 * renderer; this class only prevents template-root overlays from selecting a
 * different file than the discovery catalog selected.
 *
 * @internal
 */
final class NativeComponentRenderer extends ComponentTemplatePaths
{
    /** @var array<string, string> */
    private array $templateFiles = [];

    public function __construct(StandaloneComponentCollection $components, string $cacheScope = self::class)
    {
        $templatePaths = $components->getTemplatePaths();
        parent::__construct($cacheScope, $templatePaths);

        foreach ($components->getAvailableComponents() as $identifier) {
            $definition = $components->definitionForIdentifier($identifier);
            $this->registerTemplateName($definition->templateName, $definition->templatePath);
            $this->registerTemplateName($components->resolveTemplateName($identifier), $definition->templatePath);
        }
    }

    public function resolveTemplateFileForControllerAndActionAndFormat(
        string $controller,
        string $action,
        ?string $format = null,
        bool $throwOnError = false,
    ): ?string {
        $templatePath = $this->templateFiles[$this->normalizeTemplateName($action)] ?? null;
        if ($templatePath !== null) {
            return $templatePath;
        }

        return parent::resolveTemplateFileForControllerAndActionAndFormat(
            $controller,
            $action,
            $format,
        );
    }

    private function registerTemplateName(string $templateName, string $templatePath): void
    {
        $this->templateFiles[$this->normalizeTemplateName($templateName)] = $templatePath;
    }

    private function normalizeTemplateName(string $templateName): string
    {
        $templateName = trim(str_replace('\\', '/', $templateName), '/');
        if (str_ends_with($templateName, '.html')) {
            $templateName = substr($templateName, 0, -strlen('.html'));
        }
        if (str_ends_with($templateName, '.fluid')) {
            $templateName = substr($templateName, 0, -strlen('.fluid'));
        }

        return $templateName;
    }
}
