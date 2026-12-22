<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use JsonSerializable;
use Throwable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final readonly class PreviewSecurityConfiguration implements JsonSerializable
{
    public const STATIC = 'static';
    public const INTERACTIVE = 'interactive';

    private function __construct(
        public string $mode,
        public bool $development,
        public ?string $parentOrigin,
        public ?string $interactiveOrigin,
    ) {}

    /** @param array<string, mixed> $configuration */
    public static function fromArray(array $configuration = []): self
    {
        try {
            $allowedKeys = ['mode', 'development', 'parentOrigin', 'interactiveOrigin'];
            if (array_diff(array_keys($configuration), $allowedKeys) !== []) {
                throw self::failure(
                    'preview.configuration-unknown',
                    'Preview security configuration contains unsupported keys.',
                    'Use only mode, development, parentOrigin, and interactiveOrigin.',
                );
            }
            $mode = $configuration['mode'] ?? self::STATIC;
            if (!is_string($mode) || !in_array($mode, [self::STATIC, self::INTERACTIVE], true)) {
                throw self::failure(
                    'preview.mode-invalid',
                    'Preview security mode is invalid.',
                    'Select static or interactive explicitly.',
                );
            }
            $development = $configuration['development'] ?? false;
            if (!is_bool($development)) {
                throw self::failure(
                    'preview.development-invalid',
                    'Preview development mode must be a boolean.',
                    'Set development to true only in a trusted local development environment.',
                );
            }
            $parentOrigin = self::optionalOrigin($configuration['parentOrigin'] ?? null, 'parent');
            $interactiveOrigin = self::optionalOrigin($configuration['interactiveOrigin'] ?? null, 'interactive');

            if ($mode === self::STATIC) {
                if ($interactiveOrigin !== null) {
                    throw self::failure(
                        'preview.interactive-origin-unused',
                        'Static preview cannot declare an interactive origin.',
                        'Remove interactiveOrigin or explicitly select development-only interactive mode.',
                    );
                }

                return new self($mode, $development, $parentOrigin, null);
            }
            if (!$development) {
                throw self::failure(
                    'preview.interactive-development-only',
                    'Interactive preview is available only in explicit development mode.',
                    'Enable it only for a trusted development environment or retain static mode.',
                );
            }
            if ($parentOrigin === null) {
                throw self::failure(
                    'preview.parent-origin-required',
                    'Interactive preview requires the exact parent origin.',
                    'Configure the workbench origin without a path, query, fragment, or credentials.',
                );
            }
            if ($interactiveOrigin !== null && parse_url($interactiveOrigin, PHP_URL_HOST) === parse_url($parentOrigin, PHP_URL_HOST)) {
                throw self::failure(
                    'preview.origin-not-isolated',
                    'Interactive asset host must differ from the workbench host; ports do not isolate cookies.',
                    'Use a separate cookie-free asset hostname.',
                );
            }

            return new self($mode, true, $parentOrigin, $interactiveOrigin);
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw self::failure(
                'preview.configuration-invalid',
                'Preview security configuration is invalid.',
                'Correct the trusted preview configuration and retry.',
                $exception,
            );
        }
    }

    public static function disabled(?string $parentOrigin = null): self
    {
        return self::fromArray(array_filter([
            'mode' => self::STATIC,
            'parentOrigin' => $parentOrigin,
        ], static fn (mixed $value): bool => $value !== null));
    }

    public function isInteractive(): bool
    {
        return $this->mode === self::INTERACTIVE;
    }

    public function originMode(): string
    {
        if (!$this->isInteractive()) {
            return 'static';
        }

        return $this->interactiveOrigin !== null ? 'dedicated' : 'opaque-fallback';
    }

    public function assetBaseOrigin(): ?string
    {
        return $this->interactiveOrigin ?? $this->parentOrigin;
    }

    public function isolatedAssetOrigin(): ?string
    {
        if ($this->interactiveOrigin !== null) {
            return $this->interactiveOrigin;
        }
        $parts = parse_url((string)$this->parentOrigin);
        $host = match ($parts['host'] ?? '') {
            'localhost' => '127.0.0.1',
            '127.0.0.1', '[::1]', '::1' => 'localhost',
            default => null,
        };

        return $host !== null
            ? $parts['scheme'] . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '')
            : null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'mode' => $this->mode,
            'development' => $this->development,
            'parentOrigin' => $this->parentOrigin,
            'interactiveOrigin' => $this->interactiveOrigin,
            'originMode' => $this->originMode(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function optionalOrigin(mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || $value === '' || trim($value) !== $value) {
            throw self::failure(
                'preview.origin-invalid',
                'Preview origin is invalid.',
                sprintf('Configure the exact %s HTTP(S) origin without credentials or path.', $label),
            );
        }
        $parts = parse_url($value);
        if (!is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower((string)$parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (($parts['path'] ?? '') !== '' && ($parts['path'] ?? '') !== '/')
        ) {
            throw self::failure(
                'preview.origin-invalid',
                'Preview origin is invalid.',
                sprintf('Configure the exact %s HTTP(S) origin without credentials or path.', $label),
            );
        }
        $scheme = strtolower((string)$parts['scheme']);
        $host = strtolower((string)$parts['host']);
        $hostAddress = trim($host, '[]');
        if (filter_var($hostAddress, FILTER_VALIDATE_IP) === false
            && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/D', $host) !== 1
        ) {
            throw self::failure(
                'preview.origin-invalid',
                'Preview origin is invalid.',
                sprintf('Configure the exact %s HTTP(S) origin without credentials or path.', $label),
            );
        }
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) {
            throw self::failure(
                'preview.origin-insecure',
                'Non-loopback preview origins require HTTPS.',
                'Use HTTPS, or use HTTP only on an exact loopback development origin.',
            );
        }
        $portNumber = $parts['port'] ?? null;
        $port = $portNumber !== null && !(($scheme === 'https' && $portNumber === 443) || ($scheme === 'http' && $portNumber === 80))
            ? ':' . $portNumber
            : '';

        return $scheme . '://' . $host . $port;
    }

    private static function failure(
        string $code,
        string $message,
        string $remediation,
        ?Throwable $previous = null,
    ): DiagnosticException {
        return new DiagnosticException([new Diagnostic(
            $code,
            DiagnosticSeverity::ERROR,
            'preview-security',
            $message,
            remediation: $remediation,
        )], $previous);
    }
}
