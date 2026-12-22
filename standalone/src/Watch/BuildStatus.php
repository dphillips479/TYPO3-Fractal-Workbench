<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use JsonSerializable;

final readonly class BuildStatus implements JsonSerializable
{
    public const STATES = ['starting', 'ready', 'degraded', 'failed'];

    /** @param list<string> $changedAssets */
    public function __construct(
        public string $state,
        public string $revision,
        public array $changedAssets = [],
        public ?string $message = null,
    ) {
        if (!in_array($state, self::STATES, true)) {
            throw new WatchException('watch.build_state_invalid', 'The external build state is unsupported.');
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $revision) !== 1) {
            throw new WatchException('watch.build_revision_invalid', 'The external build revision is invalid.');
        }
        if ($message !== null && (strlen($message) > 512 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $message) === 1)) {
            throw new WatchException('watch.build_message_invalid', 'The external build message is invalid.');
        }
        if (count($changedAssets) > 1024) {
            throw new WatchException('watch.build_assets_exceeded', 'The external build asset list is too large.');
        }
        foreach ($changedAssets as $asset) {
            WatchRule::assertRelative($asset);
        }
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return array_filter([
            'schemaVersion' => 1,
            'state' => $this->state,
            'revision' => $this->revision,
            'changedAssets' => $this->changedAssets,
            'message' => $this->message,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
