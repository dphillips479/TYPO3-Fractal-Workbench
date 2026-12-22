<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use JsonException;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class BuildStatusParser
{
    private const MAX_BYTES = 65_536;

    public function parse(string $json): BuildStatus
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new WatchException('watch.build_status_too_large', 'The external build status exceeds the supported size.');
        }
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new WatchException('watch.build_status_invalid', 'The external build status is not valid JSON.');
        }
        if (!is_array($data) || array_keys($data) === range(0, count($data) - 1)) {
            throw new WatchException('watch.build_status_invalid', 'The external build status must be an object.');
        }
        $allowed = ['schemaVersion', 'state', 'revision', 'changedAssets', 'message'];
        if (array_diff(array_keys($data), $allowed) !== [] || ($data['schemaVersion'] ?? null) !== 1
            || !is_string($data['state'] ?? null) || !is_string($data['revision'] ?? null)
            || (isset($data['message']) && !is_string($data['message']))
            || (isset($data['changedAssets']) && !is_array($data['changedAssets']))
        ) {
            throw new WatchException('watch.build_status_invalid', 'The external build status does not match protocol version 1.');
        }
        $assets = $data['changedAssets'] ?? [];
        foreach ($assets as $asset) {
            if (!is_string($asset)) {
                throw new WatchException('watch.build_status_invalid', 'External build assets must be project-relative strings.');
            }
        }

        return new BuildStatus(
            $data['state'],
            $data['revision'],
            array_values(array_unique($assets)),
            PublicDiagnosticText::optional($data['message'] ?? null),
        );
    }

    public function parseProjectFile(string $projectRoot, string $relativePath): BuildStatus
    {
        WatchRule::assertRelative($relativePath);
        $root = realpath($projectRoot);
        $candidate = $root !== false ? $root . '/' . $relativePath : '';
        if ($root === false || !is_file($candidate) || is_link($candidate)) {
            throw new WatchException('watch.build_status_unavailable', 'The external build status file is unavailable.');
        }
        $real = realpath($candidate);
        if ($real === false || !str_starts_with($real, $root . '/')) {
            throw new WatchException('watch.build_status_escaped', 'The external build status file escaped the project root.');
        }
        $size = filesize($real);
        if (!is_int($size) || $size > self::MAX_BYTES) {
            throw new WatchException('watch.build_status_too_large', 'The external build status exceeds the supported size.');
        }
        $contents = file_get_contents($real);
        if (!is_string($contents)) {
            throw new WatchException('watch.build_status_unreadable', 'The external build status could not be read.');
        }

        return $this->parse($contents);
    }
}
