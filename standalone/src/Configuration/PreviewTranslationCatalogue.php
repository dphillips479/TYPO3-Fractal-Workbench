<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;

/** Loads the explicit portable XLIFF subset; it never discovers application files. */
final class PreviewTranslationCatalogue
{
    /** @param array<string, mixed> $configuration @return array<string, mixed> */
    public function resolve(string $projectRoot, array $configuration): array
    {
        $files = $configuration['translationFiles'] ?? [];
        if (!is_array($files) || !array_is_list($files) || count($files) > 32) {
            throw new InvalidArgumentException('translationFiles must list at most 32 explicit XLIFF catalogues.');
        }
        $translations = [];
        foreach ($files as $file) {
            $this->validateEntry($file);
            $path = ProjectPath::file($projectRoot, $file['path']);
            $size = filesize($path->absolute());
            if (!is_int($size) || $size > 1_048_576) {
                throw new InvalidArgumentException('XLIFF catalogues must not exceed one MiB.');
            }
            $contents = file_get_contents($path->absolute());
            if (!is_string($contents) || preg_match('/<!DOCTYPE|<!ENTITY/i', $contents)) {
                throw new InvalidArgumentException('XLIFF DTDs and entity declarations are forbidden.');
            }
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            try {
                if (!$document->loadXML($contents, LIBXML_NONET) || $document->doctype !== null || $document->documentElement?->localName !== 'xliff') {
                    throw new InvalidArgumentException('Malformed XLIFF catalogue.');
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $version = $document->documentElement->getAttribute('version');
            if (!in_array($version, ['1.2', '2.0', '2.1'], true)) {
                throw new InvalidArgumentException('Only XLIFF 1.2 and 2.x catalogues are supported.');
            }
            $xpath = new DOMXPath($document);
            $isSource = in_array(self::localeKey($file['language']), ['default', 'en'], true);
            $language = $isSource ? 'default' : $file['language'];
            $this->validateTargetLanguage($document, $xpath, $version, $language);
            $units = $xpath->query('//*[local-name()="' . ($version === '1.2' ? 'trans-unit' : 'unit') . '"]');
            $seen = [];
            foreach ($units as $unit) {
                if (!$unit instanceof DOMElement) continue;
                if ($version === '1.2' && $unit->hasAttribute('restype')) continue;
                if ($version === '1.2' && $unit->parentNode instanceof DOMElement && $unit->parentNode->getAttribute('restype') === 'x-gettext-plurals') {
                    throw new InvalidArgumentException('XLIFF gettext plural groups are not portable; use a plain ICU label for TYPO3 14 or explicit labels for TYPO3 13.');
                }
                $id = $unit->getAttribute('id');
                if ($id === '' || isset($seen[$id])) throw new InvalidArgumentException('XLIFF unit IDs must be nonempty and unique.');
                $seen[$id] = true;
                if ($version === '1.2') {
                    if (!$isSource && $unit->hasAttribute('approved') && $unit->getAttribute('approved') !== 'yes') continue;
                    $context = $unit;
                } else {
                    $segments = $xpath->query('./*[local-name()="segment"]', $unit);
                    if ($segments->length !== 1) {
                        throw new InvalidArgumentException('XLIFF 2 units require exactly one segment; segmented plural units need native TYPO3 translation.');
                    }
                    $context = $segments->item(0);
                    $state = $context->getAttribute('state');
                    if ($state !== '' && !in_array($state, ['initial', 'translated', 'reviewed', 'final'], true)) {
                        throw new InvalidArgumentException('Unknown XLIFF segment approval state.');
                    }
                    if (!$isSource && in_array($state, ['initial', 'translated'], true)) continue;
                }
                $source = $xpath->query('./*[local-name()="source"]', $context);
                if ($source->length !== 1) throw new InvalidArgumentException('Every XLIFF segment requires exactly one source.');
                $selected = $source->item(0);
                if (!$isSource) {
                    $target = $xpath->query('./*[local-name()="target"]', $context);
                    if ($target->length !== 1) {
                        throw new InvalidArgumentException('Approved translated XLIFF units require exactly one target; omit untranslated units to use the source catalogue fallback.');
                    }
                    $selected = $target->item(0);
                }
                $label = $this->text($selected, $context);
                $keys = [$file['reference'] . ':' . $id, $this->domain($file['reference']) . ':' . $id];
                if (isset($file['domain'])) $keys[] = $file['domain'] . ':' . $id;
                if (isset($file['extensionName'])) {
                    $keys[] = $file['extensionName'] . ':' . $id;
                    $keys[] = self::extensionKey($file['extensionName']) . ':' . $id;
                }
                foreach (array_unique($keys) as $key) {
                    if (isset($translations[$language][$key]) && $translations[$language][$key] !== $label) {
                        throw new InvalidArgumentException('Conflicting XLIFF labels in explicit catalogues.');
                    }
                    $translations[$language][$key] = $label;
                }
            }
        }
        foreach ($configuration['translations'] ?? [] as $language => $labels) {
            if (!is_array($labels)) throw new InvalidArgumentException('Explicit translations must map languages to labels.');
            $translations[$language] = [...($translations[$language] ?? []), ...$labels];
        }
        if ($translations !== []) $configuration['translations'] = $translations;
        return $configuration;
    }

    private function validateEntry(mixed $file): void
    {
        if (!is_array($file) || array_diff(array_keys($file), ['path', 'reference', 'extensionName', 'language', 'domain']) !== []
            || !is_string($file['path'] ?? null) || !is_string($file['reference'] ?? null)
            || preg_match('~^LLL:EXT:[a-z0-9_]+/Resources/Private/Language/[A-Za-z0-9_./-]+\.xlf$~D', $file['reference']) !== 1
            || str_contains($file['reference'], '..')
            || !is_string($file['language'] ?? null) || preg_match('/^(?:default|[a-z]{2,3}(?:[-_][A-Za-z0-9]+)*)$/D', $file['language']) !== 1
            || (isset($file['extensionName']) && (!is_string($file['extensionName']) || preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $file['extensionName']) !== 1))
            || (isset($file['domain']) && (!is_string($file['domain']) || preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/D', $file['domain']) !== 1))
        ) {
            throw new InvalidArgumentException('XLIFF entries require path, full LLL:EXT reference and language, plus optional extensionName and lowercase dotted domain.');
        }
    }

    private function validateTargetLanguage(DOMDocument $document, DOMXPath $xpath, string $version, string $language): void
    {
        $nodes = $version === '1.2' ? $xpath->query('/*/*[local-name()="file"]') : [$document->documentElement];
        foreach ($nodes as $node) {
            $targetLanguage = $node->getAttribute($version === '1.2' ? 'target-language' : 'trgLang');
            if ($language === 'default' ? $targetLanguage !== '' : self::localeKey($targetLanguage) !== self::localeKey($language)) {
                throw new InvalidArgumentException('XLIFF source catalogues must omit target-language/trgLang; translated catalogues must declare the configured target language.');
            }
        }
    }

    private function text(DOMElement $element, DOMElement $context): string
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                throw new InvalidArgumentException('Inline XLIFF placeholders/markup are not portable across TYPO3 13/14; use plain text or CDATA with sprintf/ICU placeholders.');
            }
        }
        $label = $element->textContent;
        $space = $element->getAttributeNS('http://www.w3.org/XML/1998/namespace', 'space');
        if ($space === '') $space = $context->getAttributeNS('http://www.w3.org/XML/1998/namespace', 'space');
        if ($space === 'preserve') return $label;
        $normalized = trim((string)preg_replace('/\s+/u', ' ', $label));
        if ($normalized !== $label) {
            throw new InvalidArgumentException('Significant XLIFF whitespace needs xml:space="preserve" for matching TYPO3 13/14 output.');
        }
        return $label;
    }

