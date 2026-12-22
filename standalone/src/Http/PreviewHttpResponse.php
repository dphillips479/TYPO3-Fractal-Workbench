<?php

declare(strict_types=1);

namespace Typo3Fractal\Http;

use JsonSerializable;

/**
 * @phpstan-type HttpResponseArray array{
 *     statusCode: int,
 *     headers: array<string, string>,
 *     payload: array<string, mixed>
 * }
 */
final readonly class PreviewHttpResponse implements JsonSerializable
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public int $statusCode,
        public array $headers,
        public array $payload,
        private ?string $rawBody = null,
    ) {}

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function json(int $statusCode, array $payload, array $headers = []): self
    {
        return new self(
            $statusCode,
            array_merge([
                'Content-Type' => 'application/json; charset=utf-8',
            ], $headers),
            $payload,
        );
    }

    /**
     * @param array<string, string> $headers
     */
    public static function html(int $statusCode, string $html, array $headers = []): self
    {
        return new self(
            $statusCode,
            array_merge([
                'Content-Type' => 'text/html; charset=utf-8',
            ], $headers),
            [],
            $html,
        );
    }

    public function body(): string
    {
        if ($this->rawBody !== null) {
            return $this->rawBody;
        }

        return json_encode($this->payload, JSON_THROW_ON_ERROR);
    }

    public function emit(): void
    {
        http_response_code($this->statusCode);

        foreach ($this->headers as $name => $value) {
            header(sprintf('%s: %s', $name, $value));
        }

        echo $this->body();
    }

    /**
     * @return HttpResponseArray
     */
    public function toArray(): array
    {
        return [
            'statusCode' => $this->statusCode,
            'headers' => $this->headers,
            'payload' => $this->payload,
        ];
    }

    /**
     * @return HttpResponseArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
