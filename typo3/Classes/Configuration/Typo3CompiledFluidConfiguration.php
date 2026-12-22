<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Configuration;

use DPhillips\Typo3Fractal\Service\ComponentRootResolver;
use Psr\Container\ContainerInterface;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\ComponentDefinitionProviderInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentTemplateResolverInterface;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Component\ComponentLibrarySource;

/** Reads TYPO3's already-compiled Fluid configuration without including files. */
final readonly class Typo3CompiledFluidConfiguration
{
    public function __construct(
        private ContainerInterface $container,
        private ComponentRootResolver $componentRootResolver,
        private SiteFinder $siteFinder,
    ) {}

    /** @return list<ComponentLibraryDescriptor> */
    public function libraries(?string $siteIdentifier = null): array
    {
        $collections = $this->compiledMapping('fluid.component.collections');
        $namespaces = $this->namespaces();
        $contextRoot = $this->contextRoot($siteIdentifier);
        if ($collections === []) {
            return [$this->legacyLibrary($namespaces, $contextRoot)];
        }

        $aliases = [];
        $descriptors = [];
        ksort($collections, SORT_STRING);
        foreach ($collections as $namespace => $configuration) {
            if (!is_string($namespace) || !is_array($configuration) || !is_array($configuration['templatePaths'] ?? null)) {
                throw new \InvalidArgumentException('TYPO3 compiled Component Collections contain an invalid entry.');
            }
            $alias = $this->aliasForNamespace($namespace, $namespaces);
            if (isset($aliases[$alias]) && $aliases[$alias] !== $namespace) {
                throw new \InvalidArgumentException(sprintf(
                    'Compiled TYPO3 Component Collections "%s" and "%s" resolve to the same alias "%s". Register distinct global Fluid aliases.',
                    $aliases[$alias],
                    $namespace,
                    $alias,
                ));
            }
            $aliases[$alias] = $namespace;
            $templatePaths = $namespace === 'DPhillips\\Typo3Fractal\\Components' && $contextRoot !== null
                ? [10 => $contextRoot]
                : $configuration['templatePaths'];
            ksort($templatePaths, SORT_NUMERIC);
            $resolvedPaths = [];
            $allowedRoots = [];
            foreach ($templatePaths as $path) {
                if (!is_string($path) || trim($path) === '') {
                    throw new \InvalidArgumentException('TYPO3 compiled Component Collection paths must be non-empty strings.');
                }
                $resolved = $this->componentRootResolver->resolveLibraryResourceIdentifier($path);
                $resolvedPaths[] = $resolved['path'];
                $allowedRoots[] = $resolved['allowedRoot'];
            }
            $id = $namespace === 'DPhillips\\Typo3Fractal\\Components'
                ? 'typo3.components'
                : 'typo3.' . $alias;
            $descriptors[] = new ComponentLibraryDescriptor(
                $id,
                $alias,
                array_values(array_unique($resolvedPaths)),
                namespaces: $this->viewHelperNamespaces($namespaces, array_keys($collections), $alias),
                source: new ComponentLibrarySource(
                    ComponentLibrarySource::TYPO3_COMPILED_CONFIGURATION,
                    'typo3-fluid',
                    'fluid.component.collections:' . $namespace,
                ),
                allowedRootPaths: array_values(array_unique($allowedRoots)),
            );
        }

        return $descriptors;
    }

    /** Reuse the declared alias and roots of an explicitly selected collection. */
    public function selectedLibrary(string $templateRoot): ?ComponentLibraryDescriptor
    {
        $namespaces = $this->namespaces();
        $collections = $this->compiledMapping('fluid.component.collections');
        $matches = [];
        $classCollections = [];
        foreach ($namespaces as $values) {
            foreach ($values as $namespace) {
                if (class_exists($namespace) && is_a($namespace, ComponentTemplateResolverInterface::class, true)
                    && is_a($namespace, ComponentDefinitionProviderInterface::class, true)) {
                    $classCollections[$namespace] = true;
                }
            }
        }
        $collectionNamespaces = [...array_keys($collections), ...array_keys($classCollections)];
        foreach ($collections as $namespace => $definition) {
            if ($namespace === 'DPhillips\\Typo3Fractal\\Components' || !is_array($definition)) {
                continue;
            }
            $paths = $definition['templatePaths'] ?? [];
            if (!is_array($paths)) {
                continue;
            }
            ksort($paths, SORT_NUMERIC);
            $resolved = array_map($this->componentRootResolver->resolveResourceIdentifier(...), array_values($paths));
            if (!in_array($templateRoot, $resolved, true)) {
                continue;
            }
            $alias = $this->aliasForNamespace($namespace, $namespaces);
            $matches[$namespace] = new ComponentLibraryDescriptor(
                'typo3.' . $alias,
                $alias,
                $resolved,
                namespaces: $this->viewHelperNamespaces($namespaces, $collectionNamespaces, $alias),
                allowedRootPaths: $resolved
            );
        }
        foreach ($namespaces as $alias => $values) {
            foreach ($values as $namespace) {
                if ($namespace === 'DPhillips\\Typo3Fractal\\Component\\FractalComponentCollection'
                    || !isset($classCollections[$namespace])) {
                    continue;
                }
                if (!class_exists($namespace)) {
                    continue;
                }
                $collection = GeneralUtility::makeInstance($namespace);
                $paths = $collection->getTemplatePaths();
                $templates = array_map($this->componentRootResolver->resolveResourceIdentifier(...), array_values($paths->getTemplateRootPaths()));
                if (!in_array($templateRoot, $templates, true)) {
                    continue;
                }
                $canonicalAlias = $this->aliasForNamespace($namespace, $namespaces);
                $partials = array_map($this->componentRootResolver->resolveResourceIdentifier(...), array_values($paths->getPartialRootPaths()));
                $layouts = array_map($this->componentRootResolver->resolveResourceIdentifier(...), array_values($paths->getLayoutRootPaths()));
                $matches[$namespace] = new ComponentLibraryDescriptor(
                    'typo3.' . $canonicalAlias,
                    $canonicalAlias,
                    $templates,
                    $partials,
                    $layouts,
                    $this->viewHelperNamespaces($namespaces, $collectionNamespaces, $canonicalAlias),
                    allowedRootPaths: [...$templates, ...$partials, ...$layouts]
                );
            }
        }
        if (count($matches) > 1) {
            throw new \InvalidArgumentException('The selected template root belongs to multiple registered Fluid collections. Select an explicit library configuration.');
        }
        return $matches === [] ? null : reset($matches);
    }

    /** @return array<string, list<string>> */
    private function namespaces(): array
    {
        // Core 13 registers collections in ext_localconf, while newer Core
        // versions additionally compile Configuration/Fluid/Namespaces.php.
        // Match the native resolver's merged view of both trusted sources.
        $global = $GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces'] ?? [];
        $raw = array_merge_recursive($this->compiledMapping('fluid.namespaces'), is_array($global) ? $global : []);
        $result = [];
        foreach ($raw as $alias => $namespaceList) {
            if (!is_string($alias) || preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1) {
                continue;
            }
            $namespaceList = is_string($namespaceList) ? [$namespaceList] : $namespaceList;
            if (!is_array($namespaceList)) {
                continue;
            }
            $values = [];
            foreach ($namespaceList as $namespace) {
                if (is_string($namespace) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $namespace) === 1) {
                    $values[] = $namespace;
                }
            }
            if ($values !== []) {
                $result[$alias] = array_values(array_unique($values));
            }
        }
        ksort($result, SORT_STRING);

        return $result;
    }

    /** @return array<string, mixed> */
    private function compiledMapping(string $serviceId): array
    {
        if (!$this->container->has($serviceId)) {
            return [];
        }
        $value = $this->container->get($serviceId);
        if ($value instanceof \ArrayObject) {
            return $value->getArrayCopy();
        }
        if ($value instanceof \Traversable) {
            return iterator_to_array($value);
        }
        if (is_array($value)) {
            return $value;
        }

        throw new \InvalidArgumentException(sprintf('Compiled TYPO3 service "%s" must expose iterable configuration.', $serviceId));
    }

    /** @param array<string, list<string>> $namespaces */
    private function legacyLibrary(array $namespaces, ?string $contextRoot): ComponentLibraryDescriptor
    {
        $alias = 'fr';
        foreach ($namespaces as $candidate => $values) {
            foreach ($values as $value) {
                if (str_contains($value, 'Typo3Fractal') && str_ends_with($value, 'ComponentCollection')) {
                    $alias = $candidate;
                    break 2;
                }
            }
        }
        $resolved = $this->componentRootResolver->resolveLibraryResourceIdentifier(
            $contextRoot ?? ComponentRootResolver::configuredResourceIdentifier(),
        );
        $root = $resolved['path'];

        return new ComponentLibraryDescriptor(
            'typo3.components',
            $alias,
            [$root],
            namespaces: $this->viewHelperNamespaces($namespaces, [], $alias),
            source: new ComponentLibrarySource(
                ComponentLibrarySource::TYPO3_COMPILED_CONFIGURATION,
                'typo3-fluid',
                'TYPO3_CONF_VARS.SYS.fluid.namespaces',
            ),
            allowedRootPaths: [$resolved['allowedRoot']],
        );
    }

    /**
     * Component Collection configuration is compiled before a backend request
     * exists. Reapply only the built-in collection's trusted environment/Site
     * root from the explicit adapter context at request time.
     */
    private function contextRoot(?string $siteIdentifier): ?string
    {
        $environmentRoot = getenv(ComponentRootResolver::COMPONENTS_ROOT_ENVIRONMENT_VARIABLE);
        if (is_string($environmentRoot) && trim($environmentRoot) !== '') {
            return trim($environmentRoot);
        }
        if ($siteIdentifier === null) {
            return null;
        }
        try {
            $value = $this->siteFinder
                ->getSiteByIdentifier($siteIdentifier)
                ->getSettings()
                ->get(ComponentRootResolver::COMPONENTS_ROOT_SITE_SETTING);

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, list<string>> $namespaces */
    private function aliasForNamespace(string $namespace, array $namespaces): string
    {
        $matches = [];
        foreach ($namespaces as $alias => $values) {
            if (in_array($namespace, $values, true)) {
                $matches[] = $alias;
            }
        }
        sort($matches, SORT_STRING);
        if (count($matches) > 1) {
            throw new \InvalidArgumentException(sprintf(
                'Compiled TYPO3 Component Collection "%s" has multiple global aliases (%s). Keep one canonical alias for Fractal discovery.',
                $namespace,
                implode(', ', $matches),
            ));
        }
        if ($matches !== []) {
            return $matches[0];
        }
        if ($namespace === 'DPhillips\\Typo3Fractal\\Components') {
            return 'fr';
        }
        $segments = explode('\\', $namespace);
        if (strtolower((string)end($segments)) === 'components') {
            array_pop($segments);
        }
        $candidate = strtolower((string)(end($segments) ?: 'components'));
        $candidate = preg_replace('/[^a-z0-9]/', '', $candidate) ?? '';

        return preg_match('/^[a-z][a-z0-9]*$/D', $candidate) === 1 ? $candidate : 'components';
    }

    /**
     * @param array<string, list<string>> $namespaces
     * @param list<string> $collectionNamespaces
     * @return array<string, string>
     */
    private function viewHelperNamespaces(array $namespaces, array $collectionNamespaces, string $libraryAlias): array
    {
        $result = [];
        foreach ($namespaces as $alias => $values) {
            if ($alias === $libraryAlias || count($values) !== 1 || in_array($values[0], $collectionNamespaces, true)
                || (is_a($values[0], ComponentTemplateResolverInterface::class, true) && is_a($values[0], ComponentDefinitionProviderInterface::class, true))) {
                continue;
            }
            $result[$alias] = $values[0];
        }

        return $result;
    }
}
