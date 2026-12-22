<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ProfileCatalog implements JsonSerializable
{
    /** @var array<string, PreviewProfile> */
    private array $profiles;

    /** @var list<ProfileCombination> */
    private array $combinations;

    /**
     * @param list<PreviewProfile> $profiles
     * @param list<ProfileCombination> $combinations
     */
    public function __construct(array $profiles, array $combinations)
    {
        if ($profiles === [] || count($profiles) > 256 || $combinations === [] || count($combinations) > 512) {
            throw new InvalidArgumentException('Profile catalogues require bounded non-empty profiles and combinations.');
        }
        $byId = [];
        foreach ($profiles as $profile) {
            if (!$profile instanceof PreviewProfile || isset($byId[$profile->id])) {
                throw new InvalidArgumentException('Profile catalogues accept uniquely identified preview profiles.');
            }
            $byId[$profile->id] = $profile;
        }
        ksort($byId, SORT_STRING);
        $combinationIds = [];
        foreach ($combinations as $combination) {
            if (!$combination instanceof ProfileCombination || isset($combinationIds[$combination->id])) {
                throw new InvalidArgumentException('Profile catalogues accept uniquely identified combinations.');
            }
            foreach ($combination->profiles as $profileId) {
                if (!isset($byId[$profileId])) {
                    throw new InvalidArgumentException(sprintf('Profile combination "%s" references unknown profile "%s".', $combination->id, $profileId));
                }
            }
            $combinationIds[$combination->id] = true;
        }
        usort($combinations, static fn (ProfileCombination $left, ProfileCombination $right): int => strcmp($left->id, $right->id));
        $this->profiles = $byId;
        $this->combinations = array_values($combinations);
    }

    public function profile(string $id): PreviewProfile
    {
        return $this->profiles[$id] ?? throw new InvalidArgumentException(sprintf('Unknown preview profile "%s".', $id));
    }

    /** @return list<PreviewProfile> */
    public function profiles(): array
    {
        return array_values($this->profiles);
    }

    /** @return list<ProfileCombination> */
    public function combinations(): array
    {
        return $this->combinations;
    }

    /** @return array{schemaVersion: 1, profiles: list<array<string, mixed>>, combinations: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'profiles' => array_map(static fn (PreviewProfile $profile): array => $profile->toArray(), $this->profiles()),
            'combinations' => array_map(static fn (ProfileCombination $combination): array => $combination->toArray(), $this->combinations),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
