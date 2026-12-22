<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use JsonException;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use stdClass;
use Typo3Fractal\Analysis\AnalyzedArgument;
use Typo3Fractal\Analysis\AnalyzedSlot;
use Typo3Fractal\Analysis\ComponentContractAnalyzer;
use Typo3Fractal\Analysis\ComponentContractAnalyzerInterface;
use Typo3Fractal\Analysis\ComponentReference;
use Typo3Fractal\Analysis\FluidParserAnalysisEngine;
use Typo3Fractal\Policy\SlotPolicyDocument;
use Typo3Fractal\Policy\SlotPolicyParser;
use Typo3Fractal\Scenario\ComponentNode;
use Typo3Fractal\Scenario\Scenario;
use Typo3Fractal\Scenario\ScenarioDocument;
use Typo3Fractal\Scenario\ScenarioDocumentParser;
use Typo3Fractal\Scenario\ScenarioNode;
use Typo3Fractal\Scenario\TextNode;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\ViolationCode;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticLocation;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\ComponentSupportState;
use Typo3Fractal\Metadata\ComponentLifecycleMetadata;
use Typo3Fractal\Metadata\ComponentLifecycleMetadataParser;

use const DIRECTORY_SEPARATOR;
use const PATHINFO_FILENAME;
use const SORT_STRING;

final class ComponentDiscovery
{
    private readonly ComponentContractAnalyzerInterface $contractAnalyzer;

    /**
     * @param non-empty-list<string> $templateSuffixes
     * @param non-empty-array<string, string|null> $componentAliases
     * @param array<string,string> $helperNamespaces
     */
    public function __construct(
        private readonly array $templateSuffixes = ['.fluid.html', '.html'],
        private readonly ScenarioDocumentParser $scenarioParser = new ScenarioDocumentParser(),
        private readonly SlotPolicyParser $slotPolicyParser = new SlotPolicyParser(),
        ?ComponentContractAnalyzerInterface $contractAnalyzer = null,
        private readonly array $componentAliases = ['fr' => null],
        private readonly ComponentLifecycleMetadataParser $lifecycleMetadataParser = new ComponentLifecycleMetadataParser(),
        array $helperNamespaces = [],
    ) {
        foreach (array_intersect(array_keys($helperNamespaces), array_keys($componentAliases)) as $alias) {
            throw new DiagnosticException([new Diagnostic(
                code: 'library.namespace_alias_collision',
                severity: DiagnosticSeverity::ERROR,
                scope: 'library',
                message: sprintf('Fluid namespace alias "%s" collides with a component library identity.', $alias),
                remediation: 'Use distinct aliases for component libraries and PHP ViewHelper namespaces.',
            )]);
        }
        $this->contractAnalyzer = $contractAnalyzer ?? new ComponentContractAnalyzer(parser: new FluidParserAnalysisEngine($helperNamespaces));
    }

    /**
     * @param array<string,string> ...$namespaceMaps
     * @return array<string,string>
     */
    public static function mergeHelperNamespaces(array ...$namespaceMaps): array
    {
        $merged = [];
        foreach ($namespaceMaps as $namespaces) {
            foreach ($namespaces as $alias => $namespace) {
                if (isset($merged[$alias]) && $merged[$alias] !== $namespace) {
                    throw new DiagnosticException([new Diagnostic(
                        code: 'library.namespace_collision',
                        severity: DiagnosticSeverity::ERROR,
                        scope: 'library',
                        message: sprintf('Fluid namespace alias "%s" resolves to conflicting PHP namespaces.', $alias),
                        remediation: 'Map each Fluid namespace alias to exactly one public PHP namespace.',
                    )]);
                }
                $merged[$alias] = $namespace;
            }
        }
        ksort($merged, SORT_STRING);

        return $merged;
    }

    /**
     * @param list<string> $excludedRootPaths Canonical absolute strict descendants of the component root.
     * @return list<ComponentDefinition>
     */
    public function discover(string $componentsRoot, array $excludedRootPaths = []): array
    {
        $normalizedRoot = rtrim($componentsRoot, DIRECTORY_SEPARATOR);
        if (!is_dir($normalizedRoot)) {
            throw new InvalidArgumentException(sprintf('Component root "%s" does not exist or is not a directory.', $normalizedRoot));
        }

        try {
            return $this->discoverTolerantly($normalizedRoot, $excludedRootPaths)->requireSuccess();
        } catch (DiagnosticException $exception) {
            $previous = $exception->getPrevious();
            if ($previous instanceof ComponentMetadataException || $previous instanceof InvalidArgumentException) {
                throw $previous;
            }

            throw $exception;
        }
    }

