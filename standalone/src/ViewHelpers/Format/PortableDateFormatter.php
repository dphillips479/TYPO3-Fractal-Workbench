<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use InvalidArgumentException;
use RuntimeException;

/** Original implementation of public ICU and strftime formatting conventions. */
final readonly class PortableDateFormatter
{
    public function __construct(private string $locale, private DateTimeZone $timezone) {}

    public function pattern(DateTimeInterface $date, string $pattern): string
    {
        if (!class_exists(IntlDateFormatter::class)) throw new RuntimeException('Localized date formatting requires the PHP intl extension.');
        if ($pattern === '') $pattern = 'FULL';
        $name = strtoupper($pattern);
        $styles = ['FULL' => IntlDateFormatter::FULL, 'LONG' => IntlDateFormatter::LONG, 'MEDIUM' => IntlDateFormatter::MEDIUM, 'SHORT' => IntlDateFormatter::SHORT];
        $dateStyle = $timeStyle = IntlDateFormatter::NONE;
        foreach ($styles as $style => $value) {
            if (in_array($name, [$style, $style . 'DATE', $style . 'TIME'], true)) {
                $dateStyle = str_ends_with($name, 'TIME') ? IntlDateFormatter::NONE : $value;
                $timeStyle = str_ends_with($name, 'DATE') ? IntlDateFormatter::NONE : $value;
                $pattern = null;
                break;
            }
        }
        if ($pattern !== null && preg_match('/^-?\d+$/D', $pattern)) {
            $dateStyle = $timeStyle = (int)$pattern;
            $pattern = null;
        }
        $formatter = new IntlDateFormatter($this->locale === 'C' ? 'en-US' : $this->locale, $dateStyle, $timeStyle, $this->timezone, IntlDateFormatter::GREGORIAN, $pattern);
        $result = $formatter->format($date);
        if ($result === false) throw new InvalidArgumentException('Unable to format the supplied ICU date pattern.');
        return $result;
    }

    public function strftime(DateTimeInterface $input, string $format): string
    {
        $date = DateTimeImmutable::createFromInterface($input);
        $local = new self($this->locale, $date->getTimezone());
        return preg_replace_callback('/%([EO]?)(.)/s', function (array $match) use ($date, $local): string {
            $token = $match[2];
            $php = ['C' => null, 'd' => 'd', 'F' => 'Y-m-d', 'G' => 'o', 'H' => 'H', 'I' => 'h', 'm' => 'm', 'M' => 'i', 'r' => 'h:i:s A', 'R' => 'H:i', 's' => 'U', 'S' => 's', 'T' => 'H:i:s', 'u' => 'N', 'V' => 'W', 'w' => 'w', 'y' => 'y', 'Y' => 'Y', 'z' => 'O', 'Z' => null];
            if (isset($php[$token])) return $date->format($php[$token]);
            return match ($token) {
                '%' => '%', 'n' => "\n", 't' => "\t",
                'a' => $local->pattern($date, 'EEE'), 'A' => $local->pattern($date, 'EEEE'),
                'b', 'h' => $local->pattern($date, 'MMM'), 'B' => $local->pattern($date, 'MMMM'),
                'c' => $local->styles($date, IntlDateFormatter::LONG, IntlDateFormatter::SHORT), 'x' => $local->pattern($date, 'SHORTDATE'), 'X' => $local->pattern($date, 'MEDIUMTIME'),
                'p' => $local->pattern($date, 'a'), 'P' => strtolower($local->pattern($date, 'a')),
                'Z' => $date->format('T'),
                'g' => substr($date->format('o'), -2),
                'C' => (string)intdiv((int)$date->format('Y'), 100),
                'D' => $date->format('m/d/Y'),
                'e' => str_pad($date->format('j'), 2, ' ', STR_PAD_LEFT),
                'k' => str_pad($date->format('G'), 2, ' ', STR_PAD_LEFT),
                'l' => str_pad($date->format('g'), 2, ' ', STR_PAD_LEFT),
                'j' => str_pad((string)((int)$date->format('z') + 1), 3, '0', STR_PAD_LEFT),
                'U' => $this->week($date, false), 'W' => $this->week($date, true),
                default => throw new InvalidArgumentException('Unsupported strftime date directive: %' . $token),
            };
        }, $format);
    }

    private function styles(DateTimeInterface $date, int $dateStyle, int $timeStyle): string
    {
        if (!class_exists(IntlDateFormatter::class)) throw new RuntimeException('Localized date formatting requires the PHP intl extension.');
        $formatter = new IntlDateFormatter($this->locale === 'C' ? 'en-US' : $this->locale, $dateStyle, $timeStyle, $this->timezone);
        return $formatter->format($date) ?: '';
    }

    private function week(DateTimeInterface $date, bool $monday): string
    {
        $day = (int)$date->format('z');
        $weekday = $monday ? (int)$date->format('N') - 1 : (int)$date->format('w');
        return str_pad((string)intdiv($day + 7 - $weekday, 7), 2, '0', STR_PAD_LEFT);
    }
}
