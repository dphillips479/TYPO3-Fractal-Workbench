<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class AdapterMetadata implements JsonSerializable
{
    /**
     * @param list<string> $requiredOptions
     * @param list<string> $supportedTypo3
     */
    public function __construct(
        public string $label,
        public string $description,
        public string $packageVersion = '1.0.0',
        public array $requiredOptions = [],
        public string $trust = 'project',
        public string $supportedPhp = '^8.2',
        public array $supportedTypo3 = ['13.4', '14'],
    ) {
        foreach ([$label, $description] as $value) {
            if ($value === '' || strlen($value) > 500
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1
            ) {
                throw new InvalidArgumentException('Adapter labels and descriptions must be bounded public text.');
            }
        }
        if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?$/D', $packageVersion) !== 1) {
            throw new InvalidArgumentException('Adapter package versions must use semantic version syntax.');
        }
        if (!in_array($trust, ['builtin', 'project', 'package', 'typo3'], true)) {
            throw new InvalidArgumentException('Adapter trust metadata is unsupported.');
        }
        if ($supportedPhp === '' || strlen($supportedPhp) > 80
            || preg_match('/^[A-Za-z0-9.^|<>=!~*+ ,_-]+$/D', $supportedPhp) !== 1
        ) {
            throw new InvalidArgumentException('Adapter PHP compatibility metadata is invalid.');
        }
        foreach ($requiredOptions as $option) {
            CapabilitySet::assertId($option);
        }
        if (count($requiredOptions) !== count(array_unique($requiredOptions))) {
            throw new InvalidArgumentException('Adapter required options must be unique.');
        }
        foreach ($supportedTypo3 as $version) {
            if (!is_string($version) || preg_match('/^(?:13\.4|14(?:\.[0-9]+)?)$/D', $version) !== 1) {
                throw new InvalidArgumentException('Adapter TYPO3 compatibility metadata supports only declared v13.4/v14 ranges.');
            }
        }
        if (count($supportedTypo3) !== count(array_unique($supportedTypo3))) {
            throw new InvalidArgumentException('Adapter TYPO3 compatibility entries must be unique.');
        }
    }

    public static function compatibleDefault(string $id): self
    {
        return new self(
            label: self::humanize($id),
            description: sprintf('Adapter %s.', $id),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'description' => $this->description,
            'packageVersion' => $this->packageVersion,
            'requiredOptions' => $this->requiredOptions,
            'trust' => $this->trust,
            'compatibility' => [
                'php' => $this->supportedPhp,
                'typo3' => $this->supportedTypo3,
            ],
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function humanize(string $id): string
    {
        $label = preg_replace('/[._-]+/', ' ', $id);

        return ucwords(is_string($label) ? $label : $id);
    }
}
