<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonException;

final class ConfigurationSnapshotParser
{
    private const MAX_BYTES = 1_048_576;

    public function parseFile(string $projectRoot, string $relativePath): FractalConfigurationSnapshot
    {
        $path = ProjectPath::file($projectRoot, $relativePath);
        $size = filesize($path->absolute());
        if (!is_int($size) || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Configuration snapshot exceeds the one MiB limit.');
        }
        $json = file_get_contents($path->absolute());
        if (!is_string($json)) {
            throw new InvalidArgumentException('Configuration snapshot could not be read.');
        }

        return $this->parse($json);
    }

    public function parse(string $json): FractalConfigurationSnapshot
    {
        if ($json === '' || strlen($json) > self::MAX_BYTES || !mb_check_encoding($json, 'UTF-8')) {
            throw new InvalidArgumentException('Configuration snapshot must be bounded UTF-8 JSON.');
        }
        try {
            $this->assertNoDuplicateObjectKeys($json);
            $document = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Configuration snapshot is malformed JSON.', 0, $exception);
        }
        if (!is_array($document) || array_is_list($document)) {
            throw new InvalidArgumentException('Configuration snapshot must be an object.');
        }
        $expected = [
            'capabilityRequirements', 'configuration', 'kind', 'schemaVersion',
            'settingsFingerprint', 'sourceSite', 'unavailableCapabilities',
        ];
        $actual = array_keys($document);
        sort($actual, SORT_STRING);
        sort($expected, SORT_STRING);
        if ($actual !== $expected) {
            throw new InvalidArgumentException('Configuration snapshot has missing or unknown fields.');
        }
        if ($document['schemaVersion'] !== FractalConfigurationSnapshot::SCHEMA_VERSION
            || $document['kind'] !== FractalConfigurationSnapshot::KIND
        ) {
            throw new InvalidArgumentException('Configuration snapshot schema or kind is unsupported.');
        }
        if (!is_string($document['sourceSite']) || !is_string($document['settingsFingerprint'])
            || !is_array($document['configuration'])
            || !is_array($document['capabilityRequirements'])
            || !is_array($document['unavailableCapabilities'])
        ) {
            throw new InvalidArgumentException('Configuration snapshot field types are invalid.');
        }

        return new FractalConfigurationSnapshot(
            $document['sourceSite'],
            $document['settingsFingerprint'],
            $document['configuration'],
            $document['capabilityRequirements'],
            $document['unavailableCapabilities'],
        );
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
                throw new JsonException('Configuration snapshot object keys must be unique.');
            }
            $stack[$stackIndex]['keys'][$key] = true;
        }
    }
}
