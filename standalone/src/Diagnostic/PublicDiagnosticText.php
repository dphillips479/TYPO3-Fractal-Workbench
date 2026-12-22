<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

use InvalidArgumentException;

final class PublicDiagnosticText
{
    public static function redact(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
        $value = preg_replace('~\b([a-z][a-z0-9+.-]*://)[^\s/@:]+:[^\s/@]+@~i', '$1[redacted]@', $value) ?? $value;
        $value = preg_replace(
            '/\b(password|passwd|secret|token|api[_-]?key|authorization)\s*[:=]\s*([^\s,;]+)/i',
            '$1=[redacted]',
            $value,
        ) ?? $value;
        $value = preg_replace('/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i', 'Bearer [redacted]', $value) ?? $value;
        $value = preg_replace('~(?<![:/A-Za-z0-9.])/(?!/)[^\s,;]+~', '[redacted-path]', $value) ?? $value;
        $value = preg_replace('~\b[A-Za-z]:\\\\(?:[^\s\\\\]+\\\\)+[^\s,;:]+~', '[redacted-path]', $value) ?? $value;

        return trim($value);
    }

    public static function required(string $value, string $field): string
    {
        $redacted = self::redact($value);
        if ($redacted === '') {
            throw new InvalidArgumentException(sprintf('Diagnostic %s must not be empty.', $field));
        }

        return $redacted;
    }

    public static function optional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $redacted = self::redact($value);

        return $redacted !== '' ? $redacted : null;
    }

    private function __construct() {}
}
