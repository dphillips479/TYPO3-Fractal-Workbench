<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class AdapterRegistrationSource implements JsonSerializable
{
    public const BUILTIN = 'builtin';
    public const PROJECT = 'project';
    public const COMPOSER = 'composer';
    public const TYPO3_DI = 'typo3_di';

    public string $label;

    public function __construct(
        public string $origin,
        public string $package,
        string $label,
    ) {
        if (!in_array($origin, [self::BUILTIN, self::PROJECT, self::COMPOSER, self::TYPO3_DI], true)) {
            throw new InvalidArgumentException('Unsupported adapter registration origin.');
        }
        if (preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $package) !== 1) {
            throw new InvalidArgumentException('Adapter source packages must use Composer package IDs.');
        }
        $this->label = PublicDiagnosticText::required($label, 'source label');
    }

    /** @return array{origin: string, package: string, label: string} */
    public function toArray(): array
    {
        return ['origin' => $this->origin, 'package' => $this->package, 'label' => $this->label];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
