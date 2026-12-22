<?php

declare(strict_types=1);

namespace Typo3Fractal\Documentation;

use InvalidArgumentException;
use Typo3Fractal\Documentation\ExtensionReadmeDocument;

final readonly class ExtensionReadmeBrowser
{
    /** @var list<string> */
    private const ALLOWED_SIBLING_PACKAGES = [
        'dphillips/typo3-fractal',
        'dphillips/typo3-fractal-typo3',
    ];

    public function __construct(
        private string $extensionRoot,
        private int $maxBytes = 65536,
    ) {
        if ($this->maxBytes < 1) {
            throw new InvalidArgumentException('The README byte limit must be greater than zero.');
        }
    }

    /**
     * @return list<ExtensionReadmeDocument>
     */
    public function documents(): array
    {
        $extensionRoot = realpath($this->extensionRoot);
        if (!is_string($extensionRoot) || !is_dir($extensionRoot)) {
            return [];
        }

        $roots = [$extensionRoot => true];
        $parent = dirname($extensionRoot);
        $entries = scandir($parent);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                    continue;
                }
                $candidate = realpath($parent . DIRECTORY_SEPARATOR . $entry);
                if (is_string($candidate)
                    && $candidate !== $extensionRoot
                    && is_dir($candidate)
                    && $this->isAllowedSiblingPackage($candidate)
                ) {
                    $roots[$candidate] = true;
                }
            }
        }

        $documents = [];
        foreach (array_keys($roots) as $root) {
            $readmePath = $this->confinedFile($root, 'README.md');
            if ($readmePath === null || !is_readable($readmePath)) {
                continue;
            }

            $contents = file_get_contents($readmePath);
            if (!is_string($contents)) {
                continue;
            }

            $truncated = strlen($contents) > $this->maxBytes;
            if ($truncated) {
                $contents = substr($contents, 0, $this->maxBytes);
            }

            $extensionKey = basename($root);
            $documents[] = new ExtensionReadmeDocument(
                extensionKey: $extensionKey,
                title: $this->titleFromReadme($contents, $extensionKey),
                relativePath: $extensionKey . '/README.md',
                contents: $contents,
                truncated: $truncated,
            );
        }

        usort(
            $documents,
            static fn (ExtensionReadmeDocument $left, ExtensionReadmeDocument $right): int => $left->extensionKey <=> $right->extensionKey,
        );

        return $documents;
    }

    private function isAllowedSiblingPackage(string $root): bool
    {
        $manifestPath = $this->confinedFile($root, 'composer.json');
        if ($manifestPath === null || !is_readable($manifestPath)) {
            return false;
        }
        $size = filesize($manifestPath);
        if (!is_int($size) || $size > 65536) {
            return false;
        }
        $contents = file_get_contents($manifestPath);
        if (!is_string($contents)) {
            return false;
        }
        try {
            $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        $name = is_array($manifest) ? ($manifest['name'] ?? null) : null;

        return is_string($name) && in_array($name, self::ALLOWED_SIBLING_PACKAGES, true);
    }

    private function confinedFile(string $root, string $name): ?string
    {
        $path = realpath($root . DIRECTORY_SEPARATOR . $name);
        if (!is_string($path)
            || ($path !== $root && !str_starts_with($path, $root . DIRECTORY_SEPARATOR))
            || !is_file($path)
        ) {
            return null;
        }

        return $path;
    }

    private function titleFromReadme(string $contents, string $fallback): string
    {
        if (preg_match('/^#\s+(.+)$/m', $contents, $matches) === 1) {
            return trim($matches[1]);
        }

        return $fallback;
    }
}
