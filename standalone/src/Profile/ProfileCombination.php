<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class ProfileCombination implements JsonSerializable
{
    public string $label;

    /** @var list<string> */
    public array $profiles;

    /** @param non-empty-list<string> $profiles */
    public function __construct(public string $id, string $label, array $profiles)
    {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1
            || $profiles === [] || count($profiles) > 32 || count($profiles) !== count(array_unique($profiles))
        ) {
            throw new InvalidArgumentException('Profile combinations require a stable ID and 1 to 32 unique profile IDs.');
        }
        foreach ($profiles as $profile) {
            if (!is_string($profile) || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $profile) !== 1) {
                throw new InvalidArgumentException('Profile combinations contain an invalid profile ID.');
            }
        }
        $this->label = PublicDiagnosticText::required($label, 'profile combination label');
        $this->profiles = array_values($profiles);
    }

    /** @return array{id: string, label: string, profiles: list<string>} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'label' => $this->label, 'profiles' => $this->profiles];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
