<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Validation\JsonValueNormalizer;

final readonly class TokenDefinition implements JsonSerializable
{
    public const TYPES = [
        'color', 'dimension', 'fontFamily', 'fontWeight', 'duration', 'cubicBezier', 'number',
        'strokeStyle', 'border', 'transition', 'shadow', 'gradient', 'typography', 'custom-property',
    ];

    public mixed $value;
    public ?string $description;

    public function __construct(
        public string $id,
        public string $group,
        public ?string $type,
        public string $theme,
        public string $sourceKind,
        public string $sourceId,
        mixed $value,
        ?string $description = null,
    ) {
        self::assertTokenId($id);
        if ($group !== '') {
            self::assertDtcgPath($group, false);
        }
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Token types must use a supported DTCG type or custom-property.');
        }
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $theme) !== 1) {
            throw new InvalidArgumentException('Token themes must be stable portable IDs.');
        }
        if (!in_array($sourceKind, ['dtcg', 'css'], true)) {
            throw new InvalidArgumentException('Token source kinds must be dtcg or css.');
        }
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $sourceId) !== 1) {
            throw new InvalidArgumentException('Token source IDs must be stable portable IDs.');
        }
        $normalized = JsonValueNormalizer::normalize($value);
        self::assertPublicValue($normalized);
        $encoded = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded) || strlen($encoded) > 16_384) {
            throw new InvalidArgumentException('Token values must be bounded JSON values.');
        }
        $this->value = $normalized;
        $this->description = PublicDiagnosticText::optional($description);
    }

    public static function assertTokenId(string $id): void
    {
        if (preg_match('/^--[A-Za-z0-9_-]+$/D', $id) === 1 && strlen($id) <= 240) {
            return;
        }
        self::assertDtcgPath($id, true);
    }

    public function key(): string
    {
        return $this->theme . ':' . $this->id;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'group' => $this->group,
            'type' => $this->type,
            'theme' => $this->theme,
            'sourceKind' => $this->sourceKind,
            'sourceId' => $this->sourceId,
            'value' => $this->value,
            'description' => $this->description,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function assertDtcgPath(string $path, bool $allowRoot): void
    {
        if (!mb_check_encoding($path, 'UTF-8') || mb_strlen($path, 'UTF-8') > 240) {
            throw new InvalidArgumentException('DTCG token paths must be bounded UTF-8.');
        }
        foreach (explode('.', $path) as $segment) {
            if ($segment === '$root' && $allowRoot) {
                continue;
            }
            if ($segment === '' || str_starts_with($segment, '$') || preg_match('/[.{}\x00-\x1F\x7F]/u', $segment) === 1) {
                throw new InvalidArgumentException('DTCG names must not be empty, start with $, or contain dots or braces.');
            }
        }
    }

    private static function assertPublicValue(mixed $value): void
    {
        if (is_string($value)) {
            if (PublicDiagnosticText::redact($value) !== trim($value)) {
                throw new InvalidArgumentException('Token values must not contain credential-like or private path data.');
            }
            return;
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                self::assertPublicValue($item);
            }
            return;
        }
        if (is_object($value)) {
            foreach (get_object_vars($value) as $item) {
                self::assertPublicValue($item);
            }
        }
    }
}
