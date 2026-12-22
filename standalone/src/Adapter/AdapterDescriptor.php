<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilityRequirement;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class AdapterDescriptor implements JsonSerializable
{
    public const LIFECYCLE_SINGLETON = 'singleton';
    public const LIFECYCLE_REQUEST = 'request';
    public const LIFECYCLE_TRANSIENT = 'transient';

    public const ACCESS_INTERNAL = 'internal';
    public const ACCESS_PROJECT = 'project';
    public const ACCESS_PACKAGE = 'package';

    public const CACHE_NONE = 'none';
    public const CACHE_REQUEST = 'request';
    public const CACHE_SHARED = 'shared';

    public CapabilityRequirement $requirements;
    public AdapterMetadata $metadata;

    /**
     * @param list<string> $provides
     * @param list<string> $before
     * @param list<string> $after
     * @param list<string> $replaces
     */
    public function __construct(
        public string $id,
        public string $kind,
        public int $apiVersion = AdapterApi::CURRENT,
        ?CapabilityRequirement $requirements = null,
        public array $provides = [],
        public int $priority = 0,
        public array $before = [],
        public array $after = [],
        public array $replaces = [],
        public bool $multiple = false,
        public string $lifecycle = self::LIFECYCLE_SINGLETON,
        public string $access = self::ACCESS_INTERNAL,
        public string $cache = self::CACHE_NONE,
        ?AdapterMetadata $metadata = null,
    ) {
        CapabilitySet::assertId($id);
        CapabilitySet::assertId($kind);
        if ($apiVersion < 1) {
            throw new InvalidArgumentException('Adapter API versions must be positive.');
        }
        if ($priority < -1000 || $priority > 1000) {
            throw new InvalidArgumentException('Adapter priority must be between -1000 and 1000.');
        }
        foreach ([...$provides, ...$before, ...$after, ...$replaces] as $stableId) {
            CapabilitySet::assertId($stableId);
        }
        foreach ([$provides, $before, $after, $replaces] as $list) {
            if (count($list) !== count(array_unique($list))) {
                throw new InvalidArgumentException('Adapter descriptor lists must not contain duplicates.');
            }
        }
        if (in_array($id, [...$before, ...$after, ...$replaces], true)) {
            throw new InvalidArgumentException('Adapters cannot order or replace themselves.');
        }
        if (array_intersect($before, $after) !== []) {
            throw new InvalidArgumentException('An adapter cannot be both before and after the same adapter.');
        }
        if (!in_array($lifecycle, [self::LIFECYCLE_SINGLETON, self::LIFECYCLE_REQUEST, self::LIFECYCLE_TRANSIENT], true)) {
            throw new InvalidArgumentException('Unsupported adapter lifecycle.');
        }
        if (!in_array($access, [self::ACCESS_INTERNAL, self::ACCESS_PROJECT, self::ACCESS_PACKAGE], true)) {
            throw new InvalidArgumentException('Unsupported adapter access metadata.');
        }
        if (!in_array($cache, [self::CACHE_NONE, self::CACHE_REQUEST, self::CACHE_SHARED], true)) {
            throw new InvalidArgumentException('Unsupported adapter cache metadata.');
        }
        $this->requirements = $requirements ?? new CapabilityRequirement();
        $this->metadata = $metadata ?? AdapterMetadata::compatibleDefault($id);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'apiVersion' => $this->apiVersion,
            'requirements' => $this->requirements->toArray(),
            'provides' => $this->provides,
            'priority' => $this->priority,
            'before' => $this->before,
            'after' => $this->after,
            'replaces' => $this->replaces,
            'multiple' => $this->multiple,
            'lifecycle' => $this->lifecycle,
            'access' => $this->access,
            'cache' => $this->cache,
            'metadata' => $this->metadata->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
