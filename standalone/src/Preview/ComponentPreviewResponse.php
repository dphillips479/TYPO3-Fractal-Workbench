<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use JsonSerializable;
use Typo3Fractal\Renderer\PreviewRenderResult;
use Typo3Fractal\Renderer\RenderCapabilities;
use Typo3Fractal\Renderer\RenderDiagnostic;

/**
 * @phpstan-type PreviewResponseArray array{
 *     request: array<string, mixed>,
 *     model: array<string, mixed>,
 *     html: string,
 *     backend: array{id: string, capabilities: array<string, bool>},
 *     diagnostics: list<array{code: string, severity: string, message: string}>,
 *     assets: list<array<string, mixed>>,
 *     instances: list<array<string, mixed>>,
 *     deprecations?: list<'legacy_string_slots'>
 * }
 */
final readonly class ComponentPreviewResponse implements JsonSerializable
{
    public string $html;

    public PreviewRenderResult $renderResult;

    public string $backendId;

    public RenderCapabilities $capabilities;

    public function __construct(
        public ComponentPreviewRequest $request,
        public ComponentPreviewModel $model,
        PreviewRenderResult|string $html,
        string $backendId = 'standalone',
        ?RenderCapabilities $capabilities = null,
    ) {
        $this->renderResult = $html instanceof PreviewRenderResult
            ? $html
            : new PreviewRenderResult($html);
        $this->html = $this->renderResult->html;
        $this->backendId = $backendId;
        $this->capabilities = $capabilities ?? RenderCapabilities::standalone();
    }

    /**
     * @return PreviewResponseArray
     */
    public function toArray(): array
    {
        $response = [
            'request' => $this->request->toArray(),
            'model' => $this->model->toArray(),
            'html' => $this->html,
            'backend' => [
                'id' => $this->backendId,
                'capabilities' => $this->capabilities->toArray(),
            ],
            'diagnostics' => array_map(
                static fn (RenderDiagnostic $diagnostic): array => $diagnostic->toArray(),
                $this->renderResult->diagnostics,
            ),
            'assets' => $this->renderResult->assets,
            'instances' => $this->renderResult->instances,
        ];
        if ($this->request->usesLegacyStringSlots) {
            $response['deprecations'] = ['legacy_string_slots'];
        }

        return $response;
    }

    /**
     * @return PreviewResponseArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