    /**
     * Discovers every independently valid component and reports failures without
     * making unrelated definitions disappear.
     *
     * @param list<string> $excludedRootPaths Canonical absolute strict descendants of the component root.
     */
    public function discoverTolerantly(string $componentsRoot, array $excludedRootPaths = []): DiscoveryResult
    {
        $componentsRoot = rtrim($componentsRoot, DIRECTORY_SEPARATOR);
        if (!is_dir($componentsRoot)) {
            return new DiscoveryResult([], [new Diagnostic(
                code: 'discovery.root_unavailable',
                severity: DiagnosticSeverity::ERROR,
                scope: 'discovery',
                message: 'The component root is unavailable.',
                remediation: 'Configure an existing readable component root and scan again.',
            )]);
        }
        $canonicalRoot = realpath($componentsRoot);
        if (!is_string($canonicalRoot)) {
            return new DiscoveryResult([], [new Diagnostic(
                code: 'discovery.root_unavailable',
                severity: DiagnosticSeverity::ERROR,
                scope: 'discovery',
                message: 'The component root is unavailable.',
                remediation: 'Configure an existing readable component root and scan again.',
            )]);
        }
        $componentsRoot = $canonicalRoot;

        $excludedRootPaths = $this->normalizedExcludedRootPaths($componentsRoot, $excludedRootPaths);

        $paths = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($componentsRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                static function (SplFileInfo $entry) use ($excludedRootPaths): bool {
                    $path = $entry->getPathname();
                    foreach ($excludedRootPaths as $excludedRootPath) {
                        if ($path === $excludedRootPath || str_starts_with($path, $excludedRootPath . DIRECTORY_SEPARATOR)) {
                            return false;
                        }
                    }

                    return true;
                },
            ),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            if ($this->matchingTemplateSuffix($path) !== null) {
                $paths[] = $path;
            }
        }
        sort($paths, SORT_STRING);

        $components = [];
        $diagnostics = [];
        $causes = [];
        $resolvedRoot = realpath($componentsRoot);
        foreach ($paths as $path) {
            try {
                $resolvedPath = realpath($path);
                if ($resolvedRoot === false || $resolvedPath === false || is_link($path)
                    || ($resolvedPath !== $resolvedRoot && !str_starts_with($resolvedPath, $resolvedRoot . DIRECTORY_SEPARATOR))
                ) {
                    throw new InvalidArgumentException('Component templates must be regular files inside the component root.');
                }
                $analysisDiagnostics = [];
                $components[] = $this->createDefinition($componentsRoot, $path, $analysisDiagnostics);
                array_push($diagnostics, ...$analysisDiagnostics);
            } catch (\Throwable $exception) {
                $this->appendFailure(
                    $diagnostics,
                    $causes,
                    $exception,
                    null,
                    $this->relativePath($componentsRoot, $path),
                );
            }
        }

        $withMetadata = [];
        foreach ($components as $component) {
            try {
                $withMetadata[] = $this->attachMetadata($componentsRoot, $component);
            } catch (\Throwable $exception) {
                $this->appendFailure($diagnostics, $causes, $exception, $component);
            }
        }
        $components = $this->removeDuplicateComponents($withMetadata, $diagnostics);

        do {
            $failed = [];
            $catalog = [];
            foreach ($components as $component) {
                $catalog[$component->identifier] = $component;
            }
            foreach ($components as $index => $component) {
                try {
                    $this->validatePolicyReferences($component, $catalog);
                    $this->validateScenarios($component, $catalog);
                    $this->validateLifecycleReplacement($component, $catalog);
                } catch (\Throwable $exception) {
                    $failed[$index] = true;
                    $this->appendFailure($diagnostics, $causes, $exception, $component);
                }
            }
            if ($failed !== []) {
                $components = array_values(array_filter(
                    $components,
                    static fn (ComponentDefinition $component, int $index): bool => !isset($failed[$index]),
                    ARRAY_FILTER_USE_BOTH,
                ));
            }
        } while ($failed !== []);

        $this->sortComponents($components);

