<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

use Typo3Fractal\Renderer\RenderDiagnostic;

final class RenderDiagnosticAdapter
{
    public static function fromLegacy(
        RenderDiagnostic $diagnostic,
        ?string $backendId = null,
    ): Diagnostic {
        return new Diagnostic(
            code: $diagnostic->code,
            severity: $diagnostic->severity,
            scope: 'render_backend',
            message: $diagnostic->message,
            backendId: $backendId,
        );
    }

    private function __construct() {}
}
