<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use DOMDocument;
use DOMElement;
use DOMNode;
use InvalidArgumentException;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** Small, explicit rich-text preview policy. No TypoScript parseFunc is executed. */
final class HtmlViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;
    protected $escapeChildren = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('parseFuncTSPath', 'string', 'Only the default rich-text preview policy is supported.', false, 'lib.parseFunc_RTE');
        $this->registerArgument('data', 'array', 'TYPO3 content processing is unavailable.', false, []);
        $this->registerArgument('current', 'mixed', 'TYPO3 content processing is unavailable.');
        $this->registerArgument('currentValueKey', 'string', 'TYPO3 content processing is unavailable.');
        $this->registerArgument('table', 'string', 'TYPO3 content processing is unavailable.');
    }

    public function render(): string
    {
        if (!in_array($this->arguments['parseFuncTSPath'], ['', 'lib.parseFunc_RTE'], true)
            || $this->arguments['data'] !== [] || $this->arguments['current'] !== null
            || $this->arguments['currentValueKey'] !== null || $this->arguments['table'] !== null
        ) {
            throw new InvalidArgumentException('Standalone format.html sanitizes rich text; custom TypoScript parseFunc/data processing requires TYPO3.');
        }
        $html = (string)$this->renderChildren();
        if ($html === '') return '';
        if (strlen($html) > 1_048_576) throw new InvalidArgumentException('Rich-text preview exceeds one MiB.');
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $body = $document->getElementsByTagName('body')->item(0);
        return $body === null ? '' : $this->children($body);
    }

    private function children(DOMNode $node): string
    {
        $result = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $result .= htmlspecialchars($child->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($child instanceof DOMElement) {
                $name = strtolower($child->tagName);
                if (in_array($name, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'form', 'input', 'button', 'textarea', 'select'], true)) continue;
                $content = $this->children($child);
                if (!in_array($name, ['p', 'br', 'hr', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'small', 'mark', 'abbr', 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'pre', 'code', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption'], true)) {
                    $result .= $content;
                    continue;
                }
                $attributes = '';
                foreach ($child->attributes as $attribute) {
                    $key = strtolower($attribute->name);
                    $value = $attribute->value;
                    if ($key === 'href' && $name === 'a') {
                        $urls = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->urls;
                        if (str_starts_with($value, 't3://')) {
                            $value = $urls->typolink($value)['url'];
                        } else {
                            try {
                                $value = $urls->safeUrl($value);
                            } catch (InvalidArgumentException) {
                                continue;
                            }
                        }
                    } elseif (!in_array($key, ['class', 'title', 'lang', 'dir', 'colspan', 'rowspan', 'scope', 'start', 'type'], true)) {
                        continue;
                    }
                    $attributes .= ' ' . $key . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
                }
                $result .= '<' . $name . $attributes . '>' . $content . (in_array($name, ['br', 'hr'], true) ? '' : '</' . $name . '>');
            }
        }
        return $result;
    }
}
