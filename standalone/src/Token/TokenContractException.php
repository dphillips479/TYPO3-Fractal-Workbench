<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use RuntimeException;
use Throwable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final class TokenContractException extends RuntimeException
{
    public readonly string $diagnosticCode;

    public function __construct(string $diagnosticCode, string $message, ?Throwable $previous = null)
    {
        if (preg_match('/^token\.[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $diagnosticCode) !== 1) {
            throw new \InvalidArgumentException('Token contract exceptions require a stable token diagnostic code.');
        }
        $this->diagnosticCode = $diagnosticCode;
        parent::__construct(PublicDiagnosticText::required($message, 'token contract message'), 0, $previous);
    }

    public function diagnostic(): Diagnostic
    {
        return new Diagnostic(
            $this->diagnosticCode,
            DiagnosticSeverity::ERROR,
            'token.contract',
            $this->getMessage(),
            remediation: 'Correct or disable the optional token source, then reload the explorer.',
        );
    }
}
