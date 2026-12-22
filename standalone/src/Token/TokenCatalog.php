<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;
use JsonSerializable;

final readonly class TokenCatalog implements JsonSerializable
{
    /** @var list<TokenDefinition> */
    private array $tokens;

    /** @param list<TokenDefinition> $tokens */
    public function __construct(array $tokens)
    {
        if ($tokens === [] || count($tokens) > 5_000) {
            throw new InvalidArgumentException('Token catalogs require between 1 and 5000 tokens.');
        }
        $keys = [];
        foreach ($tokens as $token) {
            if (!$token instanceof TokenDefinition || isset($keys[$token->key()])) {
                throw new InvalidArgumentException('Token catalogs require unique typed theme/token entries.');
            }
            $keys[$token->key()] = true;
        }
        usort($tokens, static fn (TokenDefinition $left, TokenDefinition $right): int => strcmp($left->key(), $right->key()));
        $this->tokens = array_values($tokens);
    }

    /** @return list<TokenDefinition> */
    public function tokens(): array
    {
        return $this->tokens;
    }

    /** @return list<string> */
    public function themes(): array
    {
        $themes = array_values(array_unique(array_map(static fn (TokenDefinition $token): string => $token->theme, $this->tokens)));
        sort($themes, SORT_STRING);
        return $themes;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'themes' => $this->themes(),
            'tokens' => array_map(static fn (TokenDefinition $token): array => $token->toArray(), $this->tokens),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
