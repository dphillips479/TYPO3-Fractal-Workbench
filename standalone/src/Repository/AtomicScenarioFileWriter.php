<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

use RuntimeException;

use const DIRECTORY_SEPARATOR;

final class AtomicScenarioFileWriter
{
    public function replace(string $targetPath, string $bytes): void
    {
        $directory = dirname($targetPath);
        $mode = $this->targetMode($targetPath);
        $temporaryPath = $this->temporaryPath($directory, basename($targetPath));
        $handle = null;

        try {
            $handle = fopen($temporaryPath, 'x+b');
            if (!is_resource($handle)) {
                throw new RuntimeException('Could not create the atomic scenario temporary file.');
            }
            if (!chmod($temporaryPath, $mode)) {
                throw new RuntimeException('Could not apply restrictive permissions to the scenario temporary file.');
            }

            $offset = 0;
            $length = strlen($bytes);
            while ($offset < $length) {
                $written = fwrite($handle, substr($bytes, $offset));
                if (!is_int($written) || $written <= 0) {
                    throw new RuntimeException('Could not write the complete scenario document.');
                }
                $offset += $written;
            }
            if (!fflush($handle)) {
                throw new RuntimeException('Could not flush the scenario temporary file.');
            }
            if (function_exists('fsync') && !fsync($handle)) {
                throw new RuntimeException('Could not synchronize the scenario temporary file.');
            }
            if (!fclose($handle)) {
                $handle = null;
                throw new RuntimeException('Could not close the scenario temporary file.');
            }
            $handle = null;

            if (!@rename($temporaryPath, $targetPath)) {
                throw new RuntimeException('Could not atomically replace the scenario document.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporaryPath) || is_link($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function targetMode(string $targetPath): int
    {
        clearstatcache(true, $targetPath);
        if (!is_file($targetPath)) {
            return 0640;
        }

        $permissions = fileperms($targetPath);
        if (!is_int($permissions)) {
            return 0640;
        }

        return ($permissions & 0777) & 0640;
    }

    private function temporaryPath(string $directory, string $basename): string
    {
        for ($attempt = 0; $attempt < 20; ++$attempt) {
            $path = $directory . DIRECTORY_SEPARATOR . '.' . $basename . '.tmp.' . bin2hex(random_bytes(12));
            if (!file_exists($path) && !is_link($path)) {
                return $path;
            }
        }

        throw new RuntimeException('Could not allocate a unique scenario temporary filename.');
    }
}
