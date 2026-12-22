<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Closure;
use Throwable;
use Typo3Fractal\Configuration\ProjectPath;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Support\DiagnosticsBundleBuilder;
use Typo3Fractal\Support\DiagnosticsBundleWriter;

final readonly class DiagnosticsBundleCommand
{
    /** @param Closure(string, string): int|false|null $fileWriter */
    public function __construct(
        private ProjectCliService $projects = new ProjectCliService(),
        private ?Closure $fileWriter = null,
    ) {}

    /** @param list<string> $arguments @return array<string, mixed> */
    public function run(array $arguments): array
    {
        $options = new CliArguments($arguments, [
            '--project-root' => 'value',
            '--config' => 'value',
            '--output' => 'value',
            '--dry-run' => 'flag',
            '--write' => 'flag',
            '--confirm' => 'value',
            '--format' => 'value',
        ]);
        if ($options->flag('--dry-run') && $options->flag('--write')) {
            throw new UnifiedCliException('Options "--dry-run" and "--write" cannot be combined.');
        }
        $confirmation = $options->value('--confirm');
        if (!$options->flag('--write') && $confirmation !== null) {
            throw new UnifiedCliException('Option "--confirm" is accepted only with "--write".');
        }
        if ($options->flag('--write') && $confirmation === null) {
            throw new UnifiedCliException('Writing a diagnostics bundle requires the exact preview digest through "--confirm".');
        }
        if ($confirmation !== null && preg_match('/^[a-f0-9]{64}$/D', $confirmation) !== 1) {
            throw new UnifiedCliException('Diagnostics confirmation must be a lowercase SHA-256 digest.');
        }

        $projectRoot = $this->projects->projectRoot($options->value('--project-root'));
        $configuration = $this->projects->configuration(
            $projectRoot,
            $options->value('--config', 'fractal.yaml') ?? 'fractal.yaml',
        );
        try {
            $bundle = (new DiagnosticsBundleBuilder())->build($configuration, $this->projects->versions());
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new DiagnosticException([$this->diagnostic(
                'support.bundle_build_failed',
                'The diagnostics preview could not be built without relaxing its privacy policy.',
                'Correct the project configuration or component collision and retry the read-only preview.',
            )], $exception);
        }
        try {
            $output = ProjectPath::output(
                $projectRoot,
                $options->value('--output', 'typo3-fractal-diagnostics.json') ?? 'typo3-fractal-diagnostics.json',
            );
        } catch (Throwable $exception) {
            throw new UnifiedCliException('Diagnostics output must be a safe project-relative file.', 0, $exception);
        }
        $result = [
            'schemaVersion' => 1,
            'dryRun' => !$options->flag('--write'),
            'written' => false,
            'automaticUpload' => false,
            'networkRequests' => false,
            'requiresConfirmation' => true,
            'output' => $output->relative,
            'contentSha256' => $bundle->sha256(),
            'bytes' => strlen($bundle->json()),
            'contents' => $bundle->toArray(),
        ];
        if (!$options->flag('--write')) {
            return $result;
        }
        if (!hash_equals($bundle->sha256(), (string)$confirmation)) {
            throw new DiagnosticException([$this->diagnostic(
                'support.confirmation_mismatch',
                'The diagnostics confirmation does not match the current exact preview.',
                'Run the preview again, inspect every section and omitted category, then confirm its new digest.',
            )]);
        }
        try {
            $written = (new DiagnosticsBundleWriter($this->fileWriter))->write($projectRoot, $output, $bundle);
        } catch (Throwable $exception) {
            throw new DiagnosticException([$this->diagnostic(
                'support.bundle_write_failed',
                'The diagnostics bundle was not promoted and no existing output was changed.',
                'Choose a new project-relative output with an existing parent and retry from a fresh preview.',
            )], $exception);
        }

        return [...$result, 'dryRun' => false, 'written' => true, 'file' => $written];
    }

    private function diagnostic(string $code, string $message, string $remediation): Diagnostic
    {
        return new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'support.bundle',
            message: $message,
            remediation: $remediation,
        );
    }
}
