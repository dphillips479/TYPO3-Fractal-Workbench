<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use Throwable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

/** @internal */
final class AnalysisResultFactory
{
    /**
     * @param list<SourceOccurrence> $occurrences parser-accepted nodes in tree order, or lexical nodes in degraded mode
     * @param list<NamespaceDeclaration> $namespaces
     * @param array<string, string|null> $componentAliases
     * @param list<Diagnostic> $diagnostics
     */
    public static function build(
        string $relativeSource,
        string $fidelity,
        string $cacheKey,
        array $occurrences,
        array $namespaces,
        array $componentAliases,
        array $diagnostics = [],
        ?Throwable $cause = null,
    ): ComponentContractAnalysis {
        $aliases = array_keys($componentAliases);
        sort($aliases, SORT_STRING);
        $declaredNamespaces = [];
        $namespaceAliases = [];
        foreach ($namespaces as $namespace) {
            if (isset($namespaceAliases[$namespace->alias])) {
                $diagnostics[] = new Diagnostic(
                    'analysis.duplicate_namespace',
                    DiagnosticSeverity::ERROR,
                    'analysis',
                    sprintf('Fluid namespace "%s" is declared more than once.', $namespace->alias),
                    location: $namespace->location,
                    remediation: 'Keep exactly one declaration for each Fluid namespace alias.',
                );
                continue;
            }
            if (array_key_exists($namespace->alias, $componentAliases)) {
                $diagnostics[] = new Diagnostic(
                    'analysis.alias_collision',
                    DiagnosticSeverity::ERROR,
                    'analysis',
                    sprintf('Fluid namespace "%s" conflicts with a component-library alias.', $namespace->alias),
                    location: $namespace->location,
                    remediation: 'Use distinct aliases for PHP ViewHelpers and component libraries.',
                );
            }
            $namespaceAliases[$namespace->alias] = true;
            $declaredNamespaces[] = $namespace;
        }

        $arguments = [];
        $argumentNames = [];
        $slots = [];
        $slotNames = [];
        $references = [];
        foreach ($occurrences as $occurrence) {
            if ($occurrence->alias === 'f' && strtolower($occurrence->name) === 'argument') {
                $name = $occurrence->arguments['name'] ?? '';
                if ($name === '') {
                    $diagnostics[] = self::invalidDeclaration(
                        'analysis.argument_name_missing',
                        'A Fluid argument declaration has no static name.',
                        $occurrence,
                        'Give every f:argument a non-empty static name.',
                    );
                    continue;
                }
                if (isset($argumentNames[$name])) {
                    $diagnostics[] = self::invalidDeclaration(
                        'analysis.duplicate_argument',
                        sprintf('Fluid argument "%s" is declared more than once.', $name),
                        $occurrence,
                        'Keep exactly one declaration for each component argument.',
                    );
                    continue;
                }
                $argumentNames[$name] = true;
                $arguments[] = new AnalyzedArgument(
                    $name,
                    $occurrence->arguments['type'] ?? null,
                    self::parseBoolean($occurrence->arguments['optional'] ?? null),
                    $occurrence->arguments['default'] ?? null,
                    $occurrence->arguments['description'] ?? null,
                    $occurrence->location,
                );
                continue;
            }
            if ($occurrence->alias === 'f' && strtolower($occurrence->name) === 'slot') {
                $name = $occurrence->arguments['name'] ?? 'default';
                if (isset($slotNames[$name])) {
                    $diagnostics[] = self::invalidDeclaration(
                        'analysis.duplicate_slot',
                        sprintf('Fluid slot "%s" is declared more than once.', $name),
                        $occurrence,
                        'Keep exactly one declaration for each component slot.',
                    );
                    continue;
                }
                $slotNames[$name] = true;
                $slots[] = new AnalyzedSlot($name, $occurrence->location);
                continue;
            }
            if ($occurrence->alias !== 'f' && array_key_exists($occurrence->alias, $componentAliases)) {
                $references[] = new ComponentReference(
                    $occurrence->alias,
                    $occurrence->name,
                    $occurrence->location,
                );
            }
        }

        return new ComponentContractAnalysis(
            $relativeSource,
            $fidelity,
            $cacheKey,
            $aliases,
            $declaredNamespaces,
            $arguments,
            $slots,
            $references,
            $diagnostics,
            $cause,
        );
    }

    private static function invalidDeclaration(
        string $code,
        string $message,
        SourceOccurrence $occurrence,
        string $remediation,
    ): Diagnostic {
        return new Diagnostic(
            $code,
            DiagnosticSeverity::ERROR,
            'analysis',
            $message,
            location: $occurrence->location,
            remediation: $remediation,
        );
    }

    private static function parseBoolean(?string $value): bool
    {
        return $value !== null && in_array(strtolower(trim($value, '{} ')), ['1', 'true', 'yes'], true);
    }

    private function __construct() {}
}
