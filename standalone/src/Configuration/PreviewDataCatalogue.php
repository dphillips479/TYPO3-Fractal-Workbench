<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonException;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;

/** The shared, data-only preview fixture boundary for a project or extension. */
final class PreviewDataCatalogue
{
    public const DEFAULT_PATH = 'Configuration/Fractal/preview.json';
    private const MAX_BYTES = 1_048_576;

    /** @return array<string, mixed> */
    public function load(string $projectRoot, ?string $relativePath = null): array
    {
        $configuration = (new PreviewTranslationCatalogue())->resolve($projectRoot, $this->loadRaw($projectRoot, $relativePath));
        StandaloneViewHelperContext::validateConfiguration($configuration);
        return $configuration;
    }

    /** Load declared data for precedence merging; derive labels only after all layers. @return array<string,mixed> */
    public function loadRaw(string $projectRoot, ?string $relativePath = null): array
    {
        $path = ProjectPath::output($projectRoot, $relativePath ?? self::DEFAULT_PATH);
        $this->assertNoSymlinkSegments($path);
        if (!file_exists($path->absolute())) {
            if ($relativePath === null) return [];
            throw new InvalidArgumentException('The explicitly selected preview data catalogue does not exist; provide a project-relative JSON file.');
        }
        $path = ProjectPath::file($projectRoot, $path->relative);
        $size = filesize($path->absolute());
        if (!is_int($size) || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Preview data catalogues must not exceed one MiB.');
        }
        $json = file_get_contents($path->absolute(), false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($json) || $json === '' || strlen($json) > self::MAX_BYTES || preg_match('//u', $json) !== 1) {
            throw new InvalidArgumentException('Preview data catalogues require bounded, readable UTF-8 JSON.');
        }
        try {
            // Object-mode parsing distinguishes {} from [] at the two required
            // envelope positions. Only associative data is returned to callers.
            $document = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
            $this->assertUniqueKeys($json);
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Malformed JSON preview data catalogue.', 0, $exception);
        }
        if (!$document instanceof \stdClass || !(($document->viewHelpers ?? null) instanceof \stdClass)
            || array_diff(array_keys($data), ['schemaVersion', 'viewHelpers']) !== []
            || count($data) !== 2 || ($data['schemaVersion'] ?? null) !== 1
        ) {
            throw new InvalidArgumentException('Preview data catalogues must be exactly {"schemaVersion":1,"viewHelpers":{...}}.');
        }
        StandaloneViewHelperContext::validateConfiguration($data['viewHelpers']);
        return $data['viewHelpers'];
    }

    private function assertNoSymlinkSegments(ProjectPath $path): void
    {
        $current = $path->projectRoot();
        foreach (explode('/', $path->relative) as $segment) {
            $current .= '/' . $segment;
            if (is_link($current)) {
                throw new InvalidArgumentException('Preview data catalogue paths and their parent directories may not be symlinks.');
            }
        }
    }

    /** Reject duplicate keys, including differently escaped spellings. */
    private function assertUniqueKeys(string $json): void
    {
        $stack = [];
        $length = strlen($json);
        for ($offset = 0; $offset < $length; ++$offset) {
            $character = $json[$offset];
            if ($character === '{' || $character === '[') {
                $stack[] = ['object' => $character === '{', 'keys' => []];
            } elseif ($character === '}' || $character === ']') {
                array_pop($stack);
            } elseif ($character === '"') {
                $start = $offset;
                while (++$offset < $length) {
                    if ($json[$offset] === '\\') ++$offset;
                    elseif ($json[$offset] === '"') break;
                }
                $next = $offset + 1;
                while ($next < $length && str_contains(" \t\r\n", $json[$next])) ++$next;
                $index = array_key_last($stack);
                if ($next < $length && $json[$next] === ':' && $index !== null && $stack[$index]['object']) {
                    $key = json_decode(substr($json, $start, $offset - $start + 1), true, 64, JSON_THROW_ON_ERROR);
                    if (isset($stack[$index]['keys'][$key])) {
                        throw new InvalidArgumentException('Duplicate JSON object keys are forbidden in preview data catalogues.');
                    }
                    $stack[$index]['keys'][$key] = true;
                }
            }
        }
    }
}
