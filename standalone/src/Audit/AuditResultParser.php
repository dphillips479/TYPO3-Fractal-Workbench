<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use DateTimeImmutable;
use JsonException;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticLocation;
use Typo3Fractal\Validation\ContractLimits;

final class AuditResultParser
{
    public function parse(string $json, ?DateTimeImmutable $now = null): AuditReport
    {
        if ($json === '' || strlen($json) > ContractLimits::MAX_FILE_BYTES || !mb_check_encoding($json, 'UTF-8')) {
            throw new \InvalidArgumentException('Imported audit evidence must be bounded UTF-8 JSON.');
        }
        try {
            $this->assertNoDuplicateObjectKeys($json);
            $document = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \InvalidArgumentException('Imported audit evidence is invalid JSON.', 0, $exception);
        }
        if (!is_array($document) || array_is_list($document)) {
            throw new \InvalidArgumentException('Imported audit evidence must be an object.');
        }
        $this->keys($document, ['schemaVersion', 'machineStatus', 'target', 'results']);
        if ($document['schemaVersion'] !== 1 || !is_array($document['target']) || !is_array($document['results']) || !array_is_list($document['results'])) {
            throw new \InvalidArgumentException('Imported audit evidence has an unsupported shape.');
        }
        $target = $this->target($document['target']);
        $now ??= new DateTimeImmutable('now');
        $results = [];
        foreach ($document['results'] as $entry) {
            if (!is_array($entry) || array_is_list($entry)) {
                throw new \InvalidArgumentException('Imported audit results must be objects.');
            }
            $this->keys($entry, ['adapterId', 'kind', 'source', 'status', 'target', 'findings', 'artifacts', 'suppressions', 'diagnostics']);
            if (!is_array($entry['target']) || $this->target($entry['target'])->toArray() !== $target->toArray()) {
                throw new \InvalidArgumentException('Imported audit result targets must match the report target.');
            }
            if (!is_string($entry['source']) || !in_array($entry['source'], ['local', 'imported', 'remote'], true)) {
                throw new \InvalidArgumentException('Imported audit source provenance is invalid.');
            }
            $result = new NormalizedAuditResult(
                $this->string($entry['adapterId']),
                $this->string($entry['kind']),
                'imported',
                $this->string($entry['status']),
                $target,
                $this->findings($entry['findings']),
                $this->artifacts($entry['artifacts']),
                $this->suppressions($entry['suppressions']),
                $this->diagnostics($entry['diagnostics']),
            );
            $results[] = (new AuditSuppressionEvaluator())->apply($result, $result->suppressions, $now);
        }
        $report = new AuditReport($target, $results);
        if ($report->machineStatus() !== $document['machineStatus']) {
            throw new \InvalidArgumentException('Imported audit machine status does not match its results.');
        }
        return $report;
    }

    /** @param array<string, mixed> $value */
    private function target(array $value): AuditTarget
    {
        $this->keys($value, ['componentId', 'scenarioId', 'profileId', 'contentDigest', 'visibility', 'readinessUrl']);
        $target = new AuditTarget(
            $this->string($value['componentId']),
            $this->string($value['scenarioId']),
            $this->string($value['profileId']),
            $this->string($value['contentDigest']),
            $this->string($value['visibility']),
        );
        if ($target->readinessUrl !== $value['readinessUrl']) {
            throw new \InvalidArgumentException('Imported audit readiness URL is not canonical.');
        }
        return $target;
    }

    /** @return list<AuditFinding> */
    private function findings(mixed $values): array
    {
        $this->list($values, 10_000, 'findings');
        $result = [];
        foreach ($values as $value) {
            if (!is_array($value) || array_is_list($value)) {
                throw new \InvalidArgumentException('Imported audit findings must be objects.');
            }
            $this->keys($value, ['id', 'ruleId', 'severity', 'message', 'selector', 'suppressedBy']);
            $result[] = new AuditFinding(
                $this->string($value['id']),
                $this->string($value['ruleId']),
                $this->string($value['severity']),
                $this->string($value['message']),
                $this->nullableString($value['selector']),
                $this->nullableString($value['suppressedBy']),
            );
        }
        return $result;
    }

    /** @return list<AuditArtifact> */
    private function artifacts(mixed $values): array
    {
        $this->list($values, 3, 'artifacts');
        $result = [];
        foreach ($values as $value) {
            if (!is_array($value) || array_is_list($value)) {
                throw new \InvalidArgumentException('Imported audit artifacts must be objects.');
            }
            $this->keys($value, ['kind', 'id', 'sha256', 'width', 'height', 'differenceRatio']);
            $result[] = new AuditArtifact(
                $this->string($value['kind']),
                $this->string($value['id']),
                $this->string($value['sha256']),
                $this->integer($value['width']),
                $this->integer($value['height']),
                $value['differenceRatio'] === null ? null : $this->number($value['differenceRatio']),
            );
        }
        return $result;
    }

