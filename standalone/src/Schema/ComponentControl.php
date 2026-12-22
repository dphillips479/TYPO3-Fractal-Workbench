<?php

declare(strict_types=1);

namespace Typo3Fractal\Schema;

use InvalidArgumentException;
use Typo3Fractal\Control\ControlDefinition;

final readonly class ComponentControl
{
    public const SOURCE_ARGUMENT = 'argument';
    public const SOURCE_SLOT = 'slot';

    public function __construct(
        public string $name,
        public string $source,
        public string $valueType,
        public string $controlType,
        public bool $required,
        public mixed $defaultValue = null,
        public ?string $description = null,
        public ?ControlDefinition $definition = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Control names must not be empty.');
        }
        if (!in_array($source, [self::SOURCE_ARGUMENT, self::SOURCE_SLOT], true)) {
            throw new InvalidArgumentException(sprintf('Unsupported control source "%s".', $source));
        }
        if (trim($valueType) === '') {
            throw new InvalidArgumentException('Control value types must not be empty.');
        }
        if (trim($controlType) === '') {
            throw new InvalidArgumentException('Control types must not be empty.');
        }
    }

    /**
     * @return array{
     *     name: string,
     *     source: string,
     *     type: array{name: string, required: bool},
     *     defaultValue: mixed,
     *     description: string|null,
     *     control: array<string, mixed>
     * }
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'source' => $this->source,
            'type' => [
                'name' => $this->valueType,
                'required' => $this->required,
            ],
            'defaultValue' => $this->defaultValue,
            'description' => $this->description,
            'control' => $this->definition?->toArray() ?? ['type' => $this->controlType],
        ];
    }
}
