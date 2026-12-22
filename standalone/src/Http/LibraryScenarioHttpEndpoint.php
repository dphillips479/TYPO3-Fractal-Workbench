<?php

declare(strict_types=1);

namespace Typo3Fractal\Http;

use InvalidArgumentException;
use JsonException;
use stdClass;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Policy\SlotPolicy;
use Typo3Fractal\Policy\SlotPolicyDocument;
use Typo3Fractal\Repository\ScenarioRepository;
use Typo3Fractal\Repository\ScenarioRepositoryErrorCode;
use Typo3Fractal\Repository\ScenarioRepositoryException;
use Typo3Fractal\Repository\ScenarioWriter;
use Typo3Fractal\Scenario\ScenarioConstraints;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ViolationCode;

/**
 * Maps the stable public identifiers of a multi-library workspace to each
 * library's confined, local scenario repository.
 */
final readonly class LibraryScenarioHttpEndpoint
{
    /** @var array<string, ComponentScenarioHttpEndpoint> */
    private array $endpoints;

    /** @var array<string, array<string, true>> */
    private array $components;

    /** @var array<string, array<string, bool>> */
    private array $writableComponents;

    private bool $qualifiedIdentifiers;

    /**
     * @param array<string, ScenarioRepository> $repositories Stable library ID => repository.
     */
    public function __construct(
        array $repositories,
        ?string $configuredScenarioRoot = null,
        bool $writesEnabled = false,
        private string $path = '/scenarios',
    ) {
        if ($path === '' || $path[0] !== '/') {
            throw new InvalidArgumentException('Scenario endpoint path must start with "/".');
        }
        if ($repositories === []) {
            throw new InvalidArgumentException('A library scenario endpoint requires at least one repository.');
        }

        /** @var array<string, list<ComponentDefinition>> $definitions */
        $definitions = [];
        $components = [];
        foreach ($repositories as $libraryId => $repository) {
            if (!is_string($libraryId)
                || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $libraryId) !== 1
            ) {
                throw new InvalidArgumentException('Scenario repository keys must be stable lowercase library IDs.');
            }
            if (!$repository instanceof ScenarioRepository) {
                throw new InvalidArgumentException('Scenario repositories must use the shared repository contract.');
            }

            $definitions[$libraryId] = $repository->components();
            $components[$libraryId] = [];
            foreach ($definitions[$libraryId] as $component) {
                if (str_contains($component->identifier, ':')) {
                    throw new InvalidArgumentException('Per-library scenario repositories require local component identifiers.');
                }
                $components[$libraryId][$component->identifier] = true;
            }
        }

        $qualifiedIdentifiers = count($repositories) > 1;
        $endpoints = [];
        $writableComponents = [];
        foreach ($repositories as $libraryId => $repository) {
            if ($qualifiedIdentifiers) {
                $validationDefinitions = [];
                foreach ($definitions as $candidateLibraryId => $candidateDefinitions) {
                    foreach ($candidateDefinitions as $definition) {
                        $validationDefinitions[] = $this->validationDefinition(
                            $libraryId,
                            $candidateLibraryId,
                            $definition,
                            $definitions,
                        );
                    }
                }
                $repository = $repository->withCompositionComponents($validationDefinitions);
            }

            $writer = new ScenarioWriter($repository, $configuredScenarioRoot, $writesEnabled);
            $endpoints[$libraryId] = new ComponentScenarioHttpEndpoint($repository, $writer, $path);
            $writableComponents[$libraryId] = [];
            foreach ($definitions[$libraryId] as $component) {
                $writableComponents[$libraryId][$component->identifier] = $this->isWritable(
                    $repository,
                    $component->identifier,
                    $configuredScenarioRoot,
                    $writesEnabled,
                );
            }
        }

        $this->qualifiedIdentifiers = $qualifiedIdentifiers;
        $this->endpoints = $endpoints;
        $this->components = $components;
        $this->writableComponents = $writableComponents;
    }

    public function handle(
        string $method,
        string $requestTarget,
        string $body = '',
        ?string $contentType = null,
    ): ScenarioHttpResponse {
        $path = $this->pathFromTarget($requestTarget);
        if ($this->normalizePath($path) !== $this->normalizePath($this->path)) {
            return ScenarioHttpResponse::error(
                404,
                'not_found',
                sprintf('No TYPO3 Fractal scenario endpoint is registered for "%s".', $path),
            );
        }

        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'PUT'], true)) {
            return ScenarioHttpResponse::error(
                405,
                'method_not_allowed',
                'Scenario resources must be requested with GET or PUT.',
                headers: ['Allow' => 'GET, PUT'],
            );
        }

        try {
            $publicIdentifier = $this->componentIdentifier($requestTarget);
        } catch (InvalidArgumentException $exception) {
            return ScenarioHttpResponse::error(400, 'invalid_request', $exception->getMessage());
        }

        $route = $this->route($publicIdentifier);
        if ($route === null) {
            return ScenarioHttpResponse::error(
                404,
                ScenarioRepositoryErrorCode::UNKNOWN_COMPONENT,
                sprintf('Unknown scenario component "%s".', $publicIdentifier),
            );
        }
        [$libraryId, $localIdentifier] = $route;
        $endpoint = $this->endpoints[$libraryId];

        if ($method === 'PUT'
            && $this->qualifiedIdentifiers
            && $this->isJsonContentType($contentType)
            && strlen($body) <= ContractLimits::MAX_FILE_BYTES
        ) {
            $mapped = $this->localizeWriteBody($body, $libraryId, $publicIdentifier);
            if ($mapped instanceof ScenarioHttpResponse) {
                return $mapped;
            }
            $body = $mapped;
        }

        $response = $endpoint->handle(
            $method,
            $this->normalizePath($this->path) . '?component=' . rawurlencode($localIdentifier),
            $body,
            $contentType,
        );

        return $this->qualifyResponse($response, $libraryId, $localIdentifier);
    }

    /** @return array{0: string, 1: string}|null */
    private function route(string $publicIdentifier): ?array
    {
        if (!$this->qualifiedIdentifiers) {
            $libraryId = array_key_first($this->components);
            if (!is_string($libraryId) || !isset($this->components[$libraryId][$publicIdentifier])) {
                return null;
            }

            return [$libraryId, $publicIdentifier];
        }

        [$libraryId, $localIdentifier] = array_pad(explode(':', $publicIdentifier, 2), 2, null);
        if (!is_string($localIdentifier) || !isset($this->components[$libraryId][$localIdentifier])) {
            return null;
        }

        return [$libraryId, $localIdentifier];
    }

    private function localizeWriteBody(
        string $body,
        string $libraryId,
        string $publicIdentifier,
    ): string|ScenarioHttpResponse {
        try {
            $decoded = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $body;
        }
        if (!$decoded instanceof stdClass || !($decoded->document ?? null) instanceof stdClass) {
            return $body;
        }

        $document = $decoded->document;
        if (is_string($document->component ?? null) && $document->component !== $publicIdentifier) {
            return ScenarioHttpResponse::error(
                422,
                'scenario_validation_failed',
                'The scenario document is invalid.',
                [[
                    'code' => ViolationCode::COMPONENT_MISMATCH,
                    'path' => '/component',
                    'message' => sprintf(
                        'Scenario component "%s" does not match "%s".',
                        $document->component,
                        $publicIdentifier,
                    ),
                ]],
            );
        }

        $violation = null;
        if (is_string($document->component ?? null)) {
            $document->component = $this->localizeIdentifier(
                $document->component,
                $libraryId,
                '/component',
                $violation,
            );
        }
        if (is_array($document->scenarios ?? null)) {
            foreach ($document->scenarios as $scenarioIndex => $scenario) {
                if ($scenario instanceof stdClass) {
                    $this->localizeSlots(
                        $scenario->slots ?? null,
                        $libraryId,
                        '/scenarios/' . $scenarioIndex . '/slots',
                        $violation,
                    );
                }
            }
        }
        if (is_array($violation)) {
            return ScenarioHttpResponse::error(
                422,
                'scenario_validation_failed',
                'The scenario document is invalid.',
                [$violation],
            );
        }

        try {
            return json_encode($decoded, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            return $body;
        }
    }

    /** @param array{code: string, path: string, message: string}|null $violation */
    private function localizeSlots(
        mixed $slots,
        string $libraryId,
        string $path,
        ?array &$violation,
    ): void {
        if (!$slots instanceof stdClass || is_array($violation)) {
            return;
        }
        foreach (get_object_vars($slots) as $slotName => $nodes) {
            if (!is_array($nodes)) {
                continue;
            }
            foreach ($nodes as $nodeIndex => $node) {
                if (!$node instanceof stdClass || ($node->type ?? null) !== 'component') {
                    continue;
                }
                $nodePath = $path . '/' . $this->escapePointer($slotName) . '/' . $nodeIndex;
                if (is_string($node->component ?? null)) {
                    $node->component = $this->localizeIdentifier(
                        $node->component,
                        $libraryId,
                        $nodePath . '/component',
                        $violation,
                    );
                }
                $this->localizeSlots($node->slots ?? null, $libraryId, $nodePath . '/slots', $violation);
            }
        }
    }

    /** @param array{code: string, path: string, message: string}|null $violation */
    private function localizeIdentifier(
        string $identifier,
        string $owningLibraryId,
        string $path,
        ?array &$violation,
    ): string {
        if (!ScenarioConstraints::isComponentIdentifier($identifier)) {
            return $identifier;
        }
        [$libraryId, $localIdentifier] = array_pad(explode(':', $identifier, 2), 2, null);
        if (!is_string($localIdentifier)) {
            $violation ??= [
                'code' => ViolationCode::UNKNOWN_COMPONENT,
                'path' => $path,
                'message' => 'Multi-library scenario writes require stable library-qualified component identifiers.',
            ];

            return $identifier;
        }
        if (!isset($this->components[$libraryId][$localIdentifier])) {
            $violation ??= [
                'code' => ViolationCode::UNKNOWN_COMPONENT,
                'path' => $path,
                'message' => sprintf('Nested component "%s" was not discovered in the selected libraries.', $identifier),
            ];

            return $identifier;
        }

        return $libraryId === $owningLibraryId ? $localIdentifier : $identifier;
    }

    private function qualifyResponse(
        ScenarioHttpResponse $response,
        string $libraryId,
        string $localIdentifier,
    ): ScenarioHttpResponse {
        $payload = $response->payload;
        if (isset($payload['document']) && is_array($payload['document'])) {
            $payload['writable'] = $this->writableComponents[$libraryId][$localIdentifier] ?? false;
            if ($this->qualifiedIdentifiers) {
                $payload['component'] = $libraryId . ':' . $localIdentifier;
                $this->qualifyDocument($payload['document'], $libraryId);
            }
        }
        if (isset($payload['current']) && is_array($payload['current'])) {
            $payload['current']['writable'] = $this->writableComponents[$libraryId][$localIdentifier] ?? false;
            if ($this->qualifiedIdentifiers) {
                $payload['current']['component'] = $libraryId . ':' . $localIdentifier;
                if (isset($payload['current']['document']) && is_array($payload['current']['document'])) {
                    $this->qualifyDocument($payload['current']['document'], $libraryId);
                }
            }
        }

        return new ScenarioHttpResponse($response->statusCode, $payload, $response->headers);
    }

    /** @param array<string, mixed> $document */
    private function qualifyDocument(array &$document, string $libraryId): void
    {
        if (is_string($document['component'] ?? null) && !str_contains($document['component'], ':')) {
            $document['component'] = $libraryId . ':' . $document['component'];
        }
        if (!is_array($document['scenarios'] ?? null)) {
            return;
        }
        foreach ($document['scenarios'] as &$scenario) {
            if (is_array($scenario) && is_array($scenario['slots'] ?? null)) {
                $this->qualifySlots($scenario['slots'], $libraryId);
            }
        }
        unset($scenario);
    }

    /** @param array<string, mixed> $slots */
    private function qualifySlots(array &$slots, string $libraryId): void
    {
        foreach ($slots as &$nodes) {
            if (!is_array($nodes)) {
                continue;
            }
            foreach ($nodes as &$node) {
                if (!is_array($node) || ($node['type'] ?? null) !== 'component') {
                    continue;
                }
                if (is_string($node['component'] ?? null) && !str_contains($node['component'], ':')) {
                    $node['component'] = $libraryId . ':' . $node['component'];
                }
                if (is_array($node['slots'] ?? null)) {
                    $this->qualifySlots($node['slots'], $libraryId);
                }
            }
            unset($node);
        }
        unset($nodes);
    }

    /** @param array<string, list<ComponentDefinition>> $workspaceDefinitions */
    private function validationDefinition(
        string $owningLibraryId,
        string $definitionLibraryId,
        ComponentDefinition $definition,
        array $workspaceDefinitions,
    ): ComponentDefinition {
        $qualified = $definitionLibraryId === $owningLibraryId
            ? $definition
            : $definition->withIdentifier($definitionLibraryId . ':' . $definition->identifier);
        $slotPolicy = null;
        if ($definition->slotPolicy instanceof SlotPolicyDocument) {
            $slots = [];
            foreach ($definition->slotPolicy->slots() as $slotName => $policy) {
                $identifiers = array_map(
                    static fn (string $identifier): string => (str_contains($identifier, ':')
                        || $definitionLibraryId === $owningLibraryId)
                        ? $identifier
                        : $definitionLibraryId . ':' . $identifier,
                    $policy->componentIdentifiers(),
                );
                foreach ($workspaceDefinitions as $candidateLibraryId => $candidateDefinitions) {
                    foreach ($candidateDefinitions as $candidate) {
                        $category = explode('.', $candidate->identifier, 2)[0];
                        if (in_array($category, $policy->categories(), true)) {
                            $identifiers[] = $candidateLibraryId === $owningLibraryId
                                ? $candidate->identifier
                                : $candidateLibraryId . ':' . $candidate->identifier;
                        }
                    }
                }
                $slots[$slotName] = new SlotPolicy(
                    $policy->textAllowed,
                    array_values(array_unique($identifiers)),
                    $policy->categories(),
                );
            }
            $slotPolicy = new SlotPolicyDocument($slots, $definition->slotPolicy->schemaVersion);
        }

        return new ComponentDefinition(
            identifier: $qualified->identifier,
            displayName: $qualified->displayName,
            templatePath: $qualified->templatePath,
            relativeTemplatePath: $qualified->relativeTemplatePath,
            templateName: $qualified->templateName,
            documentation: $qualified->documentation,
            documentationPath: $qualified->documentationPath,
            relativeDocumentationPath: $qualified->relativeDocumentationPath,
            arguments: $qualified->arguments,
            slots: $qualified->slots,
            variantName: $qualified->variantName,
            variantDisplayName: $qualified->variantDisplayName,
            variantOf: $qualified->variantOf,
            variantOfDisplayName: $qualified->variantOfDisplayName,
            dependencies: $qualified->dependencies,
            scenarioDocument: $qualified->scenarioDocument,
            scenarioPath: $qualified->scenarioPath,
            relativeScenarioPath: $qualified->relativeScenarioPath,
            slotPolicy: $slotPolicy,
            slotPolicyPath: $qualified->slotPolicyPath,
            relativeSlotPolicyPath: $qualified->relativeSlotPolicyPath,
            slotPolicyInherited: $qualified->slotPolicyInherited,
            lifecycle: $qualified->lifecycle,
            lifecycleMetadataPath: $qualified->lifecycleMetadataPath,
            relativeLifecycleMetadataPath: $qualified->relativeLifecycleMetadataPath,
            lifecycleMetadataInherited: $qualified->lifecycleMetadataInherited,
            diagnostics: $qualified->diagnostics,
            supportState: $qualified->supportState,
        );
    }

    private function isWritable(
        ScenarioRepository $repository,
        string $componentIdentifier,
        ?string $configuredScenarioRoot,
        bool $writesEnabled,
    ): bool {
        if (!$writesEnabled || !is_string($configuredScenarioRoot) || trim($configuredScenarioRoot) === '') {
            return false;
        }
        try {
            $repository->pathResolverForRoot($configuredScenarioRoot)->scenarioPath($componentIdentifier);

            return true;
        } catch (InvalidArgumentException|ScenarioRepositoryException) {
            return false;
        }
    }

    private function componentIdentifier(string $requestTarget): string
    {
        $query = parse_url($requestTarget, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            throw new InvalidArgumentException('Scenario requests require one component query parameter.');
        }

        $componentIdentifier = null;
        foreach (explode('&', $query) as $part) {
            [$encodedName, $encodedValue] = array_pad(explode('=', $part, 2), 2, '');
            $name = urldecode($encodedName);
            if ($name !== 'component') {
                throw new InvalidArgumentException(sprintf('Scenario query parameter "%s" is not allowed.', $name));
            }
            if ($componentIdentifier !== null) {
                throw new InvalidArgumentException('Scenario requests require exactly one component query parameter.');
            }
            $componentIdentifier = urldecode($encodedValue);
        }

        if (!is_string($componentIdentifier)
            || trim($componentIdentifier) === ''
            || str_contains($componentIdentifier, "\0")
        ) {
            throw new InvalidArgumentException('Scenario component identifiers must be non-empty and contain no NUL bytes.');
        }

        return $componentIdentifier;
    }

    private function isJsonContentType(?string $contentType): bool
    {
        if (!is_string($contentType)) {
            return false;
        }

        return strtolower(trim(explode(';', $contentType, 2)[0])) === 'application/json';
    }

    private function pathFromTarget(string $requestTarget): string
    {
        $path = parse_url($requestTarget, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    private function normalizePath(string $path): string
    {
        return rtrim($path, '/') ?: '/';
    }

    private function escapePointer(string $value): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $value);
    }
}
