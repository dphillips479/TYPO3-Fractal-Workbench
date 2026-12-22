<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

final class ComponentContractDiffer
{
    public function diff(ComponentCatalogueSnapshot $before, ComponentCatalogueSnapshot $after): ComponentContractDiff
    {
        $changes = [];
        $beforeComponents = $before->components();
        $afterComponents = $after->components();
        foreach ($beforeComponents as $component => $old) {
            if (!isset($afterComponents[$component])) {
                $changes[] = new ComponentContractChange($component, 'component_removed', 'breaking', '');
                continue;
            }
            $new = $afterComponents[$component];
            $oldArguments = $this->argumentsByName($old['arguments']);
            $newArguments = $this->argumentsByName($new['arguments']);
            foreach ($oldArguments as $name => $argument) {
                if (!isset($newArguments[$name])) {
                    $changes[] = new ComponentContractChange($component, 'argument_removed', 'breaking', '/arguments/' . $name);
                    continue;
                }
                $next = $newArguments[$name];
                if ($argument['type'] !== $next['type']) {
                    $changes[] = new ComponentContractChange(
                        $component,
                        'argument_type_changed',
                        'breaking',
                        '/arguments/' . $name . '/type',
                        $argument['type'],
                        $next['type'],
                    );
                }
                if ($argument['optional'] !== $next['optional']) {
                    $changes[] = new ComponentContractChange(
                        $component,
                        'argument_requirement_changed',
                        $next['optional'] ? 'non-breaking' : 'breaking',
                        '/arguments/' . $name . '/optional',
                        $argument['optional'] ? 'true' : 'false',
                        $next['optional'] ? 'true' : 'false',
                    );
                }
            }
            foreach ($newArguments as $name => $argument) {
                if (!isset($oldArguments[$name])) {
                    $changes[] = new ComponentContractChange(
                        $component,
                        'argument_added',
                        $argument['optional'] ? 'non-breaking' : 'breaking',
                        '/arguments/' . $name,
                    );
                }
            }
            foreach (array_diff($old['slots'], $new['slots']) as $slot) {
                $changes[] = new ComponentContractChange($component, 'slot_removed', 'breaking', '/slots/' . $slot);
            }
            foreach (array_diff($new['slots'], $old['slots']) as $slot) {
                $changes[] = new ComponentContractChange($component, 'slot_added', 'non-breaking', '/slots/' . $slot);
            }
            if ($old['status'] !== $new['status']) {
                $changes[] = new ComponentContractChange(
                    $component,
                    'lifecycle_status_changed',
                    'advisory',
                    '/status',
                    $old['status'],
                    $new['status'],
                );
            }
            if ($old['replacement'] !== $new['replacement']) {
                $changes[] = new ComponentContractChange(
                    $component,
                    'replacement_changed',
                    'advisory',
                    '/replacement',
                    $old['replacement'],
                    $new['replacement'],
                );
            }
        }
        foreach ($afterComponents as $component => $_contract) {
            if (!isset($beforeComponents[$component])) {
                $changes[] = new ComponentContractChange($component, 'component_added', 'non-breaking', '');
            }
        }

        return new ComponentContractDiff($before->id, $after->id, $changes);
    }

    /**
     * @param list<array{name: string, type: ?string, optional: bool}> $arguments
     * @return array<string, array{name: string, type: ?string, optional: bool}>
     */
    private function argumentsByName(array $arguments): array
    {
        $result = [];
        foreach ($arguments as $argument) {
            $result[$argument['name']] = $argument;
        }

        return $result;
    }
}
