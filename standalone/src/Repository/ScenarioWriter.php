<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

use RuntimeException;
use Typo3Fractal\Scenario\ScenarioDocument;

use const DIRECTORY_SEPARATOR;

final readonly class ScenarioWriter
{
    private ?ScenarioPathResolver $paths;

    public function __construct(
        private ScenarioRepository $repository,
        ?string $configuredScenarioRoot = null,
        bool $writesEnabled = false,
        private AtomicScenarioFileWriter $fileWriter = new AtomicScenarioFileWriter(),
    ) {
        $this->paths = $writesEnabled
            && is_string($configuredScenarioRoot)
            && trim($configuredScenarioRoot) !== ''
                ? $repository->pathResolverForRoot($configuredScenarioRoot)
                : null;
    }

    public static function fromEnvironment(
        ScenarioRepository $repository,
        ?string $configuredScenarioRoot,
        string|false|null $writeFlag = null,
    ): self {
        $writeFlag ??= getenv('TYPO3_FRACTAL_SCENARIO_WRITES');

        return new self(
            $repository,
            $configuredScenarioRoot,
            $writeFlag === '1',
        );
    }

    public function isEnabled(): bool
    {
        return $this->paths instanceof ScenarioPathResolver;
    }

    public function write(
        string $componentIdentifier,
        ?string $expectedRevision,
        ScenarioDocument $document,
    ): ScenarioWriteResult {
        if (!$this->paths instanceof ScenarioPathResolver) {
            throw new ScenarioWriteDisabledException();
        }

        $targetPath = $this->paths->scenarioPath($componentIdentifier);
        $lockPath = dirname($targetPath) . DIRECTORY_SEPARATOR . '.' . basename($targetPath) . '.lock';
        $lock = $this->acquireLock($componentIdentifier, $lockPath);

        try {
            $targetPath = $this->paths->scenarioPath($componentIdentifier);
            $current = $this->repository->readResolved($componentIdentifier, $this->paths);
            $this->assertExpectedRevision($expectedRevision, $current);

            $normalized = $this->repository->normalizeAndValidate($componentIdentifier, $document);
            $bytes = $this->repository->serialize($normalized);
            try {
                $this->fileWriter->replace($targetPath, $bytes);
            } catch (RuntimeException $exception) {
                throw new ScenarioRepositoryException(
                    ScenarioRepositoryErrorCode::SCENARIO_WRITE_FAILED,
                    sprintf('The scenario document for component "%s" could not be written.', $componentIdentifier),
                    $exception,
                );
            }

            return new ScenarioWriteResult(
                $componentIdentifier,
                $normalized,
                ScenarioRepository::revision($bytes),
            );
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @return resource
     */
    private function acquireLock(string $componentIdentifier, string $lockPath)
    {
        if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) {
            throw new ScenarioRepositoryException(
                ScenarioRepositoryErrorCode::SCENARIO_FORBIDDEN,
                sprintf('The scenario lock for component "%s" is unsafe.', $componentIdentifier),
            );
        }

        $previousUmask = umask(0077);
        try {
            $handle = @fopen($lockPath, 'c+b');
        } finally {
            umask($previousUmask);
        }
        if (!is_resource($handle)) {
            throw new ScenarioRepositoryException(
                ScenarioRepositoryErrorCode::SCENARIO_WRITE_FAILED,
                sprintf('The scenario lock for component "%s" could not be opened.', $componentIdentifier),
            );
        }
        $handleStat = fstat($handle);
        $pathStat = lstat($lockPath);
        if (!is_array($handleStat) || !is_array($pathStat)
            || ($handleStat['mode'] & 0170000) !== 0100000
            || $handleStat['dev'] !== $pathStat['dev']
            || $handleStat['ino'] !== $pathStat['ino']
            || $handleStat['nlink'] !== 1
        ) {
            fclose($handle);
            throw new ScenarioRepositoryException(
                ScenarioRepositoryErrorCode::SCENARIO_FORBIDDEN,
                sprintf('The scenario lock for component "%s" changed during acquisition.', $componentIdentifier),
            );
        }

        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new ScenarioRepositoryException(
                ScenarioRepositoryErrorCode::SCENARIO_WRITE_FAILED,
                sprintf('The scenario lock for component "%s" could not be acquired.', $componentIdentifier),
            );
        }

        return $handle;
    }

    private function assertExpectedRevision(?string $expectedRevision, ScenarioReadResult $current): void
    {
        if ($expectedRevision === null) {
            if ($current->exists) {
                throw new ScenarioConflictException(
                    $current,
                    'Scenario creation conflicted with an existing document.',
                );
            }

            return;
        }

        if (preg_match('/^sha256:[a-f0-9]{64}$/D', $expectedRevision) !== 1
            || !$current->exists
            || !hash_equals((string) $current->revision, $expectedRevision)
        ) {
            throw new ScenarioConflictException($current);
        }
    }
}
