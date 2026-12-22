<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use InvalidArgumentException;

/** Escapes variables normally; literal or explicitly raw HTML retains its tags. */
final class CropViewHelper extends AbstractValueViewHelper
{
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('maxCharacters', 'int', 'Character limit; negative values retain the end.', true);
        $this->registerArgument('append', 'string', 'Truncation suffix or prefix.', false, '&hellip;');
        $this->registerArgument('respectWordBoundaries', 'bool', 'Avoid cutting a word.', false, true);
        $this->registerArgument('respectHtml', 'bool', 'Preserve HTML tags and entities.', false, true);
    }

    public function getContentArgumentName(): ?string
    {
        return null;
    }

    public function render(): string
    {
        $value = (string)$this->renderChildren();
        if (strlen($value) > 1_048_576 || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('Standalone cropping requires UTF-8 input of at most one MiB.');
        }
        if (!$this->arguments['respectHtml']) return $this->plainText($value);
        $nodes = preg_split('/(<!--[\s\S]*?-->|<(?:script|noscript|template|canvas)\b[^>]*>[\s\S]*?<\/(?:script|noscript|template|canvas)\s*>|<(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*?>)/i', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $limit = (int)$this->arguments['maxCharacters'];
        $negative = $limit < 0;
        $remaining = abs($limit);
        $order = $negative ? array_reverse(array_keys($nodes)) : array_keys($nodes);
        $retained = [];
        $previousText = false;
        foreach ($order as $index) {
            $node = $nodes[$index];
            if ($index % 2 === 1) {
                $retained[$index] = $node;
                continue;
            }
            preg_match_all('/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]+);|./isu', $node, $matches);
            $characters = $matches[0];
            if (count($characters) <= $remaining) {
                $retained[$index] = $node;
                $remaining -= count($characters);
                $previousText = $previousText || $node !== '';
                continue;
            }
            $slice = $negative ? array_slice($characters, -$remaining - 1) : array_slice($characters, 0, $remaining + 1);
            $spaces = array_keys($slice, ' ', true);
            if ($this->arguments['respectWordBoundaries'] && ($previousText || $spaces !== [])) {
                $slice = $spaces === [] ? [] : ($negative
                    ? array_slice($slice, $spaces[0] + 1)
                    : array_slice($slice, 0, $spaces[array_key_last($spaces)]));
            } else {
                $slice = $negative ? array_slice($slice, 1) : array_slice($slice, 0, -1);
            }
            $retained[$index] = $negative
                ? trim((string)$this->arguments['append']) . implode('', $slice)
                : implode('', $slice) . trim((string)$this->arguments['append']);
            ksort($retained);
            $output = implode('', $retained);
            return $negative ? $this->openingTagsAt($nodes, $index) . $output : $output . $this->closingTagsAt($nodes, $index);
        }
        return $value;
    }

    private function plainText(string $value): string
    {
        $limit = (int)$this->arguments['maxCharacters'];
        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if ($limit === 0 || count($characters) <= abs($limit)) return $value;
        $slice = array_slice($characters, $limit < 0 ? $limit : 0, abs($limit));
        if ($this->arguments['respectWordBoundaries']) {
            $spaces = array_keys($slice, ' ', true);
            $boundary = $limit > 0 ? ($spaces === [] ? 0 : $spaces[array_key_last($spaces)]) : ($spaces[0] ?? 0);
            if ($boundary > 0) $slice = $limit > 0 ? array_slice($slice, 0, $boundary) : array_slice($slice, $boundary);
        }
        $text = implode('', $slice);
        return $limit > 0 ? $text . $this->arguments['append'] : $this->arguments['append'] . $text;
    }

    /** @param list<string> $nodes @return list<array{name:string,tag:string}> */
    private function stackAt(array $nodes, int $index): array
    {
        $stack = [];
        for ($position = 1; $position < $index; $position += 2) {
            $tag = $nodes[$position];
            if (preg_match('/^<\/([a-z][a-z0-9:-]*)\s*>$/i', $tag, $match)) {
                $indices = array_keys(array_column($stack, 'name'), strtolower($match[1]), true);
                if ($indices !== []) $stack = array_slice($stack, 0, $indices[array_key_last($indices)]);
            } elseif (preg_match('/^<([a-z][a-z0-9:-]*)(?:\s|>)/i', $tag, $match)
                && !preg_match('/^<(?:script|noscript|template|canvas)\b/i', $tag)
                && !str_ends_with($tag, '/>')
                && !in_array(strtolower($match[1]), ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'], true)
            ) {
                $stack[] = ['name' => strtolower($match[1]), 'tag' => $tag];
            }
        }
        return $stack;
    }

    /** @param list<string> $nodes */
    private function openingTagsAt(array $nodes, int $index): string
    {
        return implode('', array_column($this->stackAt($nodes, $index), 'tag'));
    }

    /** @param list<string> $nodes */
    private function closingTagsAt(array $nodes, int $index): string
    {
        return implode('', array_map(static fn (array $tag): string => '</' . $tag['name'] . '>', array_reverse($this->stackAt($nodes, $index))));
    }
}
