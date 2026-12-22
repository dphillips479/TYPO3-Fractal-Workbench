<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use InvalidArgumentException;
use JsonSerializable;

final readonly class OnboardingFileProposal implements JsonSerializable
{
    public string $sha256;

    public function __construct(
        public string $path,
        public string $contents,
        public string $purpose,
    ) {
        if (strlen($path) > 180
            || preg_match('~^Atom/FractalHello/[A-Za-z][A-Za-z0-9]*(?:--[A-Za-z][A-Za-z0-9]*)?\.(?:fluid\.html|fractal\.json|scenarios\.json|md)$~D', $path) !== 1
        ) {
            throw new InvalidArgumentException('Onboarding sample files must use the fixed project-relative sample directory.');
        }
        if ($contents === '' || strlen($contents) > 32_768 || preg_match('//u', $contents) !== 1) {
            throw new InvalidArgumentException('Onboarding sample file contents must be bounded non-empty UTF-8.');
        }
        if (strlen($purpose) > 160 || preg_match('/^[A-Z][^\r\n]+[.]$/D', $purpose) !== 1) {
            throw new InvalidArgumentException('Onboarding file purposes must be bounded public sentences.');
        }
        $this->sha256 = hash('sha256', $contents);
    }

    /** @return array{path: string, contents: string, sha256: string, purpose: string} */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'contents' => $this->contents,
            'sha256' => $this->sha256,
            'purpose' => $this->purpose,
        ];
    }

    /** @return array{path: string, contents: string, sha256: string, purpose: string} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
