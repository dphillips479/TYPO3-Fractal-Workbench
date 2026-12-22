<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

final class SelfWriteGuard
{
    private const MAX_RECEIPTS = 1024;

    /** @var array<string, array{digest: string, expires: int}> */
    private array $receipts = [];

    public function record(string $path, string $digest, int $expiresAt): void
    {
        WatchRule::assertRelative($path);
        if (preg_match('/^sha256:[a-f0-9]{64}$/D', $digest) !== 1 || $expiresAt < 0) {
            throw new WatchException('watch.receipt_invalid', 'A self-write receipt is invalid.');
        }
        if (!isset($this->receipts[$path]) && count($this->receipts) >= self::MAX_RECEIPTS) {
            throw new WatchException('watch.receipts_exceeded', 'The self-write receipt limit was reached.');
        }
        $this->receipts[$path] = ['digest' => $digest, 'expires' => $expiresAt];
    }

    public function consumes(WatchEvent $event, int $now): bool
    {
        $receipt = $this->receipts[$event->path] ?? null;
        if ($receipt === null) {
            return false;
        }
        if ($receipt['expires'] < $now) {
            unset($this->receipts[$event->path]);

            return false;
        }
        if ($event->type !== WatchEvent::CHANGED || $event->digest === null || !hash_equals($receipt['digest'], $event->digest)) {
            return false;
        }
        unset($this->receipts[$event->path]);

        return true;
    }

    public function purgeExpired(int $now): void
    {
        foreach ($this->receipts as $path => $receipt) {
            if ($receipt['expires'] < $now) {
                unset($this->receipts[$path]);
            }
        }
    }
}
