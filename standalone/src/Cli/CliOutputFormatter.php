<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final class CliOutputFormatter
{
    public const FORMATS = ['human', 'json', 'sarif'];

    public function format(CliResult $result, string $format): string
    {
        if (!in_array($format, self::FORMATS, true)) {
            throw new UnifiedCliException('Output format must be human, json, or sarif.');
        }

        return match ($format) {
            'human' => $this->human($result),
            'json' => $this->json($this->sanitize($result->toArray())),
            'sarif' => $this->json($this->sarif($result)),
        };
    }

    private function human(CliResult $result): string
    {
        $label = strtoupper($result->status);
        $output = sprintf('TYPO3 Fractal %s: %s', $result->command, $label) . "\n";
        $data = $this->sanitize($result->data);
        if (is_string($data['usage'] ?? null)) {
            $output .= $data['usage'] . (str_ends_with($data['usage'], "\n") ? '' : "\n");
            unset($data['usage']);
        }
        if ($data !== []) {
            $output .= $this->json($data);
        }
        foreach ($result->diagnostics as $diagnostic) {
            $output .= sprintf(
                '%s [%s] (%s%s) %s',
                strtoupper($diagnostic->severity),
                $diagnostic->code,
                $diagnostic->phase,
                $diagnostic->supportState !== null ? '; ' . $diagnostic->supportState : '',
                $diagnostic->message,
            ) . "\n";
            if ($diagnostic->detail !== null) {
                $output .= '  ' . $diagnostic->detail . "\n";
            }
            if ($diagnostic->remediation !== null) {
                $output .= '  Remediation: ' . $diagnostic->remediation . "\n";
            }
        }

        return $output;
    }

    /** @return array<string, mixed> */
    private function sarif(CliResult $result): array
    {
        $rules = [];
        $results = [];
        foreach ($result->diagnostics as $diagnostic) {
            $rules[$diagnostic->code] = [
                'id' => $diagnostic->code,
                'shortDescription' => ['text' => $diagnostic->message],
                ...($diagnostic->remediation !== null
                    ? ['help' => ['text' => $diagnostic->remediation]]
                    : []),
            ];
            $entry = [
                'ruleId' => $diagnostic->code,
                'level' => match ($diagnostic->severity) {
                    'error' => 'error',
                    'warning' => 'warning',
                    default => 'note',
                },
                'message' => ['text' => $diagnostic->message],
            ];
            if ($diagnostic->location?->source !== null) {
                $region = array_filter([
                    'startLine' => $diagnostic->location->line,
                    'startColumn' => $diagnostic->location->column,
                ], static fn (mixed $value): bool => $value !== null);
                $entry['locations'] = [[
                    'physicalLocation' => [
                        'artifactLocation' => ['uri' => $diagnostic->location->source],
                        ...($region !== [] ? ['region' => $region] : []),
                    ],
                ]];
            }
            $results[] = $entry;
        }
        ksort($rules, SORT_STRING);

        return [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [[
                'tool' => ['driver' => [
                    'name' => 'TYPO3 Fractal',
                    'informationUri' => 'https://github.com/dphillips479/TYPO3-Fractal-Workbench',
                    'rules' => array_values($rules),
                ]],
                'automationDetails' => ['id' => $result->command],
                'results' => $results,
                'properties' => [
                    'schemaVersion' => 1,
                    'status' => $result->status,
                    'exitCode' => $result->exitCode,
                ],
            ]],
        ];
    }

    private function json(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    private function sanitize(mixed $value): mixed
    {
        if (is_string($value)) {
            $redacted = PublicDiagnosticText::redact($value);

            return $redacted === trim($value) ? $value : $redacted;
        }
        if (!is_array($value)) {
            return $value;
        }
        foreach ($value as $key => $item) {
            $value[$key] = $this->sanitize($item);
        }

        return $value;
    }
}
