<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ControlMetadataDocument implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;

    /** @var array<string, ControlMetadata> */
    private array $arguments;

    /** @param array<string, ControlMetadata> $arguments */
    public function __construct(public int $schemaVersion, array $arguments)
    {
        if ($schemaVersion !== self::SCHEMA_VERSION) {
            throw new InvalidArgumentException('Unsupported control metadata schema version.');
        }
        foreach ($arguments as $name => $metadata) {
            if (!is_string($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/D', $name) !== 1 || !$metadata instanceof ControlMetadata) {
                throw new InvalidArgumentException('Control metadata argument names and values must be typed and stable.');
            }
        }
        ksort($arguments, SORT_STRING);
        $this->arguments = $arguments;
    }

    /** @param array<string, mixed> $document */
    public static function fromArray(array $document): self
    {
        if (array_diff(array_keys($document), ['schemaVersion', 'arguments']) !== []) {
            throw new InvalidArgumentException('Control metadata documents accept only schemaVersion and arguments.');
        }
        if (!isset($document['schemaVersion']) || !is_int($document['schemaVersion']) || !isset($document['arguments']) || !is_array($document['arguments']) || array_is_list($document['arguments']) && $document['arguments'] !== []) {
            throw new InvalidArgumentException('Control metadata documents require an integer schemaVersion and argument object.');
        }
        $arguments = [];
        foreach ($document['arguments'] as $name => $metadata) {
            if (!is_string($name) || !is_array($metadata)) {
                throw new InvalidArgumentException('Control metadata arguments must map stable names to objects.');
            }
            $arguments[$name] = ControlMetadata::fromArray($metadata);
        }

        return new self($document['schemaVersion'], $arguments);
    }

    public static function fromJson(string $json): self
    {
        if (strlen($json) > 262144) {
            throw new InvalidArgumentException('Control metadata exceeds the supported size.');
        }
        try {
            $decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException('Control metadata contains invalid JSON.', 0, $exception);
        }
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Control metadata must be a JSON object.');
        }

        return self::fromArray($decoded);
    }

    public function forArgument(string $name): ?ControlMetadata
    {
        return $this->arguments[$name] ?? null;
    }

    /** @return list<string> */
    public function argumentNames(): array
    {
        return array_keys($this->arguments);
    }

    /** @return array{schemaVersion: int, arguments: array<string, array<string, mixed>>} */
    public function toArray(): array
    {
        $arguments = [];
        foreach ($this->arguments as $name => $metadata) {
            $arguments[$name] = $metadata->toArray();
        }

        return ['schemaVersion' => $this->schemaVersion, 'arguments' => $arguments];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
