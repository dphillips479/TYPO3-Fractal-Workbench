<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers;

use InvalidArgumentException;
use Typo3Fractal\Configuration\PreviewTranslationCatalogue;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

final class TranslateViewHelper extends AbstractViewHelper
{
    protected $escapeChildren = false;

    public function initializeArguments(): void
    {
        foreach (['key', 'id', 'extensionName', 'domain', 'default', 'languageKey'] as $name) {
            $this->registerArgument($name, 'string', 'Translation ' . $name . '.');
        }
        $this->registerArgument('arguments', 'array', 'Positional sprintf values or named ICU values (TYPO3 14).', false, []);
    }

    public function render(): string
    {
        $configuration = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->configuration;
        $key = $this->arguments['id'] ?? $this->arguments['key'] ?? '';
        if ($key === '') throw new InvalidArgumentException('Translation requires a nonempty key or id.');
        $domain = $this->arguments['domain'] ?? '';
        $extension = $this->arguments['extensionName'] ?? '';
        $lookups = [$key];
        if (!str_starts_with($key, 'LLL:EXT:')) {
            if ($domain !== '') {
                $lookups = [$domain . ':' . $key];
            } elseif ($extension !== '') {
                $extensionKey = PreviewTranslationCatalogue::extensionKey($extension);
                $lookups = [$extension . ':' . $key, $extensionKey . ':' . $key, $extensionKey . '.messages:' . $key];
            } elseif (str_starts_with($key, 'LLL:')) {
                $lookups = [$key, substr($key, 4)];
            }
        }
        $language = $this->arguments['languageKey'];
        if ($language === null || $language === '') $language = $configuration['locale'] ?? 'default';
        $labels = $configuration['translations'] ?? [];
        $translation = null;
        foreach ($this->languageFallbacks($language) as $fallback) {
            // Keep spelling aliases request-local; maps from existing configurations
            // may use either de-AT or de_AT and mixed-case region subtags.
            foreach ($labels as $configuredLanguage => $catalogue) {
                if (PreviewTranslationCatalogue::localeKey((string)$configuredLanguage) !== $fallback) continue;
                foreach ($lookups as $lookup) {
                    if (array_key_exists($lookup, $catalogue)) {
                        $translation = $catalogue[$lookup];
                        break 3;
                    }
                }
            }
        }
        $translation ??= $this->arguments['default'] ?? $this->renderChildren() ?? '';
        if ($this->arguments['arguments'] === [] || $translation === '') return (string)$translation;
        $arguments = $this->arguments['arguments'];
        if (array_is_list($arguments)) {
            return vsprintf((string)$translation, $arguments);
        }
        if (!class_exists(\MessageFormatter::class)) {
            throw new InvalidArgumentException('Named translation arguments require ext-intl and ICU MessageFormatter; use positional sprintf arguments for a TYPO3 13-compatible template.');
        }
        $locale = $language === 'default' ? 'en_US' : str_replace('-', '_', $language);
        $formatted = \MessageFormatter::formatMessage($locale, (string)$translation, $arguments);
        // Core 14 keeps the label intact when an ICU pattern cannot be formatted.
        return $formatted === false ? (string)$translation : $formatted;
    }

    /** @return list<string> */
    private function languageFallbacks(string $language): array
    {
        $language = PreviewTranslationCatalogue::localeKey($language);
        if ($language === 'default') return ['default', 'en'];
        $fallbacks = [];
        do {
            $fallbacks[] = $language;
            $separator = strrpos($language, '-');
            $language = $separator === false ? '' : substr($language, 0, $separator);
        } while ($language !== '');
        return array_values(array_unique([...$fallbacks, 'default', 'en']));
    }
}
