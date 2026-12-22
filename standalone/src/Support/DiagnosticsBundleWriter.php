<?php

declare(strict_types=1);

namespace Typo3Fractal\Support;

use Closure;
use RuntimeException;
use Throwable;
use Typo3Fractal\Configuration\ProjectPath;

final readonly class DiagnosticsBundleWriter
{
    /** @param Closure(string, string): int|false|null $fileWriter */
    public function __construct(private ?Closure $fileWriter = null) {}

    /** @return array{path: string, sha256: string, bytes: int} */
    public function write(string $projectRoot, ProjectPath $output, DiagnosticsBundle $bundle): array
    {
        $target = $output->absolute();
        $parent = realpath(dirname($target));
        $root = realpath($projectRoot);
        if ($root === false || $parent === false
            || ($parent !== $root && !str_starts_with($parent, $root . '/'))
        ) {
            throw new RuntimeException('The diagnostics output parent must already exist inside the project.');
        }
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException('The diagnostics output already exists and will not be overwritten.');
        }

        $contents = $bundle->json();
        $stage = $parent . '/.typo3-fractal-diagnostics-' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            $written = $this->fileWriter instanceof Closure
                ? ($this->fileWriter)($stage, $contents)
                : file_put_contents($stage, $contents, LOCK_EX);
            if ($written !== strlen($contents)) {
                throw new RuntimeException('The complete diagnostics bundle could not be staged.');
            }
            $staged = file_get_contents($stage);
            if (!is_string($staged) || !hash_equals($bundle->sha256(), hash('sha256', $staged))) {
                throw new RuntimeException('The staged diagnostics bundle failed digest verification.');
            }
            if (!chmod($stage, 0600)) {
                throw new RuntimeException('The staged diagnostics bundle could not be restricted to its owner.');
            }
            if (file_exists($target) || is_link($target) || !rename($stage, $target)) {
                throw new RuntimeException('The diagnostics bundle could not be atomically promoted.');
            }
        } catch (Throwable $exception) {
            if (is_file($stage) && !is_link($stage)) {
                unlink($stage);
            }
            throw $exception;
        }

        return ['path' => $output->relative, 'sha256' => $bundle->sha256(), 'bytes' => strlen($contents)];
    }
}
