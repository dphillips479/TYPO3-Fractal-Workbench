<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Configuration\ProjectPath;
use Typo3Fractal\Watch\BuildStatusParser;
use Typo3Fractal\Watch\WatchKind;
use Typo3Fractal\Watch\WatchRule;
use Typo3Fractal\Watch\WatchSnapshot;

/** Builds the optional read-only watch plan. Server execution remains the fixed CLI launcher. */
final readonly class ServeCommand
{
    public function __construct(private BuildStatusParser $buildStatusParser = new BuildStatusParser())
    {
    }

    /** @return array<string, mixed> */
    public function watchPlan(
        string $projectRoot,
        string $configurationFile,
        EffectiveProjectConfiguration $configuration,
        bool $enabled,
        ?string $buildStatusFile = null,
    ): array {
        if (!$enabled) {
            if ($buildStatusFile !== null) {
                throw new UnifiedCliException('Option "--build-status" requires "--watch".');
            }

            return ['enabled' => false, 'protocolVersion' => 1];
        }
        $rules = [new WatchRule(ProjectPath::file($projectRoot, $configurationFile)->relative, WatchKind::CONFIGURATION, [basename($configurationFile)])];
        foreach ($configuration->libraries as $library) {
            foreach ([...$library->templatePaths, ...$library->partialPaths, ...$library->layoutPaths] as $path) {
                $rules[] = new WatchRule($path->relative, WatchKind::TEMPLATE, ['.fluid.html', '.html']);
                $rules[] = new WatchRule($path->relative, WatchKind::METADATA, ['.scenarios.json', '.fractal.json', '.md']);
            }
        }
        foreach ($configuration->assetManifests as $manifest) {
            $rules[] = new WatchRule($manifest->relative, WatchKind::ASSET);
        }
        foreach ($configuration->viewHelpers['translationFiles'] ?? [] as $catalogue) {
            $path = ProjectPath::file($projectRoot, $catalogue['path']);
            $rules[] = new WatchRule($path->relative, WatchKind::METADATA, ['.xlf']);
        }
        $previewPath = \Typo3Fractal\Configuration\PreviewDataCatalogue::DEFAULT_PATH;
        if (file_exists($projectRoot . '/' . $previewPath)) {
            $rules[] = new WatchRule(ProjectPath::file($projectRoot, $previewPath)->relative, WatchKind::CONFIGURATION, ['.json']);
        }
        $rules = $this->uniqueRules($rules);
        $snapshot = WatchSnapshot::capture($projectRoot, $rules);
        $status = $buildStatusFile !== null
            ? $this->buildStatusParser->parseProjectFile($projectRoot, $buildStatusFile)
            : null;

        return array_filter([
            'enabled' => true,
            'protocolVersion' => 1,
            'rules' => $rules,
            'initialSnapshot' => $snapshot,
            'buildStatusFile' => $buildStatusFile,
            'buildStatus' => $status,
            'commandExecution' => false,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** @param list<WatchRule> $rules @return list<WatchRule> */
    private function uniqueRules(array $rules): array
    {
        $unique = [];
        foreach ($rules as $rule) {
            $key = $rule->root . '|' . $rule->kind . '|' . implode('|', $rule->suffixes);
            $unique[$key] = $rule;
        }
        ksort($unique, SORT_STRING);

        return array_values($unique);
    }
}
