<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

/** Inert transport for a final page. No authored markup is parsed in the backend DOM. */
final readonly class NativeContentReference
{
    /** @return array<string, mixed> */
    public function prepare(string $html): array
    {
        if (strlen($html) > 8 * 1024 * 1024) {
            throw new \RuntimeException('native-content.document-too-large');
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $resources = [];
        $styles = [];
        $removed = 0;
        $elements = iterator_to_array($document->getElementsByTagName('*'));
        if (count($elements) > 30000) {
            throw new \RuntimeException('native-content.document-too-complex');
        }
        foreach ($elements as $element) {
            if (!$element instanceof \DOMElement || $element->parentNode === null) {
                continue;
            }
            $ancestor = $element;
            while ($ancestor->parentNode !== null) {
                $ancestor = $ancestor->parentNode;
            }
            if ($ancestor !== $document) {
                continue;
            }
            $tag = strtolower($element->tagName);
            if ($tag === 'svg') {
                // Treat inline vectors as images. The bounded browser loader
                // sanitizes the SVG before embedding it as a data resource.
                $image = $document->createElement('img');
                foreach ($element->attributes as $attribute) {
                    $image->setAttribute($attribute->name, $attribute->value);
                }
                $image->setAttribute('src', 'data:image/svg+xml;base64,' . base64_encode($document->saveHTML($element)));
                $element->parentNode->replaceChild($image, $element);
                $element = $image;
                $tag = 'img';
            }
            // No foreign-content parsing differences, custom elements, executable
            // documents, navigation, preload, refresh or declarative shadow DOM.
            if (!in_array($tag, explode(' ', 'html head body title style link div span p a article aside main header footer nav section h1 h2 h3 h4 h5 h6 ul ol li dl dt dd figure figcaption picture img video audio source track table thead tbody tfoot tr th td caption colgroup col pre code blockquote q cite abbr time address b strong em i u s small sub sup mark br hr wbr details summary label input textarea select option button form fieldset legend noscript'), true)) {
                $element->parentNode->removeChild($element);
                ++$removed;
                continue;
            }
            if ($tag === 'link') {
                if (strtolower($element->getAttribute('rel')) === 'stylesheet' && $element->hasAttribute('href')) {
                    $style = $document->createElement('style');
                    $style->setAttribute('data-fractal-reference-style', (string)count($styles));
                    $styles[] = ['url' => $element->getAttribute('href'), 'media' => $element->getAttribute('media')];
                    $element->parentNode->replaceChild($style, $element);
                } else {
                    $element->parentNode->removeChild($element);
                    ++$removed;
                }
                continue;
            }
            $attributes = [];
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $attributes[] = [strtolower($attribute->name), $attribute->value];
                $element->removeAttributeNode($attribute);
            }
            foreach ($attributes as [$name, $value]) {
                if ($name === 'style') {
                    $key = 'fractal-reference-inline-' . count($styles);
                    $element->setAttribute('data-fractal-reference-inline', $key);
                    $styles[] = ['inline' => $value, 'selector' => '[data-fractal-reference-inline="' . $key . '"]'];
                } elseif (($name === 'src' && in_array($tag, ['img', 'video', 'audio', 'source', 'track'], true))
                    || ($name === 'poster' && $tag === 'video') || ($name === 'srcset' && in_array($tag, ['img', 'source'], true))
                ) {
                    $key = count($resources);
                    $resources[] = ['attribute' => $name, 'value' => $value, 'tag' => $tag,
                        'image' => $tag === 'img' || ($tag === 'source' && strtolower($element->parentNode->nodeName ?? '') === 'picture') || $name === 'poster'];
                    $element->setAttribute('data-fractal-reference-' . $name, (string)$key);
                } elseif (in_array($name, explode(' ', 'id class lang dir title alt width height sizes media type controls loop muted preload colspan rowspan scope datetime open role hidden name value placeholder checked selected multiple rows cols for'), true)
                    || preg_match('/^(aria-[a-z-]+|data-(?!fractal-reference-)[a-z0-9_-]+)$/D', $name)
                ) {
                    $element->setAttribute($name, $value);
                }
            }
            if ($tag === 'style') {
                $index = count($styles);
                $styles[] = ['css' => $element->textContent];
                $element->textContent = '';
                $element->setAttribute('data-fractal-reference-style', (string)$index);
            }
            if (in_array($tag, ['input', 'textarea', 'select', 'button', 'fieldset'], true)) {
                $element->setAttribute('disabled', 'disabled');
            }
        }
        // Transport body/head separately so the inert HTML template parser does
        // not silently discard their attributes (often essential for site CSS).
        $head = $document->getElementsByTagName('head')->item(0);
        $body = $document->getElementsByTagName('body')->item(0);
        $inner = static function (?\DOMElement $element) use ($document): string {
            $output = '';
            foreach ($element->childNodes ?? [] as $child) {
                $output .= $document->saveHTML($child);
            }
            return $output;
        };
        $attributes = static function (?\DOMElement $element): array {
            $result = [];
            foreach ($element->attributes ?? [] as $attribute) {
                $result[$attribute->name] = $attribute->value;
            }
            return $result;
        };
        return ['head' => $inner($head), 'body' => $inner($body),
            'htmlAttributes' => $attributes($document->documentElement), 'bodyAttributes' => $attributes($body),
            'resources' => $resources, 'styles' => $styles, 'removedElements' => $removed,
            'mode' => 'static-final-page', 'interactive' => false];
    }
}
