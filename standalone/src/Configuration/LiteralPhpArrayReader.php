<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use ParseError;

/** Reads return-array configuration as data; no PHP source is ever executed. */
final class LiteralPhpArrayReader
{
    private const MAX_BYTES = 1_048_576;
    private const MAX_DEPTH = 20;
    private const MAX_NODES = 5000;

    /** @var list<array{int, string, int}|string> */
    private array $tokens = [];
    private int $position = 0;
    private int $nodes = 0;

    /** @return array<array-key, mixed> */
    public function parse(string $source): array
    {
        if ($source === '' || strlen($source) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Literal PHP metadata must contain at most one MiB.');
        }
        try {
            $tokens = token_get_all($source, TOKEN_PARSE);
        } catch (ParseError $exception) {
            throw new InvalidArgumentException('Literal PHP metadata contains invalid PHP syntax.', 0, $exception);
        }
        $this->tokens = array_values(array_filter($tokens, static function (array|string $token): bool {
            return !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        }));
        $this->position = 0;
        $this->nodes = 0;
        $this->expect(T_OPEN_TAG);
        if ($this->is(T_DECLARE)) {
            $this->take();
            $this->expect('(');
            $name = $this->take();
            if (!is_array($name) || $name[0] !== T_STRING || $name[1] !== 'strict_types') {
                $this->fail();
            }
            $this->expect('=');
            $value = $this->take();
            if (!is_array($value) || $value[0] !== T_LNUMBER || !in_array($value[1], ['0', '1'], true)) {
                $this->fail();
            }
            $this->expect(')');
            $this->expect(';');
        }
        $this->expect(T_RETURN);
        $result = $this->value(0);
        if (!is_array($result)) $this->fail();
        $this->expect(';');
        if ($this->is(T_CLOSE_TAG)) {
            $this->take();
            // A closing PHP tag may be followed only by whitespace, never output or more code.
            if ($this->is(T_INLINE_HTML)) {
                $trailing = $this->take();
                if (trim($trailing[1]) !== '') $this->fail();
            }
        }
        if ($this->position !== count($this->tokens)) $this->fail();
        return $result;
    }

    private function value(int $depth): mixed
    {
        if (++$this->nodes > self::MAX_NODES || $depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Literal PHP metadata exceeds 20 levels or 5000 literal nodes.');
        }
        if ($this->is('[') || $this->is(T_ARRAY)) {
            $short = $this->is('[');
            $this->take();
            if (!$short) $this->expect('(');
            $close = $short ? ']' : ')';
            $result = [];
            while (!$this->is($close)) {
                $first = $this->value($depth + 1);
                if ($this->is(T_DOUBLE_ARROW)) {
                    $this->take();
                    if (!is_int($first) && !is_string($first)) $this->fail();
                    if (array_key_exists($first, $result)) {
                        throw new InvalidArgumentException('Literal PHP metadata array keys must be unique.');
                    }
                    $result[$first] = $this->value($depth + 1);
                } else {
                    $result[] = $first;
                }
                if ($this->is($close)) break;
                $this->expect(',');
            }
            $this->expect($close);
            return $result;
        }
        $token = $this->take();
        if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
            return $this->string($token[1]);
        }
        $sign = 1;
        $signed = $token === '-' || $token === '+';
        if ($signed) {
            $sign = $token === '-' ? -1 : 1;
            $token = $this->take();
        }
        if (is_array($token) && in_array($token[0], [T_LNUMBER, T_DNUMBER], true)) {
            $raw = str_replace('_', '', $token[1]);
            $number = match (true) {
                preg_match('/^0x/i', $raw) === 1 => hexdec(substr($raw, 2)),
                preg_match('/^0b/i', $raw) === 1 => bindec(substr($raw, 2)),
                preg_match('/^0o/i', $raw) === 1 => octdec(substr($raw, 2)),
                $token[0] === T_LNUMBER && strlen($raw) > 1 && $raw[0] === '0' => octdec($raw),
                $token[0] === T_LNUMBER => (int)$raw,
                default => (float)$raw,
            };
            $number *= $sign;
            if (!is_finite((float)$number)) $this->fail();
            return $number;
        }
        if (!$signed && is_array($token) && $token[0] === T_STRING) {
            return match (strtolower($token[1])) {
                'true' => true, 'false' => false, 'null' => null,
                default => $this->fail(),
            };
        }
        $this->fail();
    }

    private function string(string $literal): string
    {
        $offset = in_array($literal[0], ['b', 'B'], true) ? 1 : 0;
        $quote = $literal[$offset];
        $value = substr($literal, $offset + 1, -1);
        if ($quote === "'") {
            return preg_replace_callback('/\\\\([\\\\\'])/', static fn (array $match): string => $match[1], $value);
        }
        return preg_replace_callback('/\\\\(?:[nrtvef\\\\$\"]|[0-7]{1,3}|x[0-9a-fA-F]{1,2}|u\{[0-9a-fA-F]+\})/', function (array $match): string {
            $escape = substr($match[0], 1);
            $simple = ['n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f", '\\' => '\\', '$' => '$', '"' => '"'];
            if (isset($simple[$escape])) return $simple[$escape];
            if ($escape[0] === 'x') return chr(hexdec(substr($escape, 1)));
            if ($escape[0] !== 'u') return chr(octdec($escape) & 255);
            $codepoint = hexdec(substr($escape, 2, -1));
            if ($codepoint > 0x10FFFF || ($codepoint >= 0xD800 && $codepoint <= 0xDFFF)) $this->fail();
            return match (true) {
                $codepoint <= 0x7F => chr($codepoint),
                $codepoint <= 0x7FF => chr(0xC0 | ($codepoint >> 6)) . chr(0x80 | ($codepoint & 0x3F)),
                $codepoint <= 0xFFFF => chr(0xE0 | ($codepoint >> 12)) . chr(0x80 | (($codepoint >> 6) & 0x3F)) . chr(0x80 | ($codepoint & 0x3F)),
                default => chr(0xF0 | ($codepoint >> 18)) . chr(0x80 | (($codepoint >> 12) & 0x3F)) . chr(0x80 | (($codepoint >> 6) & 0x3F)) . chr(0x80 | ($codepoint & 0x3F)),
            };
        }, $value);
    }

    private function is(int|string $expected): bool
    {
        $token = $this->tokens[$this->position] ?? null;
        return is_int($expected) ? is_array($token) && $token[0] === $expected : $token === $expected;
    }

    private function expect(int|string $expected): void
    {
        if (!$this->is($expected)) $this->fail();
        ++$this->position;
    }

    private function take(): array|string
    {
        if (!isset($this->tokens[$this->position])) $this->fail();
        return $this->tokens[$this->position++];
    }

    private function fail(): never
    {
        throw new InvalidArgumentException('Only a literal PHP return array, comments and optional declare(strict_types=...) are supported; provide explicit fractal.yaml configuration for dynamic metadata.');
    }
}
