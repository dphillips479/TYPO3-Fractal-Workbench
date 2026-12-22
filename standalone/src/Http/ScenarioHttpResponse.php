<?php

declare(strict_types=1);

namespace Typo3Fractal\Http;

use JsonSerializable;

/**
 * @phpstan-type ScenarioHttpResponseArray array{
 *     statusCode: int,
 *     headers: array<string, string>,
 *     payload: array<string, mixed>
 * }
 */
final readonly class ScenarioHttpResponse implements JsonSerializable
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $statusCode,
        public array $payload,
        public array $headers = [],
    ) {}

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function json(int $statusCode, array $payload, array $headers = []): self
    {
        return new self(
            $statusCode,
            $payload,
            array_merge([
                'Content-Type' => 'application/json; charset=utf-8',
            ], $headers),
        );
    }

    /**
     * @param list<array{code: string, path: string, message: string}> $violations
     * @param array<string, mixed> $context
     * @param array<string, string> $headers
     */
    public static function error(
        int $statusCode,
        string $code,
        string $message,
        array $violations = [],
        array $context = [],
        array $headers = [],
    ): self {
        $error = [
            'code' => $code,
            'message' => $message,
        ];
        if ($violations !== []) {
            $error['violations'] = $violations;
        }

        return self::json($statusCode, array_merge(['error' => $error], $context), $headers);
    }

    public function body(): string
    {
        return json_encode($this->payload, JSON_THROW_ON_ERROR);
    }

    public function emit(): void
    {
        $this->toPreviewHttpResponse()->emit();
    }

    public function toPreviewHttpResponse(): PreviewHttpResponse
    {
        return PreviewHttpResponse::json($this->statusCode, $this->payload, $this->headers);
    }

    /** @return ScenarioHttpResponseArray */
    public function toArray(): array
    {
        return [
            'statusCode' => $this->statusCode,
            'headers' => $this->headers,
            'payload' => $this->payload,
        ];
    }

    /** @return ScenarioHttpResponseArray */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
