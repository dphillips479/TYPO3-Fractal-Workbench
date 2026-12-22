<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Authoring;

use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;

final readonly class ScenarioAuthoringView
{
    public function inspectorMarkup(bool $enabled, ?PreviewLabelCatalog $labels = null): string
    {
        $labels ??= new PreviewLabelCatalog();
        if (!$enabled) {
            return $this->translate(<<<'HTML'
<div class="panel-header">
    <h2>{{ label:inspector.context }}</h2>
</div>
<form class="controls-form" id="controlsForm"></form>
HTML, $labels);
        }

        return $this->translate(<<<'HTML'
<div class="inspector-tabs" role="tablist" aria-label="{{ label:inspector.label }}">
    <button class="inspector-tab" type="button" id="scenarioInspectorTab" role="tab" aria-selected="true" aria-controls="scenarioInspectorPanel">{{ label:inspector.scenarios }}</button>
    <button class="inspector-tab" type="button" id="contextInspectorTab" role="tab" aria-selected="false" aria-controls="contextInspectorPanel" tabindex="-1">{{ label:inspector.context }}</button>
</div>
<section class="scenario-authoring" id="scenarioInspectorPanel" role="tabpanel" aria-labelledby="scenarioInspectorTab">
    <div class="scenario-authoring-header">
        <div>
            <h2>{{ label:inspector.authoring }}</h2>
            <p id="scenarioCapability">{{ label:scenario.loadingCapability }}</p>
        </div>
        <span class="scenario-dirty" id="scenarioDirtyStatus" role="status">{{ label:scenario.clean }}</span>
    </div>
    <div class="scenario-picker">
        <label for="scenarioSelect">{{ label:scenario.label }}</label>
        <select id="scenarioSelect"></select>
    </div>
    <div class="scenario-toolbar" id="scenarioMutationToolbar" hidden>
        <button class="secondary-button" type="button" id="createScenarioButton">{{ label:action.new }}</button>
        <button class="secondary-button" type="button" id="renameScenarioButton">{{ label:action.rename }}</button>
        <button class="secondary-button" type="button" id="resetScenarioButton">{{ label:action.reset }}</button>
        <button class="primary-button" type="button" id="saveScenarioButton">{{ label:action.save }}</button>
    </div>
    <p class="scenario-readonly" id="scenarioReadonlyNotice" role="note" hidden></p>
    <form class="scenario-inline-form" id="createScenarioForm" hidden>
        <h3>{{ label:scenario.createHeading }}</h3>
        <label for="createScenarioId">{{ label:scenario.technicalId }}</label>
        <input id="createScenarioId" name="id" type="text" required maxlength="64" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" autocomplete="off" />
        <label for="createScenarioLabel">{{ label:scenario.visibleLabel }}</label>
        <input id="createScenarioLabel" name="label" type="text" required maxlength="120" autocomplete="off" />
        <div class="scenario-inline-actions">
            <button class="secondary-button" type="button" data-cancel-scenario-form="create">{{ label:action.cancel }}</button>
            <button class="primary-button" type="submit">{{ label:action.create }}</button>
        </div>
    </form>
    <form class="scenario-inline-form" id="renameScenarioForm" hidden>
        <h3>{{ label:scenario.renameHeading }}</h3>
        <p>{{ label:scenario.idUnchanged }}</p>
        <label for="renameScenarioLabel">{{ label:scenario.newLabel }}</label>
        <input id="renameScenarioLabel" name="label" type="text" required maxlength="120" autocomplete="off" />
        <div class="scenario-inline-actions">
            <button class="secondary-button" type="button" data-cancel-scenario-form="rename">{{ label:action.cancel }}</button>
            <button class="primary-button" type="submit">{{ label:action.rename }}</button>
        </div>
    </form>
    <section class="scenario-validation" id="scenarioValidationSummary" aria-labelledby="scenarioValidationHeading" tabindex="-1" hidden>
        <h3 id="scenarioValidationHeading">{{ label:scenario.needsAttention }}</h3>
        <ul id="scenarioValidationList"></ul>
    </section>
    <section class="scenario-conflict" id="scenarioConflictPanel" aria-labelledby="scenarioConflictHeading" tabindex="-1" hidden>
        <h3 id="scenarioConflictHeading">{{ label:scenario.conflictHeading }}</h3>
        <p>{{ label:scenario.conflictHelp }}</p>
        <div class="scenario-inline-actions">
            <button class="secondary-button" type="button" id="useServerScenarioButton">{{ label:action.useServer }}</button>
            <button class="primary-button" type="button" id="retryScenarioSaveButton">{{ label:action.keepLocal }}</button>
        </div>
    </section>
    <section class="scenario-outline-section" aria-labelledby="scenarioOutlineHeading">
        <div class="scenario-outline-heading">
            <div>
                <h3 id="scenarioOutlineHeading">{{ label:scenario.outlineHeading }}</h3>
                <p>{{ label:scenario.outlineHelp }}</p>
            </div>
        </div>
        <div class="scenario-outline" id="scenarioOutline" role="tree" aria-label="{{ label:scenario.outlineLabel }}"></div>
    </section>
    <p class="sr-only" id="scenarioAnnouncement" role="status" aria-live="polite"></p>
</section>
<section id="contextInspectorPanel" role="tabpanel" aria-labelledby="contextInspectorTab" hidden>
    <div class="panel-header">
        <h2>{{ label:inspector.context }}</h2>
    </div>
    <form class="controls-form" id="controlsForm"></form>
</section>
HTML, $labels);
    }

    private function translate(string $markup, PreviewLabelCatalog $labels): string
    {
        $replacements = [];
        foreach ($labels->all() as $key => $label) {
            $replacements['{{ label:' . $key . ' }}'] = htmlspecialchars(
                $label,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8',
            );
        }

        return strtr($markup, $replacements);
    }

    public function styles(bool $enabled): string
    {
        if (!$enabled) {
            return '';
        }

        return <<<'CSS'

        .controls [hidden] {
            display: none !important;
        }

        .inspector-tabs {
            position: sticky;
            z-index: 4;
            top: 0;
            display: grid;
            grid-template-columns: 1fr 1fr;
            padding: 8px;
            border-bottom: 1px solid var(--border);
            gap: 6px;
            background: var(--surface);
        }

        .inspector-tab {
            min-height: 38px;
            border: 1px solid transparent;
            border-radius: 6px;
            color: var(--muted);
            background: transparent;
            cursor: pointer;
            font-weight: 700;
        }

        .inspector-tab[aria-selected="true"] {
            border-color: var(--accent);
            color: var(--accent-text);
            background: var(--accent-soft);
        }

        .scenario-authoring {
            display: grid;
            align-content: start;
            gap: 14px;
            padding: 14px;
        }

        .scenario-authoring h2,
        .scenario-authoring h3,
        .scenario-authoring h4,
        .scenario-authoring p {
            margin-block: 0;
        }

        .scenario-authoring-header,
        .scenario-outline-heading,
        .scenario-node-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }

        .scenario-authoring-header h2 {
            font-size: 15px;
        }

        .scenario-authoring-header p,
        .scenario-outline-heading p,
        .scenario-inline-form p,
        .scenario-readonly {
            margin-top: 4px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.45;
        }

        .scenario-dirty {
            flex: 0 0 auto;
            padding: 3px 7px;
            border-radius: 999px;
            color: var(--muted);
            background: var(--surface-strong);
            font-size: 11px;
            font-weight: 700;
        }

        .scenario-dirty[data-dirty="true"] {
            color: var(--accent-text);
            background: var(--accent-soft);
        }

        .scenario-picker,
        .scenario-inline-form,
        .scenario-node-fields,
        .scenario-slot-insert {
            display: grid;
            gap: 7px;
        }

        .scenario-picker label,
        .scenario-inline-form label,
        .scenario-node-field label,
        .scenario-slot-insert label {
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .scenario-picker select,
        .scenario-inline-form input,
        .scenario-node-field input,
        .scenario-node-field textarea,
        .scenario-node-field select,
        .scenario-slot-insert select,
        .scenario-text-input {
            width: 100%;
            min-height: 40px;
            padding: 8px 9px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            background: var(--surface);
            font-size: 16px;
        }

        .scenario-toolbar,
        .scenario-inline-actions,
        .scenario-node-actions,
        .scenario-slot-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
        }

        .scenario-toolbar .primary-button,
        .scenario-toolbar .secondary-button,
        .scenario-inline-actions .primary-button,
        .scenario-inline-actions .secondary-button {
            flex: 1 1 auto;
        }

        .scenario-inline-form,
        .scenario-validation,
        .scenario-conflict,
        .scenario-readonly {
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface-soft);
        }

        .scenario-validation,
        .scenario-conflict {
            border-color: var(--danger);
        }

        .scenario-validation ul {
            margin: 8px 0 0;
            padding-left: 20px;
        }

        .scenario-validation a {
            color: var(--danger);
        }

        .scenario-outline-section,
        .scenario-outline,
        .scenario-slot,
        .scenario-node-children {
            display: grid;
            gap: 10px;
        }

        .scenario-slot {
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface-soft);
        }

        .scenario-slot-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .scenario-slot-heading h4 {
            overflow-wrap: anywhere;
            font-size: 13px;
        }

        .scenario-slot-policy {
            color: var(--muted);
            font-size: 11px;
        }

        .scenario-node-list {
            display: grid;
            gap: 8px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .scenario-node {
            display: grid;
            gap: 9px;
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--surface);
        }

        .scenario-node:focus-within {
            border-color: var(--focus);
            box-shadow: 0 0 0 2px var(--accent-soft);
        }

        .scenario-node-kind {
            color: var(--muted);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .scenario-node-actions button,
        .scenario-slot-actions button {
            min-height: 34px;
            padding: 0 8px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            background: var(--surface);
            cursor: pointer;
            font-size: 12px;
            font-weight: 700;
        }

        .scenario-node-actions button:disabled,
        .scenario-slot-actions button:disabled {
            cursor: default;
            opacity: 0.45;
        }

        .scenario-node-children {
            padding-left: 10px;
            border-left: 2px solid var(--border);
        }

        .scenario-empty-slot {
            color: var(--muted);
            font-size: 12px;
            font-style: italic;
        }

        .scenario-node-field {
            display: grid;
            gap: 5px;
        }

        .scenario-root-arguments {
            display: grid;
            gap: 8px;
            margin-bottom: 12px;
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--surface-soft);
        }

        .scenario-node-field textarea,
        .scenario-text-input {
            min-height: 76px;
            resize: vertical;
        }

        .scenario-node-field.checkbox-field {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .scenario-node-field.checkbox-field input {
            width: 18px;
            min-height: 18px;
        }

        @media (max-width: 760px) {
            .scenario-authoring {
                padding: 12px;
            }

            .scenario-authoring-header,
            .scenario-outline-heading,
            .scenario-node-heading {
                align-items: stretch;
                flex-direction: column;
            }
        }
CSS;
    }
}
