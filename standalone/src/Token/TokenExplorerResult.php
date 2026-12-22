<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;

final readonly class TokenExplorerResult implements JsonSerializable
{
    /** @var list<ResolvedToken> */
    private array $tokens;

    /** @var list<TokenReferenceEvidence> */
    private array $evidence;

    /** @var list<Diagnostic> */
    private array $diagnostics;

    /**
     * @param list<ResolvedToken> $tokens
     * @param list<TokenReferenceEvidence> $evidence
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(array $tokens, array $evidence = [], array $diagnostics = [])
    {
        if ($tokens === []) {
            throw new InvalidArgumentException('Token explorer results require resolved tokens.');
        }
        foreach ($tokens as $token) {
            if (!$token instanceof ResolvedToken) {
                throw new InvalidArgumentException('Token explorer results accept only resolved tokens.');
            }
        }
        foreach ($evidence as $item) {
            if (!$item instanceof TokenReferenceEvidence) {
                throw new InvalidArgumentException('Token explorer results accept only token evidence.');
            }
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Token explorer results accept only shared diagnostics.');
            }
        }
        usort($tokens, static fn (ResolvedToken $left, ResolvedToken $right): int => strcmp($left->definition->key(), $right->definition->key()));
        $this->tokens = array_values($tokens);
        $this->evidence = array_values($evidence);
        $this->diagnostics = array_values($diagnostics);
    }

    /** @return list<ResolvedToken> */
    public function tokens(): array { return $this->tokens; }

    /** @return list<TokenReferenceEvidence> */
    public function evidence(): array { return $this->evidence; }

    /** @return list<Diagnostic> */
    public function diagnostics(): array { return $this->diagnostics; }

    /** @return list<string> */
    public function themes(): array
    {
        $themes = array_values(array_unique(array_map(static fn (ResolvedToken $token): string => $token->definition->theme, $this->tokens)));
        sort($themes, SORT_STRING);
        return $themes;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'exhaustiveUsage' => false,
            'themes' => $this->themes(),
            'tokens' => array_map(static fn (ResolvedToken $token): array => $token->toArray(), $this->tokens),
            'evidence' => array_map(static fn (TokenReferenceEvidence $item): array => $item->toArray(), $this->evidence),
            'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array { return $this->toArray(); }
}
