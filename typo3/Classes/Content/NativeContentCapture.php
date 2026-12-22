<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

/** Request-local observation of the real frontend; never replaces its output. */
final class NativeContentCapture
{
    public const ATTRIBUTE = 'typo3_fractal.native_content';

    /** @var list<string> */
    public array $fragments = [];

    /** @var array<string, mixed> */
    public array $renderer = [];

    public function __construct(public readonly int $recordId, public readonly string $composition = 'page') {}
}
