<?php

declare(strict_types=1);

namespace Typo3Fractal\Http;

use InvalidArgumentException;
use JsonException;
use stdClass;
use Throwable;
use Typo3Fractal\Repository\ScenarioConflictException;
use Typo3Fractal\Repository\ScenarioReadResult;
use Typo3Fractal\Repository\ScenarioRepository;
use Typo3Fractal\Repository\ScenarioRepositoryErrorCode;
use Typo3Fractal\Repository\ScenarioRepositoryException;
use Typo3Fractal\Repository\ScenarioWriter;
use Typo3Fractal\Repository\ScenarioWriteResult;
use Typo3Fractal\Scenario\ScenarioDocument;
use Typo3Fractal\Scenario\ScenarioDocumentParser;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ContractViolationException;

final readonly class ComponentScenarioHttpEndpoint
{
    public function __construct(
        private ScenarioRepository $repository,
        private ScenarioWriter $writer,
        private string $path = '/scenarios',
        private ScenarioDocumentParser $parser = new ScenarioDocumentParser(),
    ) {
        if ($path === '' || $path[0] !== '/') {
            throw new InvalidArgumentException('Scenario endpoint path must start with "/".');
        }
    }

    public static function forComponentsRoot(
        string $componentsRoot,
        ?string $configuredScenarioRoot = null,
        bool $writesEnabled = false,
        string $path = '/scenarios',
    ): self {
        $repository = ScenarioRepository::forComponentsRoot($componentsRoot);

        return new self(
            $repository,
            new ScenarioWriter($repository, $configuredScenarioRoot, $writesEnabled),
            $path,
        );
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
            $componentIdentifier = $this->componentIdentifier($requestTarget);
        } catch (InvalidArgumentException $exception) {
            return ScenarioHttpResponse::error(400, 'invalid_request', $exception->getMessage());
        }

        if ($method === 'GET') {
            return $this->read($componentIdentifier);
        }

        if (!$this->isJsonContentType($contentType)) {
            return ScenarioHttpResponse::error(
                415,
                'unsupported_media_type',
                'Scenario writes require Content-Type: application/json.',
            );
        }
        if (strlen($body) > ContractLimits::MAX_FILE_BYTES) {
            return ScenarioHttpResponse::error(
                413,
                'payload_too_large',
                sprintf('Scenario request bodies may not exceed %d bytes.', ContractLimits::MAX_FILE_BYTES),
            );
        }

        try {
            [$expectedRevision, $document] = $this->decodeWriteRequest($body, $componentIdentifier);

            $result = $this->writer->write($componentIdentifier, $expectedRevision, $document);

            return ScenarioHttpResponse::json(200, $this->resource($result));
        } catch (JsonException) {
            return ScenarioHttpResponse::error(400, 'invalid_json', 'Scenario request body must contain valid JSON.');
        } catch (ContractViolationException $exception) {
            return $this->validationError($exception);
        } catch (InvalidArgumentException $exception) {
            return ScenarioHttpResponse::error(400, 'invalid_request', $exception->getMessage());
        } catch (ScenarioConflictException $exception) {
            return ScenarioHttpResponse::error(
                409,
                ScenarioRepositoryErrorCode::SCENARIO_CONFLICT,
                $exception->getMessage(),
                context: ['current' => $this->resource($exception->current)],
            );
        } catch (ScenarioRepositoryException $exception) {
            return $this->repositoryError($exception);
        } catch (Throwable) {
            return ScenarioHttpResponse::error(
                500,
                ScenarioRepositoryErrorCode::SCENARIO_WRITE_FAILED,
                'The scenario document could not be written.',
            );
        }
    }

    private function read(string $componentIdentifier): ScenarioHttpResponse
    {
        try {
            $result = $this->repository->read($componentIdentifier);

            return ScenarioHttpResponse::json(200, $this->resource($result));
        } catch (ContractViolationException $exception) {
            return $this->validationError($exception);
        } catch (JsonException) {
            return ScenarioHttpResponse::error(
                422,
                'scenario_validation_failed',
                'The stored scenario document is not valid JSON.',
            );
        } catch (ScenarioRepositoryException $exception) {
            return $this->repositoryError($exception);
        } catch (Throwable) {
            return ScenarioHttpResponse::error(
                500,
                ScenarioRepositoryErrorCode::SCENARIO_NOT_FOUND,
                'The scenario document could not be read.',
            );
        }
    }

    /** @return array<string, mixed> */
    private function resource(ScenarioReadResult|ScenarioWriteResult $result): array
    {
        $document = $result->document->toArray();
        foreach ($document['scenarios'] as &$scenario) {
            self::preserveEmptyMaps($scenario);
        }

        return [
            'component' => $result->componentIdentifier,
            'writable' => $this->writer->isEnabled(),
            'revision' => $result->revision,
            'document' => $document,
        ];
    }

    /**
     * Keep responses reusable as PUT documents. Only structural maps need
     * disambiguation; slot node lists and authored argument values can be [].
     *
     * @param array<string, mixed> $node
     */
    private static function preserveEmptyMaps(array &$node): void
    {
        if ($node['arguments'] === []) {
            $node['arguments'] = new stdClass();
        }
        if ($node['slots'] === []) {
            $node['slots'] = new stdClass();
            return;
        }
        foreach ($node['slots'] as &$nodes) {
            foreach ($nodes as &$child) {
                if ($child['type'] === 'component') {
                    self::preserveEmptyMaps($child);
                }
            }
        }
    }

    /**
     * @return array{0: string|null, 1: ScenarioDocument}
     * @throws JsonException
     */
    private function decodeWriteRequest(string $body, string $componentIdentifier): array
    {
        $decoded = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof stdClass) {
            throw new InvalidArgumentException('Scenario request body must be a JSON object.');
        }

        $properties = get_object_vars($decoded);
        $unknownFields = array_diff(array_keys($properties), ['expectedRevision', 'document']);
        if ($unknownFields !== []) {
            throw new InvalidArgumentException(sprintf(
                'Scenario request field "%s" is not allowed.',
                (string) reset($unknownFields),
            ));
        }
        if (!array_key_exists('expectedRevision', $properties) || !array_key_exists('document', $properties)) {
            throw new InvalidArgumentException('Scenario requests require expectedRevision and document fields.');
        }

        $expectedRevision = $properties['expectedRevision'];
        if ($expectedRevision !== null
            && (!is_string($expectedRevision) || preg_match('/^sha256:[a-f0-9]{64}$/D', $expectedRevision) !== 1)
        ) {
            throw new InvalidArgumentException('expectedRevision must be null or a lowercase SHA-256 revision.');
        }
        if (!$properties['document'] instanceof stdClass) {
            throw new InvalidArgumentException('Scenario request document must be a JSON object.');
        }

        $documentJson = json_encode(
            $properties['document'],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return [$expectedRevision, $this->parser->parse($documentJson, $componentIdentifier)];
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

    private function repositoryError(ScenarioRepositoryException $exception): ScenarioHttpResponse
    {
        $statusCode = match ($exception->errorCode) {
            ScenarioRepositoryErrorCode::UNKNOWN_COMPONENT,
            ScenarioRepositoryErrorCode::SCENARIO_NOT_FOUND => 404,
            ScenarioRepositoryErrorCode::SCENARIO_WRITE_DISABLED,
            ScenarioRepositoryErrorCode::SCENARIO_FORBIDDEN => 403,
            ScenarioRepositoryErrorCode::SCENARIO_CONFLICT => 409,
            default => 500,
        };

        return ScenarioHttpResponse::error(
            $statusCode,
            $exception->errorCode,
            $exception->getMessage(),
        );
    }

    private function validationError(ContractViolationException $exception): ScenarioHttpResponse
    {
        $violations = array_map(
            static fn ($violation): array => $violation->toArray(),
            $exception->violations(),
        );

        return ScenarioHttpResponse::error(
            422,
            'scenario_validation_failed',
            'The scenario document is invalid.',
            $violations,
        );
    }

    private function pathFromTarget(string $requestTarget): string
    {
        $path = parse_url($requestTarget, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '/';
        }

        return $path;
    }

    private function normalizePath(string $path): string
    {
        return rtrim($path, '/') ?: '/';
    }
}
