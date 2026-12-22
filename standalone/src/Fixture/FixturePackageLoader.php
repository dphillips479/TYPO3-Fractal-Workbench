<?php

declare(strict_types=1);

namespace Typo3Fractal\Fixture;

final readonly class FixturePackageLoader
{
    public function load(string $cataloguePath): FixtureCatalogue
    {
        $data = json_decode((string)file_get_contents($cataloguePath), true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data) || array_is_list($data)
            || array_diff(array_keys($data), ['schemaVersion', 'package', 'version', 'fixtures']) !== []
            || !is_array($data['fixtures'] ?? null)
        ) {
            throw new \InvalidArgumentException('Fixture catalogue structure is invalid.');
        }
        $fixtures = [];
        foreach ($data['fixtures'] as $fixture) {
            if (!is_array($fixture) || array_is_list($fixture)
                || array_diff(array_keys($fixture), ['id', 'qualifier', 'capabilities', 'data']) !== []
                || !is_array($fixture['capabilities'] ?? null)
                || !is_array($fixture['data'] ?? null)
            ) {
                throw new \InvalidArgumentException('Fixture catalogue entry structure is invalid.');
            }
            $encoded = json_encode($fixture['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (preg_match('#(?:https?://|(?<!:)//)#i', $encoded) === 1
                || preg_match('/(?:password|credential|authorization|bearer|api[_-]?key)/i', $encoded) === 1
            ) {
                throw new \InvalidArgumentException('Fixture data must remain offline and credential-free.');
            }
            $fixtures[] = new FixtureDefinition($fixture['id'], $fixture['qualifier'], $fixture['capabilities'], $fixture['data']);
        }

        return new FixtureCatalogue($data['schemaVersion'], $data['package'], $data['version'], $fixtures);
    }
}
