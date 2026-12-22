<?php

declare(strict_types=1);

namespace Typo3Fractal\Http;

use Closure;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;
use Typo3Fractal\Export\StaticComponentExporter;
use Typo3Fractal\Export\ExportOptions;
use Typo3Fractal\Export\ExportProfile;
use Typo3Fractal\Export\HttpExportArtifactStore;
use Typo3Fractal\Export\HttpExportRetention;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Validation\ContractViolationException;

final readonly class ComponentExportHttpEndpoint
{
    public function __construct(
        private ComponentPreviewRenderer $renderer,
        private string $targetDirectory,
        private string $path = '/export',
        private ?ExportOptions $profileOptions = null,
        private ?Closure $exportContributionResolver = null,
        private HttpExportRetention $retention = new HttpExportRetention(),
        private bool $includeScripts = false,
    ) {
        if (trim($targetDirectory) === '') {
            throw new InvalidArgumentException('Static export target directory must not be empty.');
        }
        if ($path === '' || $path[0] !== '/') {
            throw new InvalidArgumentException('Export endpoint path must start with "/".');
        }
    }

    public static function forComponentsRoot(
        string $componentsRoot,
        string $targetDirectory,
        string $path = '/export',
        ?ExportOptions $profileOptions = null,
        ?Closure $exportContributionResolver = null,
        HttpExportRetention $retention = new HttpExportRetention(),
        bool $includeScripts = false,
    ): self
    {
        return new self(
            (new ComponentPreviewFactory())->forComponentsRoot($componentsRoot),
            $targetDirectory,
            $path,
            $profileOptions,
            $exportContributionResolver,
            $retention,
            $includeScripts,
        );
    }

    public function handle(string $method, string $requestTarget, string $body): PreviewHttpResponse
    {
        $path = $this->pathFromTarget($requestTarget);
        if ($this->normalizePath($path) !== $this->normalizePath($this->path)) {
            return $this->error(
                404,
                'not_found',
                sprintf('No TYPO3 Fractal export endpoint is registered for "%s".', $path),
            );
        }

        if (strtoupper($method) !== 'POST') {
            return $this->error(
                405,
                'method_not_allowed',
                'Component exports must be requested with POST.',
                ['Allow' => 'POST'],
            );
        }

        try {
            $request = ComponentPreviewRequest::fromJson($body);
        } catch (JsonException) {
            return $this->error(400, 'invalid_json', 'Export request body must contain valid JSON.');
        } catch (ContractViolationException $exception) {
            return $this->validationError($exception);
        } catch (InvalidArgumentException $exception) {
            return $this->error(400, 'invalid_request', $exception->getMessage());
        }

        if (!$this->hasComponent($request->componentIdentifier)) {
            return $this->error(
                404,
                'unknown_component',
                sprintf('Unknown export component "%s".', $request->componentIdentifier),
            );
        }

        if (!$this->renderer->capabilities()->supportsExportEndpoint) {
            return $this->error(
                409,
                'export_endpoint_unsupported',
                sprintf('Render backend "%s" does not support the export endpoint.', $this->renderer->backendId()),
            );
        }

        try {
            $exporter = new StaticComponentExporter($this->renderer, includeScripts: $this->includeScripts);
            $contributions = $this->exportContributionResolver instanceof Closure
                ? ($this->exportContributionResolver)([$request->componentIdentifier])
                : [];
            if (!is_array($contributions) || !array_is_list($contributions)) {
                throw new RuntimeException('HTTP export contribution resolvers must return a list.');
            }
            $options = $this->profileOptions ?? new ExportOptions(ExportProfile::SOURCE);
            $publication = (new HttpExportArtifactStore($this->targetDirectory, $this->retention))->publish(
                fn ($artifact) => $exporter->exportProfileRequests(
                    $artifact->targetDirectory,
                    $options,
                    [$request],
                    $contributions,
                ),
            );
            $result = $publication['result'];

            return PreviewHttpResponse::json(200, [
                'export' => [
                    'artifactId' => $publication['artifact']->id,
                    ...$result->toArray(),
                ],
            ]);
        } catch (ContractViolationException $exception) {
            return $this->validationError($exception);
        } catch (RuntimeException) {
            return $this->backendFailure();
        } catch (Throwable) {
            return $this->backendFailure();
        }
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

    private function hasComponent(string $componentIdentifier): bool
    {
        foreach ($this->renderer->components() as $component) {
            if ($component->identifier === $componentIdentifier) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $headers
     */
    private function error(int $statusCode, string $code, string $message, array $headers = []): PreviewHttpResponse
    {
        return PreviewHttpResponse::json($statusCode, [
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $headers);
    }

    private function validationError(ContractViolationException $exception): PreviewHttpResponse
    {
        $violations = [];
        foreach ($exception->violations() as $violation) {
            $item = $violation->toArray();
            if ($item['path'] === '' || !str_starts_with($item['path'], '/context')) {
                $item['path'] = '/context' . $item['path'];
            }
            $violations[] = $item;
        }

        return PreviewHttpResponse::json(422, [
            'error' => [
                'code' => 'scenario_validation_failed',
                'message' => 'The export context is invalid.',
                'violations' => $violations,
            ],
        ]);
    }

    private function backendFailure(): PreviewHttpResponse
    {
        $backendId = $this->renderer->backendId();

        return PreviewHttpResponse::json(500, [
            'error' => [
                'code' => 'export_failed',
                'message' => sprintf('Static export failed for backend "%s".', $backendId),
                'scope' => 'render_backend',
                'backend' => ['id' => $backendId],
            ],
        ]);
    }
}
