<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final class TokenResolver
{
    /**
     * @param array<string, string> $componentSources
     */
    public function resolve(
        TokenCatalog $catalog,
        array $componentSources = [],
        ?TokenAnalysisPolicy $policy = null,
    ): TokenExplorerResult {
        $index = [];
        foreach ($catalog->tokens() as $token) {
            $index[$token->key()] = $token;
        }
        $resolved = [];
        foreach ($catalog->tokens() as $token) {
            $outcome = $this->resolveToken($token, $index, []);
            $resolved[] = new ResolvedToken(
                $token,
                $outcome['value'],
                $outcome['type'],
                $outcome['status'],
                $outcome['chain'],
                $outcome['diagnostics'],
            );
        }
        $analysis = (new TokenUsageAnalyzer())->analyze($catalog, $componentSources, $policy);
        $diagnostics = [...$analysis['diagnostics']];
        foreach ($resolved as $token) {
            array_push($diagnostics, ...$token->diagnostics);
        }
        usort($diagnostics, static fn (Diagnostic $left, Diagnostic $right): int => strcmp($left->scope . ':' . $left->code . ':' . ($left->detail ?? ''), $right->scope . ':' . $right->code . ':' . ($right->detail ?? '')));

        return new TokenExplorerResult($resolved, $analysis['evidence'], $diagnostics);
    }

    /**
     * @param array<string, TokenDefinition> $index
     * @param list<string> $stack
     * @return array{value: mixed, type: ?string, status: string, chain: list<string>, diagnostics: list<Diagnostic>}
     */
    private function resolveToken(TokenDefinition $token, array $index, array $stack): array
    {
        $reference = $this->reference($token->value);
        if ($reference === null) {
            return ['value' => $token->value, 'type' => $token->type, 'status' => 'resolved', 'chain' => [], 'diagnostics' => []];
        }
        $currentKey = $token->key();
        if (in_array($currentKey, $stack, true)) {
            return $this->failure(
                $token,
                'cycle',
                'token.alias_cycle',
                'A design-token alias cycle prevents resolution.',
                [...array_map(static fn (string $key): string => substr($key, strpos($key, ':') + 1), $stack), $token->id],
            );
        }
        $target = $index[$token->theme . ':' . $reference] ?? $index['default:' . $reference] ?? null;
        if (!$target instanceof TokenDefinition) {
            return $this->failure(
                $token,
                'missing',
                'token.missing_alias',
                'A design-token alias target is unavailable.',
                [$reference],
            );
        }
        $targetOutcome = $this->resolveToken($target, $index, [...$stack, $currentKey]);
        $chain = [$target->id, ...$targetOutcome['chain']];
        if ($targetOutcome['status'] !== 'resolved') {
            return [
                'value' => null,
                'type' => $token->type ?? $targetOutcome['type'],
                'status' => $targetOutcome['status'],
                'chain' => $chain,
                'diagnostics' => $targetOutcome['diagnostics'],
            ];
        }
        $resolvedType = $token->type ?? $targetOutcome['type'];
        if ($token->type !== null && $targetOutcome['type'] !== null && $token->type !== $targetOutcome['type']) {
            return $this->failure(
                $token,
                'missing',
                'token.alias_type_mismatch',
                'A design-token alias conflicts with its target type.',
                $chain,
            );
        }

        return [
            'value' => $targetOutcome['value'],
            'type' => $resolvedType,
            'status' => 'resolved',
            'chain' => $chain,
            'diagnostics' => [],
        ];
    }

    private function reference(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        if (preg_match('/^\{([^{}]+)\}$/uD', trim($value), $match) === 1) {
            return $match[1];
        }
        if (preg_match('/^var\(\s*(--[A-Za-z0-9_-]+)\s*\)$/iD', trim($value), $match) === 1) {
            return $match[1];
        }
        return null;
    }

    /**
     * @param list<string> $chain
     * @return array{value: null, type: ?string, status: string, chain: list<string>, diagnostics: list<Diagnostic>}
     */
    private function failure(TokenDefinition $token, string $status, string $code, string $message, array $chain): array
    {
        return [
            'value' => null,
            'type' => $token->type,
            'status' => $status,
            'chain' => $chain,
            'diagnostics' => [new Diagnostic(
                $code,
                DiagnosticSeverity::ERROR,
                'token.' . $token->sourceKind,
                $message,
                sprintf('Token %s in theme %s could not be resolved.', $token->id, $token->theme),
                remediation: 'Correct the local alias graph or remove the optional token source.',
            )],
        ];
    }
}
