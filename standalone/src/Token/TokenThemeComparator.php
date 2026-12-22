<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;

final class TokenThemeComparator
{
    /** @return list<array{id: string, left: mixed, right: mixed, status: string}> */
    public function compare(TokenExplorerResult $result, string $leftTheme, string $rightTheme): array
    {
        if ($leftTheme === $rightTheme || !in_array($leftTheme, $result->themes(), true) || !in_array($rightTheme, $result->themes(), true)) {
            throw new InvalidArgumentException('Theme comparison requires two distinct available themes.');
        }
        $left = [];
        $right = [];
        foreach ($result->tokens() as $token) {
            if ($token->definition->theme === $leftTheme) {
                $left[$token->definition->id] = $token->resolvedValue;
            }
            if ($token->definition->theme === $rightTheme) {
                $right[$token->definition->id] = $token->resolvedValue;
            }
        }
        $ids = array_values(array_unique([...array_keys($left), ...array_keys($right)]));
        sort($ids, SORT_STRING);
        $comparison = [];
        foreach ($ids as $id) {
            $hasLeft = array_key_exists($id, $left);
            $hasRight = array_key_exists($id, $right);
            $same = $hasLeft && $hasRight
                && json_encode($left[$id], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    === json_encode($right[$id], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $status = !$hasLeft ? 'missing-left' : (!$hasRight ? 'missing-right' : ($same ? 'same' : 'changed'));
            $comparison[] = ['id' => $id, 'left' => $left[$id] ?? null, 'right' => $right[$id] ?? null, 'status' => $status];
        }
        return $comparison;
    }
}