    /** @return list<AuditSuppression> */
    private function suppressions(mixed $values): array
    {
        $this->list($values, 1_000, 'suppressions');
        $result = [];
        foreach ($values as $value) {
            if (!is_array($value) || array_is_list($value)) {
                throw new \InvalidArgumentException('Imported audit suppressions must be objects.');
            }
            $this->keys($value, ['id', 'ruleId', 'justification', 'expiresOn', 'componentId', 'scenarioId', 'profileId']);
            $result[] = new AuditSuppression(
                $this->string($value['id']),
                $this->string($value['ruleId']),
                $this->string($value['justification']),
                $this->string($value['expiresOn']),
                $this->nullableString($value['componentId']),
                $this->nullableString($value['scenarioId']),
                $this->nullableString($value['profileId']),
            );
        }
        return $result;
    }

    /** @return list<Diagnostic> */
    private function diagnostics(mixed $values): array
    {
        $this->list($values, 1_000, 'diagnostics');
        $result = [];
        foreach ($values as $value) {
            if (!is_array($value) || array_is_list($value)) {
                throw new \InvalidArgumentException('Imported diagnostics must be objects.');
            }
            $this->keys($value, ['schemaVersion', 'code', 'severity', 'scope', 'message', 'detail', 'location', 'remediation', 'backendId', 'adapterId']);
            if ($value['schemaVersion'] !== 1) {
                throw new \InvalidArgumentException('Imported diagnostic schema version is unsupported.');
            }
            $location = null;
            if ($value['location'] !== null) {
                if (!is_array($value['location']) || array_is_list($value['location'])) {
                    throw new \InvalidArgumentException('Imported diagnostic locations must be objects.');
                }
                $this->keys($value['location'], ['source', 'line', 'column', 'jsonPointer']);
                $location = new DiagnosticLocation(
                    $this->nullableString($value['location']['source']),
                    $value['location']['line'] === null ? null : $this->integer($value['location']['line']),
                    $value['location']['column'] === null ? null : $this->integer($value['location']['column']),
                    $this->nullableString($value['location']['jsonPointer']),
                );
            }
            $result[] = new Diagnostic(
                $this->string($value['code']),
                $this->string($value['severity']),
                $this->string($value['scope']),
                $this->string($value['message']),
                $this->nullableString($value['detail']),
                $location,
                $this->nullableString($value['remediation']),
                $this->nullableString($value['backendId']),
                $this->nullableString($value['adapterId']),
            );
        }
        return $result;
    }

    /** @param array<string, mixed> $value @param list<string> $expected */
    private function keys(array $value, array $expected): void
    {
        $actual = array_keys($value);
        sort($actual, SORT_STRING);
        sort($expected, SORT_STRING);
        if ($actual !== $expected) {
            throw new \InvalidArgumentException('Imported audit evidence has missing or unknown fields.');
        }
    }

    private function list(mixed $value, int $limit, string $label): void
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $limit) {
            throw new \InvalidArgumentException(sprintf('Imported audit %s must be a bounded list.', $label));
        }
    }

    private function string(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Imported audit evidence has a non-string field.');
        }
        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null ? null : $this->string($value);
    }

    private function integer(mixed $value): int
    {
        if (!is_int($value)) {
            throw new \InvalidArgumentException('Imported audit evidence has a non-integer field.');
        }
        return $value;
    }

    private function number(mixed $value): float
    {
        if (!is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException('Imported audit evidence has a non-numeric field.');
        }
        return (float)$value;
    }

    /** @throws JsonException */
    private function assertNoDuplicateObjectKeys(string $json): void
    {
        /** @var list<array{type: string, keys: array<string, true>}> $stack */
        $stack = [];
        $length = strlen($json);
        for ($offset = 0; $offset < $length; ++$offset) {
            $character = $json[$offset];
            if ($character === '{' || $character === '[') {
                $stack[] = ['type' => $character === '{' ? 'object' : 'array', 'keys' => []];
                continue;
            }
            if ($character === '}' || $character === ']') {
                array_pop($stack);
                continue;
            }
            if ($character !== '"') {
                continue;
            }
            $start = $offset;
            while (++$offset < $length) {
                if ($json[$offset] === '\\') {
                    ++$offset;
                    continue;
                }
                if ($json[$offset] === '"') {
                    break;
                }
            }
            $next = $offset + 1;
            while ($next < $length && in_array($json[$next], [" ", "\t", "\r", "\n"], true)) {
                ++$next;
            }
            $stackIndex = array_key_last($stack);
            if ($next >= $length || $json[$next] !== ':' || $stackIndex === null || $stack[$stackIndex]['type'] !== 'object') {
                continue;
            }
            $key = json_decode(substr($json, $start, $offset - $start + 1), true, 2, JSON_THROW_ON_ERROR);
            if (!is_string($key) || isset($stack[$stackIndex]['keys'][$key])) {
                throw new JsonException('Imported audit object keys must be unique.');
            }
            $stack[$stackIndex]['keys'][$key] = true;
        }
    }
}