        return new DiscoveryResult(array_values($components), $diagnostics, $causes);
    }

    /**
     * @param list<string> $excludedRootPaths
     * @return list<string>
     */
    private function normalizedExcludedRootPaths(string $componentsRoot, array $excludedRootPaths): array
    {
        $canonicalRoot = realpath($componentsRoot);
        if (!is_string($canonicalRoot)) {
            return [];
        }
        $normalized = [];
        foreach ($excludedRootPaths as $excludedRootPath) {
            if (!is_string($excludedRootPath) || $excludedRootPath === '' || str_contains($excludedRootPath, "\0")) {
                throw new InvalidArgumentException('Excluded discovery roots must be existing canonical directory paths.');
            }
            $canonicalExcludedRoot = realpath($excludedRootPath);
            if (!is_string($canonicalExcludedRoot) || !is_dir($canonicalExcludedRoot) || is_link($excludedRootPath)
                || $canonicalExcludedRoot !== rtrim($excludedRootPath, DIRECTORY_SEPARATOR)
                || !str_starts_with($canonicalExcludedRoot, $canonicalRoot . DIRECTORY_SEPARATOR)
            ) {
                throw new InvalidArgumentException('Excluded discovery roots must be canonical strict descendants of the component root.');
            }
            $normalized[$canonicalExcludedRoot] = true;
        }

        $paths = array_keys($normalized);
        usort($paths, static fn (string $left, string $right): int => strlen($left) <=> strlen($right) ?: strcmp($left, $right));
        $collapsed = [];
        foreach ($paths as $path) {
            foreach ($collapsed as $parent) {
                if (str_starts_with($path, $parent . DIRECTORY_SEPARATOR)) {
                    continue 2;
                }
            }
            $collapsed[] = $path;
        }

        return $collapsed;
    }

    /**
     * @param list<Diagnostic> $diagnostics
     * @param array<int, \Throwable> $causes
     */
    private function appendFailure(
        array &$diagnostics,
        array &$causes,
        \Throwable $exception,
        ?ComponentDefinition $component = null,
        ?string $relativeSource = null,
    ): void {
        if ($exception instanceof DiagnosticException) {
            foreach ($exception->diagnostics() as $diagnostic) {
                $diagnostics[] = $diagnostic;
                $causes[array_key_last($diagnostics)] = $exception->getPrevious() ?? $exception;
            }

            return;
        }
        $violation = $exception instanceof ComponentMetadataException ? $exception->violation() : null;
        $relativeSource ??= $exception instanceof ComponentMetadataException
            ? $exception->relativeMetadataPath
            : $component?->relativeTemplatePath;
        $location = $this->safeDiagnosticLocation($relativeSource, $violation?->path);
        $identifier = $component?->identifier;
        $diagnostic = new Diagnostic(
            code: $violation !== null ? 'discovery.' . $violation->code : 'discovery.invalid_component',
            severity: DiagnosticSeverity::ERROR,
            scope: 'component',
            message: $identifier !== null
                ? sprintf('Component "%s" is invalid and was not discovered.', $identifier)
                : 'A component is invalid and was not discovered.',
            detail: $violation?->message,
            location: $location,
            remediation: 'Correct the component source or metadata and scan again.',
        );
        $diagnostics[] = $diagnostic;
        $causes[array_key_last($diagnostics)] = $exception;
    }

    /**
     * @param list<ComponentDefinition> $components
     * @param list<Diagnostic> $diagnostics
     * @return list<ComponentDefinition>
     */
    private function removeDuplicateComponents(array $components, array &$diagnostics): array
    {
        $counts = [];
        foreach ($components as $component) {
            $counts[$component->identifier] = ($counts[$component->identifier] ?? 0) + 1;
        }

        $unique = [];
        foreach ($components as $component) {
            if ($counts[$component->identifier] === 1) {
                $unique[] = $component;
                continue;
            }
            $diagnostics[] = new Diagnostic(
                code: 'discovery.duplicate_component',
                severity: DiagnosticSeverity::ERROR,
                scope: 'component',
                message: sprintf('Component identifier "%s" is ambiguous and was not discovered.', $component->identifier),
                location: $this->safeDiagnosticLocation($component->relativeTemplatePath),
                remediation: 'Rename the duplicate component templates so each identifier is unique.',
            );
        }

        return $unique;
    }

    private function safeDiagnosticLocation(?string $source, ?string $jsonPointer = null): ?DiagnosticLocation
    {
        if ($source === null && $jsonPointer === null) {
            return null;
        }
        try {
            return new DiagnosticLocation($source, jsonPointer: $jsonPointer);
        } catch (InvalidArgumentException) {
            return $jsonPointer !== null ? new DiagnosticLocation(jsonPointer: $jsonPointer) : null;
        }
    }

    /**
     * @param list<ComponentDefinition> $components
     */
    private function sortComponents(array &$components): void
    {
        usort($components, static function (ComponentDefinition $left, ComponentDefinition $right): int {
            $componentOrder = strnatcasecmp($left->componentIdentifier(), $right->componentIdentifier());
            if ($componentOrder !== 0) {
                return $componentOrder;
            }
            if ($left->isVariant() !== $right->isVariant()) {
                return $left->isVariant() ? 1 : -1;
            }

            return strnatcasecmp($left->variantName ?? '', $right->variantName ?? '');
        });
    }

    private function attachMetadata(string $componentsRoot, ComponentDefinition $component): ComponentDefinition
    {
        $scenarioPath = $this->metadataPath($component->templatePath, '.scenarios.json');
        $scenarioDocument = null;
        $relativeScenarioPath = null;
        if (is_file($scenarioPath)) {
            $relativeScenarioPath = $this->relativePath($componentsRoot, $scenarioPath);
            $scenarioDocument = $this->parseScenarioDocument($componentsRoot, $component, $scenarioPath, $relativeScenarioPath);
        } else {
            $scenarioPath = null;
        }

        $slotPolicyPath = $this->metadataPath($component->templatePath, '.fractal.json');
        $slotPolicyInherited = false;
        if (!is_file($slotPolicyPath) && $component->isVariant()) {
            $defaultPolicyPath = $this->defaultVariantMetadataPath($component->templatePath, '.fractal.json');
            if (is_file($defaultPolicyPath)) {
                $slotPolicyPath = $defaultPolicyPath;
                $slotPolicyInherited = true;
            }
        }

        $slotPolicy = null;
        $relativeSlotPolicyPath = null;
        if (is_file($slotPolicyPath)) {
            $relativeSlotPolicyPath = $this->relativePath($componentsRoot, $slotPolicyPath);
            $slotPolicy = $this->parseSlotPolicy($componentsRoot, $component, $slotPolicyPath, $relativeSlotPolicyPath);
        } else {
            $slotPolicyPath = null;
        }

        $component = $component->withMetadata(
            $scenarioDocument,
            $scenarioPath,
            $relativeScenarioPath,
            $slotPolicy,
            $slotPolicyPath,
            $relativeSlotPolicyPath,
            $slotPolicyInherited,
        );

        $lifecyclePath = $this->metadataPath($component->templatePath, '.metadata.json');
        $lifecycleMetadataInherited = false;
        if (!is_file($lifecyclePath) && $component->isVariant()) {
            $defaultLifecyclePath = $this->defaultVariantMetadataPath($component->templatePath, '.metadata.json');
            if (is_file($defaultLifecyclePath)) {
                $lifecyclePath = $defaultLifecyclePath;
                $lifecycleMetadataInherited = true;
            }
        }
        if (!is_file($lifecyclePath)) {
            return $component;
        }
        $relativeLifecyclePath = $this->relativePath($componentsRoot, $lifecyclePath);
        $lifecycle = $this->parseLifecycleMetadata(
            $componentsRoot,
            $component,
            $lifecyclePath,
            $relativeLifecyclePath,
        );

        return $component->withLifecycleMetadata(
            $lifecycle,
            $lifecyclePath,
            $relativeLifecyclePath,
            $lifecycleMetadataInherited,
        );
    }

    private function parseLifecycleMetadata(
        string $componentsRoot,
        ComponentDefinition $component,
        string $path,
        string $relativePath,
    ): ComponentLifecycleMetadata {
        $contents = $this->readMetadataFile(
            $componentsRoot,
            $component,
            $path,
            $relativePath,
            ViolationCode::INVALID_ARGUMENT_VALUE,
        );
        try {
            return $this->lifecycleMetadataParser->parse($contents, $component->identifier, $relativePath);
        } catch (ContractViolationException $exception) {
            throw $this->metadataException($component, $relativePath, $exception->first(), $exception);
        } catch (JsonException $exception) {
            $violation = new ContractViolation(
                ViolationCode::INVALID_ARGUMENT_VALUE,
                '',
                'The component lifecycle metadata file contains invalid JSON.',
                $component->identifier,
                $relativePath,
            );
            throw $this->metadataException($component, $relativePath, $violation, $exception);
        }
    }

    /** @param array<string, ComponentDefinition> $catalog */
    private function validateLifecycleReplacement(ComponentDefinition $component, array $catalog): void
    {
        $replacement = $component->lifecycle?->replacement;
        if ($replacement === null || str_contains($replacement, ':')) {
            return;
        }
        if (!isset($catalog[$replacement])) {
            $this->failMetadata(
                $component,
                $component->relativeLifecycleMetadataPath ?? $component->relativeTemplatePath,
                ViolationCode::UNKNOWN_COMPONENT,
                '/replacement',
                sprintf('Replacement component "%s" was not discovered.', $replacement),
            );
        }
    }

    private function parseScenarioDocument(
        string $componentsRoot,
        ComponentDefinition $component,
        string $path,
        string $relativePath,
    ): ScenarioDocument {
        $contents = $this->readMetadataFile($componentsRoot, $component, $path, $relativePath, ViolationCode::UNKNOWN_FIELD);

        try {
            return $this->scenarioParser->parse($contents, $component->identifier, $relativePath);
        } catch (ContractViolationException $exception) {
            throw $this->metadataException($component, $relativePath, $exception->first(), $exception);
        } catch (JsonException $exception) {
            $violation = new ContractViolation(
                ViolationCode::UNKNOWN_FIELD,
                '',
                'The scenario file contains invalid JSON.',
                $component->identifier,
                $relativePath,
            );
            throw $this->metadataException($component, $relativePath, $violation, $exception);
        }
    }

    private function parseSlotPolicy(
        string $componentsRoot,
        ComponentDefinition $component,
        string $path,
        string $relativePath,
    ): SlotPolicyDocument {
        $contents = $this->readMetadataFile($componentsRoot, $component, $path, $relativePath, ViolationCode::INVALID_POLICY);

        try {
            return $this->slotPolicyParser->parse($contents, $component->identifier, $relativePath);
        } catch (ContractViolationException $exception) {
            throw $this->metadataException($component, $relativePath, $exception->first(), $exception);
        } catch (JsonException $exception) {
            $violation = new ContractViolation(
                ViolationCode::INVALID_POLICY,
                '',
                'The slot-policy file contains invalid JSON.',
                $component->identifier,
                $relativePath,
            );
            throw $this->metadataException($component, $relativePath, $violation, $exception);
        }
    }

    /**
     * @param array<string, ComponentDefinition> $catalog
     */
    private function validatePolicyReferences(ComponentDefinition $component, array $catalog): void
    {
        if ($component->slotPolicy === null || $component->relativeSlotPolicyPath === null) {
            return;
        }

        $categories = [];
        foreach (array_keys($catalog) as $identifier) {
            $categories[explode('.', $identifier, 2)[0]] = true;
        }

        foreach ($component->slotPolicy->slots() as $slotName => $policy) {
            $slotPath = JsonPointer::append('/slots', $slotName);
            if (!in_array($slotName, $component->slots, true)) {
                $this->failMetadata(
                    $component,
                    $component->relativeSlotPolicyPath,
                    ViolationCode::UNKNOWN_SLOT,
                    $slotPath,
                    sprintf('Policy slot "%s" is not declared by component "%s".', $slotName, $component->identifier),
                );
            }

            foreach ($policy->componentIdentifiers() as $index => $identifier) {
                if (!isset($catalog[$identifier])) {
                    $this->failMetadata(
                        $component,
                        $component->relativeSlotPolicyPath,
                        ViolationCode::UNRESOLVED_POLICY_REFERENCE,
                        JsonPointer::append(JsonPointer::append($slotPath, 'components'), $index),
                        sprintf('Policy component "%s" was not discovered.', $identifier),
                    );
                }
            }
            foreach ($policy->categories() as $index => $category) {
                if (!isset($categories[$category])) {
                    $this->failMetadata(
                        $component,
                        $component->relativeSlotPolicyPath,
                        ViolationCode::UNRESOLVED_POLICY_REFERENCE,
                        JsonPointer::append(JsonPointer::append($slotPath, 'categories'), $index),
                        sprintf('Policy category "%s" does not match a discovered component category.', $category),
                    );
                }
            }
        }
    }

    /**
     * @param array<string, ComponentDefinition> $catalog
     */
    private function validateScenarios(ComponentDefinition $component, array $catalog): void
    {
        if ($component->scenarioDocument === null || $component->relativeScenarioPath === null) {
            return;
        }

        foreach ($component->scenarioDocument->scenarios() as $scenarioIndex => $scenario) {
            $scenarioPath = JsonPointer::append('/scenarios', $scenarioIndex);
            $this->validateArguments(
                $scenario->arguments(),
                $component,
                JsonPointer::append($scenarioPath, 'arguments'),
                $component,
                $component->relativeScenarioPath,
            );
            $this->validateSlots(
                $scenario->slots(),
                $component,
                JsonPointer::append($scenarioPath, 'slots'),
                $catalog,
                $component,
                $component->relativeScenarioPath,
            );
        }
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function validateArguments(
        array $arguments,
        ComponentDefinition $target,
        string $path,
        ComponentDefinition $source,
        string $sourceFile,
    ): void {
        $declaredArguments = $target->argumentsByName();
        foreach ($arguments as $name => $value) {
            $argumentPath = JsonPointer::append($path, $name);
            if (!isset($declaredArguments[$name])) {
                $this->failMetadata(
                    $source,
                    $sourceFile,
                    ViolationCode::UNKNOWN_ARGUMENT,
                    $argumentPath,
                    sprintf('Argument "%s" is not declared by component "%s".', $name, $target->identifier),
                );
            }

            $type = $declaredArguments[$name]->type;
            if ($type !== null && !$this->argumentValueMatchesType($value, $type)) {
                $this->failMetadata(
                    $source,
                    $sourceFile,
                    ViolationCode::INVALID_ARGUMENT_VALUE,
                    $argumentPath,
                    sprintf('Argument "%s" does not match declared type "%s".', $name, $type),
                );
            }
        }

        foreach ($target->arguments as $argument) {
            if ($argument->optional || array_key_exists($argument->name, $arguments)) {
                continue;
            }

            $this->failMetadata(
                $source,
                $sourceFile,
                ViolationCode::INVALID_ARGUMENT_VALUE,
                JsonPointer::append($path, $argument->name),
                sprintf('Required argument "%s" is missing for component "%s".', $argument->name, $target->identifier),
            );
        }
    }

    /**
     * @param array<string, list<ScenarioNode>> $slots
     * @param array<string, ComponentDefinition> $catalog
     */
    private function validateSlots(
        array $slots,
        ComponentDefinition $target,
        string $path,
        array $catalog,
        ComponentDefinition $source,
        string $sourceFile,
    ): void {
        foreach ($slots as $slotName => $nodes) {
            $slotPath = JsonPointer::append($path, $slotName);
            if (!in_array($slotName, $target->slots, true)) {
                $this->failMetadata(
                    $source,
                    $sourceFile,
                    ViolationCode::UNKNOWN_SLOT,
                    $slotPath,
                    sprintf('Slot "%s" is not declared by component "%s".', $slotName, $target->identifier),
                );
            }

            $policy = $target->effectiveSlotPolicy($slotName);
            foreach ($nodes as $nodeIndex => $node) {
                $nodePath = JsonPointer::append($slotPath, $nodeIndex);
                if ($node instanceof TextNode) {
                    if (!$policy->textAllowed) {
                        $this->failMetadata(
                            $source,
                            $sourceFile,
                            ViolationCode::TEXT_NOT_ALLOWED,
                            $nodePath,
                            sprintf('Text is not allowed in slot "%s" of component "%s".', $slotName, $target->identifier),
                        );
                    }
                    continue;
                }
                if (!$node instanceof ComponentNode) {
                    continue;
                }

                $componentPath = JsonPointer::append($nodePath, 'component');
                $nested = $catalog[$node->componentIdentifier] ?? null;
                if (!$nested instanceof ComponentDefinition) {
                    $this->failMetadata(
                        $source,
                        $sourceFile,
                        ViolationCode::UNKNOWN_COMPONENT,
                        $componentPath,
                        sprintf('Nested component "%s" was not discovered.', $node->componentIdentifier),
                    );
                }

                $category = explode('.', $node->componentIdentifier, 2)[0];
                if (!in_array($node->componentIdentifier, $policy->componentIdentifiers(), true)
                    && !in_array($category, $policy->categories(), true)
                ) {
                    $this->failMetadata(
                        $source,
                        $sourceFile,
                        ViolationCode::COMPONENT_NOT_ALLOWED,
                        $componentPath,
                        sprintf('Nested component "%s" is not allowed in slot "%s".', $node->componentIdentifier, $slotName),
                    );
                }

                $this->validateArguments(
                    $node->arguments(),
                    $nested,
                    JsonPointer::append($nodePath, 'arguments'),
                    $source,
                    $sourceFile,
                );
                $this->validateSlots(
                    $node->slots(),
                    $nested,
                    JsonPointer::append($nodePath, 'slots'),
                    $catalog,
                    $source,
                    $sourceFile,
                );
            }
        }
    }

    private function argumentValueMatchesType(mixed $value, string $declaredType): bool
    {
        $type = strtolower(trim($declaredType));
        if (str_contains($type, '|')) {
            foreach (explode('|', $type) as $candidate) {
                if ($this->argumentValueMatchesType($value, $candidate)) {
                    return true;
                }
            }

            return false;
        }
        if (str_starts_with($type, '?')) {
            return $value === null || $this->argumentValueMatchesType($value, substr($type, 1));
        }

        return match ($type) {
            'mixed' => true,
            'null' => $value === null,
            'string' => is_string($value),
            'bool', 'boolean' => is_bool($value),
            'int', 'integer' => is_int($value),
            'float', 'double', 'number' => is_int($value) || is_float($value),
            'array' => is_array($value) || $value instanceof stdClass,
            'object' => $value instanceof stdClass,
            default => true,
        };
    }

    private function readMetadataFile(
        string $componentsRoot,
        ComponentDefinition $component,
        string $path,
        string $relativePath,
        string $violationCode,
    ): string {
        $root = realpath($componentsRoot);
        $resolvedPath = realpath($path);
        if ($root === false || $resolvedPath === false || is_link($path)
            || ($resolvedPath !== $root && !str_starts_with($resolvedPath, $root . DIRECTORY_SEPARATOR))
        ) {
            $this->failMetadata(
                $component,
                $relativePath,
                $violationCode,
                '',
                'Metadata must be a regular file inside the component root and may not be a symlink.',
            );
        }

        $contents = file_get_contents($resolvedPath);
        if ($contents === false) {
            $this->failMetadata(
                $component,
                $relativePath,
                $violationCode,
                '',
                'The metadata file could not be read.',
            );
        }

        return $contents;
    }

    private function metadataPath(string $templatePath, string $metadataSuffix): string
    {
        return $this->removeTemplateSuffix($templatePath) . $metadataSuffix;
    }

    private function defaultVariantMetadataPath(string $templatePath, string $metadataSuffix): string
    {
        $basePath = $this->removeTemplateSuffix($templatePath);
        $defaultBasePath = preg_replace('/--[^\\/]+$/', '', $basePath) ?? $basePath;

        return $defaultBasePath . $metadataSuffix;
    }

    private function relativePath(string $componentsRoot, string $path): string
    {
        return str_replace(
            DIRECTORY_SEPARATOR,
            '/',
            ltrim(substr($path, strlen($componentsRoot)), DIRECTORY_SEPARATOR),
        );
    }

    private function metadataException(
        ComponentDefinition $component,
        string $relativePath,
        ContractViolation $violation,
        ?\Throwable $previous = null,
    ): ComponentMetadataException {
        return new ComponentMetadataException(
            $component->identifier,
            $relativePath,
            $violation->message,
            $violation,
            $previous,
        );
    }

    private function failMetadata(
        ComponentDefinition $component,
        string $relativePath,
        string $code,
        string $path,
        string $message,
    ): never {
        $violation = new ContractViolation(
            $code,
            $path,
            $message,
            $component->identifier,
            $relativePath,
        );

        throw $this->metadataException($component, $relativePath, $violation);
    }

    /** @param list<Diagnostic> $analysisDiagnostics */
    private function createDefinition(
        string $componentsRoot,
        string $templatePath,
        array &$analysisDiagnostics,
    ): ComponentDefinition
    {
        $relativeTemplatePath = ltrim(substr($templatePath, strlen($componentsRoot)), DIRECTORY_SEPARATOR);
        $normalizedRelativeTemplatePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativeTemplatePath);
        $analysis = $this->contractAnalyzer->analyzeFile(
            realpath($templatePath) ?: $templatePath,
            $normalizedRelativeTemplatePath,
            $this->componentAliases,
        );
        $analysis->requireSuccess();
        array_push($analysisDiagnostics, ...$analysis->diagnostics);
        $sourceTemplateName = $this->removeTemplateSuffix(str_replace(DIRECTORY_SEPARATOR, '/', $relativeTemplatePath));
        $segments = explode('/', $sourceTemplateName);
        $documentationPath = $this->findDocumentationPath($componentsRoot, $templatePath);
        $variantName = null;

        $lastSegmentIndex = array_key_last($segments);
        $lastSegment = $segments[$lastSegmentIndex];
        if (preg_match('/^(.+?)--(.+)$/', $lastSegment, $variantMatches) === 1) {
            $segments[$lastSegmentIndex] = $variantMatches[1];
            $variantName = $variantMatches[2];
        }

        if (count($segments) >= 2 && strtolower($segments[array_key_last($segments)]) === strtolower($segments[array_key_last($segments) - 1])) {
            array_pop($segments);
        }

        $identifierSegments = array_map($this->normalizeIdentifierSegment(...), $segments);
        $componentIdentifier = implode('.', $identifierSegments);
        $componentDisplayName = implode(' / ', $segments);
        $normalizedVariantName = $variantName !== null ? $this->normalizeIdentifierSegment($variantName) : null;
        $variantDisplayName = $variantName !== null ? $this->humanizeSegment($variantName) : null;

        return new ComponentDefinition(
            identifier: $normalizedVariantName !== null ? $componentIdentifier . '--' . $normalizedVariantName : $componentIdentifier,
            displayName: $variantDisplayName !== null ? $componentDisplayName . ' / ' . $variantDisplayName : $componentDisplayName,
            templatePath: $templatePath,
            relativeTemplatePath: $normalizedRelativeTemplatePath,
            templateName: $normalizedVariantName !== null ? implode('/', $segments) . '--' . $normalizedVariantName : implode('/', $segments),
            documentation: $documentationPath !== null ? $this->readDocumentation($documentationPath) : null,
            documentationPath: $documentationPath,
            relativeDocumentationPath: $documentationPath !== null
                ? str_replace(DIRECTORY_SEPARATOR, '/', ltrim(substr($documentationPath, strlen($componentsRoot)), DIRECTORY_SEPARATOR))
                : null,
            arguments: array_map(
                static fn (AnalyzedArgument $argument): ComponentArgument => $argument->componentArgument(),
                $analysis->arguments,
            ),
            slots: array_map(
                static fn (AnalyzedSlot $slot): string => $slot->name,
                $analysis->slots,
            ),
            variantName: $normalizedVariantName,
            variantDisplayName: $variantDisplayName,
            variantOf: $normalizedVariantName !== null ? $componentIdentifier : null,
            variantOfDisplayName: $normalizedVariantName !== null ? $componentDisplayName : null,
            dependencies: array_values(array_unique(array_map(
                static fn (ComponentReference $reference): string =>
                    $reference->alias === 'fr' ? $reference->identifier : $reference->qualifiedIdentifier(),
                $analysis->references,
            ))),
            diagnostics: $analysis->diagnostics,
            supportState: $this->supportState($analysis->diagnostics),
        );
    }

    /** @param list<Diagnostic> $diagnostics */
    private function supportState(array $diagnostics): string
    {
        $state = ComponentSupportState::FULLY_SUPPORTED;
        foreach ($diagnostics as $diagnostic) {
            if ($diagnostic->supportState === ComponentSupportState::NOT_RENDERABLE_STANDALONE) {
                return ComponentSupportState::NOT_RENDERABLE_STANDALONE;
            }
            if ($diagnostic->supportState === ComponentSupportState::CANNOT_BE_ANALYZED) {
                return ComponentSupportState::CANNOT_BE_ANALYZED;
            }
            if ($diagnostic->supportState === ComponentSupportState::DEGRADED) {
                $state = ComponentSupportState::DEGRADED;
            }
        }

        return $state;
    }

    private function findDocumentationPath(string $componentsRoot, string $templatePath): ?string
    {
        $directory = dirname($templatePath);
        $templateBase = pathinfo($this->removeTemplateSuffix($templatePath), PATHINFO_FILENAME);
        $candidates = [
            $directory . DIRECTORY_SEPARATOR . $templateBase . '.md',
        ];

        if (str_contains($templateBase, '--')) {
            $candidates[] = $directory . DIRECTORY_SEPARATOR . explode('--', $templateBase, 2)[0] . '.md';
        }
        $candidates[] = $directory . DIRECTORY_SEPARATOR . 'README.md';

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $resolvedRoot = realpath($componentsRoot);
                $resolvedCandidate = realpath($candidate);
                if ($resolvedRoot === false || $resolvedCandidate === false || is_link($candidate)
                    || ($resolvedCandidate !== $resolvedRoot
                        && !str_starts_with($resolvedCandidate, $resolvedRoot . DIRECTORY_SEPARATOR))
                ) {
                    throw new InvalidArgumentException('Component documentation must be a regular file inside the component root.');
                }

                return $candidate;
            }
        }

        return null;
    }

    private function readDocumentation(string $documentationPath): ?string
    {
        $documentation = file_get_contents($documentationPath);
        if ($documentation === false || trim($documentation) === '') {
            return null;
        }

        return $documentation;
    }

    private function matchingTemplateSuffix(string $path): ?string
    {
        $match = null;
        foreach ($this->templateSuffixes as $suffix) {
            if (str_ends_with($path, $suffix) && ($match === null || strlen($suffix) > strlen($match))) {
                $match = $suffix;
            }
        }

        return $match;
    }

    private function removeTemplateSuffix(string $path): string
    {
        $suffix = $this->matchingTemplateSuffix($path);

        return $suffix === null ? pathinfo($path, PATHINFO_FILENAME) : substr($path, 0, -strlen($suffix));
    }

    private function normalizeIdentifierSegment(string $segment): string
    {
        return lcfirst($segment);
    }

    private function humanizeSegment(string $segment): string
    {
        $segment = str_replace(['-', '_'], ' ', $segment);
        $segment = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $segment) ?? $segment;

        return ucwords($segment);
    }

}
