<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use InvalidArgumentException;
use Typo3Fractal\Diagnostic\Diagnostic;

final readonly class CliResult
{
    /**
     * @param array<string, mixed> $data
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public string $command,
        public string $status,
        public int $exitCode,
        public array $data = [],
        public array $diagnostics = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[:-][a-z0-9-]+)*$/D', $command) !== 1) {
            throw new InvalidArgumentException('CLI commands require a stable command ID.');
        }
        if (!in_array($status, ['ok', 'warning', 'error'], true)) {
            throw new InvalidArgumentException('CLI status must be ok, warning, or error.');
        }
        if ($exitCode < 0 || $exitCode > 2) {
            throw new InvalidArgumentException('CLI exit codes are limited to 0, 1, and 2.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('CLI results accept only shared diagnostics.');
            }
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'command' => $this->command,
            'status' => $this->status,
            'exitCode' => $this->exitCode,
            'data' => $this->data,
            'diagnostics' => array_map(
                static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(),
                $this->diagnostics,
            ),
        ];
    }
}
