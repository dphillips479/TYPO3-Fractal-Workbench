<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use Typo3Fractal\Validation\ContractLimits;

final class CssCustomPropertyParser
{
    /** @return list<TokenDefinition> */
    public function parse(string $css, string $sourceId, string $theme = 'default'): array
    {
        if ($css === '' || strlen($css) > ContractLimits::MAX_FILE_BYTES || !mb_check_encoding($css, 'UTF-8')) {
            throw new TokenContractException('token.invalid_source', 'The CSS token source is empty, oversized, or invalid UTF-8.');
        }
        $withoutComments = preg_replace('~/\*.*?\*/~s', '', $css);
        if (!is_string($withoutComments) || substr_count($withoutComments, '{') !== substr_count($withoutComments, '}')) {
            throw new TokenContractException('token.invalid_css', 'The generated CSS token source has unbalanced blocks.');
        }
        preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+);/u', $withoutComments, $matches, PREG_SET_ORDER);
        if ($matches === []) {
            throw new TokenContractException('token.empty_document', 'The generated CSS source contains no custom properties.');
        }
        $tokens = [];
        $seen = [];
        foreach ($matches as $match) {
            $id = $match[1];
            $value = trim($match[2]);
            if ($value === '' || strlen($value) > 4_096 || isset($seen[$id])) {
                throw new TokenContractException('token.invalid_css_property', 'A CSS custom property is empty, duplicated, or oversized.');
            }
            $seen[$id] = true;
            try {
                $tokens[] = new TokenDefinition(
                    $id,
                    'css-custom-properties',
                    $this->inferType($value),
                    $theme,
                    'css',
                    $sourceId,
                    $value,
                );
            } catch (\InvalidArgumentException $exception) {
                throw new TokenContractException('token.invalid_value', 'A CSS custom property has invalid bounded public metadata or value.', $exception);
            }
        }

        return $tokens;
    }

    private function inferType(string $value): ?string
    {
        if (preg_match('/^var\(\s*--[A-Za-z0-9_-]+\s*\)$/iD', $value) === 1) {
            return null;
        }
        if (preg_match('/^(?:#[0-9A-Fa-f]{3,8}|(?:rgb|rgba|hsl|hsla|oklch|oklab)\([^;{}]+\)|[A-Za-z]+)$/D', $value) === 1) {
            return 'color';
        }
        if (preg_match('/^-?(?:\d+|\d*\.\d+)(?:px|rem)$/D', $value) === 1) {
            return 'dimension';
        }
        if (preg_match('/^-?(?:\d+|\d*\.\d+)(?:ms|s)$/D', $value) === 1) {
            return 'duration';
        }
        if (is_numeric($value)) {
            return 'number';
        }

        return 'custom-property';
    }
}
