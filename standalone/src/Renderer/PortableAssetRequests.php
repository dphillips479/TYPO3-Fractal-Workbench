<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;

/** Request-local state: a template can select declared inputs, never providers or files. */
final class PortableAssetRequests
{
    /** @var list<string>|null */
    private ?array $requested = null;

    /** @param array<string,string> $explicitAliases trusted spelling => declared canonical ID */
    public function __construct(private readonly PreviewAssetCollection $assets, private readonly array $explicitAliases = [])
    {
        foreach ($explicitAliases as $source => $entry) {
            if (!is_string($source) || $source === '' || !is_string($entry) || !in_array($entry, $assets->entrypointIds(), true)) {
                throw new InvalidArgumentException('Portable asset aliases must map exact input strings to declared canonical entry IDs.');
            }
        }
    }

    public function beginDemand(): void
    {
        $this->requested ??= [];
    }

    public function request(?string $entry): void
    {
        if ($entry === null) {
            $matches = $this->assets->entrypointIds();
        } else {
            if ($entry === '' || strlen($entry) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $entry)) {
                throw new InvalidArgumentException('Portable Vite entries require a bounded exact declared input identifier.');
            }
            $matches = isset($this->explicitAliases[$entry]) ? [$this->explicitAliases[$entry]] : ($this->assets->entrypointBindings()[$entry] ?? []);
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException($matches === []
                ? 'The Vite entry is not declared by the selected preview manifests; configure its exact source identifier or a trusted explicit alias.'
                : 'The Vite entry is ambiguous across selected manifests; use a unique exact source identifier or a trusted explicit alias.');
        }
        $this->beginDemand();
        if (!in_array($matches[0], $this->requested, true)) $this->requested[] = $matches[0];
        sort($this->requested, SORT_STRING);
    }

    /** Null retains legacy all-entry rendering; an empty list requests common assets only. @return list<string>|null */
    public function requestedEntries(): ?array
    {
        return $this->requested;
    }
}
