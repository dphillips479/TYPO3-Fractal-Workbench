<?php

declare(strict_types=1);

namespace Typo3Fractal\Http;

use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Validation\ContractViolationException;

final readonly class ComponentPreviewHttpEndpoint
{
    public function __construct(
        private ComponentPreviewRenderer $renderer,
        private string $path = '/preview',
    ) {
        if ($path === '' || $path[0] !== '/') {
            throw new InvalidArgumentException('Preview endpoint path must start with "/".');
        }
    }

    public static function forComponentsRoot(string $componentsRoot, string $path = '/preview'): self
    {
        return new self((new ComponentPreviewFactory())->forComponentsRoot($componentsRoot), $path);
    }

    public function handle(string $method, string $requestTarget, string $body): PreviewHttpResponse
    {
        $path = $this->pathFromTarget($requestTarget);
        if ($this->normalizePath($path) !== $this->normalizePath($this->path)) {
            return $this->error(
                404,
                'not_found',
                sprintf('No TYPO3 Fractal preview endpoint is registered for "%s".', $path),
            );
        }

        if (strtoupper($method) !== 'POST') {
            return $this->error(
                405,
                'method_not_allowed',
                'Component previews must be requested with POST.',
                ['Allow' => 'POST'],
            );
        }

        try {
            $request = ComponentPreviewRequest::fromJson($body);
        } catch (JsonException) {
            return $this->error(400, 'invalid_json', 'Preview request body must contain valid JSON.');
        } catch (ContractViolationException $exception) {
            return $this->validationError($exception);
        } catch (InvalidArgumentException $exception) {
            return $this->error(400, 'invalid_request', $exception->getMessage());
        }

        if (!$this->hasComponent($request->componentIdentifier)) {
            return $this->error(
                404,
                'unknown_component',
                sprintf('Unknown preview component "%s".', $request->componentIdentifier),
            );
        }

        try {
            return PreviewHttpResponse::json(200, $this->renderer->render($request)->toArray());
        } catch (ContractViolationException $exception) {
            return $this->validationError($exception);
        } catch (RuntimeException) {
            return $this->backendFailure();
        } catch (Throwable) {
            return $this->backendFailure();
        }
    }

    public function handleGlobals(): PreviewHttpResponse
    {
        $body = file_get_contents('php://input');
        if ($body === false) {
            $body = '';
        }

        return $this->handle(
            (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            (string)($_SERVER['REQUEST_URI'] ?? $this->path),
            $body,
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
                'message' => 'The preview context is invalid.',
                'violations' => $violations,
            ],
        ]);
    }

    private function backendFailure(): PreviewHttpResponse
    {
        $backendId = $this->renderer->backendId();

        return PreviewHttpResponse::json(500, [
            'error' => [
                'code' => 'rendering_failed',
                'message' => sprintf('Preview rendering failed for backend "%s".', $backendId),
                'scope' => 'render_backend',
                'backend' => ['id' => $backendId],
            ],
        ]);
    }
}
