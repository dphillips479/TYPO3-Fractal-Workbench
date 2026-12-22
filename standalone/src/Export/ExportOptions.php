<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ExportOptions implements JsonSerializable
{
    public const EMPTY_CONFIGURATION_DIGEST = 'sha256:44136fa355b3678a1146ad16f7e8649e94fb4fc21fe77e8310c060f61caaff8a';

    public function __construct(
        public ExportProfile $profile,
        public bool $replaceExisting = false,
        public string $toolVersion = 'dev',
        public string $configurationDigest = self::EMPTY_CONFIGURATION_DIGEST,
    ) {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,63}$/D', $toolVersion) !== 1) {
            throw new InvalidArgumentException('Export tool versions must be stable printable identifiers.');
        }
        if (preg_match('/^sha256:[0-9a-f]{64}$/D', $configurationDigest) !== 1) {
            throw new InvalidArgumentException('Export configuration digests must use lowercase sha256:<hex> syntax.');
        }
    }

    /** @return array{profile: string, replaceExisting: bool, toolVersion: string, configurationDigest: string} */
    public function toArray(): array
    {
        return [
            'profile' => $this->profile->value,
            'replaceExisting' => $this->replaceExisting,
            'toolVersion' => $this->toolVersion,
            'configurationDigest' => $this->configurationDigest,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
