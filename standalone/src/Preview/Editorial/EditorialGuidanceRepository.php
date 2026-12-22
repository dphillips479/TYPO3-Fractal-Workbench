<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Editorial;

use JsonException;
use Typo3Fractal\Component\ComponentDefinition;

final readonly class EditorialGuidanceRepository
{
    public function forComponent(ComponentDefinition $component, ?EditorialGuidance $fallback = null): EditorialGuidance
    {
        $path = preg_replace('/(?:\.fluid)?\.html$/D', '.editor.json', $component->templatePath);
        if (!is_string($path) || !is_file($path)) {
            return $fallback ?? EditorialGuidance::fallback();
        }
        if (is_link($path) || !is_int($size = filesize($path)) || $size > 65536) {
            throw new \InvalidArgumentException('Editorial guidance must be a regular adjacent file of at most 64 KiB.');
        }
        try {
            $contents = file_get_contents($path, length: 65537);
            if (!is_string($contents) || strlen($contents) > 65536) {
                throw new \InvalidArgumentException('Editorial guidance could not be read within its size limit.');
            }
            $data = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \InvalidArgumentException('Editorial guidance is not valid JSON.', previous: $exception);
        }
        if (!is_array($data) || array_is_list($data) || ($data['schemaVersion'] ?? null) !== 1) {
            throw new \InvalidArgumentException('Editorial guidance must be a version-1 object.');
        }
        $allowed = ['schemaVersion', 'purpose', 'recommended', 'problematic', 'guidance', 'contentElementLabel', 'approvedPreviewData'];
        if (array_diff(array_keys($data), $allowed) !== []) {
            throw new \InvalidArgumentException('Editorial guidance contains unknown properties.');
        }
        $guidance = $data['guidance'] ?? [];
        if (!is_array($guidance) || ($guidance !== [] && array_is_list($guidance))
            || array_diff(array_keys($guidance), ['contentLength', 'images', 'accessibility']) !== []
        ) {
            throw new \InvalidArgumentException('Editorial component guidance is invalid.');
        }

        if (isset($data['approvedPreviewData']) && !is_bool($data['approvedPreviewData'])) {
            throw new \InvalidArgumentException('Editorial preview data approval must be a boolean.');
        }
        return new EditorialGuidance(
            purpose: $this->string($data['purpose'] ?? null, true),
            recommended: $this->stringList($data['recommended'] ?? []),
            problematic: $this->stringList($data['problematic'] ?? []),
            contentLength: $this->string($guidance['contentLength'] ?? null),
            images: $this->string($guidance['images'] ?? null),
            accessibility: $this->string($guidance['accessibility'] ?? null),
            contentElementLabel: $this->string($data['contentElementLabel'] ?? null),
            approvedPreviewData: ($data['approvedPreviewData'] ?? false) === true,
        );
    }

    private function string(mixed $value, bool $required = false): ?string
    {
        if ($value === null && !$required) {
            return null;
        }
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Editorial guidance text fields must be strings.');
        }

        return $value;
    }

    /** @return list<string> */
    private function stringList(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)
            || count(array_filter($value, 'is_string')) !== count($value)
        ) {
            throw new \InvalidArgumentException('Editorial examples must be lists of strings.');
        }

        return $value;
    }
}
