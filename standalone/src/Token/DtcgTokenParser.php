<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use JsonException;
use Typo3Fractal\Validation\ContractLimits;

final class DtcgTokenParser
{
    /** @return list<TokenDefinition> */
    public function parse(string $json, string $sourceId, string $theme = 'default'): array
    {
        if ($json === '' || strlen($json) > ContractLimits::MAX_FILE_BYTES || !mb_check_encoding($json, 'UTF-8')) {
            throw new TokenContractException('token.invalid_source', 'The DTCG token source is empty, oversized, or invalid UTF-8.');
        }
        try {
            $this->assertNoDuplicateObjectKeys($json);
            $document = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new TokenContractException('token.invalid_json', 'The DTCG token source is not valid bounded JSON.', $exception);
        }
        if (!is_array($document) || array_is_list($document) || $document === []) {
            throw new TokenContractException('token.invalid_document', 'The DTCG token document must be a non-empty object.');
        }

        $tokens = [];
        $this->walk($document, [], null, $sourceId, $theme, $tokens, 0, true);
        if ($tokens === []) {
            throw new TokenContractException('token.empty_document', 'The DTCG token document contains no tokens.');
        }
        if (count($tokens) > 5_000) {
            throw new TokenContractException('token.limit_exceeded', 'The DTCG token document exceeds the token limit.');
        }

        return $tokens;
    }

    /**
     * @param array<string, mixed> $node
     * @param list<string> $path
     * @param list<TokenDefinition> $tokens
     */
    private function walk(
        array $node,
        array $path,
        ?string $inheritedType,
        string $sourceId,
        string $theme,
        array &$tokens,
        int $depth,
        bool $root = false,
    ): void {
        if ($depth > 24) {
            throw new TokenContractException('token.limit_exceeded', 'The DTCG token document exceeds the group-depth limit.');
        }
        if (isset($node['$extends'])) {
            throw new TokenContractException('token.unsupported_extension', 'DTCG group extension is not available in token explorer v1.');
        }
        $type = $this->type($node['$type'] ?? $inheritedType);
        $this->validateMetadata($node, $root);
        $allowedProperties = ['$description', '$type', '$deprecated', '$extensions'];
        if ($root) {
            $allowedProperties[] = '$schema';
        }

        foreach ($node as $name => $child) {
            if (str_starts_with((string)$name, '$')) {
                if ($name === '$root') {
                    if (!is_array($child) || array_is_list($child) || !array_key_exists('$value', $child)) {
                        throw new TokenContractException('token.invalid_root', 'DTCG $root must contain a token object.');
                    }
                    $this->appendToken($child, [...$path, '$root'], $type, $sourceId, $theme, $tokens);
                    continue;
                }
                if (!in_array($name, $allowedProperties, true)) {
                    throw new TokenContractException('token.unknown_property', 'The DTCG token document contains an unsupported reserved property.');
                }
                continue;
            }
            if (!is_array($child) || array_is_list($child)) {
                throw new TokenContractException('token.invalid_member', 'Every DTCG group member must be a token or nested group object.');
            }
            if ((string)$name === '' || str_contains((string)$name, '.') || str_contains((string)$name, '{') || str_contains((string)$name, '}') || preg_match('/[\x00-\x1F\x7F]/u', (string)$name) === 1) {
                throw new TokenContractException('token.invalid_name', 'A DTCG token or group name violates the format naming rules.');
            }
            $childPath = [...$path, (string)$name];
            if (array_key_exists('$value', $child)) {
                foreach ($child as $childName => $_) {
                    if (!str_starts_with((string)$childName, '$')) {
                        throw new TokenContractException('token.ambiguous_member', 'A DTCG object cannot be both a token and a group.');
                    }
                }
                $this->appendToken($child, $childPath, $type, $sourceId, $theme, $tokens);
                continue;
            }
            $this->walk($child, $childPath, $type, $sourceId, $theme, $tokens, $depth + 1);
        }
    }

    /**
     * @param array<string, mixed> $node
     * @param list<string> $path
     * @param list<TokenDefinition> $tokens
     */
    private function appendToken(
        array $node,
        array $path,
        ?string $inheritedType,
        string $sourceId,
        string $theme,
        array &$tokens,
    ): void {
        foreach (array_keys($node) as $property) {
            if (!in_array($property, ['$value', '$type', '$description', '$deprecated', '$extensions'], true)) {
                throw new TokenContractException('token.unknown_property', 'A DTCG token contains an unsupported property.');
            }
        }
        $this->validateMetadata($node, false);
        $id = implode('.', $path);
        try {
            TokenDefinition::assertTokenId($id);
        } catch (\InvalidArgumentException $exception) {
            throw new TokenContractException('token.invalid_name', 'A DTCG token or group name violates the format naming rules.', $exception);
        }
        $value = $node['$value'];
        $type = $this->type($node['$type'] ?? $inheritedType);
        $alias = is_string($value) && preg_match('/^\{[^{}]+\}$/uD', $value) === 1;
        if ($type === null && !$alias) {
            throw new TokenContractException('token.missing_type', 'A non-alias DTCG token has no explicit or inherited type.');
        }
        $this->validateValue($type, $value, $alias);

        try {
            $tokens[] = new TokenDefinition(
                $id,
                implode('.', array_slice($path, 0, -1)),
                $type,
                $theme,
                'dtcg',
                $sourceId,
                $value,
                isset($node['$description']) && is_string($node['$description']) ? $node['$description'] : null,
            );
        } catch (\InvalidArgumentException $exception) {
            throw new TokenContractException('token.invalid_value', 'A DTCG token has invalid bounded public metadata or value.', $exception);
        }
    }

