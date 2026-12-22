<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

final readonly class WatchDependencyIndex
{
    /**
     * @param array<string, list<string>> $componentsByPath
     * @param array<string, list<string>> $dependantsByComponent
     */
    public function __construct(
        private array $componentsByPath,
        private array $dependantsByComponent = [],
    ) {
        if (count($componentsByPath) > 20_000 || count($dependantsByComponent) > 20_000) {
            throw new WatchException('watch.index_exceeded', 'The watch dependency index exceeds supported bounds.');
        }
        foreach ($componentsByPath as $path => $components) {
            WatchRule::assertRelative($path);
            $this->assertComponents($components);
        }
        foreach ($dependantsByComponent as $component => $dependants) {
            $this->assertComponent($component);
            $this->assertComponents($dependants);
        }
    }

    /** @return list<string> */
    public function affected(string $path): array
    {
        $direct = $this->componentsByPath[$path] ?? [];
        $affected = array_fill_keys($direct, true);
        $queue = $direct;
        while ($queue !== []) {
            $component = array_shift($queue);
            foreach ($this->dependantsByComponent[$component] ?? [] as $dependant) {
                if (isset($affected[$dependant])) {
                    continue;
                }
                $affected[$dependant] = true;
                $queue[] = $dependant;
            }
        }
        $result = array_keys($affected);
        sort($result, SORT_STRING);

        return $result;
    }

    /** @param list<string> $components */
    private function assertComponents(array $components): void
    {
        if (count($components) !== count(array_unique($components))) {
            throw new WatchException('watch.index_invalid', 'Watch dependency entries must be unique.');
        }
        foreach ($components as $component) {
            $this->assertComponent($component);
        }
    }

    private function assertComponent(mixed $component): void
    {
        if (!is_string($component) || preg_match('/^[a-z][a-z0-9_-]*:[a-z0-9][a-z0-9_.-]{0,254}$/D', $component) !== 1) {
            throw new WatchException('watch.component_invalid', 'Watch components must use qualified identifiers.');
        }
    }
}
