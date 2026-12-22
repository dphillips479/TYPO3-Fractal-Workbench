<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Standalone;

use InvalidArgumentException;
use JsonSerializable;
use OutOfBoundsException;

final readonly class ComposerAdapterCatalog implements JsonSerializable
{
    /** @var array<string, ComposerAdapterDefinition> */
    private array $byId;

    /**
     * @param list<ComposerAdapterDefinition> $definitions
     */
    public function __construct(
        array $definitions,
        public string $digest,
        public bool $cacheHit,
    ) {
        if (preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1) {
            throw new InvalidArgumentException('Composer adapter metadata digests must be SHA-256 values.');
        }
        $byId = [];
        foreach ($definitions as $definition) {
            if (!$definition instanceof ComposerAdapterDefinition) {
                throw new InvalidArgumentException('Composer adapter catalogs accept only normalized definitions.');
            }
            if (isset($byId[$definition->id])) {
                throw new InvalidArgumentException('Composer adapter catalogs cannot contain duplicate IDs.');
            }
            $byId[$definition->id] = $definition;
        }
        ksort($byId, SORT_STRING);
        $this->byId = $byId;
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->byId);
    }

    public function has(string $id): bool
    {
        return isset($this->byId[$id]);
    }

    public function definition(string $id): ComposerAdapterDefinition
    {
        if (!isset($this->byId[$id])) {
            throw new OutOfBoundsException(sprintf('Composer adapter bundle "%s" is not registered.', $id));
        }

        return $this->byId[$id];
    }

    /** @return list<ComposerAdapterDefinition> */
    public function definitions(): array
    {
        return array_values($this->byId);
    }

    /** @return array{schemaVersion: int, digest: string, adapters: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'digest' => $this->digest,
            'adapters' => array_map(
                static fn (ComposerAdapterDefinition $definition): array => $definition->publicMetadata(),
                $this->definitions(),
            ),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
