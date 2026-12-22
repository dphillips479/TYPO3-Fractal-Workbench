<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Document;

use InvalidArgumentException;
use JsonSerializable;

final readonly class PreviewMessagePolicy implements JsonSerializable
{
    public const CHANNEL = 'typo3-fractal.preview';
    public const VERSION = 1;

    /** @var list<string> */
    private const TYPES = ['ready', 'resize', 'selection', 'status'];

    public function __construct(
        public bool $enabled,
        public string $expectedOrigin = 'null',
        public int $maximumBytes = 4096,
    ) {
        if ($expectedOrigin !== 'null' || $maximumBytes < 256 || $maximumBytes > 65_536) {
            throw new InvalidArgumentException('Preview message policy must use a bounded opaque-origin contract.');
        }
    }

    public function accepts(mixed $message, string $observedOrigin, bool $sourceMatches): bool
    {
        if (!$this->enabled || !$sourceMatches || $observedOrigin !== $this->expectedOrigin || !is_array($message)) {
            return false;
        }
        try {
            $encoded = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException) {
            return false;
        }
        if (strlen($encoded) > $this->maximumBytes || !$this->hasExactKeys($message, ['channel', 'version', 'type', 'payload'])) {
            return false;
        }
        if (($message['channel'] ?? null) !== self::CHANNEL || ($message['version'] ?? null) !== self::VERSION
            || !is_string($message['type'] ?? null) || !in_array($message['type'], self::TYPES, true)
            || !is_array($message['payload'] ?? null)
        ) {
            return false;
        }

        return match ($message['type']) {
            'ready' => $message['payload'] === [],
            'resize' => $this->resizePayload($message['payload']),
            'selection' => $this->selectionPayload($message['payload']),
            'status' => $this->statusPayload($message['payload']),
            default => false,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'enabled' => $this->enabled,
            'channel' => self::CHANNEL,
            'version' => self::VERSION,
            'expectedOrigin' => $this->expectedOrigin,
            'sourceCheck' => 'exact-frame-window',
            'maximumBytes' => $this->maximumBytes,
            'types' => self::TYPES,
            'direction' => 'preview-to-parent',
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @param array<string, mixed> $payload */
    private function resizePayload(array $payload): bool
    {
        return $this->hasExactKeys($payload, ['width', 'height'])
            && is_int($payload['width']) && $payload['width'] >= 0 && $payload['width'] <= 16384
            && is_int($payload['height']) && $payload['height'] >= 0 && $payload['height'] <= 16384;
    }

    /** @param array<string, mixed> $payload */
    private function selectionPayload(array $payload): bool
    {
        return $this->hasExactKeys($payload, ['componentId', 'elementId'])
            && self::stableId($payload['componentId'] ?? null, 128)
            && (($payload['elementId'] ?? null) === null || self::stableId($payload['elementId'], 128));
    }

    /** @param array<string, mixed> $payload */
    private function statusPayload(array $payload): bool
    {
        if (!$this->hasExactKeys($payload, ['state', 'code']) || !in_array($payload['state'] ?? null, ['ready', 'busy', 'error'], true)) {
            return false;
        }

        return ($payload['code'] ?? null) === null || self::stableId($payload['code'], 128);
    }

    private static function stableId(mixed $value, int $maximumLength): bool
    {
        return is_string($value)
            && strlen($value) <= $maximumLength
            && preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $value) === 1;
    }

    /** @param array<string, mixed> $value
     * @param list<string> $expected
     */
    private function hasExactKeys(array $value, array $expected): bool
    {
        $keys = array_keys($value);
        sort($keys, SORT_STRING);
        sort($expected, SORT_STRING);

        return $keys === $expected;
    }
}
