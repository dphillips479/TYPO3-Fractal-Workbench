<?php

declare(strict_types=1);

namespace Typo3Fractal\Documentation\Localized;

use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final readonly class LocalizedDocumentationResolver
{
    public function resolve(ComponentDefinition $component, string $requestedLocale): LocalizedDocumentation
    {
        $requested = $this->locale($requestedLocale);
        $base = preg_replace('/(?:\.fluid)?\.html$/D', '', $component->templatePath);
        if (!is_string($base)) {
            throw new \InvalidArgumentException('Component template path is invalid.');
        }
        $metadataPath = $base . '.documentation.json';
        if (!is_file($metadataPath)) {
            $fallback = $requested !== 'en';

            return new LocalizedDocumentation(
                $requested,
                'en',
                $component->documentation !== null ? ['en'] : [],
                $component->documentation,
                $component->relativeDocumentationPath,
                $fallback,
                $fallback && $component->documentation !== null ? [$this->fallbackDiagnostic($requested, 'en')] : [],
            );
        }
        $metadata = json_decode((string)file_get_contents($metadataPath), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($metadata) || array_is_list($metadata) || ($metadata['schemaVersion'] ?? null) !== 1
            || array_diff(array_keys($metadata), ['schemaVersion', 'defaultLocale', 'locales', 'fallbacks']) !== []
            || !is_array($metadata['locales'] ?? null) || array_is_list($metadata['locales'])
            || !is_array($metadata['fallbacks'] ?? []) || array_is_list($metadata['fallbacks'] ?? [])
        ) {
            throw new \InvalidArgumentException('Localized documentation metadata is invalid.');
        }
        $default = $this->locale($metadata['defaultLocale'] ?? null);
        $files = [];
        foreach ($metadata['locales'] as $locale => $filename) {
            $locale = $this->locale($locale);
            if (!is_string($filename) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.md$/D', $filename) !== 1) {
                throw new \InvalidArgumentException('Localized documentation filenames must be local Markdown basenames.');
            }
            $path = dirname($component->templatePath) . DIRECTORY_SEPARATOR . $filename;
            if (!is_file($path) || is_link($path)) {
                throw new \InvalidArgumentException('A declared localized documentation file is unavailable.');
            }
            $files[$locale] = $path;
        }
        if (!isset($files[$default])) {
            throw new \InvalidArgumentException('The localized documentation default locale must be available.');
        }
        $fallbacks = [];
        foreach ($metadata['fallbacks'] ?? [] as $locale => $chain) {
            $locale = $this->locale($locale);
            if (!is_array($chain) || !array_is_list($chain)) {
                throw new \InvalidArgumentException('Documentation fallback rules must be locale lists.');
            }
            $fallbacks[$locale] = array_map($this->locale(...), $chain);
        }
        $language = explode('-', $requested, 2)[0];
        $candidates = array_values(array_unique([$requested, $language, ...($fallbacks[$requested] ?? []), $default]));
        $effective = $default;
        foreach ($candidates as $candidate) {
            if (isset($files[$candidate])) {
                $effective = $candidate;
                break;
            }
        }
        $content = (string)file_get_contents($files[$effective]);
        if (trim($content) === '') {
            throw new \InvalidArgumentException('Localized documentation files must not be empty.');
        }
        $relative = dirname($component->relativeTemplatePath) . '/' . basename($files[$effective]);
        $relative = ltrim(str_replace('\\', '/', $relative), './');
        $available = array_keys($files);
        sort($available, SORT_STRING);
        $fallback = $effective !== $requested;

        return new LocalizedDocumentation(
            $requested,
            $effective,
            $available,
            $content,
            $relative,
            $fallback,
            $fallback ? [$this->fallbackDiagnostic($requested, $effective)] : [],
        );
    }

    private function locale(mixed $locale): string
    {
        if (!is_string($locale) || preg_match('/^[a-z]{2,3}(?:-[A-Z][A-Za-z0-9]{1,7})?$/D', $locale) !== 1) {
            throw new \InvalidArgumentException('Documentation locales use normalized language or language-region tags.');
        }

        return $locale;
    }

    private function fallbackDiagnostic(string $requested, string $effective): Diagnostic
    {
        return new Diagnostic(
            'documentation.locale_fallback',
            DiagnosticSeverity::INFO,
            'documentation',
            sprintf('Documentation locale "%s" fell back to "%s".', $requested, $effective),
            detail: 'Rendering continues with explicitly declared fallback guidance.',
        );
    }
}
