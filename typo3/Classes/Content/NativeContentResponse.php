<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

/** Safe protocol metadata, never a frontend body, exception message or Location. */
final readonly class NativeContentResponse
{
    /** @return array<string, int|string>|null */
    public static function failure(int $status, string $contentType, ?string $forcedOutcome = null): ?array
    {
        $mime = strtolower(trim(explode(';', $contentType, 2)[0]));
        if (strlen($mime) > 128 || preg_match('~^[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+$~D', $mime) !== 1) {
            $mime = 'unknown';
        }
        $outcome = $forcedOutcome ?? match (true) {
            $status >= 300 && $status < 400 => 'redirect',
            in_array($status, [401, 403], true) => 'denied',
            $status !== 200 => 'http-error',
            $mime !== 'text/html' => 'non-html',
            default => null,
        };
        return $outcome === null ? null : [
            'error' => 'native-content.frontend-response', 'frontendStatus' => $status,
            'frontendContentType' => $mime, 'outcome' => $outcome,
        ];
    }
}
