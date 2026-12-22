<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

/** Compiles the complete registration/accessible-record union, without rendering claims. */
final readonly class NativeContentInventory
{
    /** @param array<string, mixed> $tca
     * @param iterable<array<string, mixed>> $records Non-deleted, authorized live records only.
     * @return array<string, mixed>
     */
    public function compile(array $tca, iterable $records, int $now): array
    {
        $types = [];
        $newVariant = static fn(string $plugin, bool $registered): array => [
            'plugin' => $plugin, 'registered' => $registered, 'records' => [],
        ];
        $newType = static fn(string $type, bool $registered): array => [
            'type' => $type, 'registered' => $registered, 'records' => [], 'variants' => [],
        ];
        $registeredTypes = array_fill_keys(array_keys($tca['types'] ?? []), true);
        foreach ($this->itemValues($tca['columns']['CType']['config']['items'] ?? []) as $name) {
            $registeredTypes[$name] = true;
        }
        foreach (array_keys($registeredTypes) as $name) {
            $types[(string)$name] = $newType((string)$name, true);
        }
        $plugins = $this->itemValues($tca['columns']['list_type']['config']['items'] ?? []);
        // Older extensions register subtype layouts as well as (or instead of) select items.
        foreach (['subtypes_addlist', 'subtypes_excludelist'] as $key) {
            foreach (array_keys($tca['types']['list'][$key] ?? []) as $name) {
                $plugins[] = (string)$name;
            }
        }
        foreach (array_unique($plugins) as $plugin) {
            if ($plugin !== '') {
                $types['list'] ??= $newType('list', isset($registeredTypes['list']));
                $types['list']['variants'][$plugin] = $newVariant($plugin, true);
            }
        }
        $recordCount = 0;
        foreach ($records as $row) {
            $name = (string)$row['CType'];
            $plugin = (string)($row['list_type'] ?? '');
            $types[$name] ??= $newType($name, false);
            $types[$name]['variants'][$plugin] ??= $newVariant($plugin, $plugin === '' && $types[$name]['registered']);
            $start = (int)($row['starttime'] ?? 0);
            $end = (int)($row['endtime'] ?? 0);
            $timeState = $start > $now ? 'scheduled' : ($end > 0 && $end <= $now ? 'expired' : 'active');
            $record = [
                'uid' => (int)$row['uid'], 'pageId' => (int)$row['pid'], 'language' => (int)$row['sys_language_uid'],
                'plugin' => $plugin, 'title' => (string)$row['header'], 'hidden' => (bool)$row['hidden'],
                'starttime' => $start, 'endtime' => $end, 'timeState' => $timeState,
            ];
            $types[$name]['records'][] = $record;
            $types[$name]['variants'][$plugin]['records'][] = $record;
            ++$recordCount;
        }
        $variantCount = 0;
        foreach ($types as &$type) {
            if ($type['variants'] === []) {
                $type['variants'][''] = $newVariant('', $type['registered']);
            }
            ksort($type['variants'], SORT_STRING);
            foreach ($type['variants'] as &$variant) {
                $variant['counts'] = ['visible' => 0, 'hidden' => 0, 'scheduled' => 0, 'hiddenScheduled' => 0];
                foreach ($variant['records'] as $record) {
                    $scheduled = $record['timeState'] !== 'active';
                    $key = $record['hidden'] ? ($scheduled ? 'hiddenScheduled' : 'hidden') : ($scheduled ? 'scheduled' : 'visible');
                    ++$variant['counts'][$key];
                }
                $variant['exampleState'] = $variant['records'] === [] ? 'missing' : 'available';
                ++$variantCount;
            }
            unset($variant);
            $type['variants'] = array_values($type['variants']);
        }
        unset($type);
        ksort($types, SORT_STRING);
        return ['types' => array_values($types), 'recordCount' => $recordCount, 'variantCount' => $variantCount,
            'renderCoverage' => 'not-assessed', 'visibilityCountsAreRenderProof' => false];
    }

    /** @param array<array<string|int, mixed>> $items
     * @return list<string>
     */
    private function itemValues(array $items): array
    {
        $values = [];
        foreach ($items as $item) {
            $value = $item['value'] ?? $item[1] ?? null;
            if ((is_string($value) || is_int($value)) && $value !== '--div--') {
                $values[] = (string)$value;
            }
        }
        return $values;
    }
}
