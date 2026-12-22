<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

final class ControlType
{
    public const TEXT = 'text';
    public const MULTILINE = 'multiline';
    public const BOOLEAN = 'boolean';
    public const INTEGER = 'integer';
    public const NUMBER = 'number';
    public const SELECT = 'select';
    public const MULTISELECT = 'multiselect';
    public const URL = 'url';
    public const COLOR = 'color';
    public const DATETIME = 'datetime';
    public const JSON = 'json';
    public const LIST = 'list';
    public const READONLY = 'readonly';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::TEXT,
            self::MULTILINE,
            self::BOOLEAN,
            self::INTEGER,
            self::NUMBER,
            self::SELECT,
            self::MULTISELECT,
            self::URL,
            self::COLOR,
            self::DATETIME,
            self::JSON,
            self::LIST,
            self::READONLY,
        ];
    }

    private function __construct() {}
}
