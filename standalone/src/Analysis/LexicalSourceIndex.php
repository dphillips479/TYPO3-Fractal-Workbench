<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use Typo3Fractal\Diagnostic\DiagnosticLocation;

/**
 * Bounded source correlation only. Parser nodes remain the authority for all
 * declarations and references returned by the full-fidelity analyzer.
 *
 * @internal
 */
final class LexicalSourceIndex
{
    /** @var array<string, list<SourceOccurrence>> */
    private array $byIdentity = [];

    /** @var array<string, int> */
    private array $cursor = [];

    /** @var list<NamespaceDeclaration> */
    private array $namespaces = [];

    /** @var array<string, true> */
    private array $tagAliases = [];

    /** @var list<SourceOccurrence> */
    private array $occurrences = [];

    public function __construct(private readonly string $source, private readonly string $relativeSource)
    {
        $occurrences = [...$this->xmlOccurrences(), ...$this->inlineOccurrences()];
        usort($occurrences, static fn (SourceOccurrence $left, SourceOccurrence $right): int => $left->offset <=> $right->offset);
        $this->occurrences = $occurrences;
        foreach ($occurrences as $occurrence) {
            $this->byIdentity[$occurrence->identity()][] = $occurrence;
            $this->tagAliases[$occurrence->alias] = true;
        }
        $this->namespaces = $this->namespaceDeclarations();
    }

    /** @return list<SourceOccurrence> */
    public function occurrences(): array
    {
        return $this->occurrences;
    }

    public function next(string $identity): ?SourceOccurrence
    {
        $index = $this->cursor[$identity] ?? 0;
        $occurrence = $this->byIdentity[$identity][$index] ?? null;
        if ($occurrence instanceof SourceOccurrence) {
            $this->cursor[$identity] = $index + 1;
        }

        return $occurrence;
    }

    /** @return list<NamespaceDeclaration> */
    public function namespaces(): array
    {
        return $this->namespaces;
    }

    /** @return list<string> */
    public function unresolvedAliases(array $configuredAliases): array
    {
        $known = array_fill_keys(['f', ...$configuredAliases], true);
        foreach ($this->namespaces as $namespace) {
            $known[$namespace->alias] = true;
        }
        $unknown = array_values(array_diff(array_keys($this->tagAliases), array_keys($known)));
        sort($unknown, SORT_STRING);

        return $unknown;
    }

    /** @return list<SourceOccurrence> */
    private function xmlOccurrences(): array
    {
        preg_match_all(
            '~(?<!\\\\)<(?!/)([a-z][a-z0-9]*):([a-zA-Z][a-zA-Z0-9_.-]*)(?=[\s/>])~',
            $this->source,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );
        $occurrences = [];
        foreach ($matches as $match) {
            $offset = $match[0][1];
            $end = $this->findTagEnd($offset);
            if ($end === null) {
                continue;
            }
            $tag = substr($this->source, $offset, $end - $offset + 1);
            $occurrences[] = new SourceOccurrence(
                strtolower($match[1][0]),
                $match[2][0],
                $this->xmlAttributes($tag),
                $offset,
                $this->location($offset),
            );
        }

        return $occurrences;
    }

    /** @return list<SourceOccurrence> */
    private function inlineOccurrences(): array
    {
        preg_match_all(
            '~(?<!\\\\)\{([a-z][a-z0-9]*):([a-zA-Z][a-zA-Z0-9_.-]*)\s*\((.*?)\)\}~s',
            $this->source,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );
        $occurrences = [];
        foreach ($matches as $match) {
            $offset = $match[0][1];
            $occurrences[] = new SourceOccurrence(
                strtolower($match[1][0]),
                $match[2][0],
                $this->inlineArguments($match[3][0]),
                $offset,
                $this->location($offset),
            );
        }

        return $occurrences;
    }

    /** @return list<NamespaceDeclaration> */
    private function namespaceDeclarations(): array
    {
        $declarations = [];
        preg_match_all(
            '~(?<!\\\\)\{namespace\s+([a-z][a-z0-9]*)\s*=\s*([A-Z][A-Za-z0-9]*(?:\\\\[A-Z][A-Za-z0-9]*)*)\s*\}~',
            $this->source,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );
        foreach ($matches as $match) {
            $declarations[] = new NamespaceDeclaration(
                $match[1][0],
                $match[2][0],
                $this->location($match[0][1]),
            );
        }

        preg_match_all(
            '~xmlns:([a-z][a-z0-9]*)\s*=\s*(["\'])http://typo3\.org/ns/([A-Za-z0-9/]+)\2~',
            $this->source,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );
        foreach ($matches as $match) {
            $declarations[] = new NamespaceDeclaration(
                $match[1][0],
                str_replace('/', '\\', $match[3][0]),
                $this->location($match[0][1]),
            );
        }
        usort(
            $declarations,
            static fn (NamespaceDeclaration $left, NamespaceDeclaration $right): int =>
                ($left->location->line <=> $right->location->line)
                ?: ($left->location->column <=> $right->location->column),
        );

        return $declarations;
    }

    private function findTagEnd(int $offset): ?int
    {
        $quote = null;
        $length = strlen($this->source);
        for ($index = $offset; $index < $length; ++$index) {
            $character = $this->source[$index];
            if ($quote !== null) {
                if ($character === $quote && ($index === 0 || $this->source[$index - 1] !== '\\')) {
                    $quote = null;
                }
                continue;
            }
            if ($character === '"' || $character === "'") {
                $quote = $character;
                continue;
            }
            if ($character === '>') {
                return $index;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    private function xmlAttributes(string $tag): array
    {
        preg_match_all(
            <<<'REGEX'
~([a-zA-Z_:][a-zA-Z0-9_:.-]*)\s*=\s*(["'])((?:\\.|(?!\2).)*)\2~s
REGEX,
            $tag,
            $matches,
            PREG_SET_ORDER,
        );
        $attributes = [];
        foreach ($matches as $match) {
            $attributes[$match[1]] = $match[1] === 'default'
                ? str_replace('\\\\', '\\', str_replace('\\' . $match[2], $match[2], $match[3]))
                : html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5);
        }

        return $attributes;
    }

    /** @return array<string, string> */
    private function inlineArguments(string $source): array
    {
        preg_match_all(
            '~([a-zA-Z_][a-zA-Z0-9_]*)\s*:\s*(?:\'((?:\\\\.|[^\'])*)\'|"((?:\\\\.|[^"])*)"|([^,\s)]+))~s',
            $source,
            $matches,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
        );
        $arguments = [];
        foreach ($matches as $match) {
            $value = $match[2] ?? $match[3] ?? $match[4] ?? '';
            $arguments[$match[1]] = stripcslashes($value);
        }

        return $arguments;
    }

    private function location(int $offset): DiagnosticLocation
    {
        $before = substr($this->source, 0, $offset);
        $line = substr_count($before, "\n") + 1;
        $lastNewline = strrpos($before, "\n");
        $column = $lastNewline === false ? $offset + 1 : $offset - $lastNewline;

        return new DiagnosticLocation($this->relativeSource, $line, $column);
    }
}
