<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Component\ComponentDiscovery;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Composition\CompositionValidator;
use Typo3Fractal\Scenario\ScenarioDocument;
use Typo3Fractal\Scenario\ScenarioDocumentParser;
use Typo3Fractal\Scenario\ScenarioDocumentSerializer;
use Typo3Fractal\Scenario\ScenarioSerializationOrder;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ViolationCode;

use const DIRECTORY_SEPARATOR;

final readonly class ScenarioRepository
{
    private ScenarioPathResolver $paths;

    private StandaloneComponentCollection $components;

    private ScenarioSerializationOrder $serializationOrder;

    /**
     * @param list<ComponentDefinition> $components
     */
    public function __construct(
        string $componentsRoot,
        array $components,
        private ScenarioDocumentParser $parser = new ScenarioDocumentParser(),
        private ScenarioDocumentSerializer $serializer = new ScenarioDocumentSerializer(),
        ?StandaloneComponentCollection $compositionComponents = null,
    ) {
        $this->paths = new ScenarioPathResolver($componentsRoot, $components);
        $this->components = $compositionComponents
            ?? StandaloneComponentCollection::fromDefinitions($this->paths->root(), $components);
        $argumentsByComponent = [];
        $slotsByComponent = [];
        foreach ($components as $component) {
            $argumentsByComponent[$component->identifier] = array_map(
                static fn ($argument): string => $argument->name,
                $component->arguments,
            );
            $slotsByComponent[$component->identifier] = $component->slots;
        }
        $this->serializationOrder = new ScenarioSerializationOrder($argumentsByComponent, $slotsByComponent);
    }

    public static function forComponentsRoot(
        string $componentsRoot,
        ?ComponentDiscovery $discovery = null,
    ): self {
        $discovery ??= new ComponentDiscovery();

        return new self($componentsRoot, $discovery->discover($componentsRoot));
    }

    public static function forLibrary(
        ComponentLibraryDescriptor $library,
        ?ComponentDiscovery $discovery = null,
    ): self {
        $collection = StandaloneComponentCollection::forLibrary($library, $discovery);
        $components = array_map(
            $collection->definitionForIdentifier(...),
            $collection->getAvailableComponents(),
        );
        $boundaries = array_values(array_unique([
            ...$library->templateRootPaths,
            ...$library->allowedRootPaths,
        ]));
        usort($boundaries, static fn (string $left, string $right): int =>
            strlen($right) <=> strlen($left) ?: strcmp($left, $right)
        );

        foreach ($boundaries as $boundary) {
            if ($boundary === DIRECTORY_SEPARATOR) {
                continue;
            }
            foreach ($components as $component) {
                if ($component->templatePath !== $boundary
                    && !str_starts_with($component->templatePath, $boundary . DIRECTORY_SEPARATOR)
                ) {
                    continue 2;
                }
            }

            return new self($boundary, $components);
        }

        throw new \InvalidArgumentException(sprintf(
            'Scenario library "%s" requires one declared non-root boundary containing every discovered component template.',
            $library->id,
        ));
    }

    public function read(string $componentIdentifier): ScenarioReadResult
    {
        return $this->readResolved($componentIdentifier, $this->paths);
    }

    /** @internal Shared with the separately injected writer capability. */
    public function readResolved(
        string $componentIdentifier,
        ScenarioPathResolver $paths,
    ): ScenarioReadResult {
        return $this->readPath($componentIdentifier, $paths->scenarioPath($componentIdentifier));
    }

    private function readPath(string $componentIdentifier, string $path): ScenarioReadResult
    {
        $bytes = $this->readStableBytes($componentIdentifier, $path);
        if ($bytes === null) {
            return new ScenarioReadResult(
                $componentIdentifier,
                new ScenarioDocument($componentIdentifier),
                null,
                false,
            );
        }

        $document = $this->parser->parse(
            $bytes,
            $componentIdentifier,
            $this->relativePath($path),
        );
        $this->validateComposition($componentIdentifier, $document, $this->relativePath($path));

        return new ScenarioReadResult(
            $componentIdentifier,
            $document,
            self::revision($bytes),
            true,
        );
    }

    /** @internal Returns a byte-stable, fully validated document. */
    public function normalizeAndValidate(string $componentIdentifier, ScenarioDocument $document): ScenarioDocument
    {
        if ($document->componentIdentifier !== $componentIdentifier) {
            throw new ContractViolationException([
                new ContractViolation(
                    ViolationCode::COMPONENT_MISMATCH,
                    '/component',
                    sprintf(
                        'Scenario component "%s" does not match "%s".',
                        $document->componentIdentifier,
                        $componentIdentifier,
                    ),
                    $componentIdentifier,
                ),
            ]);
        }

        $normalized = $this->parser->parse(
            $this->serializer->serialize($document, $this->serializationOrder),
            $componentIdentifier,
        );
        $this->validateComposition($componentIdentifier, $normalized);

        return $normalized;
    }

    public function serialize(ScenarioDocument $document): string
    {
        return $this->serializer->serialize($document, $this->serializationOrder);
    }

    public function pathResolverForRoot(string $root): ScenarioPathResolver
    {
        return new ScenarioPathResolver($root, $this->paths->components());
    }

    /**
     * Return a repository with the same confined paths and serialization order,
     * but a broader catalog for composition validation.
     *
     * @param list<ComponentDefinition> $components
     */
    public function withCompositionComponents(array $components): self
    {
        return new self(
            $this->paths->root(),
            $this->paths->components(),
            $this->parser,
            $this->serializer,
            StandaloneComponentCollection::fromDefinitions($this->paths->root(), $components),
        );
    }

    /**
     * @return list<ComponentDefinition>
     */
    public function components(): array
    {
        return $this->paths->components();
    }

    public static function revision(string $bytes): string
    {
        return 'sha256:' . hash('sha256', $bytes);
    }

    private function validateComposition(
        string $componentIdentifier,
        ScenarioDocument $document,
        ?string $sourceFile = null,
    ): void
    {
        $component = $this->components->definitionForIdentifier($componentIdentifier);
        $validator = new CompositionValidator($this->components);
        foreach ($document->scenarios() as $scenarioIndex => $scenario) {
            $result = $validator->validate($component, $scenario->arguments(), $scenario->slots());
            if ($result->isValid()) {
                continue;
            }

            $violations = [];
            foreach ($result->violations() as $violation) {
                $violations[] = new ContractViolation(
                    $violation->code,
                    '/scenarios/' . $scenarioIndex . $violation->path,
                    $violation->message,
                    $componentIdentifier,
                    $sourceFile,
                );
            }
            throw new ContractViolationException($violations);
        }
    }

    private function relativePath(string $path): string
    {
        return str_replace(
            DIRECTORY_SEPARATOR,
            '/',
            ltrim(substr($path, strlen($this->paths->root())), DIRECTORY_SEPARATOR),
        );
    }

    private function readStableBytes(string $componentIdentifier, string $path): ?string
    {
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            clearstatcache(true, $path);
            $pathStat = @lstat($path);
            if (!is_array($pathStat)) {
                return null;
            }
            if (($pathStat['mode'] & 0170000) !== 0100000) {
                throw new ScenarioRepositoryException(
                    ScenarioRepositoryErrorCode::SCENARIO_FORBIDDEN,
                    sprintf('The scenario document for component "%s" is not a safe regular file.', $componentIdentifier),
                );
            }

            $handle = @fopen($path, 'rb');
            if (!is_resource($handle)) {
                continue;
            }
            $handleStat = fstat($handle);
            clearstatcache(true, $path);
            $currentPathStat = @lstat($path);
            if (!is_array($handleStat)
                || !is_array($currentPathStat)
                || ($currentPathStat['mode'] & 0170000) !== 0100000
                || $handleStat['dev'] !== $currentPathStat['dev']
                || $handleStat['ino'] !== $currentPathStat['ino']
            ) {
                fclose($handle);
                continue;
            }

            $bytes = stream_get_contents($handle, ContractLimits::MAX_FILE_BYTES + 1);
            fclose($handle);
            if (is_string($bytes)) {
                return $bytes;
            }
        }

        throw new ScenarioRepositoryException(
            ScenarioRepositoryErrorCode::SCENARIO_NOT_FOUND,
            sprintf('The scenario document for component "%s" could not be read safely.', $componentIdentifier),
        );
    }
}
