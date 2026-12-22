<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\TestKit;

use PHPUnit\Framework\Assert;

trait FilesystemBoundaryTestTrait
{
    /** @param list<string> $roots */
    protected function assertNoUnexpectedWrites(callable $operation, array $roots): mixed
    {
        $before = $this->filesystemFingerprint($roots);
        $result = $operation();
        Assert::assertSame($before, $this->filesystemFingerprint($roots), 'Adapter contract execution must not write files.');

        return $result;
    }

    /** @param list<string> $roots @return array<string, string> */
    private function filesystemFingerprint(array $roots): array
    {
        $files = [];
        foreach ($roots as $root) {
            $resolved = realpath($root);
            Assert::assertNotFalse($resolved, 'Boundary roots must exist.');
            if (is_file($resolved)) {
                $files[$resolved] = hash_file('sha256', $resolved) ?: '';
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($resolved, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $entry) {
                if ($entry->isFile()) {
                    $files[$entry->getPathname()] = hash_file('sha256', $entry->getPathname()) ?: '';
                }
            }
        }
        ksort($files, SORT_STRING);

        return $files;
    }
}
