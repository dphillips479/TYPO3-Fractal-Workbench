<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;
use JsonSerializable;

final readonly class RenderDiagnostic implements JsonSerializable
{
    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_ERROR = 'error';

    public function __construct(
        public string $code,
        public string $severity,
        public string $message,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*$/D', $code) !== 1) {
            throw new InvalidArgumentException('Render diagnostic codes must use lower snake case.');
        }
        if (!in_array($severity, [self::SEVERITY_INFO, self::SEVERITY_WARNING, self::SEVERITY_ERROR], true)) {
            throw new InvalidArgumentException(sprintf('Unsupported render diagnostic severity "%s".', $severity));
        }
        if (trim($message) === '') {
            throw new InvalidArgumentException('Render diagnostic messages must not be empty.');
        }
    }

    /**
     * @return array{code: string, severity: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'severity' => $this->severity,
            'message' => $this->message,
        ];
    }

    /**
     * @return array{code: string, severity: string, message: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