    private function type(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !in_array($value, array_diff(TokenDefinition::TYPES, ['custom-property']), true)) {
            throw new TokenContractException('token.invalid_type', 'A DTCG token type is unsupported or invalid.');
        }
        return $value;
    }

    private function validateValue(?string $type, mixed $value, bool $alias): void
    {
        if ($alias || $type === null) {
            return;
        }
        $valid = match ($type) {
            'number' => is_int($value) || is_float($value),
            'fontFamily' => is_string($value) || (is_array($value) && array_is_list($value) && $value !== [] && count(array_filter($value, 'is_string')) === count($value)),
            'fontWeight' => (is_int($value) || is_float($value)) && $value >= 1 && $value <= 1000 || is_string($value),
            'dimension' => $this->unitObject($value, ['px', 'rem']),
            'duration' => $this->unitObject($value, ['ms', 's']),
            'color' => is_array($value) && !array_is_list($value) && is_string($value['colorSpace'] ?? null) && is_array($value['components'] ?? null),
            default => is_array($value) || is_string($value),
        };
        if (!$valid) {
            throw new TokenContractException('token.invalid_typed_value', 'A DTCG token value does not match its declared type.');
        }
    }

    /** @param list<string> $units */
    private function unitObject(mixed $value, array $units): bool
    {
        return is_array($value)
            && !array_is_list($value)
            && (is_int($value['value'] ?? null) || is_float($value['value'] ?? null))
            && in_array($value['unit'] ?? null, $units, true);
    }

    /** @param array<string, mixed> $node */
    private function validateMetadata(array $node, bool $root): void
    {
        if (array_key_exists('$description', $node) && !is_string($node['$description'])) {
            throw new TokenContractException('token.invalid_metadata', 'DTCG descriptions must be strings.');
        }
        if (array_key_exists('$deprecated', $node) && !is_bool($node['$deprecated']) && !is_string($node['$deprecated'])) {
            throw new TokenContractException('token.invalid_metadata', 'DTCG deprecated metadata must be boolean or text.');
        }
        if (array_key_exists('$extensions', $node) && (!is_array($node['$extensions']) || array_is_list($node['$extensions']))) {
            throw new TokenContractException('token.invalid_metadata', 'DTCG extension metadata must be an object.');
        }
        if ($root && array_key_exists('$schema', $node) && !is_string($node['$schema'])) {
            throw new TokenContractException('token.invalid_metadata', 'The DTCG schema reference must be text.');
        }
    }

    /** @throws JsonException */
    private function assertNoDuplicateObjectKeys(string $json): void
    {
        /** @var list<array{type: string, keys: array<string, true>}> $stack */
        $stack = [];
        $length = strlen($json);
        for ($offset = 0; $offset < $length; ++$offset) {
            $character = $json[$offset];
            if ($character === '{' || $character === '[') {
                $stack[] = ['type' => $character === '{' ? 'object' : 'array', 'keys' => []];
                continue;
            }
            if ($character === '}' || $character === ']') {
                array_pop($stack);
                continue;
            }
            if ($character !== '"') {
                continue;
            }
            $start = $offset;
            while (++$offset < $length) {
                if ($json[$offset] === '\\') {
                    ++$offset;
                    continue;
                }
                if ($json[$offset] === '"') {
                    break;
                }
            }
            $next = $offset + 1;
            while ($next < $length && in_array($json[$next], [" ", "\t", "\r", "\n"], true)) {
                ++$next;
            }
            $stackIndex = array_key_last($stack);
            if ($next >= $length || $json[$next] !== ':' || $stackIndex === null || $stack[$stackIndex]['type'] !== 'object') {
                continue;
            }
            $key = json_decode(substr($json, $start, $offset - $start + 1), true, 2, JSON_THROW_ON_ERROR);
            if (!is_string($key) || isset($stack[$stackIndex]['keys'][$key])) {
                throw new JsonException('DTCG object keys must be unique.');
            }
            $stack[$stackIndex]['keys'][$key] = true;
        }
    }
}
