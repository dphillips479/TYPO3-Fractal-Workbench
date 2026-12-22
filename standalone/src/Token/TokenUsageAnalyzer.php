<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final class TokenUsageAnalyzer
{
    /**
     * @param array<string, string> $componentSources Alias-qualified component ID to bounded rendered/static source.
     * @return array{evidence: list<TokenReferenceEvidence>, diagnostics: list<Diagnostic>}
     */
    public function analyze(TokenCatalog $catalog, array $componentSources, ?TokenAnalysisPolicy $policy = null): array
    {
        if (count($componentSources) > 1_000) {
            throw new InvalidArgumentException('Token usage source count exceeds its limit.');
        }
        $policy ??= new TokenAnalysisPolicy();
        $evidence = [];
        $diagnostics = [];
        $tokenIds = array_values(array_unique(array_map(static fn (TokenDefinition $token): string => $token->id, $catalog->tokens())));
        sort($tokenIds, SORT_STRING);
        ksort($componentSources, SORT_STRING);
        foreach ($componentSources as $component => $source) {
            if (!is_string($component) || preg_match('/^[a-z][a-z0-9_-]*:[a-z][A-Za-z0-9]*(?:\.[a-z][A-Za-z0-9]*)*(?:--[a-z][A-Za-z0-9]*)?$/D', $component) !== 1) {
                throw new InvalidArgumentException('Token usage sources require alias-qualified component IDs.');
            }
            if (!is_string($source) || strlen($source) > 262_144 || !mb_check_encoding($source, 'UTF-8')) {
                throw new InvalidArgumentException('Token usage sources must be bounded UTF-8 strings.');
            }
            foreach ($tokenIds as $tokenId) {
                $kind = str_starts_with($tokenId, '--') ? 'css-custom-property' : 'dtcg-alias';
                $needle = $kind === 'css-custom-property'
                    ? '/var\(\s*' . preg_quote($tokenId, '/') . '\s*(?:,|\))/i'
                    : '/\{' . preg_quote($tokenId, '/') . '\}/u';
                if (preg_match($needle, $source) !== 1) {
                    continue;
                }
                $evidence[] = new TokenReferenceEvidence(
                    $component,
                    $tokenId,
                    $kind,
                    sprintf('Static source contains an exact %s reference.', $kind),
                );
            }
            if (!$policy->rawValueWarningsEnabled) {
                continue;
            }
            foreach ($policy->rawValueProperties as $property) {
                if (preg_match('/(?:^|[;{])\s*' . preg_quote($property, '/') . '\s*:(?!\s*var\()\s*[^;{}]+;/mi', $source) !== 1) {
                    continue;
                }
                $diagnostics[] = new Diagnostic(
                    'token.raw_value',
                    DiagnosticSeverity::WARNING,
                    'token.raw-values',
                    'Consumer policy detected a raw CSS value.',
                    sprintf('Component %s uses a direct value for %s.', $component, $property),
                    remediation: 'Use an approved token reference or adjust the project policy.',
                );
            }
        }
        usort($evidence, static fn (TokenReferenceEvidence $left, TokenReferenceEvidence $right): int => strcmp($left->tokenId . ':' . $left->component, $right->tokenId . ':' . $right->component));
        usort($diagnostics, static fn (Diagnostic $left, Diagnostic $right): int => strcmp($left->detail ?? '', $right->detail ?? ''));

        return ['evidence' => $evidence, 'diagnostics' => $diagnostics];
    }
}
