<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;

final class DateViewHelper extends AbstractValueViewHelper
{
    protected $escapeChildren = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('date', 'mixed', 'DateTimeInterface, timestamp or date string.');
        $this->registerArgument('format', 'string', 'PHP or strftime date format.', false, '');
        $this->registerArgument('base', 'mixed', 'Base date for relative expressions.');
        $this->registerArgument('pattern', 'string', 'ICU pattern or predefined formatting style.');
        $this->registerArgument('locale', 'string', 'ICU locale.');
        $this->registerArgument('timezone', 'string', 'Optional explicit timezone (TYPO3 14).');
    }

    public function getContentArgumentName(): string
    {
        return 'date';
    }

    public function render(): string
    {
        $value = $this->renderChildren();
        if ($value === null) return '';
        $configuration = $this->renderingContext->hasAttribute(StandaloneViewHelperContext::class)
            ? $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->configuration
            : [];
        try {
            $environmentZone = new DateTimeZone($configuration['timeZone'] ?? 'UTC');
            $reference = $configuration['referenceTime'] ?? time();
            $date = $this->date($value, $environmentZone, $this->arguments['base'] ?? $reference, $reference);
            $zoneName = ($this->arguments['timezone'] ?? '') ?: null;
            if ($zoneName !== null) $date = $date->setTimezone(new DateTimeZone($zoneName));
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Unable to format the supplied standalone date or timezone.', 0, $exception);
        }
        $locale = ($this->arguments['locale'] ?? '') ?: ($configuration['locale'] ?? 'en-US');
        $formatter = new PortableDateFormatter($locale, $environmentZone);
        if ($this->arguments['pattern'] !== null) {
            return $formatter->pattern($date, $this->arguments['pattern']);
        }
        $format = ($this->arguments['format'] ?? '') ?: ($configuration['dateFormat'] ?? 'Y-m-d');
        return str_contains($format, '%') ? $formatter->strftime($date, $format) : $date->format($format);
    }

    private function date(mixed $value, DateTimeZone $timezone, mixed $base, int $reference): DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) return DateTimeImmutable::createFromInterface($value);
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException('Dates must be date objects, timestamps or strings.');
        }
        $value = trim((string)$value);
        if (strlen($value) > 4096) throw new InvalidArgumentException('Date expressions are limited to 4096 bytes.');
        if ($value === '') return (new DateTimeImmutable('@' . $reference))->setTimezone($timezone);
        if (preg_match('/^[+-]?\d+$/D', $value)) return (new DateTimeImmutable('@' . $value))->setTimezone($timezone);
        $baseDate = $base instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($base)->setTimezone($timezone)
            : $this->baseDate($base, $timezone);
        // DateTime::modify and strtotime use the same relative-date grammar. Keeping
        // an explicit date object avoids modifying process-wide timezone settings.
        if (date_parse($value)['error_count'] > 0) throw new InvalidArgumentException('The date expression is invalid.');
        $parsed = (date_parse($value)['zone_type'] ?? 0) !== 0
            ? new DateTimeImmutable($value, $timezone)
            : $baseDate->modify($value);
        if ($parsed === false) throw new InvalidArgumentException('The date expression is invalid.');
        return $parsed->setTimezone($timezone);
    }

    private function baseDate(mixed $base, DateTimeZone $timezone): DateTimeImmutable
    {
        if (!is_string($base) && !is_int($base) && !is_float($base)) throw new InvalidArgumentException('Invalid base date.');
        $base = trim((string)$base);
        return preg_match('/^[+-]?\d+$/D', $base)
            ? (new DateTimeImmutable('@' . $base))->setTimezone($timezone)
            : (new DateTimeImmutable($base, $timezone))->setTimezone($timezone);
    }
}