    private function domain(string $reference): string
    {
        preg_match('~^LLL:EXT:([^/]+)/Resources/Private/Language/(.+)\.xlf$~D', $reference, $parts);
        $segments = explode('/', $parts[2]);
        $last = array_pop($segments);
        $last = (string)preg_replace('/^[a-z]{2}(?:[-_][A-Za-z]{2,3})?\./', '', $last);
        $segments[] = $last === 'locallang' ? 'messages' : (str_starts_with($last, 'locallang_') ? substr($last, 10) : $last);
        return $parts[1] . '.' . implode('.', array_map(self::domainSegment(...), $segments));
    }

    /** Domain words preserve acronym runs; the legacy extension-name API does not. */
    private static function domainSegment(string $segment): string
    {
        $result = '';
        $previous = '';
        foreach (str_split($segment) as $character) {
            if ($character >= 'A' && $character <= 'Z'
                && (($previous >= 'a' && $previous <= 'z') || ($previous >= '0' && $previous <= '9'))
            ) {
                $result .= '_';
            }
            $result .= $character === '-' ? '_' : strtolower($character);
            $previous = $character;
        }
        return $result;
    }

    public static function extensionKey(string $name): string
    {
        return strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    public static function localeKey(string $locale): string
    {
        return strtolower(str_replace('_', '-', $locale));
    }
}
