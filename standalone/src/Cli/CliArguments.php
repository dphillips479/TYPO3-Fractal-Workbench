<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

final class CliArguments
{
    /** @var array<string, bool|string|list<string>> */
    private array $values = [];

    /**
     * @param list<string> $arguments
     * @param array<string, 'flag'|'value'|'repeat'> $specification
     */
    public function __construct(array $arguments, array $specification)
    {
        for ($index = 0; $index < count($arguments); ++$index) {
            $argument = $arguments[$index];
            if (!str_starts_with($argument, '--')) {
                throw new UnifiedCliException('Unexpected positional argument.');
            }
            if (str_contains($argument, '=')) {
                [$name, $inlineValue] = explode('=', $argument, 2);
            } else {
                $name = $argument;
                $inlineValue = null;
            }
            $type = $specification[$name] ?? null;
            if ($type === null) {
                throw new UnifiedCliException(sprintf('Unknown option "%s".', $name));
            }
            if ($type === 'flag') {
                if ($inlineValue !== null) {
                    throw new UnifiedCliException(sprintf('Flag "%s" does not accept a value.', $name));
                }
                if (isset($this->values[$name])) {
                    throw new UnifiedCliException(sprintf('Option "%s" may be provided only once.', $name));
                }
                $this->values[$name] = true;
                continue;
            }
            $value = $inlineValue;
            if ($value === null) {
                $value = $arguments[$index + 1] ?? null;
                if (!is_string($value) || str_starts_with($value, '--')) {
                    throw new UnifiedCliException(sprintf('Option "%s" requires a value.', $name));
                }
                ++$index;
            }
            if ($value === '' || strlen($value) > 4096 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new UnifiedCliException(sprintf('Option "%s" has an invalid value.', $name));
            }
            if ($type === 'repeat') {
                $current = $this->values[$name] ?? [];
                if (!is_array($current) || count($current) >= 64) {
                    throw new UnifiedCliException(sprintf('Option "%s" is repeated too many times.', $name));
                }
                $current[] = $value;
                $this->values[$name] = $current;
                continue;
            }
            if (isset($this->values[$name])) {
                throw new UnifiedCliException(sprintf('Option "%s" may be provided only once.', $name));
            }
            $this->values[$name] = $value;
        }
    }

    public function flag(string $name): bool
    {
        return ($this->values[$name] ?? false) === true;
    }

    public function value(string $name, ?string $default = null): ?string
    {
        $value = $this->values[$name] ?? $default;

        return is_string($value) ? $value : $default;
    }

    /** @return list<string> */
    public function repeated(string $name): array
    {
        $value = $this->values[$name] ?? [];

        return is_array($value) ? $value : [];
    }

    public function provided(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }
}
