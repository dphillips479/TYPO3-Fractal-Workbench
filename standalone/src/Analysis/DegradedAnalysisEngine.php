<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticLocation;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Diagnostic\ComponentSupportState;

/** @internal */
final class DegradedAnalysisEngine implements ParserAnalysisEngineInterface
{
    public function isAvailable(): bool
    {
        return true;
    }

    public function cacheIdentity(): string
    {
        return 'degraded-lexical-v1';
    }

    public function analyzeSource(
        string $source,
        string $relativeSource,
        array $componentAliases,
        string $cacheKey,
    ): ComponentContractAnalysis {
        $index = new LexicalSourceIndex($source, $relativeSource);
        $diagnostics = [new Diagnostic(
            'analysis.degraded',
            DiagnosticSeverity::WARNING,
            'analysis',
            'Parser-backed Fluid analysis is unavailable; compatibility analysis is degraded.',
            location: new DiagnosticLocation($relativeSource),
            remediation: 'Use supported Fluid 4.x or 5.x dependencies to restore parser-backed analysis.',
            supportState: ComponentSupportState::DEGRADED,
        )];
        foreach ($index->unresolvedAliases(array_keys($componentAliases)) as $alias) {
            $diagnostics[] = new Diagnostic(
                'analysis.unresolved_alias',
                DiagnosticSeverity::WARNING,
                'analysis',
                sprintf('Fluid alias "%s" is neither configured nor declared.', $alias),
                location: new DiagnosticLocation($relativeSource),
                detail: 'Renderer candidates: standalone and typo3.native. Applicable configuration: libraries.<id>.alias/namespaces or TYPO3 Configuration/Fluid/Namespaces.php. Actual readiness is reported by adapter resolution.',
                remediation: 'Configure the alias for Standalone, or select a TYPO3-native adapter that provides the registered namespace.',
                supportState: ComponentSupportState::NOT_RENDERABLE_STANDALONE,
            );
        }

        return AnalysisResultFactory::build(
            $relativeSource,
            AnalysisFidelity::DEGRADED,
            $cacheKey,
            $index->occurrences(),
            $index->namespaces(),
            $componentAliases,
            $diagnostics,
        );
    }
}
