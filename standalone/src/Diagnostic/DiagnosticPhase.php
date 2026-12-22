<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

use InvalidArgumentException;

final class DiagnosticPhase
{
    public const DISCOVERY = 'discovery';
    public const PARSING = 'parsing';
    public const ARGUMENT_CONTRACT = 'argument_contract';
    public const RENDERER_CONSTRUCTION = 'renderer_construction';
    public const RUNTIME_RENDERING = 'runtime_rendering';
    public const ASSET_RESOLUTION = 'asset_resolution';
    public const ADAPTER_RESOLUTION = 'adapter_resolution';
    public const EXPORT = 'export';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::DISCOVERY,
            self::PARSING,
            self::ARGUMENT_CONTRACT,
            self::RENDERER_CONSTRUCTION,
            self::RUNTIME_RENDERING,
            self::ASSET_RESOLUTION,
            self::ADAPTER_RESOLUTION,
            self::EXPORT,
        ];
    }

    public static function infer(string $code, string $scope): string
    {
        $prefix = explode('.', $code, 2)[0];

        return match ($prefix) {
            'discovery', 'library', 'configuration' => self::DISCOVERY,
            'analysis', 'parser' => self::PARSING,
            'contract', 'scenario', 'validation', 'control', 'policy' => self::ARGUMENT_CONTRACT,
            'registry', 'adapter', 'bundle', 'preset' => self::ADAPTER_RESOLUTION,
            'asset' => self::ASSET_RESOLUTION,
            'export' => self::EXPORT,
            'renderer' => str_contains($code, 'configuration') || str_contains($code, 'missing')
                ? self::RENDERER_CONSTRUCTION
                : self::RUNTIME_RENDERING,
            default => $scope === 'export' ? self::EXPORT : self::RUNTIME_RENDERING,
        };
    }

    public static function assert(string $phase): void
    {
        if (!in_array($phase, self::all(), true)) {
            throw new InvalidArgumentException('Diagnostic phases must use the shared taxonomy.');
        }
    }

    private function __construct() {}
}
