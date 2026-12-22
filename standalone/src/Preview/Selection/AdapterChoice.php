<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Selection;

use InvalidArgumentException;
use JsonSerializable;

final readonly class AdapterChoice implements JsonSerializable
{
    /** @param list<string> $capabilities @param list<string> $requiredOptions @param list<string> $supportedTypo3 */
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public string $packageVersion,
        public int $apiVersion,
        public array $capabilities,
        public array $requiredOptions,
        public string $trust,
        public string $supportedPhp,
        public array $supportedTypo3,
        public bool $selected,
        public bool $compatible = true,
        public ?string $reason = null,
    ) {
        foreach ([$id, $label, $description, $packageVersion, $trust, $supportedPhp] as $text) {
            if ($text === '' || strlen($text) > 500
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1
            ) {
                throw new InvalidArgumentException('Adapter choice metadata must be bounded public text.');
            }
        }
        if ($apiVersion < 1 || (!$compatible && ($reason === null || trim($reason) === ''))) {
            throw new InvalidArgumentException('Adapter compatibility metadata is invalid.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
