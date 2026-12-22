<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use TYPO3Fluid\Fluid\Core\Component\ComponentDefinition;
use Typo3Fractal\Component\StandaloneComponentCollection;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\TemplateStructureViewHelperResolver;
use TYPO3Fluid\Fluid\ViewHelpers\SlotViewHelper;
use TYPO3Fluid\Fluid\Core\ViewHelper\ArgumentDefinition;

/** Standalone-only presentation contracts for explicitly supported CMS value types. */
final class PortableComponentDefinition
{
    public const TYPOLINK = 'TYPO3\\CMS\\Core\\LinkHandling\\TypolinkParameter';
    private const FILE_TYPES = [
        'TYPO3\\CMS\\Core\\Resource\\FileInterface',
        'TYPO3\\CMS\\Core\\Resource\\File',
        'TYPO3\\CMS\\Core\\Resource\\FileReference',
        'TYPO3\\CMS\\Extbase\\Domain\\Model\\File',
        'TYPO3\\CMS\\Extbase\\Domain\\Model\\FileReference',
    ];

    /** A link remains a safe typolink string; media uses explicit fixture data. */
    public static function type(?string $type): ?string
    {
        $type = ltrim(trim($type ?? ''), '\\');
        if (self::isTypolinkType($type)) return 'string';
        foreach (self::FILE_TYPES as $fileType) {
            if (strcasecmp($type, $fileType) === 0) return 'mixed';
            if (strcasecmp($type, $fileType . '[]') === 0) return 'array';
        }
        return null;
    }

    public static function isTypolinkType(?string $type): bool
    {
        return strcasecmp(ltrim(trim($type ?? ''), '\\'), self::TYPOLINK) === 0;
    }

    /** Preserve every other definition property, including optional/default/escaping metadata. */
    public static function argument(ArgumentDefinition $argument): ArgumentDefinition
    {
        $type = self::type($argument->getType());
        if ($type === null) return $argument;
        $values = [$argument->getName(), $type, $argument->getDescription(), $argument->isRequired(), $argument->getDefaultValue(), $argument->getEscape()];
        if (method_exists($argument, 'getAnnotations')) $values[] = $argument->getAnnotations();
        return new ArgumentDefinition(...$values);
    }

    public static function forCollection(StandaloneComponentCollection $collection, string $name): ComponentDefinition
    {
        if (isset((new SlotViewHelper())->prepareArguments()['name'])) {
            return self::project($collection->getComponentDefinition($name));
        }
        // Fluid 4.3's independent definition parser cannot understand named
        // slots. Supply the same narrowly scoped compatibility adapter used by
        // the actual Standalone render; project helpers are still never run.
        $context = new RenderingContext();
        $resolver = new TemplateStructureViewHelperResolver();
        $resolver->addNamespace('f', 'Typo3Fractal\\Renderer\\Fluid43');
        $context->setViewHelperResolver($resolver);
        $context->setTemplateParser(new PortableTemplateParser());
        $paths = $collection->getTemplatePaths();
        $template = $collection->resolveTemplateName($name);
        $parsed = $context->getTemplateParser()->parse($paths->getTemplateSource('Default', $template), $paths->getTemplateIdentifier('Default', $template));
        return new ComponentDefinition($name, $parsed->getArgumentDefinitions(), false, $collection->definitionForIdentifier($name)->slots ?: [SlotViewHelper::DEFAULT_SLOT]);
    }

    public static function project(ComponentDefinition $definition): ComponentDefinition
    {
        $arguments = array_map(self::argument(...), $definition->getArgumentDefinitions());
        $values = [$definition->getName(), $arguments, $definition->additionalArgumentsAllowed(), $definition->getAvailableSlots()];
        if (method_exists($definition, 'getAnnotations')) $values[] = $definition->getAnnotations();
        return new ComponentDefinition(...$values);
    }

    private function __construct() {}
}
