<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use Closure;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Typo3Fractal\Configuration\ProjectPath;

use const DIRECTORY_SEPARATOR;

final readonly class OnboardingSampleWriter
{
    /** @var Closure(string, string): int|false */
    private Closure $fileWriter;

    /** @param null|callable(string, string): int|false $fileWriter */
    public function __construct(?callable $fileWriter = null)
    {
        $this->fileWriter = $fileWriter !== null
            ? Closure::fromCallable($fileWriter)
            : static fn (string $path, string $contents): int|false => file_put_contents($path, $contents, LOCK_EX);
    }

    public function write(
        string $projectRoot,
        string $componentsRoot,
        OnboardingProposal $proposal,
        OnboardingConfirmation $confirmation,
    ): OnboardingWriteResult {
        $confirmation->authorize($proposal);
        $root = ProjectPath::directory($projectRoot, $componentsRoot)->absolute();
        $category = $root . DIRECTORY_SEPARATOR . 'Atom';
        $target = $category . DIRECTORY_SEPARATOR . 'FractalHello';
        if (file_exists($target) || is_link($target)) {
            throw new InvalidArgumentException('The onboarding sample directory already exists and will not be overwritten.');
        }
        if (file_exists($category) && (!is_dir($category) || is_link($category))) {
            throw new InvalidArgumentException('The onboarding sample category must be a regular directory inside the component root.');
        }

        $createdCategory = false;
        if (!is_dir($category)) {
            if (!mkdir($category, 0755) || !is_dir($category)) {
                throw new RuntimeException('The onboarding sample category could not be prepared.');
            }
            $createdCategory = true;
        }
        $resolvedRoot = realpath($root);
        $resolvedCategory = realpath($category);
        if ($resolvedRoot === false || $resolvedCategory === false
            || !str_starts_with($resolvedCategory, $resolvedRoot . DIRECTORY_SEPARATOR)
        ) {
            if ($createdCategory) {
                @rmdir($category);
            }
            throw new InvalidArgumentException('The onboarding sample must remain inside the selected component root.');
        }

        $stage = $category . DIRECTORY_SEPARATOR . '.typo3-fractal-onboarding-' . bin2hex(random_bytes(12));
        if (!mkdir($stage, 0755)) {
            if ($createdCategory) {
                @rmdir($category);
            }
            throw new RuntimeException('The onboarding sample staging directory could not be created.');
        }

        try {
            foreach ($proposal->files as $file) {
                $name = substr($file->path, strlen(OnboardingProposal::SAMPLE_DIRECTORY) + 1);
                if ($name === '' || str_contains($name, '/') || str_contains($name, '\\')) {
                    throw new RuntimeException('The onboarding proposal contains an invalid promoted filename.');
                }
                $path = $stage . DIRECTORY_SEPARATOR . $name;
                $written = ($this->fileWriter)($path, $file->contents);
                if ($written !== strlen($file->contents)
                    || !is_file($path)
                    || !hash_equals($file->sha256, hash_file('sha256', $path) ?: '')
                ) {
                    throw new RuntimeException('An onboarding sample file failed staged verification.');
                }
            }
            if (file_exists($target) || is_link($target)) {
                throw new RuntimeException('The onboarding sample target appeared during generation; nothing was promoted.');
            }
            if (!rename($stage, $target)) {
                throw new RuntimeException('The onboarding sample could not be promoted atomically.');
            }
        } catch (Throwable $exception) {
            $this->removeStage($stage);
            if ($createdCategory && is_dir($category)) {
                @rmdir($category);
            }
            throw new RuntimeException('Onboarding sample generation failed; no sample was promoted.', 0, $exception);
        }

        return new OnboardingWriteResult(
            $proposal->digest,
            array_map(
                static fn (OnboardingFileProposal $file): array => ['path' => $file->path, 'sha256' => $file->sha256],
                $proposal->files,
            ),
        );
    }

    private function removeStage(string $stage): void
    {
        if (!is_dir($stage) || is_link($stage) || !str_contains(basename($stage), '.typo3-fractal-onboarding-')) {
            return;
        }
        $files = scandir($stage);
        if ($files === false) {
            return;
        }
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $path = $stage . DIRECTORY_SEPARATOR . $file;
            if (is_file($path) && !is_link($path)) {
                @unlink($path);
            }
        }
        @rmdir($stage);
    }
}
