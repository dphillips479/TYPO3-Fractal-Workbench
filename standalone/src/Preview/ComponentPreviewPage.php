<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use JsonException;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterPlan;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Dashboard\DashboardPanelView;
use Typo3Fractal\Dashboard\DashboardSnapshot;
use Typo3Fractal\Documentation\MarkdownRenderer;
use Typo3Fractal\Documentation\Localized\LocalizedDocumentationResolver;
use Typo3Fractal\Onboarding\OnboardingView;
use Typo3Fractal\Onboarding\OnboardingWorkspace;
use Typo3Fractal\Preview\Authoring\InspectorControlCatalog;
use Typo3Fractal\Preview\Authoring\ScenarioAuthoringController;
use Typo3Fractal\Preview\Authoring\ScenarioAuthoringState;
use Typo3Fractal\Preview\Authoring\ScenarioAuthoringView;
use Typo3Fractal\Preview\Document\PreviewDocumentPolicy;
use Typo3Fractal\Preview\Document\PreviewDocumentStrategyInterface;
use Typo3Fractal\Preview\Document\StaticPreviewDocumentStrategy;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;
use Typo3Fractal\Preview\Selection\AdapterChoice;
use Typo3Fractal\Preview\Selection\ReviewSelection;
use Typo3Fractal\Preview\Selection\SelectionDimension;

final readonly class ComponentPreviewPage
{
    public function __construct(
        private ComponentPreviewRenderer $renderer,
        private string $previewPath = '/preview',
        private ?string $exportPath = null,
        private ?string $scriptNonce = null,
        private ?string $styleNonce = null,
        private ?string $documentationPath = null,
        private MarkdownRenderer $markdownRenderer = new MarkdownRenderer(),
        private ?string $scenarioPath = null,
        private ScenarioAuthoringState $scenarioAuthoringState = new ScenarioAuthoringState(),
        private ScenarioAuthoringView $scenarioAuthoringView = new ScenarioAuthoringView(),
        private ScenarioAuthoringController $scenarioAuthoringController = new ScenarioAuthoringController(),
        private PreviewLabelCatalog $labels = new PreviewLabelCatalog(),
        private ?PreviewDocumentStrategyInterface $previewDocumentStrategy = null,
        private ?InspectorControlCatalog $inspectorControls = null,
        private ?DashboardSnapshot $dashboard = null,
        private DashboardPanelView $dashboardView = new DashboardPanelView(),
        private ?StandaloneAdapterPlan $adapterPlan = null,
        private ?EffectiveProjectConfiguration $projectConfiguration = null,
        private ?OnboardingWorkspace $onboarding = null,
        private OnboardingView $onboardingView = new OnboardingView(),
        private ?ResolvedFractalConfiguration $resolvedConfiguration = null,
        private ?string $configurationSnapshotPath = null,
        private ?ReviewSelection $reviewSelection = null,
        private ?string $initialComponent = null,
        private ?string $editorReviewPath = null,
        private string $documentationLocale = 'en',
        private LocalizedDocumentationResolver $localizedDocumentation = new LocalizedDocumentationResolver(),
        private ?string $accessibilityReviewPath = null,
        private ?string $nativeContentPath = null,
    ) {}

    public function render(): string
    {
        $documentPolicy = ($this->previewDocumentStrategy ?? new StaticPreviewDocumentStrategy())
            ->policy($this->renderer->previewAssets());
        $dashboard = $this->dashboard ?? DashboardSnapshot::fromRenderer(
            renderer: $this->renderer,
            policy: $documentPolicy,
            adapterPlan: $this->adapterPlan,
            projectConfiguration: $this->projectConfiguration,
            exportAvailable: $this->exportPath !== null && $this->renderer->capabilities()->supportsExportEndpoint,
        );
        $onboarding = $this->onboarding ?? OnboardingWorkspace::fromRenderer($this->renderer, $dashboard);
        $previewStyleNonce = $this->previewStyleNonce();
        $state = $this->encodedState($documentPolicy, $previewStyleNonce, $dashboard, $onboarding);

        $html = <<<'HTML'
<!doctype html>
<html lang="{{ languageTag }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ label:page.title }}</title>
    <style{{ styleNonce }}>
        :root {
            color-scheme: light;
            --surface: #ffffff;
            --surface-soft: #f7f8fa;
            --surface-strong: #eef1f4;
            --border: #d8dde3;
            --text: #18212b;
            --muted: #5d6875;
            --accent: #0f766e;
            --accent-hover: #0b5f59;
            --accent-text: #0b5f59;
            --accent-soft: rgba(15, 118, 110, 0.08);
            --focus: #0f766e;
            --danger: #b42318;
            --preview-canvas: #e9edf1;
            --preview-surface: #ffffff;
            --shadow: 0 12px 34px rgba(24, 33, 43, 0.08);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        :root[data-theme="dark"] {
            color-scheme: dark;
            --surface: #171b21;
            --surface-soft: #101419;
            --surface-strong: #252b33;
            --border: #3b444f;
            --text: #f1f4f6;
            --muted: #aeb8c3;
            --accent: #0f766e;
            --accent-hover: #115e59;
            --accent-text: #5eead4;
            --accent-soft: rgba(45, 212, 191, 0.12);
            --focus: #5eead4;
            --danger: #ff8a80;
            --preview-canvas: #0b0e12;
            --preview-surface: #11161c;
            --shadow: 0 16px 38px rgba(0, 0, 0, 0.34);
        }

        @media (prefers-color-scheme: dark) {
            :root:not([data-theme]) {
                color-scheme: dark;
                --surface: #171b21;
                --surface-soft: #101419;
                --surface-strong: #252b33;
                --border: #3b444f;
                --text: #f1f4f6;
                --muted: #aeb8c3;
                --accent: #0f766e;
                --accent-hover: #115e59;
                --accent-text: #5eead4;
                --accent-soft: rgba(45, 212, 191, 0.12);
                --focus: #5eead4;
                --danger: #ff8a80;
                --preview-canvas: #0b0e12;
                --preview-surface: #11161c;
                --shadow: 0 16px 38px rgba(0, 0, 0, 0.34);
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            height: 100dvh;
            min-height: 100dvh;
            overflow: hidden;
            color: var(--text);
            background: var(--surface-soft);
            font-size: 14px;
        }

        body.is-resizing,
        body.is-resizing * {
            cursor: ew-resize !important;
            user-select: none !important;
        }

        body.is-resizing iframe {
            pointer-events: none;
        }

        body.is-resizing-output,
        body.is-resizing-output * {
            cursor: ns-resize !important;
            user-select: none !important;
        }

        body.is-resizing-output iframe {
            pointer-events: none;
        }

        button,
        input,
        select,
        textarea {
            font: inherit;
        }

        .topbar {
            position: sticky;
            z-index: 10;
            top: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            min-height: 58px;
            padding: 0 20px;
            border-bottom: 1px solid var(--border);
            background: var(--surface);
        }

        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 0 1 auto;
            flex-wrap: wrap;
            justify-content: flex-end;
            min-width: 0;
        }

        .review-selection {
            position: relative;
        }

        .review-selection-popover {
            position: absolute;
            z-index: 45;
            top: calc(100% + 8px);
            right: 0;
            display: grid;
            gap: 14px;
            width: min(720px, calc(100vw - 24px));
            max-height: min(680px, calc(100dvh - 92px));
            overflow: auto;
            padding: 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .review-selection-grid,
        .adapter-choice-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px;
        }

        .review-selection-field {
            display: grid;
            gap: 5px;
        }

        .review-selection-field label {
            font-size: 12px;
            font-weight: 800;
        }

        .review-selection-field select {
            min-height: 38px;
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 7px 9px;
            color: var(--text);
            background: var(--surface);
        }

        .selection-source,
        .adapter-choice p,
        .adapter-choice dl {
            margin: 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.45;
        }

        .adapter-choice {
            display: grid;
            gap: 7px;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--surface-soft);
        }

        .adapter-choice[data-compatible="false"] {
            border-color: color-mix(in srgb, var(--danger) 45%, var(--border));
            opacity: 0.76;
        }

        .adapter-choice-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .adapter-choice-badge {
            padding: 2px 6px;
            border-radius: 4px;
            color: var(--accent-text);
            background: var(--accent-soft);
            font-size: 11px;
            font-weight: 800;
        }

        .adapter-choice dl {
            display: grid;
            grid-template-columns: max-content minmax(0, 1fr);
            gap: 3px 8px;
        }

        .adapter-choice dt {
            font-weight: 800;
        }

        .adapter-choice dd {
            margin: 0;
        }

        .review-share {
            justify-self: start;
        }

        .role-docs {
            position: relative;
        }

        .role-docs summary {
            min-height: 38px;
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            background: var(--surface);
            cursor: pointer;
            font-weight: 700;
            list-style: none;
        }

        .role-docs summary::-webkit-details-marker {
            display: none;
        }

        .role-docs nav {
            position: absolute;
            z-index: 40;
            top: calc(100% + 6px);
            right: 0;
            display: grid;
            width: min(280px, calc(100vw - 24px));
            padding: 6px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .role-docs nav button {
            width: 100%;
            padding: 8px 9px;
            border: 0;
            border-radius: 5px;
            color: var(--text);
            background: transparent;
            cursor: pointer;
            text-align: left;
            text-decoration: none;
        }

        .role-docs nav button:hover,
        .role-docs nav button:focus-visible {
            color: var(--accent-text);
            background: var(--accent-soft);
        }

        .backend-status {
            position: relative;
        }

        .backend-summary {
            display: flex;
            align-items: center;
            gap: 7px;
            min-height: 36px;
            padding: 0 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--muted);
            background: var(--surface-soft);
            font-size: 12px;
            list-style: none;
            white-space: nowrap;
            cursor: pointer;
        }

        .backend-summary::-webkit-details-marker {
            display: none;
        }

        .backend-summary::before {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--accent);
            content: '';
        }

        .backend-summary::after {
            width: 6px;
            height: 6px;
            margin-left: 2px;
            border-right: 1px solid currentColor;
            border-bottom: 1px solid currentColor;
            content: '';
            transform: rotate(45deg) translateY(-2px);
        }

        .backend-status[open] .backend-summary::after {
            transform: rotate(225deg) translate(-1px, -1px);
        }

        .backend-summary code,
        .backend-popover code {
            color: var(--text);
            font-family: ui-monospace, SFMono-Regular, Consolas, "Liberation Mono", monospace;
        }

        .backend-count {
            padding-left: 7px;
            border-left: 1px solid var(--border);
        }

        .backend-popover {
            position: absolute;
            z-index: 20;
            top: calc(100% + 8px);
            right: 0;
            width: min(330px, calc(100vw - 24px));
            padding: 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .backend-kicker,
        .backend-limitations-title {
            margin: 0;
            color: var(--muted);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .backend-name {
            margin: 4px 0 14px;
            font-size: 14px;
        }

        .backend-capability-list {
            display: grid;
            gap: 7px;
            margin: 8px 0 0;
            padding-left: 18px;
            color: var(--text);
        }

        .backend-capability-list li::marker {
            color: var(--danger);
        }

        .backend-complete {
            margin: 8px 0 0;
            color: var(--text);
        }

        .configuration-popover {
            width: min(720px, calc(100vw - 24px));
            max-height: min(640px, calc(100dvh - 88px));
            overflow: auto;
        }

        .configuration-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 6px 16px;
            margin: 5px 0 12px;
            color: var(--muted);
            font-size: 12px;
        }

        .configuration-table-wrap {
            overflow-x: auto;
        }

        .configuration-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
            text-align: left;
        }

        .configuration-table th,
        .configuration-table td {
            padding: 8px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }

        .configuration-table th {
            color: var(--muted);
            font-size: 11px;
            text-transform: uppercase;
        }

        .configuration-table code {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .configuration-status {
            font-weight: 700;
        }

        .configuration-download {
            display: inline-flex;
            align-items: center;
            min-height: 36px;
            margin-top: 12px;
            padding: 0 11px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--accent-text);
            text-decoration: none;
        }

        .configuration-download:hover,
        .configuration-download:focus-visible {
            background: var(--accent-soft);
        }

        .brand {
            flex: 0 0 auto;
            display: flex;
            align-items: baseline;
            gap: 10px;
            min-width: 0;
        }

        .brand strong {
            white-space: nowrap;
            font-size: 17px;
            font-weight: 700;
        }

        .brand span {
            flex: 0 0 auto;
            color: var(--muted);
            font-size: 13px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .shell {
            display: grid;
            grid-template-columns: minmax(220px, 280px) minmax(0, 1fr) minmax(260px, 360px);
            height: calc(100dvh - 58px);
            min-height: 0;
            overflow: hidden;
        }

        .sidebar,
        .controls,
        .preview {
            min-width: 0;
        }

        .sidebar,
        .controls {
            position: sticky;
            top: 58px;
            align-self: start;
            height: calc(100dvh - 58px);
            overflow-y: auto;
            background: var(--surface);
            border-color: var(--border);
        }

        .sidebar {
            display: grid;
            grid-template-rows: auto auto minmax(0, 1fr);
            overflow: hidden;
            border-right: 1px solid var(--border);
        }

        .controls {
            border-left: 1px solid var(--border);
        }

        .panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            min-height: 50px;
            padding: 0 16px;
            border-bottom: 1px solid var(--border);
        }

        .panel-header h2 {
            margin: 0;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--muted);
        }

        .component-search-wrap {
            position: relative;
            width: 100%;
        }

        .component-search {
            width: 100%;
            min-height: 38px;
            padding: 8px 34px 8px 11px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            background: var(--surface-soft);
        }

        .component-search-wrap::after {
            position: absolute;
            top: 50%;
            right: 12px;
            width: 10px;
            height: 10px;
            border: 2px solid var(--muted);
            border-radius: 50%;
            content: "";
            pointer-events: none;
            transform: translateY(-65%);
        }

        .component-search-wrap::before {
            position: absolute;
            z-index: 1;
            top: calc(50% + 5px);
            right: 9px;
            width: 7px;
            height: 2px;
            background: var(--muted);
            content: "";
            pointer-events: none;
            transform: rotate(45deg);
        }

        .component-list {
            display: grid;
            align-content: start;
            gap: 16px;
            min-height: 0;
            overflow-y: auto;
            padding: 12px;
            scrollbar-gutter: stable;
        }

        .component-section {
            display: grid;
            gap: 6px;
        }

        .component-section-heading {
            margin: 0;
        }

        .component-section-toggle {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 8px;
            width: 100%;
            min-height: 32px;
            padding: 4px 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--muted);
            background: var(--surface-soft);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-align: left;
            text-transform: uppercase;
            cursor: pointer;
        }

        .component-section-toggle:hover {
            color: var(--text);
            background: var(--surface-strong);
        }

        .component-section-toggle::after {
            width: 7px;
            height: 7px;
            border-right: 2px solid currentColor;
            border-bottom: 2px solid currentColor;
            content: "";
            transform: rotate(45deg) translate(-1px, -1px);
            transition: transform 180ms ease;
        }

        .component-section-toggle[aria-expanded="true"]::after {
            transform: rotate(225deg) translate(-1px, -1px);
        }

        .component-section-items {
            display: grid;
            gap: 4px;
        }

        .component-section-items[hidden] {
            display: none;
        }

        .component-group {
            display: grid;
            gap: 3px;
        }

        .component-group-toggle {
            position: relative;
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto auto;
            align-items: center;
            gap: 8px;
            width: 100%;
            min-height: 44px;
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface-strong);
            color: var(--text);
            text-align: left;
            cursor: pointer;
        }

        .component-group-toggle:hover {
            border-color: var(--accent);
            background: var(--accent-soft);
        }

        .component-group-toggle::after {
            width: 7px;
            height: 7px;
            border-right: 2px solid currentColor;
            border-bottom: 2px solid currentColor;
            content: "";
            transform: rotate(45deg) translate(-1px, -1px);
            transition: transform 180ms ease;
        }

        .component-group-toggle[aria-expanded="true"]::after {
            transform: rotate(225deg) translate(-1px, -1px);
        }

        .component-group-name {
            overflow: hidden;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .component-group-count {
            color: var(--muted);
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }

        .component-variant-list {
            display: grid;
            gap: 3px;
            margin: 0 0 3px 13px;
            padding-left: 11px;
            border-left: 1px solid var(--border);
        }

        .component-variant-list[hidden] {
            display: none;
        }

        .component-variant-list .component-button {
            min-height: 38px;
            padding-left: 10px;
        }

        .component-button {
            width: 100%;
            min-height: 40px;
            padding: 8px 10px;
            border: 1px solid transparent;
            border-radius: 6px;
            background: transparent;
            color: var(--text);
            text-align: left;
            cursor: pointer;
        }

        .component-button:hover {
            background: var(--surface-soft);
        }

        .component-button[aria-current="true"] {
            border-color: var(--accent);
            background: var(--accent-soft);
            color: var(--accent-text);
            font-weight: 700;
        }

        .preview {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            grid-template-rows: auto auto auto minmax(0, 1fr);
            height: 100%;
            min-height: 0;
            overflow: hidden;
            background: var(--surface-soft);
        }

        .preview-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            min-height: 58px;
            padding: 0 18px;
            border-bottom: 1px solid var(--border);
            background: var(--surface);
        }

        .component-heading {
            min-width: 0;
        }

        .component-heading strong,
        .component-heading span {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .component-heading span {
            margin-top: 2px;
            color: var(--muted);
            font-size: 12px;
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 0 0 auto;
        }

        .viewport-tools {
            position: relative;
            display: flex;
            align-items: center;
            gap: 6px;
            padding-right: 10px;
            border-right: 1px solid var(--border);
        }

        .viewport-size {
            min-width: 92px;
            min-height: 30px;
            padding: 0 8px;
            border: 1px solid transparent;
            border-radius: 6px;
            color: var(--muted);
            background: transparent;
            font-size: 12px;
            font-variant-numeric: tabular-nums;
            text-align: right;
            white-space: nowrap;
            cursor: pointer;
        }

        .viewport-size:hover,
        .viewport-size[aria-expanded="true"] {
            border-color: var(--border);
            color: var(--text);
            background: var(--surface-soft);
        }

        .viewport-editor {
            position: absolute;
            z-index: 5;
            top: calc(100% + 8px);
            right: 0;
            display: grid;
            grid-template-columns: 1fr 1fr;
            width: min(280px, calc(100vw - 24px));
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            gap: 10px;
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .viewport-editor[hidden] { display: none; }

        .viewport-editor label {
            display: grid;
            gap: 5px;
            color: var(--muted);
            font-size: 11px;
            font-weight: 700;
        }

        .viewport-editor input {
            min-width: 0;
            min-height: 38px;
            padding: 7px 8px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            background: var(--surface);
            font-size: 16px;
        }

        .viewport-editor-actions {
            display: flex;
            grid-column: 1 / -1;
            justify-content: flex-end;
            gap: 8px;
        }

        .status {
            min-width: 78px;
            color: var(--muted);
            font-size: 12px;
            text-align: right;
        }

        .export-portability {
            max-width: 180px;
            color: var(--warning-text, #8a4b08);
            font-size: 11px;
            font-weight: 700;
            line-height: 1.3;
            text-align: right;
        }

        .export-portability[hidden] { display: none; }

        .status.error {
            color: var(--danger);
        }

        .primary-button {
            min-height: 34px;
            padding: 0 12px;
            border: 1px solid var(--accent);
            border-radius: 6px;
            background: var(--accent);
            color: #ffffff;
            cursor: pointer;
            font-weight: 700;
        }

        .primary-button:hover {
            background: var(--accent-hover);
        }

        .primary-button:disabled {
            cursor: wait;
            opacity: 0.65;
        }

        .secondary-button,
        .theme-toggle,
        .fit-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 34px;
            padding: 0 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface);
            color: var(--text);
            cursor: pointer;
            font-weight: 700;
        }

        .secondary-button:hover,
        .theme-toggle:hover,
        .fit-button:hover:not(:disabled) {
            background: var(--surface-strong);
        }

        .theme-toggle {
            min-height: 44px;
        }

        .theme-icon {
            width: 17px;
            height: 17px;
            flex: 0 0 auto;
        }

        .theme-icon-moon {
            display: none;
        }

        :root[data-theme="dark"] .theme-icon-sun {
            display: none;
        }

        :root[data-theme="dark"] .theme-icon-moon {
            display: block;
        }

        .fit-button {
            min-height: 30px;
            padding: 0 8px;
            font-size: 12px;
        }

        .fit-button:disabled {
            cursor: default;
            opacity: 0.52;
        }

        .secondary-button[hidden] {
            display: none;
        }

        .frame-wrap {
            contain: paint;
            isolation: isolate;
            block-size: clamp(272px, 44dvh, 560px);
            padding: 16px;
            min-width: 0;
            min-height: 0;
            overflow: hidden;
            background: var(--preview-canvas);
        }

        .frame-canvas,
        .viewport-frame,
        .viewport-clip {
            height: 100%;
            min-height: 240px;
        }

        .frame-canvas {
            position: relative;
            min-width: 0;
        }

        .viewport-frame {
            position: relative;
            width: 100%;
            max-width: 100%;
        }

        .viewport-clip {
            overflow: hidden;
            border-radius: 6px;
            background: var(--preview-surface);
            box-shadow: inset 0 0 0 1px var(--border), var(--shadow);
        }

        iframe {
            display: block;
            width: 100%;
            height: 100%;
            border: 0;
            background: var(--preview-surface);
        }

        .resize-handle {
            position: absolute;
            z-index: 2;
            top: 0;
            right: -12px;
            bottom: 0;
            width: 24px;
            cursor: ew-resize;
            touch-action: none;
        }

        .resize-handle::after {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 3px;
            height: 52px;
            border-radius: 3px;
            background: var(--border);
            box-shadow: 0 0 0 3px var(--surface);
            content: "";
            transform: translate(-50%, -50%);
            transition: background-color 160ms ease, height 160ms ease;
        }

        .resize-handle:hover::after,
        .resize-handle:focus-visible::after,
        .resize-handle[data-dragging="true"]::after {
            height: 72px;
            background: var(--focus);
        }

        pre {
            margin: 0;
            overflow: auto;
            color: var(--text);
            white-space: pre-wrap;
            word-break: break-word;
        }

        .output-resize-handle {
            position: relative;
            min-height: 13px;
            border-block: 1px solid var(--border);
            background: var(--surface-soft);
            cursor: ns-resize;
            touch-action: none;
        }

        .output-resize-handle::after {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 54px;
            height: 3px;
            border-radius: 3px;
            background: var(--border);
            content: "";
            transform: translate(-50%, -50%);
        }

        .output-resize-handle:hover::after,
        .output-resize-handle:focus-visible::after,
        .output-resize-handle[data-dragging="true"]::after {
            background: var(--focus);
        }

        .output-panel {
            display: grid;
            grid-template-rows: auto minmax(0, 1fr);
            min-height: 0;
            overflow: hidden;
            background: var(--surface);
        }

        .output-tabs {
            display: flex;
            overflow-x: auto;
            padding-inline: 14px;
            border-bottom: 1px solid var(--border);
            gap: 4px;
        }

        .output-tab {
            min-height: 44px;
            padding: 0 12px;
            border: 0;
            border-bottom: 3px solid transparent;
            color: var(--muted);
            background: transparent;
            font-weight: 700;
            white-space: nowrap;
            cursor: pointer;
        }

        .output-tab[aria-selected="true"] {
            border-bottom-color: var(--accent);
            color: var(--accent-text);
        }

        .output-tab-panel {
            height: 100%;
            min-height: 0;
            overflow: auto;
            padding: 18px;
        }

        .output-tab-panel[hidden] { display: none; }

        .output-code {
            min-height: 174px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            line-height: 1.55;
        }

        .documentation-sections {
            display: grid;
            gap: 24px;
        }

        .documentation-section {
            display: grid;
            gap: 10px;
            max-width: 78ch;
        }

        .documentation-section + .documentation-section {
            padding-top: 24px;
            border-top: 1px solid var(--border);
        }

        .documentation-section-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 12px;
            color: var(--muted);
            font-size: 12px;
        }

        .documentation-section-role {
            padding: 3px 7px;
            border-radius: 4px;
            color: var(--accent-text);
            background: var(--accent-soft);
            font-weight: 800;
        }

        .documentation-section :where(h1, h2, h3, p, ul, ol, pre) {
            margin-block: 0;
        }

        .documentation-section > div {
            display: grid;
            gap: 10px;
        }

        .documentation-section pre {
            padding: 12px;
            border-radius: 6px;
            background: var(--surface-soft);
        }

        .css-variable-table {
            width: 100%;
            border-collapse: collapse;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
        }

        .css-variable-table :where(th, td) {
            padding: 9px 10px;
            border-bottom: 1px solid var(--border);
            text-align: left;
            vertical-align: top;
        }

        .css-variable-table th {
            position: sticky;
            top: 0;
            background: var(--surface);
        }

        .css-variable-table td:first-child {
            color: var(--accent-text);
            white-space: nowrap;
        }

        .controls-form {
            display: grid;
            gap: 10px;
            padding: 12px;
        }

        .context-component {
            overflow: hidden;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--surface);
        }

        .context-component-heading {
            margin: 0;
        }

        .context-component-toggle {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            align-items: center;
            gap: 9px;
            width: 100%;
            min-height: 48px;
            padding: 8px 10px;
            border: 0;
            color: var(--text);
            background: var(--surface-soft);
            text-align: left;
            cursor: pointer;
        }

        .context-component-toggle:hover {
            background: var(--surface-strong);
        }

        .context-component-toggle::before {
            width: 7px;
            height: 7px;
            border-right: 2px solid currentColor;
            border-bottom: 2px solid currentColor;
            content: "";
            transform: rotate(-45deg);
            transition: transform 180ms ease;
        }

        .context-component-toggle[aria-expanded="true"]::before {
            transform: rotate(45deg) translate(-2px, -2px);
        }

        .context-component-name {
            overflow: hidden;
            font-weight: 750;
            text-overflow: ellipsis;
        }

        .context-component-role {
            padding: 3px 6px;
            border-radius: 4px;
            color: var(--muted);
            background: var(--surface);
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .context-component-fields {
            display: grid;
            gap: 14px;
            padding: 14px 12px;
            border-top: 1px solid var(--border);
        }

        .context-component-fields[hidden] {
            display: none;
        }

        .context-component-fields .empty-state {
            padding: 2px;
        }

        .field {
            display: grid;
            gap: 6px;
        }

        .field label {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            color: var(--text);
            font-weight: 700;
        }

        .field label span {
            color: var(--muted);
            font-size: 12px;
            font-weight: 600;
        }

        .field input[type="text"],
        .field input[type="number"],
        .field select,
        .field textarea {
            width: 100%;
            min-height: 36px;
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 8px 10px;
            background: var(--surface);
            color: var(--text);
        }

        .field textarea {
            min-height: 96px;
            resize: vertical;
        }

        .control-help,
        .control-provider,
        .control-error {
            margin: 0;
            font-size: 12px;
            line-height: 1.45;
        }

        .control-help {
            color: var(--muted);
        }

        .control-provider {
            color: var(--accent-text);
        }

        .control-error {
            padding: 8px 10px;
            border: 1px solid color-mix(in srgb, var(--danger) 35%, var(--border));
            border-radius: 6px;
            color: var(--danger);
            background: color-mix(in srgb, var(--danger) 7%, var(--surface));
        }

        .field input[readonly],
        .scenario-node-field input[readonly] {
            color: var(--muted);
            background: var(--surface-strong);
            cursor: default;
        }

        .checkbox-field {
            display: flex;
            align-items: center;
            gap: 9px;
            min-height: 36px;
        }

        .checkbox-field input {
            width: 18px;
            height: 18px;
            accent-color: var(--accent);
        }

        .empty-state {
            padding: 18px;
            color: var(--muted);
        }

        .primary-button:focus-visible,
        .secondary-button:focus-visible,
        .theme-toggle:focus-visible,
        .backend-summary:focus-visible,
        .fit-button:focus-visible,
        .viewport-size:focus-visible,
        .viewport-editor input:focus-visible,
        .component-search:focus-visible,
        .component-section-toggle:focus-visible,
        .component-group-toggle:focus-visible,
        .component-button:focus-visible,
        .context-component-toggle:focus-visible,
        .output-tab:focus-visible,
        .field input:focus-visible,
        .field select:focus-visible,
        .field textarea:focus-visible,
        .resize-handle:focus-visible,
        .output-resize-handle:focus-visible {
            outline: 2px solid var(--focus);
            outline-offset: 2px;
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        @media (max-width: 960px) {
            body {
                height: auto;
                overflow: auto;
            }

            .shell {
                grid-template-columns: minmax(0, 1fr);
                height: auto;
                min-height: calc(100dvh - 58px);
                overflow: visible;
            }

            .sidebar,
            .controls {
                position: static;
                height: auto;
                overflow: visible;
                border: 0;
            }

            .sidebar {
                grid-template-rows: auto auto auto;
                border-bottom: 1px solid var(--border);
            }

            .topbar {
                position: static;
            }

            .component-list {
                max-height: min(360px, 40dvh);
                overflow-y: auto;
            }

            .controls {
                border-top: 1px solid var(--border);
            }

            .preview {
                grid-template-rows: auto auto auto auto;
                height: auto;
                min-height: 760px;
                overflow: visible;
            }

            .frame-wrap {
                block-size: clamp(360px, 56dvh, 760px);
            }

            .output-panel {
                display: block;
                min-height: 260px;
                overflow: visible;
            }

            .output-tab-panel {
                height: auto;
                min-height: 210px;
                max-height: 520px;
            }

            .field input[type="text"],
            .field input[type="number"],
            .field select,
            .field textarea,
            .component-search {
                font-size: 16px;
            }
        }

        @media (max-width: 640px) {
            .topbar {
                flex-wrap: wrap;
                padding: 8px 12px;
            }

            .theme-toggle-label {
                display: none;
            }

            .backend-summary-label,
            .backend-count {
                display: none;
            }

            .backend-status {
                position: static;
            }

            .backend-popover {
                top: calc(100% + 8px);
                right: 12px;
                left: 12px;
                width: auto;
                max-height: calc(100dvh - 132px);
                overflow-y: auto;
            }

            .brand {
                min-height: 44px;
            }

            .topbar-actions {
                flex: 1 1 auto;
                flex-wrap: wrap;
                justify-content: flex-end;
            }

            .theme-toggle {
                width: 44px;
                padding: 0;
            }

            .preview-toolbar {
                align-items: flex-start;
                flex-wrap: wrap;
                padding: 10px 12px;
            }

            .component-heading,
            .toolbar-actions {
                width: 100%;
            }

            .toolbar-actions {
                flex-wrap: wrap;
                justify-content: space-between;
                min-width: 0;
            }

            .viewport-tools {
                flex: 1 1 190px;
                flex-wrap: wrap;
                min-width: 0;
            }

            .status {
                min-width: 0;
                margin-left: auto;
            }

            .frame-wrap {
                padding: 12px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .resize-handle::after,
            .component-section-toggle::after,
            .component-group-toggle::after,
            .context-component-toggle::before,
            .output-resize-handle::after {
                transition: none;
            }
        }
{{ onboardingStyles }}
{{ dashboardStyles }}
{{ authoringStyles }}
    </style>
</head>
<body>
    <header class="topbar">
        <div class="brand">
            <strong>TYPO3 Fractal</strong>
            <span id="componentCount"></span>
        </div>
<div class="topbar-actions">
{{ reviewSelectionMarkup }}
{{ backendStatusMarkup }}
{{ effectiveConfigurationMarkup }}
{{ securityStatusMarkup }}
{{ onboardingButtonMarkup }}
{{ dashboardButtonMarkup }}
{{ roleDocumentationMarkup }}
            <button class="theme-toggle" type="button" id="themeToggle" role="switch" aria-checked="false" aria-label="{{ label:theme.color }}">
                <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="4"></circle>
                    <path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.66 6.34l1.41-1.41"></path>
                </svg>
                <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                </svg>
                <span class="theme-toggle-label" id="themeToggleLabel">{{ label:theme.light }}</span>
            </button>
            <a class="secondary-button" href="{{ documentationPath }}" id="documentationButton"{{ documentationHidden }}>{{ label:action.documentation }}</a>
            <a class="secondary-button" href="{{ nativeContentPath }}" id="nativeContentButton"{{ nativeContentHidden }}>{{ label:native.title }}</a>
            <a class="secondary-button" href="{{ editorReviewPath }}" id="editorReviewButton"{{ editorReviewHidden }}>{{ label:action.editorGuide }}</a>
            <a class="secondary-button" href="{{ accessibilityReviewPath }}" id="accessibilityReviewButton"{{ accessibilityReviewHidden }}>{{ label:action.accessibility }}</a>
            <button class="primary-button" type="button" id="renderButton">{{ label:action.render }}</button>
        </div>
    </header>
{{ onboardingPanelMarkup }}
{{ dashboardPanelMarkup }}
    <main class="shell">
        <nav class="sidebar" aria-label="{{ label:navigation.components }}">
            <div class="panel-header">
                <div class="component-search-wrap">
                    <label class="sr-only" for="componentSearch">{{ label:search.label }}</label>
                    <input class="component-search" id="componentSearch" type="search" placeholder="{{ label:search.placeholder }}" autocomplete="off" />
                </div>
            </div>
{{ dashboardFilterMarkup }}
            <p class="sr-only" id="componentSearchStatus" aria-live="polite"></p>
            <div class="component-list" id="componentList"></div>
        </nav>
        <section class="preview" aria-label="{{ label:preview.label }}">
            <div class="preview-toolbar">
                <div class="component-heading">
                    <strong id="componentTitle"></strong>
                    <span id="componentPath"></span>
                </div>
                <div class="toolbar-actions">
                    <div class="viewport-tools" aria-label="{{ label:preview.viewport }}">
                        <button class="viewport-size" type="button" id="viewportSize" aria-expanded="false" aria-controls="viewportEditor">0 × 0</button>
                        <form class="viewport-editor" id="viewportEditor" hidden>
                            <label for="viewportWidth">{{ label:preview.width }} <input id="viewportWidth" name="width" type="number" min="240" step="1" inputmode="numeric" required /></label>
                            <label for="viewportHeight">{{ label:preview.height }} <input id="viewportHeight" name="height" type="number" min="240" step="1" inputmode="numeric" required /></label>
                            <div class="viewport-editor-actions">
                                <button class="fit-button" type="button" id="cancelViewportButton">{{ label:action.cancel }}</button>
                                <button class="primary-button" type="submit">{{ label:action.apply }}</button>
                            </div>
                        </form>
                        <button class="fit-button" type="button" id="fitViewportButton" disabled>{{ label:action.fit }}</button>
                    </div>
                    <button class="secondary-button" type="button" id="exportButton" hidden>{{ label:action.export }}</button>
                    <span class="sr-only export-portability" id="exportPortability" hidden>{{ label:export.requiresTypo3 }}</span>
                    <span class="status" id="status" role="status" aria-live="polite">{{ label:status.ready }}</span>
                </div>
            </div>
            <div class="frame-wrap" id="frameWrap">
                <div class="frame-canvas" id="frameCanvas">
                    <div class="viewport-frame" id="viewportFrame">
                        <div class="viewport-clip">
                            <iframe id="previewFrame" title="{{ label:preview.frameTitle }}" sandbox="{{ previewSandbox }}" referrerpolicy="no-referrer"></iframe>
                        </div>
                        <div class="resize-handle" id="resizeHandle" role="separator" aria-label="{{ label:preview.resizeWidth }}" aria-orientation="vertical" aria-valuemin="320" aria-valuemax="320" aria-valuenow="320" tabindex="0">
                            <span class="sr-only">{{ label:preview.resizeWidthHelp }}</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="output-resize-handle" id="outputResizeHandle" role="separator" aria-label="{{ label:preview.resizeOutput }}" aria-orientation="horizontal" aria-valuemin="240" aria-valuemax="900" aria-valuenow="560" tabindex="0"><span class="sr-only">{{ label:preview.resizeOutputHelp }}</span></div>
            <section class="output-panel" aria-label="{{ label:output.label }}">
                <div class="output-tabs" role="tablist" aria-label="{{ label:output.tabs }}">
                    <button class="output-tab" type="button" id="documentationTab" role="tab" aria-selected="true" aria-controls="documentationPanel" data-output-tab="documentation">{{ label:action.documentation }}</button>
                    <button class="output-tab" type="button" id="htmlTab" role="tab" aria-selected="false" aria-controls="htmlPanel" data-output-tab="html" tabindex="-1">{{ label:output.html }}</button>
                    <button class="output-tab" type="button" id="stylesTab" role="tab" aria-selected="false" aria-controls="stylesPanel" data-output-tab="styles" tabindex="-1">{{ label:output.styles }}</button>
                    <button class="output-tab" type="button" id="variablesTab" role="tab" aria-selected="false" aria-controls="variablesPanel" data-output-tab="variables" tabindex="-1">{{ label:output.variables }}</button>
                </div>
                <div class="output-tab-panel documentation-sections" id="documentationPanel" role="tabpanel" aria-labelledby="documentationTab"></div>
                <div class="output-tab-panel" id="htmlPanel" role="tabpanel" aria-labelledby="htmlTab" hidden><pre class="output-code" id="htmlOutput"></pre></div>
                <div class="output-tab-panel" id="stylesPanel" role="tabpanel" aria-labelledby="stylesTab" hidden><pre class="output-code" id="stylesOutput"></pre></div>
                <div class="output-tab-panel" id="variablesPanel" role="tabpanel" aria-labelledby="variablesTab" hidden><div id="variablesOutput"></div></div>
            </section>
        </section>
        <aside class="controls" aria-label="{{ label:inspector.label }}">
{{ inspectorMarkup }}
        </aside>
    </main>
    <script type="application/json" id="dphillips-state"{{ scriptNonce }}>{{ state }}</script>
    <script{{ scriptNonce }}>
        (() => {
            const state = JSON.parse(document.getElementById('dphillips-state').textContent);
            const previewStyleNonce = {{ previewStyleNonce }};
            function uiLabel(key, replacements = {}) {
                let message = Object.prototype.hasOwnProperty.call(state.labels, key) ? state.labels[key] : key;
                for (const [name, value] of Object.entries(replacements)) {
                    message = message.replaceAll('{' + name + '}', String(value));
                }
                return message;
            }
            const themeStorageKey = 'dphillips-color-theme';
            const preferredTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            const selectedThemeDimension = state.reviewSelection
                ? state.reviewSelection.dimensions.find((dimension) => dimension.key === 'theme')
                : null;
            let currentTheme = preferredTheme;
            try {
                const storedTheme = window.localStorage.getItem(themeStorageKey);
                if (storedTheme === 'light' || storedTheme === 'dark') {
                    currentTheme = storedTheme;
                }
            } catch (error) {
                // Storage may be unavailable in privacy-focused browser contexts.
            }
            if (selectedThemeDimension && ['light', 'dark'].includes(selectedThemeDimension.selected)) {
                currentTheme = selectedThemeDimension.selected;
            }
            document.documentElement.dataset.theme = currentTheme;
            const sidebar = document.querySelector('.sidebar');
            const componentList = document.getElementById('componentList');
            const componentSearch = document.getElementById('componentSearch');
            const componentSearchStatus = document.getElementById('componentSearchStatus');
            const controlsForm = document.getElementById('controlsForm');
            const componentCount = document.getElementById('componentCount');
            const componentTitle = document.getElementById('componentTitle');
            const componentPath = document.getElementById('componentPath');
            const status = document.getElementById('status');
            const frame = document.getElementById('previewFrame');
            function accessiblePreviewDocument() {
                if (state.previewSecurity.mode === 'interactive') return null;
                try {
                    return frame.contentDocument;
                } catch (error) {
                    return null;
                }
            }
            const htmlOutput = document.getElementById('htmlOutput');
            const stylesOutput = document.getElementById('stylesOutput');
            const variablesOutput = document.getElementById('variablesOutput');
            const documentationPanel = document.getElementById('documentationPanel');
            const outputTabs = Array.from(document.querySelectorAll('[data-output-tab]'));
            const outputPanels = Array.from(document.querySelectorAll('.output-tab-panel[role="tabpanel"]'));
            const renderButton = document.getElementById('renderButton');
            const exportButton = document.getElementById('exportButton');
            const exportPortability = document.getElementById('exportPortability');
            const themeToggle = document.getElementById('themeToggle');
            const themeToggleLabel = document.getElementById('themeToggleLabel');
            const preview = document.querySelector('.preview');
            const previewToolbar = document.querySelector('.preview-toolbar');
            const frameCanvas = document.getElementById('frameCanvas');
            const frameWrap = document.getElementById('frameWrap');
            const viewportFrame = document.getElementById('viewportFrame');
            const viewportSize = document.getElementById('viewportSize');
            const viewportEditor = document.getElementById('viewportEditor');
            const viewportWidth = document.getElementById('viewportWidth');
            const viewportHeight = document.getElementById('viewportHeight');
            const cancelViewportButton = document.getElementById('cancelViewportButton');
            const fitViewportButton = document.getElementById('fitViewportButton');
            const resizeHandle = document.getElementById('resizeHandle');
            const outputResizeHandle = document.getElementById('outputResizeHandle');
            const outputTabsContainer = document.querySelector('.output-tabs');
            let currentIdentifier = state.initialComponent;
            let renderTimer = 0;
            let lastRenderedHtml = null;
            let lastRenderedAssets = [];
            let manualViewportWidth = null;
            let manualViewportHeight = null;
            let resizeSession = null;
            let outputResizeSession = null;
            let activeRenderController = null;
            let componentSearchQuery = '';
            const selectedLibraryDimension = state.reviewSelection
                ? state.reviewSelection.dimensions.find((dimension) => dimension.key === 'library')
                : null;
            let activeLibraryFilter = selectedLibraryDimension ? selectedLibraryDimension.selected : 'workspace';
            let activeCategoryFilter = 'all';
            let activeLifecycleFilter = 'all';
            let activeTagFilter = 'all';
            let scenarioAuthoring = null;

            const componentByIdentifier = new Map(state.components.map((component) => [component.identifier, component]));
            const componentGroups = [];
            const componentGroupByIdentifier = new Map();
            for (const component of state.components) {
                const groupIdentifier = component.variant ? component.variant.componentIdentifier : component.identifier;
                let group = componentGroupByIdentifier.get(groupIdentifier);
                if (!group) {
                    group = {
                        identifier: groupIdentifier,
                        displayName: component.variant ? component.variant.componentDisplayName : component.displayName,
                        structure: component.structure,
                        components: [],
                        hasVariants: false
                    };
                    componentGroupByIdentifier.set(groupIdentifier, group);
                    componentGroups.push(group);
                }
                group.components.push(component);
                group.hasVariants = group.hasVariants || Boolean(component.variant);
            }
            const initialComponent = componentByIdentifier.get(currentIdentifier);
            const expandedComponentGroups = new Set();
            const expandedComponentSections = new Set();
            const componentListScrollPositions = new Map();
            const expandedContextComponents = new Set(initialComponent ? [initialComponent.scopeToken + '-1'] : []);
            const contextControlValues = new Map();
            const instanceOverrides = new Map();
            const rootContextOverrides = { arguments: {}, slots: {} };
            let renderedInstances = [];
            let baseContextSignature = '';
            let contextRevision = 0;
            let activeBaseContext = null;

            componentCount.textContent = state.components.length === 1
                ? uiLabel('component.one')
                : uiLabel('component.many', { count: state.components.length });
            exportButton.hidden = !state.exportPath;
            exportPortability.hidden = !state.exportPath || state.backend.capabilities.exportIsSelfContained;
            if (!exportPortability.hidden) {
                exportButton.title = uiLabel('export.requiresTypo3');
                exportButton.setAttribute('aria-describedby', 'exportPortability');
            }

            function previewThemeStyles() {
                const colors = currentTheme === 'dark'
                    ? {
                        surface: '#11161c',
                        surfaceSoft: '#171d24',
                        surfaceStrong: '#252d36',
                        border: '#3b4652',
                        text: '#f1f4f6',
                        muted: '#aeb8c3',
                        accent: '#2dd4bf'
                    }
                    : {
                        surface: '#ffffff',
                        surfaceSoft: '#f7f8fa',
                        surfaceStrong: '#eef1f4',
                        border: '#d8dde3',
                        text: '#18212b',
                        muted: '#5d6875',
                        accent: '#0f766e'
                    };

                return [
                    ':root {',
                    'color-scheme: ' + currentTheme + ';',
                    '--fractal-preview-surface: ' + colors.surface + ';',
                    '--fractal-preview-surface-soft: ' + colors.surfaceSoft + ';',
                    '--fractal-preview-surface-strong: ' + colors.surfaceStrong + ';',
                    '--fractal-preview-border: ' + colors.border + ';',
                    '--fractal-preview-text: ' + colors.text + ';',
                    '--fractal-preview-muted: ' + colors.muted + ';',
                    '--fractal-preview-accent: ' + colors.accent + ';',
                    '--surface: var(--fractal-preview-surface);',
                    '--surface-soft: var(--fractal-preview-surface-soft);',
                    '--surface-strong: var(--fractal-preview-surface-strong);',
                    '--border: var(--fractal-preview-border);',
                    '--text: var(--fractal-preview-text);',
                    '--muted: var(--fractal-preview-muted);',
                    '--accent: var(--fractal-preview-accent);',
                    'background: var(--fractal-preview-surface);',
                    '}',
                    'html { min-height: 100%; background: var(--fractal-preview-surface); }',
                    'body { color: var(--fractal-preview-text); background: var(--fractal-preview-surface); }',
                    '[data-t3f-highlight="true"] { outline: 4px solid var(--fractal-preview-accent) !important; outline-offset: 4px !important; }'
                ].join('');
            }

            function instrumentComponentScopes(previewDocument) {
                const markerPattern = /^t3f-component-(start|end):([0-9a-f]+)(?::(i[0-9a-f]{64}))?$/;
                const walker = previewDocument.createTreeWalker(
                    previewDocument,
                    NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_COMMENT
                );
                const scopeStack = [];
                const scopeOccurrences = new Map();
                const markers = [];
                let node;
                while ((node = walker.nextNode())) {
                    if (node.nodeType === Node.COMMENT_NODE) {
                        const marker = node.data.trim().match(markerPattern);
                        if (!marker) continue;
                        markers.push(node);
                        if (marker[1] === 'start') {
                            const occurrence = (scopeOccurrences.get(marker[2]) || 0) + 1;
                            scopeOccurrences.set(marker[2], occurrence);
                            scopeStack.push({
                                scopeToken: marker[2],
                                instanceToken: marker[3] || marker[2] + '-' + occurrence
                            });
                        } else {
                            const matchingIndex = scopeStack.map((scope) => scope.scopeToken).lastIndexOf(marker[2]);
                            if (matchingIndex !== -1) {
                                scopeStack.splice(matchingIndex, 1);
                            }
                        }
                        continue;
                    }
                    if (scopeStack.length > 0) {
                        const activeScope = scopeStack[scopeStack.length - 1];
                        node.dataset.t3fComponentScope = activeScope.scopeToken;
                        node.dataset.t3fComponentInstance = activeScope.instanceToken;
                    }
                }
                for (const marker of markers) {
                    marker.remove();
                }
            }

            function safePreviewAssetAttributes(element, asset) {
                const attributes = asset && typeof asset.attributes === 'object' && !Array.isArray(asset.attributes)
                    ? asset.attributes
                    : {};
                const allowed = new Set(['async', 'defer', 'fetchpriority', 'media', 'nomodule', 'referrerpolicy']);
                for (const [name, value] of Object.entries(attributes)) {
                    if (!allowed.has(name) || (typeof value !== 'string' && typeof value !== 'boolean')) continue;
                    if (value === true) element.setAttribute(name, '');
                    if (typeof value === 'string') element.setAttribute(name, value);
                }
                for (const [field, name] of [['integrity', 'integrity'], ['media', 'media'], ['mimeType', 'type'], ['crossOrigin', 'crossorigin']]) {
                    if (typeof asset[field] === 'string') element.setAttribute(name, asset[field]);
                }
            }

            function previewResourceUrl(uri) {
                if (typeof uri !== 'string' || uri.trim() === '') return uri;
                const assetOrigin = state.previewSecurity.mode === 'interactive'
                    ? (state.previewSecurity.documentOrigin || window.location.origin)
                    : window.location.origin;
                const resolved = new URL(uri, assetOrigin + '/');
                if (state.previewSecurity.mode === 'interactive' && state.previewSecurity.documentOrigin
                    && resolved.hostname === window.location.hostname
                ) {
                    return new URL(resolved.pathname + resolved.search + resolved.hash, assetOrigin + '/').href;
                }
                return resolved.href;
            }

            function injectPreviewAssets(previewDocument, assets) {
                if (!Array.isArray(assets)) return;
                for (const asset of assets) {
                    if (!asset || asset.inject === false || asset.schemaVersion !== 1 || typeof asset.id !== 'string' || typeof asset.type !== 'string') continue;
                    let element = null;
                    if (asset.type === 'stylesheet' && typeof asset.uri === 'string') {
                        element = previewDocument.createElement('link');
                        element.rel = 'stylesheet';
                        element.href = previewResourceUrl(asset.uri);
                    } else if (asset.type === 'inline-style' && typeof asset.inlineContent === 'string') {
                        element = previewDocument.createElement('style');
                        element.textContent = asset.inlineContent;
                        if (previewStyleNonce) element.setAttribute('nonce', previewStyleNonce);
                    } else if ((asset.type === 'preload' || asset.type === 'font') && typeof asset.uri === 'string') {
                        element = previewDocument.createElement('link');
                        element.rel = 'preload';
                        element.href = previewResourceUrl(asset.uri);
                        element.as = asset.type === 'font'
                            ? 'font'
                            : (asset.mimeType === 'text/css' ? 'style' : (String(asset.mimeType || '').includes('javascript') ? 'script' : 'fetch'));
                    } else if (state.previewSecurity.mode === 'interactive'
                        && (asset.type === 'script' || asset.type === 'module')
                        && typeof asset.uri === 'string'
                    ) {
                        element = previewDocument.createElement('script');
                        element.src = previewResourceUrl(asset.uri);
                        if (asset.type === 'module') element.type = 'module';
                    }
                    if (!element) continue;
                    element.dataset.fractalAsset = asset.id;
                    safePreviewAssetAttributes(element, asset);
                    if (state.previewSecurity.mode === 'interactive' && typeof asset.uri === 'string') {
                        element.setAttribute('crossorigin', 'anonymous');
                        if (previewStyleNonce) element.setAttribute('nonce', previewStyleNonce);
                    }
                    if (asset.type === 'module') element.type = 'module';
                    previewDocument.head.append(element);
                }
            }

            function previewCspForAssets(assets) {
                const directives = state.previewSecurity.csp.split(';').map((directive) => directive.trim());
                const sources = { 'style-src': new Set(), 'script-src': new Set(), 'font-src': new Set(), 'img-src': new Set(), 'media-src': new Set() };
                for (const asset of Array.isArray(assets) ? assets : []) {
                    if (!asset || asset.schemaVersion !== 1 || typeof asset.uri !== 'string') continue;
                    let origin;
                    let mediaUrl;
                    try {
                        const resolved = new URL(previewResourceUrl(asset.uri));
                        if (resolved.protocol !== 'http:' && resolved.protocol !== 'https:') continue;
                        origin = resolved.origin;
                        mediaUrl = resolved.href;
                    } catch (error) {
                        continue;
                    }
                    if (asset.type === 'stylesheet') sources['style-src'].add(origin);
                    if (state.previewSecurity.mode === 'interactive' && (asset.type === 'script' || asset.type === 'module')) sources['script-src'].add(origin);
                    if (asset.type === 'font') sources['font-src'].add(origin);
                    if (asset.type === 'image') sources['img-src'].add(mediaUrl);
                    if (asset.type === 'media') sources['media-src'].add(mediaUrl);
                    if (asset.type === 'preload' && asset.mimeType === 'text/css') sources['style-src'].add(origin);
                    if (state.previewSecurity.mode === 'interactive' && asset.type === 'preload' && String(asset.mimeType || '').includes('javascript')) sources['script-src'].add(origin);
                    if (asset.type === 'preload' && String(asset.mimeType || '').startsWith('font/')) sources['font-src'].add(origin);
                }
                return directives.map((directive) => {
                    const name = directive.split(/\s+/, 1)[0];
                    const extra = sources[name];
                    if (!extra || extra.size === 0) return directive;
                    const values = directive.split(/\s+/).slice(1).filter((value) => value !== "'none'");
                    return [name, ...new Set([...values, ...[...extra].sort()])].join(' ');
                }).join('; ');
            }

            function createPreviewDocument(html, assets = lastRenderedAssets) {
                const previewDocument = new DOMParser().parseFromString(html, 'text/html');
                if (state.previewSecurity.mode === 'interactive') {
                    for (const script of previewDocument.querySelectorAll('script')) script.remove();
                    for (const base of previewDocument.querySelectorAll('base')) base.remove();
                    for (const resource of previewDocument.querySelectorAll('img, video, audio, source, svg image, input[type="image"]')) {
                        for (const name of ['src', 'poster', 'href']) {
                            if (resource.hasAttribute(name)) resource.setAttribute(name, previewResourceUrl(resource.getAttribute(name)));
                        }
                        if (resource.hasAttribute('srcset')) {
                            resource.setAttribute('srcset', resource.getAttribute('srcset').split(',').map(candidate => {
                                const parts = candidate.trim().split(/\s+/);
                                if (parts[0]) parts[0] = previewResourceUrl(parts[0]);
                                return parts.join(' ');
                            }).join(', '));
                        }
                    }
                    for (const media of previewDocument.querySelectorAll('img, video, audio, svg image')) {
                        media.setAttribute('crossorigin', 'anonymous');
                    }
                    for (const element of previewDocument.querySelectorAll('*')) {
                        for (const attribute of Array.from(element.attributes)) {
                            if (attribute.name.toLowerCase().startsWith('on')) element.removeAttribute(attribute.name);
                        }
                    }
                    for (const downloadLink of previewDocument.querySelectorAll('a[download]')) {
                        downloadLink.removeAttribute('href');
                        downloadLink.removeAttribute('target');
                        downloadLink.removeAttribute('download');
                        downloadLink.setAttribute('aria-disabled', 'true');
                    }
                }
                const securityMeta = previewDocument.createElement('meta');
                securityMeta.httpEquiv = 'Content-Security-Policy';
                securityMeta.content = previewCspForAssets(assets);
                previewDocument.head.prepend(securityMeta);
                if (state.previewSecurity.mode === 'interactive' && state.previewSecurity.documentOrigin) {
                    const base = previewDocument.createElement('base');
                    base.href = state.previewSecurity.documentOrigin + '/';
                    securityMeta.after(base);
                }
                const themeClass = 'theme-' + currentTheme;
                const oppositeTheme = currentTheme === 'dark' ? 'light' : 'dark';
                const oppositeThemeClass = 'theme-' + oppositeTheme;

                previewDocument.documentElement.dataset.theme = currentTheme;
                previewDocument.documentElement.dataset.colorScheme = currentTheme;
                previewDocument.documentElement.classList.remove(oppositeTheme, oppositeThemeClass);
                previewDocument.documentElement.classList.add(currentTheme, themeClass);
                previewDocument.body.dataset.theme = currentTheme;
                previewDocument.body.dataset.colorScheme = currentTheme;
                previewDocument.body.classList.remove(oppositeTheme, oppositeThemeClass);
                previewDocument.body.classList.add(currentTheme, themeClass);
                instrumentComponentScopes(previewDocument);

                const colorSchemeMeta = previewDocument.createElement('meta');
                colorSchemeMeta.name = 'color-scheme';
                colorSchemeMeta.content = currentTheme;
                if (previewStyleNonce) {
                    for (const componentStyle of previewDocument.querySelectorAll('style:not([nonce])')) {
                        componentStyle.setAttribute('nonce', previewStyleNonce);
                    }
                }
                const themeStyle = previewDocument.createElement('style');
                if (previewStyleNonce) {
                    themeStyle.setAttribute('nonce', previewStyleNonce);
                }
                themeStyle.dataset.fractalPreviewTheme = currentTheme;
                themeStyle.textContent = previewThemeStyles();
                previewDocument.head.prepend(colorSchemeMeta, themeStyle);
                injectPreviewAssets(previewDocument, assets);

                return '<!doctype html>\n' + previewDocument.documentElement.outerHTML;
            }

            function hasExactKeys(value, expected) {
                if (!value || typeof value !== 'object' || Array.isArray(value)) return false;
                return Object.keys(value).sort().join('|') === [...expected].sort().join('|');
            }

            function stablePreviewMessageId(value) {
                return typeof value === 'string'
                    && value.length <= 128
                    && /^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/.test(value);
            }

            function validPreviewMessage(event) {
                const policy = state.previewSecurity.messages;
                if (!policy.enabled || event.source !== frame.contentWindow || event.origin !== policy.expectedOrigin) return false;
                const message = event.data;
                if (!hasExactKeys(message, ['channel', 'version', 'type', 'payload'])
                    || message.channel !== policy.channel
                    || message.version !== policy.version
                    || !policy.types.includes(message.type)
                    || !hasExactKeys(message.payload, message.type === 'ready' ? [] : Object.keys(message.payload || {}))
                ) return false;
                try {
                    if (new TextEncoder().encode(JSON.stringify(message)).length > policy.maximumBytes) return false;
                } catch (error) {
                    return false;
                }
                if (message.type === 'ready') return hasExactKeys(message.payload, []);
                if (message.type === 'resize') {
                    return hasExactKeys(message.payload, ['width', 'height'])
                        && Number.isInteger(message.payload.width) && message.payload.width >= 0 && message.payload.width <= 16384
                        && Number.isInteger(message.payload.height) && message.payload.height >= 0 && message.payload.height <= 16384;
                }
                if (message.type === 'status') {
                    return hasExactKeys(message.payload, ['state', 'code'])
                        && ['ready', 'busy', 'error'].includes(message.payload.state)
                        && (message.payload.code === null || stablePreviewMessageId(message.payload.code));
                }
                return hasExactKeys(message.payload, ['componentId', 'elementId'])
                    && stablePreviewMessageId(message.payload.componentId)
                    && (message.payload.elementId === null || stablePreviewMessageId(message.payload.elementId));
            }

            window.addEventListener('message', (event) => {
                if (!validPreviewMessage(event)) return;
                const message = event.data;
                frame.dataset.previewMessageType = message.type;
                if (message.type === 'resize') {
                    frame.dataset.previewWidth = String(message.payload.width);
                    frame.dataset.previewHeight = String(message.payload.height);
                } else if (message.type === 'status') {
                    frame.dataset.previewStatus = message.payload.state;
                    frame.dataset.previewStatusCode = message.payload.code || '';
                } else if (message.type === 'selection') {
                    frame.dataset.previewSelection = message.payload.elementId || '';
                }
            });

            function applyTheme(theme, persist) {
                currentTheme = theme === 'dark' ? 'dark' : 'light';
                document.documentElement.dataset.theme = currentTheme;
                themeToggle.setAttribute('aria-checked', String(currentTheme === 'dark'));
                themeToggle.title = currentTheme === 'dark' ? uiLabel('theme.switchLight') : uiLabel('theme.switchDark');
                themeToggleLabel.textContent = currentTheme === 'dark' ? uiLabel('theme.dark') : uiLabel('theme.light');

                if (persist) {
                    try {
                        window.localStorage.setItem(themeStorageKey, currentTheme);
                    } catch (error) {
                        // The selected theme still applies for the current page session.
                    }
                }

                if (lastRenderedHtml !== null) {
                    frame.srcdoc = createPreviewDocument(lastRenderedHtml);
                }
            }

            function availableViewportWidth() {
                return Math.max(0, Math.floor(frameCanvas.getBoundingClientRect().width));
            }

            function minimumViewportWidth() {
                return Math.min(320, availableViewportWidth());
            }

            function frameWrapVerticalPadding() {
                const styles = window.getComputedStyle(frameWrap);

                return parseFloat(styles.paddingTop) + parseFloat(styles.paddingBottom);
            }

            function maximumViewportHeight() {
                if (window.matchMedia('(max-width: 960px)').matches) {
                    return 900;
                }

                const availableHeight = preview.clientHeight
                    - previewToolbar.offsetHeight
                    - outputResizeHandle.offsetHeight
                    - outputTabsContainer.offsetHeight
                    - frameWrapVerticalPadding()
                    - 120;

                return Math.max(240, Math.floor(availableHeight));
            }

            function updateViewportSize() {
                const width = Math.round(frame.clientWidth);
                const height = Math.round(frame.clientHeight);
                const availableWidth = availableViewportWidth();
                const maximumHeight = maximumViewportHeight();
                const sizeLabel = width + ' × ' + height;
                const minimumWidth = String(minimumViewportWidth());
                const maximumWidth = String(availableWidth);
                const currentWidth = String(width);
                if (viewportSize.textContent !== sizeLabel) {
                    viewportSize.textContent = sizeLabel;
                }
                viewportWidth.value = String(width);
                viewportHeight.value = String(height);
                viewportWidth.min = minimumWidth;
                viewportWidth.max = maximumWidth;
                viewportHeight.max = String(maximumHeight);
                if (resizeHandle.getAttribute('aria-valuemin') !== minimumWidth) {
                    resizeHandle.setAttribute('aria-valuemin', minimumWidth);
                }
                if (resizeHandle.getAttribute('aria-valuemax') !== maximumWidth) {
                    resizeHandle.setAttribute('aria-valuemax', maximumWidth);
                }
                if (resizeHandle.getAttribute('aria-valuenow') !== currentWidth) {
                    resizeHandle.setAttribute('aria-valuenow', currentWidth);
                    resizeHandle.setAttribute('aria-valuetext', width + ' pixels wide');
                }
                outputResizeHandle.setAttribute('aria-valuemax', String(maximumHeight));
                outputResizeHandle.setAttribute('aria-valuenow', String(height));
                outputResizeHandle.setAttribute('aria-valuetext', height + ' pixels high');
                fitViewportButton.disabled = manualViewportWidth === null && manualViewportHeight === null;
            }

            function setViewportWidth(width) {
                const availableWidth = availableViewportWidth();
                if (availableWidth === 0) {
                    return null;
                }
                manualViewportWidth = Math.round(Math.min(availableWidth, Math.max(minimumViewportWidth(), width)));
                viewportFrame.style.width = manualViewportWidth + 'px';
                updateViewportSize();

                return manualViewportWidth;
            }

            function setViewportHeight(height) {
                manualViewportHeight = Math.round(Math.min(maximumViewportHeight(), Math.max(240, height)));
                viewportFrame.style.blockSize = manualViewportHeight + 'px';
                frameWrap.style.blockSize = manualViewportHeight + frameWrapVerticalPadding() + 'px';
                outputResizeHandle.setAttribute('aria-valuenow', String(manualViewportHeight));
                outputResizeHandle.setAttribute('aria-valuetext', manualViewportHeight + ' pixels high');
                updateViewportSize();

                return manualViewportHeight;
            }

            function fitViewport() {
                manualViewportWidth = null;
                manualViewportHeight = null;
                viewportFrame.style.removeProperty('width');
                viewportFrame.style.removeProperty('block-size');
                frameWrap.style.removeProperty('block-size');
                updateViewportSize();
            }

            function openViewportEditor() {
                updateViewportSize();
                viewportEditor.hidden = false;
                viewportSize.setAttribute('aria-expanded', 'true');
                viewportWidth.focus();
                viewportWidth.select();
            }

            function closeViewportEditor(restoreFocus) {
                viewportEditor.hidden = true;
                viewportSize.setAttribute('aria-expanded', 'false');
                if (restoreFocus) {
                    viewportSize.focus();
                }
            }

            function finishResize(event) {
                if (!resizeSession || event.pointerId !== resizeSession.pointerId) {
                    return;
                }
                if (resizeHandle.hasPointerCapture(event.pointerId)) {
                    resizeHandle.releasePointerCapture(event.pointerId);
                }
                resizeSession = null;
                resizeHandle.dataset.dragging = 'false';
                document.body.classList.remove('is-resizing');
            }

            applyTheme(currentTheme, false);

            themeToggle.addEventListener('click', () => {
                applyTheme(currentTheme === 'dark' ? 'light' : 'dark', true);
            });

            fitViewportButton.addEventListener('click', fitViewport);

            viewportSize.addEventListener('click', () => {
                if (viewportEditor.hidden) {
                    openViewportEditor();
                } else {
                    closeViewportEditor(false);
                }
            });

            cancelViewportButton.addEventListener('click', () => closeViewportEditor(true));

            viewportEditor.addEventListener('submit', (event) => {
                event.preventDefault();
                const requestedWidth = Number(viewportWidth.value);
                const requestedHeight = Number(viewportHeight.value);
                const appliedWidth = setViewportWidth(requestedWidth);
                const appliedHeight = setViewportHeight(requestedHeight);
                if (appliedWidth !== null && (
                    appliedWidth !== Math.round(requestedWidth)
                    || appliedHeight !== Math.round(requestedHeight)
                )) {
                    setStatus(uiLabel('preview.viewportClamped', {
                        width: appliedWidth,
                        height: appliedHeight
                    }), false);
                }
                closeViewportEditor(true);
            });

            viewportEditor.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeViewportEditor(true);
                }
            });

            resizeHandle.addEventListener('pointerdown', (event) => {
                if (event.button !== 0) {
                    return;
                }
                resizeSession = {
                    pointerId: event.pointerId,
                    startX: event.clientX,
                    startWidth: frame.clientWidth
                };
                resizeHandle.setPointerCapture(event.pointerId);
                resizeHandle.dataset.dragging = 'true';
                document.body.classList.add('is-resizing');
                event.preventDefault();
            });

            resizeHandle.addEventListener('pointermove', (event) => {
                if (!resizeSession || event.pointerId !== resizeSession.pointerId) {
                    return;
                }
                setViewportWidth(resizeSession.startWidth + event.clientX - resizeSession.startX);
            });

            resizeHandle.addEventListener('pointerup', finishResize);
            resizeHandle.addEventListener('pointercancel', finishResize);
            resizeHandle.addEventListener('lostpointercapture', finishResize);

            resizeHandle.addEventListener('keydown', (event) => {
                const step = event.shiftKey ? 32 : 8;
                if (event.key === 'ArrowLeft') {
                    setViewportWidth(frame.clientWidth - step);
                } else if (event.key === 'ArrowRight') {
                    setViewportWidth(frame.clientWidth + step);
                } else if (event.key === 'Home') {
                    setViewportWidth(minimumViewportWidth());
                } else if (event.key === 'End') {
                    fitViewport();
                } else {
                    return;
                }
                event.preventDefault();
            });

            function finishOutputResize(event) {
                if (!outputResizeSession || event.pointerId !== outputResizeSession.pointerId) {
                    return;
                }
                if (outputResizeHandle.hasPointerCapture(event.pointerId)) {
                    outputResizeHandle.releasePointerCapture(event.pointerId);
                }
                outputResizeSession = null;
                outputResizeHandle.dataset.dragging = 'false';
                document.body.classList.remove('is-resizing-output');
            }

            outputResizeHandle.addEventListener('pointerdown', (event) => {
                if (event.button !== 0) {
                    return;
                }
                outputResizeSession = {
                    pointerId: event.pointerId,
                    startY: event.clientY,
                    startHeight: frame.clientHeight
                };
                outputResizeHandle.setPointerCapture(event.pointerId);
                outputResizeHandle.dataset.dragging = 'true';
                document.body.classList.add('is-resizing-output');
                event.preventDefault();
            });

            outputResizeHandle.addEventListener('pointermove', (event) => {
                if (!outputResizeSession || event.pointerId !== outputResizeSession.pointerId) {
                    return;
                }
                setViewportHeight(outputResizeSession.startHeight + event.clientY - outputResizeSession.startY);
            });

            outputResizeHandle.addEventListener('pointerup', finishOutputResize);
            outputResizeHandle.addEventListener('pointercancel', finishOutputResize);
            outputResizeHandle.addEventListener('lostpointercapture', finishOutputResize);
            outputResizeHandle.addEventListener('keydown', (event) => {
                const step = event.shiftKey ? 48 : 16;
                if (event.key === 'ArrowUp') {
                    setViewportHeight(frame.clientHeight - step);
                } else if (event.key === 'ArrowDown') {
                    setViewportHeight(frame.clientHeight + step);
                } else if (event.key === 'Home') {
                    setViewportHeight(240);
                } else if (event.key === 'End') {
                    setViewportHeight(900);
                } else {
                    return;
                }
                event.preventDefault();
            });

            document.addEventListener('pointerdown', (event) => {
                if (!viewportEditor.hidden && !viewportEditor.contains(event.target) && event.target !== viewportSize) {
                    closeViewportEditor(false);
                }
            });

            window.addEventListener('resize', () => {
                const availableWidth = availableViewportWidth();
                if (manualViewportWidth !== null && manualViewportWidth > availableWidth) {
                    manualViewportWidth = availableWidth;
                    viewportFrame.style.width = availableWidth + 'px';
                }
                const maximumHeight = maximumViewportHeight();
                if (manualViewportHeight !== null && manualViewportHeight > maximumHeight) {
                    setViewportHeight(maximumHeight);
                    return;
                }
                updateViewportSize();
            });

            function setStatus(text, isError) {
                status.textContent = text;
                status.classList.toggle('error', Boolean(isError));
            }

            function clearElement(element) {
                while (element.firstChild) {
                    element.removeChild(element.firstChild);
                }
            }

            function controlValue(control) {
                if (control.defaultValue === null || typeof control.defaultValue === 'undefined') {
                    return '';
                }
                if (typeof control.defaultValue === 'object') {
                    return JSON.stringify(control.defaultValue, null, 2);
                }

                return String(control.defaultValue);
            }

            const supportedInspectorControlTypes = new Set([
                'text', 'multiline', 'textarea', 'boolean', 'integer', 'number', 'select',
                'multiselect', 'url', 'color', 'datetime', 'json', 'object', 'list', 'readonly'
            ]);

            function controlRawValue(control, explicitValue) {
                return typeof explicitValue === 'undefined' ? control.defaultValue : explicitValue;
            }

            function applyInspectorConstraints(input, control) {
                const constraints = control.control.constraints || {};
                for (const [name, property] of [
                    ['min', 'min'], ['max', 'max'], ['step', 'step'],
                    ['minLength', 'minLength'], ['maxLength', 'maxLength']
                ]) {
                    if (Object.hasOwn(constraints, name) && property in input) input[property] = constraints[name];
                }
                if (control.control.placeholder && 'placeholder' in input) input.placeholder = control.control.placeholder;
                input.required = control.type.required === true;
            }

            function setInspectorInputValue(input, control, value) {
                const type = control.control.type;
                if (type === 'boolean') {
                    input.checked = value === true;
                } else if (type === 'multiselect') {
                    const selected = Array.isArray(value) ? value.map((item) => JSON.stringify(item)) : [];
                    for (const option of input.options) option.selected = selected.includes(option.value);
                } else if (type === 'select') {
                    input.value = JSON.stringify(value);
                    if (input.selectedIndex === -1 && typeof value !== 'undefined' && value !== null) {
                        const current = document.createElement('option');
                        current.value = JSON.stringify(value);
                        current.textContent = String(value);
                        current.disabled = true;
                        input.append(current);
                        input.value = current.value;
                    }
                } else if (['json', 'object', 'list'].includes(type)) {
                    input.value = value === null || typeof value === 'undefined'
                        ? ''
                        : (typeof value === 'object' ? JSON.stringify(value, null, 2) : String(value));
                } else {
                    input.value = String(value ?? '');
                }
            }

            function createInspectorInput(control, inputId, explicitValue, writable = true) {
                const type = control.control.type;
                let input;
                if (type === 'boolean') {
                    input = document.createElement('input');
                    input.type = 'checkbox';
                } else if (type === 'select' || type === 'multiselect') {
                    input = document.createElement('select');
                    input.multiple = type === 'multiselect';
                    for (const choice of control.control.choices || []) {
                        const option = document.createElement('option');
                        option.value = JSON.stringify(choice.value);
                        option.textContent = choice.label;
                        input.append(option);
                    }
                } else if (['multiline', 'textarea', 'json', 'object', 'list'].includes(type)) {
                    input = document.createElement('textarea');
                } else {
                    input = document.createElement('input');
                    input.type = type === 'integer' || type === 'number'
                        ? 'number'
                        : (type === 'url' ? 'url' : (type === 'color' ? 'color' : 'text'));
                    if (type === 'integer') input.step = '1';
                }
                input.id = inputId;
                input.dataset.inspectorControl = type;
                input.disabled = !writable;
                input.readOnly = type === 'readonly' || !supportedInspectorControlTypes.has(type);
                applyInspectorConstraints(input, control);
                setInspectorInputValue(input, control, controlRawValue(control, explicitValue));
                return input;
            }

            function inspectorChoiceValue(value) {
                try {
                    return JSON.parse(value);
                } catch (error) {
                    throw new Error(uiLabel('control.invalidValue'));
                }
            }

            function readInspectorValue(input, control) {
                const type = control.control.type;
                let value;
                if (type === 'boolean') {
                    value = input.checked;
                } else if (type === 'integer') {
                    if (!/^-?(?:0|[1-9][0-9]*)$/.test(input.value) || !Number.isSafeInteger(Number(input.value))) {
                        throw new Error(uiLabel('control.invalidInteger'));
                    }
                    value = Number(input.value);
                } else if (type === 'number') {
                    value = Number(input.value);
                    if (input.value === '' || !Number.isFinite(value)) throw new Error(uiLabel('control.invalidNumber'));
                } else if (type === 'select') {
                    value = inspectorChoiceValue(input.value);
                } else if (type === 'multiselect') {
                    value = Array.from(input.selectedOptions, (option) => inspectorChoiceValue(option.value));
                } else if (['json', 'object', 'list'].includes(type)) {
                    try {
                        value = input.value === '' ? (type === 'list' ? [] : {}) : JSON.parse(input.value);
                    } catch (error) {
                        throw new Error(uiLabel('control.invalidJson'));
                    }
                    if (type === 'list' && !Array.isArray(value)) throw new Error(uiLabel('control.invalidList'));
                    if (type === 'json' && (value === null || typeof value !== 'object')) {
                        throw new Error(uiLabel('control.invalidCollection'));
                    }
                    if ((type === 'object' || (type === 'json' && control.control.serialization === 'object')) && (value === null || Array.isArray(value) || typeof value !== 'object')) {
                        throw new Error(uiLabel('control.invalidObject'));
                    }
                } else {
                    value = input.value;
                }
                const constraints = control.control.constraints || {};
                if (Array.isArray(value)) {
                    if (Object.hasOwn(constraints, 'minItems') && value.length < constraints.minItems) {
                        throw new Error(uiLabel('control.invalidList'));
                    }
                    if (Object.hasOwn(constraints, 'maxItems') && value.length > constraints.maxItems) {
                        throw new Error(uiLabel('control.invalidList'));
                    }
                    if (constraints.itemType) {
                        const matches = value.every((item) => {
                            if (constraints.itemType === 'integer') return Number.isSafeInteger(item);
                            if (constraints.itemType === 'number') return typeof item === 'number' && Number.isFinite(item);
                            if (constraints.itemType === 'object') return item !== null && typeof item === 'object' && !Array.isArray(item);
                            return typeof item === constraints.itemType;
                        });
                        if (!matches) throw new Error(uiLabel('control.invalidList'));
                    }
                }
                if (type === 'url'
                    && (/^(?:javascript|data|vbscript):/i.test(value) || value.startsWith('//'))
                ) {
                    throw new Error(uiLabel('control.invalidValue'));
                }
                if (type === 'datetime'
                    && !/^(?:\d{4}-\d{2}-\d{2}|\d{2}:\d{2}(?::\d{2})?|\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})?)$/.test(value)
                ) {
                    throw new Error(uiLabel('control.invalidValue'));
                }
                if (!input.checkValidity()) throw new Error(input.validationMessage || uiLabel('control.invalidValue'));
                return value;
            }

            function validateInspectorInput(input, control) {
                input.setCustomValidity('');
                try {
                    readInspectorValue(input, control);
                    return true;
                } catch (error) {
                    input.setCustomValidity(error instanceof Error ? error.message : uiLabel('control.invalidValue'));
                    return false;
                }
            }

            function appendInspectorDisclosure(wrapper, component, name, control, input) {
                const descriptions = [];
                if (control.control.help) {
                    const help = document.createElement('p');
                    help.className = 'control-help';
                    help.id = input.id + '-help';
                    help.textContent = control.control.help;
                    descriptions.push(help.id);
                    wrapper.append(help);
                }
                const statuses = Array.isArray(component.controlProviders)
                    ? component.controlProviders.filter((status) => status.argument === name)
                    : [];
                for (const status of statuses) {
                    const disclosure = document.createElement('p');
                    disclosure.className = status.available ? 'control-provider' : 'control-error';
                    disclosure.textContent = status.available
                        ? uiLabel('control.providerAvailable', { provider: status.id })
                        : uiLabel('control.providerUnavailable', { provider: status.id });
                    if (!status.available) {
                        disclosure.setAttribute('role', 'alert');
                    }
                    wrapper.append(disclosure);
                }
                if (!supportedInspectorControlTypes.has(control.control.type)) {
                    const unsupported = document.createElement('p');
                    unsupported.className = 'control-error';
                    unsupported.setAttribute('role', 'alert');
                    unsupported.textContent = uiLabel('control.unsupported', { type: control.control.type });
                    input.readOnly = true;
                    wrapper.append(unsupported);
                }
                if (descriptions.length > 0) input.setAttribute('aria-describedby', descriptions.join(' '));
            }

            function appendComponentControlDiagnostics(container, component) {
                for (const diagnostic of component.controlDiagnostics || []) {
                    const notice = document.createElement('p');
                    notice.className = 'control-error';
                    notice.setAttribute('role', 'alert');
                    notice.dataset.controlDiagnostic = diagnostic.code || 'control.error';
                    notice.textContent = diagnostic.message || uiLabel('control.invalidValue');
                    container.append(notice);
                }
            }

            function cssEscape(value) {
                return window.CSS && typeof window.CSS.escape === 'function'
                    ? window.CSS.escape(value)
                    : value.replace(/[^a-z0-9_-]/gi, '');
            }

            function componentInstanceTokens(componentIdentifier) {
                const component = componentByIdentifier.get(componentIdentifier);
                if (!component) return [];
                const instances = renderedInstances.filter((instance) => instance.component === componentIdentifier);
                return instances.length > 0 ? instances.map((instance) => instance.token)
                    : (componentIdentifier === currentIdentifier ? [component.scopeToken + '-1'] : []);
            }

            function contextControlKey(instanceToken, source, name) {
                return instanceToken + ':' + source + ':' + name;
            }

            function createField(componentIdentifier, instanceToken, name, source, control, isPrimaryComponent) {
                const field = document.createElement('div');
                field.className = 'field';
                const component = componentByIdentifier.get(componentIdentifier);
                const componentToken = component ? component.scopeToken : componentIdentifier.replace(/[^a-z0-9_-]/gi, '-');
                const controlKey = contextControlKey(instanceToken, source, name);
                const storedValue = contextControlValues.get(controlKey);
                const inputId = 'control-'
                    + componentToken
                    + '-' + instanceToken.replace(/[^a-z0-9_-]/gi, '-')
                    + '-' + source + '-' + name.replace(/[^a-z0-9_-]/gi, '-');
                const instance = renderedInstances.find((candidate) => candidate.token === instanceToken);
                const actualValues = instance ? instance[source] : null;
                const hasActual = actualValues && Object.prototype.hasOwnProperty.call(actualValues, name);
                const explicitValue = contextControlValues.has(controlKey) ? storedValue
                    : (hasActual ? actualValues[name] : (isPrimaryComponent ? undefined : null));
                const label = document.createElement('label');
                label.htmlFor = inputId;
                const labelText = document.createElement('strong');
                labelText.textContent = control.control.label || name;
                const typeText = document.createElement('span');
                typeText.textContent = source === 'slots' ? 'slot' : control.type.name;
                label.append(labelText, typeText);

                const input = createInspectorInput(control, inputId, explicitValue);

                input.dataset.componentIdentifier = componentIdentifier;
                input.dataset.instanceToken = instanceToken;
                input.dataset.source = source;
                input.dataset.name = name;
                input.dataset.dirty = 'false';
                input.dataset.root = String(isPrimaryComponent);
                const unavailable = instance && ((instance.unavailableArguments || []).includes(name)
                    || (!isPrimaryComponent && !hasActual));
                if (unavailable) {
                    input.disabled = true;
                    input.title = uiLabel('control.instanceValueUnavailable');
                }
                if (control.control.type === 'boolean') {
                    label.className = 'checkbox-field';
                    label.replaceChildren(input, labelText);
                    field.append(label);
                } else {
                    field.append(label, input);
                }
                if (component) appendInspectorDisclosure(field, component, name, control, input);
                if (unavailable) {
                    const notice = document.createElement('p');
                    notice.className = 'control-help';
                    notice.id = inputId + '-unavailable';
                    notice.textContent = uiLabel('control.instanceValueUnavailable');
                    input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), notice.id].filter(Boolean).join(' '));
                    field.append(notice);
                }

                return field;
            }

            function subsequenceSearchScore(value, token) {
                if (token.length > 3) return -1;
                let cursor = 0;
                let firstIndex = -1;
                let lastIndex = -1;
                for (const character of token) {
                    const index = value.indexOf(character, cursor);
                    if (index === -1) return -1;
                    if (firstIndex === -1) firstIndex = index;
                    lastIndex = index;
                    cursor = index + 1;
                }
                const span = lastIndex - firstIndex + 1;
                const density = token.length / span;
                if (density < 0.5) return -1;

                return 300 + Math.round(density * 100) - Math.min(firstIndex, 100);
            }

            function componentSearchScore(component, query) {
                const primaryFields = [
                    component.identifier,
                    component.displayName,
                    component.variant ? component.variant.displayName : '',
                    component.variant ? component.variant.componentDisplayName : ''
                ].map((value) => String(value).toLocaleLowerCase()).filter(Boolean);
                const nameFields = [
                    ...primaryFields,
                    ...(component.lifecycle ? component.lifecycle.tags : [])
                ].map((value) => String(value).toLocaleLowerCase()).filter(Boolean);
                const tokens = query.toLocaleLowerCase().trim().split(/\s+/).filter(Boolean);
                let score = 0;
                for (const token of tokens) {
                    let tokenScore = -1;
                    for (const field of primaryFields) {
                        if (field === token) {
                            tokenScore = Math.max(tokenScore, 1000);
                            continue;
                        }
                        const substringIndex = field.indexOf(token);
                        if (substringIndex !== -1) {
                            tokenScore = Math.max(tokenScore, 800 - Math.min(substringIndex, 100));
                        }
                    }
                    for (const field of nameFields) {
                        const words = field.split(/[\s/_.-]+/).filter(Boolean);
                        if (words.some((word) => word.startsWith(token))) {
                            tokenScore = Math.max(tokenScore, 600);
                        }
                    }
                    for (const field of primaryFields) {
                        tokenScore = Math.max(tokenScore, subsequenceSearchScore(field, token));
                    }
                    if (tokenScore < 0) return -1;
                    score += tokenScore;
                }

                return score;
            }

            function renderComponentList(restoreScrollTop = componentList.scrollTop) {
                clearElement(componentList);
                if (state.components.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'empty-state';
                    empty.textContent = uiLabel('component.none');
                    componentList.append(empty);
                    componentList.scrollTop = restoreScrollTop;
                    return;
                }

                function selectComponent(component, groupIdentifier) {
                    if (scenarioAuthoring && !scenarioAuthoring.mayLeave()) {
                        return;
                    }
                    const currentScrollTop = componentList.scrollTop;
                    if (currentIdentifier) {
                        componentListScrollPositions.set(currentIdentifier, currentScrollTop);
                    }
                    const nextScrollTop = componentListScrollPositions.has(component.identifier)
                        ? componentListScrollPositions.get(component.identifier)
                        : currentScrollTop;
                    if (activeRenderController) activeRenderController.abort();
                    window.clearTimeout(renderTimer);
                    currentIdentifier = component.identifier;
                    updateReviewLinks();
                    expandedComponentGroups.add(groupIdentifier);
                    expandedComponentSections.add(component.structure.key);
                    expandedContextComponents.clear();
                    expandedContextComponents.add(component.scopeToken + '-1');
                    contextControlValues.clear();
                    instanceOverrides.clear();
                    renderedInstances = [];
                    baseContextSignature = '';
                    activeBaseContext = null;
                    rootContextOverrides.arguments = {};
                    rootContextOverrides.slots = {};
                    renderComponentList(nextScrollTop);
                    renderControls();
                    renderDocumentation();
                    if (scenarioAuthoring) scenarioAuthoring.loadComponent(component.identifier);
                    else scheduleRender(0);
                }

                function componentButton(component, label, groupIdentifier) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'component-button';
                    const badges = dashboardElement('span', 'component-button-badges');
                    if (component.lifecycle) {
                        const lifecycleBadge = dashboardElement('span', 'lifecycle-badge', component.lifecycle.status);
                        lifecycleBadge.dataset.status = component.lifecycle.status;
                        badges.append(lifecycleBadge);
                    }
                    badges.append(dashboardElement('span', 'namespace-badge', component.library.alias));
                    button.append(dashboardElement('span', 'component-button-label', label), badges);
                    button.setAttribute('aria-current', String(component.identifier === currentIdentifier));
                    button.addEventListener('click', () => selectComponent(component, groupIdentifier));

                    return button;
                }

                const groupsBySection = new Map();
                let matchingComponents = 0;
                for (const group of componentGroups) {
                    const scopedComponents = group.components.filter((component) => {
                        const libraryMatches = activeLibraryFilter === 'workspace'
                            || component.library.id === activeLibraryFilter;
                        const categoryMatches = activeCategoryFilter === 'all'
                            || component.structure.key === activeCategoryFilter;
                        const status = component.lifecycle ? component.lifecycle.status : 'unclassified';
                        const lifecycleMatches = activeLifecycleFilter === 'all' || status === activeLifecycleFilter;
                        const tagMatches = activeTagFilter === 'all'
                            || (component.lifecycle && component.lifecycle.tags.includes(activeTagFilter));
                        return libraryMatches && categoryMatches && lifecycleMatches && tagMatches;
                    });
                    if (scopedComponents.length === 0) {
                        continue;
                    }
                    const scoredComponents = scopedComponents
                        .map((component) => ({
                            component,
                            score: componentSearchQuery === '' ? 0 : componentSearchScore(component, componentSearchQuery)
                        }))
                        .filter((match) => match.score >= 0)
                        .sort((left, right) => right.score - left.score
                            || left.component.displayName.localeCompare(right.component.displayName));
                    const visibleComponents = scoredComponents.map((match) => match.component);
                    if (visibleComponents.length === 0) {
                        continue;
                    }
                    matchingComponents += visibleComponents.length;
                    const sectionKey = group.structure.key;
                    if (!groupsBySection.has(sectionKey)) {
                        groupsBySection.set(sectionKey, { structure: group.structure, groups: [] });
                    }
                    groupsBySection.get(sectionKey).groups.push({
                        group,
                        visibleComponents,
                        score: scoredComponents[0].score
                    });
                }

                for (const { structure, groups } of groupsBySection.values()) {
                    groups.sort((left, right) => right.score - left.score
                        || left.group.displayName.localeCompare(right.group.displayName));
                    const section = document.createElement('section');
                    section.className = 'component-section';
                    const sectionItemsId = 'component-section-' + structure.key.replace(/[^a-z0-9_-]/gi, '-');
                    const isSectionExpanded = componentSearchQuery !== ''
                        || expandedComponentSections.has(structure.key);
                    const heading = document.createElement('h2');
                    heading.className = 'component-section-heading';
                    const headingToggle = document.createElement('button');
                    headingToggle.type = 'button';
                    headingToggle.className = 'component-section-toggle';
                    headingToggle.textContent = structure.label;
                    headingToggle.setAttribute('aria-expanded', String(isSectionExpanded));
                    headingToggle.setAttribute('aria-controls', sectionItemsId);
                    heading.append(headingToggle);
                    const items = document.createElement('div');
                    items.className = 'component-section-items';
                    items.id = sectionItemsId;
                    items.hidden = !isSectionExpanded;

                    for (const { group, visibleComponents } of groups) {
                        const isVariantGroup = group.hasVariants && group.components.length > 1;
                        const shortName = group.displayName.split(' / ').slice(1).join(' / ') || group.displayName;
                        if (!isVariantGroup) {
                            const component = visibleComponents[0];
                            items.append(componentButton(component, shortName, group.identifier));
                            continue;
                        }

                        const wrapper = document.createElement('div');
                        wrapper.className = 'component-group';
                        const variantListId = 'component-variants-' + group.identifier.replace(/[^a-z0-9_-]/gi, '-');
                        const isExpanded = componentSearchQuery !== '' || expandedComponentGroups.has(group.identifier);
                        const toggle = document.createElement('button');
                        toggle.type = 'button';
                        toggle.className = 'component-group-toggle';
                        toggle.setAttribute('aria-expanded', String(isExpanded));
                        toggle.setAttribute('aria-controls', variantListId);
                        const name = document.createElement('span');
                        name.className = 'component-group-name';
                        name.textContent = shortName;
                        const count = document.createElement('span');
                        count.className = 'component-group-count';
                        count.textContent = visibleComponents.length === 1
                            ? uiLabel('component.oneResult')
                            : uiLabel('component.manyVariants', { count: visibleComponents.length });
                        toggle.append(name, count);

                        const variants = document.createElement('div');
                        variants.className = 'component-variant-list';
                        variants.id = variantListId;
                        variants.hidden = !isExpanded;
                        for (const component of visibleComponents) {
                            const componentLabel = component.variant ? component.variant.displayName : uiLabel('component.defaultVariant');
                            variants.append(componentButton(component, componentLabel, group.identifier));
                        }

                        toggle.addEventListener('click', () => {
                            if (expandedComponentGroups.has(group.identifier)) {
                                expandedComponentGroups.delete(group.identifier);
                            } else {
                                expandedComponentGroups.add(group.identifier);
                            }
                            renderComponentList();
                        });
                        wrapper.append(toggle, variants);
                        items.append(wrapper);
                    }

                    headingToggle.addEventListener('click', () => {
                        const expanded = !expandedComponentSections.has(structure.key);
                        if (expanded) expandedComponentSections.add(structure.key);
                        else expandedComponentSections.delete(structure.key);
                        headingToggle.setAttribute('aria-expanded', String(expanded));
                        items.hidden = !expanded;
                    });
                    section.append(heading, items);
                    componentList.append(section);
                }

                if (matchingComponents === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'empty-state';
                    empty.textContent = uiLabel('component.noMatch', { query: componentSearchQuery });
                    componentList.append(empty);
                }
                componentSearchStatus.textContent = matchingComponents === 1
                    ? uiLabel('component.oneMatch')
                    : uiLabel('component.manyMatches', { count: matchingComponents });
                componentList.scrollTop = restoreScrollTop;
            }

            function renderControls() {
                clearElement(controlsForm);
                const component = componentByIdentifier.get(currentIdentifier);
                if (!component) {
                    const empty = document.createElement('div');
                    empty.className = 'empty-state';
                    empty.textContent = uiLabel('component.select');
                    controlsForm.append(empty);
                    componentTitle.textContent = '';
                    componentPath.textContent = '';
                    return;
                }

                componentTitle.textContent = component.displayName;
                componentPath.textContent = component.relativeTemplatePath;

                const contextIdentifiers = renderedInstances.length > 0
                    ? Array.from(new Set(renderedInstances.map((instance) => instance.component)))
                    : [currentIdentifier];
                for (const [componentIndex, componentIdentifier] of contextIdentifiers.entries()) {
                    const contextComponent = componentByIdentifier.get(componentIdentifier);
                    if (!contextComponent) continue;
                    const instanceTokens = componentInstanceTokens(componentIdentifier);

                    for (const [instanceIndex, instanceToken] of instanceTokens.entries()) {
                        const isPrimaryComponent = renderedInstances.length > 0
                            ? renderedInstances.some((instance) => instance.token === instanceToken && instance.root)
                            : componentIndex === 0 && instanceIndex === 0;
                        const fieldsId = 'context-component-'
                            + instanceToken.replace(/[^a-z0-9_-]/gi, '-')
                            + '-fields';
                        const isExpanded = expandedContextComponents.has(instanceToken);
                        const section = document.createElement('section');
                        section.className = 'context-component';
                        section.dataset.instanceToken = instanceToken;
                        const heading = document.createElement('h3');
                        heading.className = 'context-component-heading';
                        const toggle = document.createElement('button');
                        toggle.type = 'button';
                        toggle.className = 'context-component-toggle';
                        toggle.setAttribute('aria-expanded', String(isExpanded));
                        toggle.setAttribute('aria-controls', fieldsId);
                        const name = document.createElement('span');
                        name.className = 'context-component-name';
                        name.textContent = contextComponent.displayName;
                        const role = document.createElement('span');
                        role.className = 'context-component-role';
                        role.textContent = isPrimaryComponent
                            ? uiLabel('component.main')
                            : (instanceTokens.length > 1
                                ? uiLabel('component.includedCount', { current: instanceIndex + 1, total: instanceTokens.length })
                                : uiLabel('component.included'));
                        toggle.append(name, role);
                        heading.append(toggle);

                        const fields = document.createElement('div');
                        fields.className = 'context-component-fields';
                        fields.id = fieldsId;
                        fields.hidden = !isExpanded;
                        appendComponentControlDiagnostics(fields, contextComponent);
                        const argumentControls = contextComponent.schema.controls.arguments;
                        const slotControls = contextComponent.schema.controls.slots;
                        let count = 0;
                        for (const [controlName, control] of Object.entries(argumentControls)) {
                            fields.append(createField(
                                componentIdentifier,
                                instanceToken,
                                controlName,
                                'arguments',
                                control,
                                isPrimaryComponent
                            ));
                            count++;
                        }
                        for (const [controlName, control] of Object.entries(slotControls)) {
                            fields.append(createField(
                                componentIdentifier,
                                instanceToken,
                                controlName,
                                'slots',
                                control,
                                isPrimaryComponent
                            ));
                            count++;
                        }
                        if (count === 0) {
                            const empty = document.createElement('div');
                            empty.className = 'empty-state';
                            empty.textContent = uiLabel('component.noControls');
                            fields.append(empty);
                        }

                        toggle.addEventListener('click', () => {
                            const expanded = !expandedContextComponents.has(instanceToken);
                            if (expanded) expandedContextComponents.add(instanceToken);
                            else expandedContextComponents.delete(instanceToken);
                            toggle.setAttribute('aria-expanded', String(expanded));
                            fields.hidden = !expanded;
                        });

                        section.append(heading, fields);
                        controlsForm.append(section);
                    }
                }
            }

            function renderDocumentation() {
                clearElement(documentationPanel);
                const component = componentByIdentifier.get(currentIdentifier);
                const sections = component ? component.documentationSections : [];
                if (!sections || sections.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'empty-state';
                    empty.textContent = uiLabel('documentation.none');
                    documentationPanel.append(empty);
                    return;
                }

                for (const documentation of sections) {
                    const section = document.createElement('article');
                    section.className = 'documentation-section';
                    const meta = document.createElement('div');
                    meta.className = 'documentation-section-meta';
                    const role = document.createElement('span');
                    role.className = 'documentation-section-role';
                    role.textContent = documentation.role;
                    const title = document.createElement('strong');
                    title.textContent = documentation.title;
                    meta.append(role, title);
                    if (documentation.path) {
                        const path = document.createElement('span');
                        path.textContent = documentation.path;
                        meta.append(path);
                    }
                    const body = document.createElement('div');
                    body.innerHTML = documentation.html;
                    section.append(meta, body);
                    documentationPanel.append(section);
                }
            }

            function selectOutputTab(name, moveFocus) {
                for (const tab of outputTabs) {
                    const selected = tab.dataset.outputTab === name;
                    tab.setAttribute('aria-selected', String(selected));
                    tab.tabIndex = selected ? 0 : -1;
                    if (selected && moveFocus) {
                        tab.focus();
                    }
                }
                for (const panel of outputPanels) {
                    panel.hidden = panel.id !== name + 'Panel';
                }
                if (name === 'variables') {
                    updateCssVariables();
                }
            }

            function splitRenderedSource(html) {
                const sourceDocument = new DOMParser().parseFromString(html, 'text/html');
                const commentWalker = sourceDocument.createTreeWalker(sourceDocument, NodeFilter.SHOW_COMMENT);
                const componentMarkers = [];
                let comment;
                while ((comment = commentWalker.nextNode())) {
                    if (/^t3f-component-(?:start|end):[0-9a-f]+(?::i[0-9a-f]{64})?$/.test(comment.data.trim())) {
                        componentMarkers.push(comment);
                    }
                }
                for (const marker of componentMarkers) {
                    marker.remove();
                }
                const styles = Array.from(sourceDocument.querySelectorAll('style'));
                const styleSource = styles.map((style) => style.textContent.trim()).filter(Boolean).join('\n\n');
                for (const style of styles) {
                    style.remove();
                }

                return {
                    html: sourceDocument.body.innerHTML.trim(),
                    styles: styleSource
                };
            }

            function updateSourceOutputs(html) {
                const source = splitRenderedSource(html);
                htmlOutput.textContent = source.html;
                stylesOutput.textContent = source.styles || uiLabel('styles.none');
            }

            function updateCssVariables() {
                clearElement(variablesOutput);
                const previewDocument = accessiblePreviewDocument();
                if (!lastRenderedHtml || !previewDocument) {
                    const empty = document.createElement('div');
                    empty.className = 'empty-state';
                    empty.textContent = uiLabel('variables.renderFirst');
                    variablesOutput.append(empty);
                    return;
                }

                const matches = lastRenderedHtml.match(/--t3f-[a-z0-9-]+(?=\s*:)/gi) || [];
                const variableNames = Array.from(new Set(matches)).sort();
                const componentRoot = previewDocument.querySelector('.t3f-component, .t3f-page-shell') || previewDocument.documentElement;
                const rootStyles = getComputedStyle(previewDocument.documentElement);
                const componentStyles = getComputedStyle(componentRoot);
                if (variableNames.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'empty-state';
                    empty.textContent = uiLabel('variables.none');
                    variablesOutput.append(empty);
                    return;
                }

                const table = document.createElement('table');
                table.className = 'css-variable-table';
                const head = document.createElement('thead');
                const headRow = document.createElement('tr');
                for (const headingLabel of [uiLabel('variables.name'), uiLabel('variables.computedValue')]) {
                    const cell = document.createElement('th');
                    cell.scope = 'col';
                    cell.textContent = headingLabel;
                    headRow.append(cell);
                }
                head.append(headRow);
                const body = document.createElement('tbody');
                for (const variableName of variableNames) {
                    const row = document.createElement('tr');
                    const nameCell = document.createElement('td');
                    nameCell.textContent = variableName;
                    const valueCell = document.createElement('td');
                    valueCell.textContent = componentStyles.getPropertyValue(variableName).trim()
                        || rootStyles.getPropertyValue(variableName).trim()
                        || uiLabel('variables.notSet');
                    row.append(nameCell, valueCell);
                    body.append(row);
                }
                table.append(head, body);
                variablesOutput.append(table);
            }

            function contextFallbackSelector(name) {
                const normalizedName = name.toLocaleLowerCase();
                if (normalizedName.includes('image') || normalizedName.includes('src') || normalizedName.includes('alt')) return 'img, picture, .t3f-media';
                if (normalizedName.includes('heading') || normalizedName === 'title') return 'h1, h2, h3, [class*="__title"]';
                if (normalizedName.includes('eyebrow') || normalizedName.includes('meta')) return '.t3f-eyebrow, [class*="__meta"]';
                if (normalizedName.includes('label') || normalizedName.includes('href')) return 'a, button';
                if (normalizedName === 'layout') return '.t3f-component, .t3f-page-shell';
                if (normalizedName.includes('body') || normalizedName.includes('text') || normalizedName.includes('introduction') || normalizedName.includes('description') || normalizedName === 'lead') return 'p, blockquote';
                return '';
            }

            function clearContextHighlight() {
                const previewDocument = accessiblePreviewDocument();
                if (!previewDocument) return;
                for (const element of previewDocument.querySelectorAll('[data-t3f-highlight]')) {
                    element.removeAttribute('data-t3f-highlight');
                    element.removeAttribute('data-t3f-highlight-property');
                }
            }

            function elementsForInstance(instanceToken) {
                const previewDocument = accessiblePreviewDocument();
                if (!previewDocument) return [];
                const selector = '[data-t3f-component-instance="' + cssEscape(instanceToken) + '"]';

                return Array.from(previewDocument.querySelectorAll(selector));
            }

            function attributeTarget(element, name) {
                const normalizedName = name.toLocaleLowerCase();
                let attribute = null;
                if (normalizedName.includes('href') || normalizedName === 'url') attribute = 'href';
                else if (normalizedName.includes('alt')) attribute = 'alt';
                else if (normalizedName.includes('src') || normalizedName.includes('image')) attribute = 'src';
                if (!attribute) return element;
                if (element.hasAttribute(attribute)) return element;

                return element.querySelector('[' + attribute + ']') || element;
            }

            function contextPropertyTarget(instanceToken, name, controlType = '') {
                const elements = elementsForInstance(instanceToken);
                const explicit = elements.filter((element) => (
                    element.dataset.t3fContext || ''
                ).split(/\s+/).includes(name));
                if (explicit.length > 0) {
                    return attributeTarget(explicit[0], name);
                }

                const fallbackSelector = contextFallbackSelector(name);
                if (fallbackSelector) {
                    const fallback = elements.find((element) => element.matches(fallbackSelector));
                    if (fallback) return attributeTarget(fallback, name);
                }
                if (name.toLocaleLowerCase() === 'layout' || controlType === 'boolean') {
                    return elements.find((element) => (
                        !element.parentElement
                        || element.parentElement.dataset.t3fComponentInstance !== instanceToken
                    )) || null;
                }

                return null;
            }

            function highlightContext(instanceToken, name, controlType = '') {
                clearContextHighlight();
                const target = contextPropertyTarget(instanceToken, name, controlType);
                if (!target) return;
                target.dataset.t3fHighlight = 'true';
                target.dataset.t3fHighlightProperty = name;
            }

            function readControlInputValue(field, control) {
                return readInspectorValue(field, control);
            }

            function readContext(baseOverride = null) {
                const scenarioContext = baseOverride || (scenarioAuthoring && scenarioAuthoring.exportContext());
                const component = componentByIdentifier.get(currentIdentifier);
                const base = scenarioContext || (component ? component.schema.context : { arguments: {}, slots: {} });
                const scenarioState = scenarioAuthoring ? scenarioAuthoring.inspect() : null;
                const scope = currentIdentifier + ':' + (scenarioState ? scenarioState.selectedId || '' : '');
                const signature = JSON.stringify([scope, base]);
                if (signature !== baseContextSignature) {
                    baseContextSignature = signature;
                    contextRevision++;
                    activeBaseContext = JSON.parse(JSON.stringify(base));
                    instanceOverrides.clear();
                    rootContextOverrides.arguments = {};
                    rootContextOverrides.slots = {};
                    contextControlValues.clear();
                    renderedInstances = [];
                    renderControls();
                }
                // Only edited controls contribute overrides. Pristine schema
                // fields can be empty even when the selected scenario supplies
                // valid required arguments; the server validates that base.
                // Explicit invalid edits must still block Render and export.
                for (const field of controlsForm.querySelectorAll('[data-source][data-name][data-dirty="true"]')) {
                    if (!field.checkValidity()) {
                        throw new Error(field.validationMessage || uiLabel('control.invalidValue'));
                    }
                }
                const context = JSON.parse(JSON.stringify(activeBaseContext || base));
                // PHP encodes an empty map as []; named properties added to a
                // JS Array disappear during JSON.stringify. Normalize only the
                // context maps, preserving lists inside individual arguments.
                const mapping = value => value && typeof value === 'object' && !Array.isArray(value) ? value : {};
                context.arguments = { ...mapping(context.arguments), ...rootContextOverrides.arguments };
                context.slots = { ...mapping(context.slots), ...rootContextOverrides.slots };
                context.components = { ...mapping(context.components) };
                context.instances = Object.fromEntries(instanceOverrides);
                context.instanceScope = scope;
                return context;
            }

            async function renderPreview(contextOverride = null) {
                const component = componentByIdentifier.get(currentIdentifier);
                if (!component) {
                    lastRenderedHtml = '';
                    lastRenderedAssets = [];
                    frame.srcdoc = createPreviewDocument(lastRenderedHtml);
                    updateSourceOutputs('');
                    setStatus(uiLabel('status.ready'), false);
                    return;
                }

                if (activeRenderController) {
                    activeRenderController.abort();
                }
                const controller = new AbortController();
                activeRenderController = controller;
                const renderIdentifier = currentIdentifier;
                let requestRevision = null;
                setStatus(uiLabel('status.rendering'), false);
                renderButton.disabled = true;
                try {
                    const context = readContext(contextOverride);
                    const requestContextSignature = baseContextSignature;
                    requestRevision = contextRevision;
                    const response = await fetch(state.previewPath, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            component: {
                                identifier: currentIdentifier
                            },
                            context,
                            preview: {
                                instrumentComponentScopes: true
                            }
                        }),
                        signal: controller.signal
                    });
                    const responseText = await response.text();
                    let payload;
                    try {
                        payload = JSON.parse(responseText);
                    } catch (error) {
                        throw new Error(uiLabel('preview.invalidResponse'));
                    }
                    if (!response.ok) {
                        const instanceViolations = payload.error && Array.isArray(payload.error.violations)
                            ? payload.error.violations.filter((violation) => violation.path.startsWith('/context/instances')) : [];
                        if (instanceViolations.length > 0) {
                            instanceOverrides.clear();
                            contextControlValues.clear();
                            throw new Error(instanceViolations.map((violation) => violation.message).join(' '));
                        }
                        const message = payload.error && payload.error.message ? payload.error.message : uiLabel('preview.requestFailed');
                        throw new Error(message);
                    }
                    if (typeof payload.html !== 'string') {
                        throw new Error(uiLabel('preview.missingHtml'));
                    }
                    const fatalDiagnostic = Array.isArray(payload.diagnostics)
                        ? payload.diagnostics.find((diagnostic) => diagnostic && diagnostic.severity === 'error')
                        : null;
                    if (fatalDiagnostic) {
                        throw new Error(typeof fatalDiagnostic.message === 'string'
                            ? fatalDiagnostic.message
                            : uiLabel('preview.requestFailed'));
                    }
                    if (activeRenderController !== controller || currentIdentifier !== renderIdentifier
                        || baseContextSignature !== requestContextSignature || contextRevision !== requestRevision) {
                        return;
                    }

                    renderedInstances = Array.isArray(payload.instances) ? payload.instances : [];
                    // Keep keyboard focus and selection while refreshing actual server values.
                    const focused = controlsForm.contains(document.activeElement) ? document.activeElement : null;
                    const focusKey = focused ? contextControlKey(focused.dataset.instanceToken, focused.dataset.source, focused.dataset.name) : null;
                    const selection = focused && typeof focused.selectionStart === 'number'
                        ? [focused.selectionStart, focused.selectionEnd] : null;
                    const rootInstance = renderedInstances.find((instance) => instance.root);
                    if (rootInstance) expandedContextComponents.add(rootInstance.token);
                    renderControls();
                    if (focusKey) {
                        const replacement = Array.from(controlsForm.querySelectorAll('[data-instance-token][data-source][data-name]'))
                            .find((field) => contextControlKey(field.dataset.instanceToken, field.dataset.source, field.dataset.name) === focusKey
                                || (focused.dataset.root === 'true' && field.dataset.root === 'true'
                                    && field.dataset.source === focused.dataset.source && field.dataset.name === focused.dataset.name));
                        if (replacement) {
                            replacement.focus();
                            if (selection && typeof replacement.setSelectionRange === 'function' && replacement.type !== 'checkbox') {
                                try { replacement.setSelectionRange(...selection); } catch (error) { /* Non-text native input. */ }
                            }
                        }
                    }
                    lastRenderedHtml = payload.html;
                    lastRenderedAssets = Array.isArray(payload.assets) ? payload.assets : [];
                    frame.srcdoc = createPreviewDocument(lastRenderedHtml);
                    updateSourceOutputs(lastRenderedHtml);
                    setStatus(uiLabel('status.rendered'), false);
                } catch (error) {
                    if (activeRenderController !== controller || currentIdentifier !== renderIdentifier
                        || (requestRevision !== null && contextRevision !== requestRevision)
                        || (error && error.name === 'AbortError')) {
                        return;
                    }
                    const message = error instanceof Error ? error.message : String(error);
                    lastRenderedHtml = '';
                    lastRenderedAssets = [];
                    frame.srcdoc = createPreviewDocument('', []);
                    updateSourceOutputs('');
                    setStatus(uiLabel('status.error'), true);
                    htmlOutput.textContent = message;
                    stylesOutput.textContent = '';
                } finally {
                    if (activeRenderController === controller) {
                        activeRenderController = null;
                        renderButton.disabled = false;
                    }
                }
            }

            async function exportPreview() {
                const component = componentByIdentifier.get(currentIdentifier);
                if (!component || !state.exportPath) {
                    return;
                }

                setStatus(uiLabel('status.exporting'), false);
                const context = readContext();
                const response = await fetch(state.exportPath, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        component: {
                            identifier: currentIdentifier
                        },
                        context
                    })
                });
                const payload = await response.json();
                if (!response.ok) {
                    const message = payload.error && payload.error.message ? payload.error.message : uiLabel('export.requestFailed');
                    throw new Error(message);
                }

                const exportedComponent = payload.export.components[0];
                const portability = payload.export.portability;
                let portabilityNotice = '';
                if (portability && typeof portability.selfContained === 'boolean') {
                    if (!portability.selfContained) {
                        portabilityNotice = uiLabel(portability.runtimeRequired === 'typo3' ? 'export.requiresTypo3' : 'export.requiresResources');
                    }
                    exportPortability.hidden = portability.selfContained;
                    exportPortability.classList.toggle('sr-only', portability.selfContained);
                    exportPortability.textContent = portabilityNotice;
                    exportButton.title = portabilityNotice;
                    if (portabilityNotice) exportButton.setAttribute('aria-describedby', 'exportPortability');
                    else exportButton.removeAttribute('aria-describedby');
                }
                setStatus(uiLabel('status.exported'), false);
                htmlOutput.textContent = [
                    uiLabel('export.artifact', { id: payload.export.artifactId }),
                    uiLabel('export.html', { path: exportedComponent.html }),
                    uiLabel('export.preview', { path: exportedComponent.preview }),
                    ...(typeof exportedComponent.template === 'string' ? [uiLabel('export.template', { path: exportedComponent.template })] : []),
                    ...(portabilityNotice ? [portabilityNotice] : [])
                ].join('\n');

                return exportedComponent;
            }

            function scheduleRender(delay) {
                window.clearTimeout(renderTimer);
                renderTimer = window.setTimeout(() => {
                    renderPreview().catch((error) => {
                        setStatus(uiLabel('status.error'), true);
                        htmlOutput.textContent = error instanceof Error ? error.message : String(error);
                    });
                }, delay);
            }

            for (const [index, tab] of outputTabs.entries()) {
                tab.addEventListener('click', () => selectOutputTab(tab.dataset.outputTab, false));
                tab.addEventListener('keydown', (event) => {
                    let targetIndex = index;
                    if (event.key === 'ArrowLeft') targetIndex = (index - 1 + outputTabs.length) % outputTabs.length;
                    else if (event.key === 'ArrowRight') targetIndex = (index + 1) % outputTabs.length;
                    else if (event.key === 'Home') targetIndex = 0;
                    else if (event.key === 'End') targetIndex = outputTabs.length - 1;
                    else return;
                    selectOutputTab(outputTabs[targetIndex].dataset.outputTab, true);
                    event.preventDefault();
                });
            }

            componentSearch.addEventListener('input', () => {
                componentSearchQuery = componentSearch.value.trim();
                renderComponentList();
            });

            function contextFieldFromTarget(target) {
                return target instanceof Element ? target.closest('.field') : null;
            }

            function highlightContextControl(control) {
                const component = componentByIdentifier.get(control.dataset.componentIdentifier);
                const definition = component
                    ? component.schema.controls[control.dataset.source][control.dataset.name]
                    : null;
                highlightContext(
                    control.dataset.instanceToken,
                    control.dataset.name,
                    definition ? definition.control.type : ''
                );
            }

            controlsForm.addEventListener('pointerover', (event) => {
                const field = contextFieldFromTarget(event.target);
                const control = field ? field.querySelector('[data-source][data-name]') : null;
                if (control) highlightContextControl(control);
            });
            controlsForm.addEventListener('pointerout', (event) => {
                const field = contextFieldFromTarget(event.target);
                if (field && (!event.relatedTarget || !field.contains(event.relatedTarget))) clearContextHighlight();
            });
            controlsForm.addEventListener('focusin', (event) => {
                const field = contextFieldFromTarget(event.target);
                const control = field ? field.querySelector('[data-source][data-name]') : null;
                if (control) highlightContextControl(control);
            });
            controlsForm.addEventListener('focusout', (event) => {
                const field = contextFieldFromTarget(event.target);
                if (field && (!event.relatedTarget || !field.contains(event.relatedTarget))) clearContextHighlight();
            });

            frame.addEventListener('load', () => {
                updateViewportSize();
                updateCssVariables();
            });

            controlsForm.addEventListener('input', (event) => {
                const control = event.target.closest('[data-source][data-name]');
                if (control) {
                    control.dataset.dirty = 'true';
                    contextRevision++;
                    const component = componentByIdentifier.get(control.dataset.componentIdentifier);
                    const definition = component
                        ? component.schema.controls[control.dataset.source][control.dataset.name]
                        : null;
                    if (definition) {
                        if (!validateInspectorInput(control, definition)) {
                            setStatus(uiLabel('control.invalidValue'), true);
                            return;
                        }
                        const value = readControlInputValue(control, definition);
                        contextControlValues.set(
                            contextControlKey(control.dataset.instanceToken, control.dataset.source, control.dataset.name),
                            value
                        );
                        const instance = renderedInstances.find((candidate) => candidate.token === control.dataset.instanceToken);
                        const isPrimaryInstance = instance ? instance.root : control.dataset.componentIdentifier === currentIdentifier;
                        if (isPrimaryInstance) {
                            rootContextOverrides[control.dataset.source][control.dataset.name] = value;
                            instanceOverrides.clear();
                        } else if (instance) {
                            // Changing an ancestor can change its invocation tree.
                            // Discard only descendant edits; preserve independent siblings.
                            const descendants = new Set([instance.token]);
                            for (const candidate of renderedInstances) {
                                if (descendants.has(candidate.parent)) {
                                    descendants.add(candidate.token);
                                    instanceOverrides.delete(candidate.token);
                                }
                            }
                            const override = instanceOverrides.get(instance.token)
                                || { component: instance.component, arguments: {}, slots: {} };
                            override[control.dataset.source][control.dataset.name] = control.dataset.source === 'slots'
                                ? [{ type: 'text', text: String(value ?? '') }] : value;
                            instanceOverrides.set(instance.token, override);
                        }
                    }
                }
                scheduleRender(250);
            });
            renderButton.addEventListener('click', () => scheduleRender(0));
            exportButton.addEventListener('click', () => {
                exportPreview().catch((error) => {
                    setStatus(uiLabel('status.error'), true);
                    htmlOutput.textContent = error instanceof Error ? error.message : String(error);
                });
            });

            const reviewSelectionControls = Array.from(document.querySelectorAll('[data-review-selection]'));
            const reviewShareLink = document.getElementById('reviewShareLink');
            const editorReviewButton = document.getElementById('editorReviewButton');
            const accessibilityReviewButton = document.getElementById('accessibilityReviewButton');
            function completeReviewUrl() {
                const url = new URL(window.location.href);
                if (state.reviewSelection) {
                    for (const dimension of state.reviewSelection.dimensions) {
                        const control = reviewSelectionControls.find((candidate) => candidate.name === dimension.key);
                        url.searchParams.set(dimension.key, control ? control.value : dimension.selected);
                    }
                }
                if (currentIdentifier) url.searchParams.set('component', currentIdentifier);

                return url;
            }
            function updateComponentReviewLink(link) {
                if (!link || link.hidden || !currentIdentifier) return;
                const url = new URL(link.href, window.location.href);
                url.searchParams.set('component', currentIdentifier);
                link.href = url.toString();
            }
            function updateReviewLinks() {
                if (reviewShareLink) reviewShareLink.href = completeReviewUrl().toString();
                updateComponentReviewLink(editorReviewButton);
                updateComponentReviewLink(accessibilityReviewButton);
            }
            for (const control of reviewSelectionControls) {
                control.addEventListener('change', () => {
                    const option = control.selectedOptions[0];
                    if (!option || option.disabled) return;
                    const url = completeReviewUrl();
                    url.searchParams.set(control.name, control.value);
                    window.location.assign(url.toString());
                });
            }
            updateReviewLinks();

{{ onboardingScript }}
{{ dashboardScript }}
{{ authoringScript }}
            for (const roleButton of document.querySelectorAll('[data-role-documentation-target]')) {
                roleButton.addEventListener('click', () => {
                    const roleDocumentation = roleButton.closest('details');
                    if (roleDocumentation) roleDocumentation.open = false;
                    if (roleButton.dataset.roleDocumentationTarget === 'context') {
                        const contextTab = document.getElementById('contextInspectorTab');
                        const contextPanel = document.getElementById('contextInspectorPanel');
                        if (!contextTab || !contextPanel) return;
                        contextTab.click();
                        contextTab.focus();
                        contextPanel.scrollIntoView({ block: 'start' });
                    } else if (roleButton.dataset.roleDocumentationTarget === 'documentation') {
                        selectOutputTab('documentation', true);
                        documentationPanel.scrollIntoView({ block: 'start' });
                    } else if (roleButton.dataset.roleDocumentationTarget === 'dashboard') {
                        window.Typo3FractalDashboard.open();
                    } else if (roleButton.dataset.roleDocumentationTarget === 'onboarding') {
                        window.Typo3FractalOnboarding.open();
                    }
                });
            }
            renderComponentList();
            renderControls();
            renderDocumentation();
            selectOutputTab('documentation', false);
            fitViewport();
            if (!scenarioAuthoring) scheduleRender(0);
        })();
    </script>
</body>
</html>
HTML;

        $html = str_replace(
            ['{{ nativeContentPath }}', '{{ nativeContentHidden }}', '{{ styleNonce }}', '{{ scriptNonce }}', '{{ documentationPath }}', '{{ documentationHidden }}', '{{ editorReviewPath }}', '{{ editorReviewHidden }}', '{{ accessibilityReviewPath }}', '{{ accessibilityReviewHidden }}', '{{ state }}', '{{ previewStyleNonce }}', '{{ onboardingStyles }}', '{{ onboardingButtonMarkup }}', '{{ onboardingPanelMarkup }}', '{{ onboardingScript }}', '{{ dashboardStyles }}', '{{ dashboardButtonMarkup }}', '{{ dashboardPanelMarkup }}', '{{ dashboardFilterMarkup }}', '{{ dashboardScript }}', '{{ roleDocumentationMarkup }}', '{{ authoringStyles }}', '{{ inspectorMarkup }}', '{{ authoringScript }}', '{{ reviewSelectionMarkup }}', '{{ backendStatusMarkup }}', '{{ effectiveConfigurationMarkup }}', '{{ securityStatusMarkup }}', '{{ previewSandbox }}'],
            [
                $this->nativeContentPath !== null ? htmlspecialchars($this->nativeContentPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '#',
                $this->nativeContentPath !== null ? '' : ' hidden',
                $this->nonceAttribute($this->styleNonce ?? $this->scriptNonce),
                $this->nonceAttribute($this->scriptNonce),
                $this->documentationPath !== null ? htmlspecialchars($this->documentationPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '#',
                $this->documentationPath !== null ? '' : ' hidden',
                $this->editorReviewPath !== null ? htmlspecialchars($this->editorReviewPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '#',
                $this->editorReviewPath !== null ? '' : ' hidden',
                $this->accessibilityReviewPath !== null ? htmlspecialchars($this->accessibilityReviewPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '#',
                $this->accessibilityReviewPath !== null ? '' : ' hidden',
                $state,
                json_encode($previewStyleNonce, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
                $this->onboardingView->styles(),
                $this->labels->localizeMarkup($this->onboardingView->buttonMarkup()),
                $this->labels->localizeMarkup($this->onboardingView->panelMarkup()),
                $this->labels->localizeScript($this->onboardingView->script()),
                $this->dashboardView->styles(),
                $this->labels->localizeMarkup($this->dashboardView->buttonMarkup()),
                $this->labels->localizeMarkup($this->dashboardView->panelMarkup()),
                $this->labels->localizeMarkup($this->dashboardView->filterMarkup()),
                $this->labels->localizeScript($this->dashboardView->script()),
                $this->roleDocumentationMarkup(),
                $this->scenarioAuthoringView->styles($this->scenarioPath !== null),
                $this->scenarioAuthoringView->inspectorMarkup($this->scenarioPath !== null, $this->labels),
                $this->scenarioPath !== null ? $this->scenarioAuthoringController->script() : '',
                $this->reviewSelectionMarkup(),
                $this->backendStatusMarkup(),
                $this->effectiveConfigurationMarkup(),
                $this->securityStatusMarkup($documentPolicy),
                htmlspecialchars($documentPolicy->sandboxAttribute(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            ],
            $html,
        );

        $replacements = [
            '{{ languageTag }}' => htmlspecialchars($this->labels->languageTag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ];
        foreach ($this->labels->all() as $key => $label) {
            $replacements['{{ label:' . $key . ' }}'] = htmlspecialchars(
                $label,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8',
            );
        }

        return strtr($html, $replacements);
    }

    private function roleDocumentationMarkup(): string
    {
        $label = fn (string $key): string => htmlspecialchars(
            $this->labels->label($key),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );

        $buttons = [];
        if ($this->scenarioPath !== null) {
            $buttons[] = sprintf(
                '<button type="button" data-role-documentation-target="context">%s</button>',
                $label('docs.componentAuthor'),
            );
        }
        $buttons[] = sprintf(
            '<button type="button" data-role-documentation-target="documentation">%s</button>',
            $label('docs.reviewer'),
        );
        $buttons[] = sprintf(
            '<button type="button" data-role-documentation-target="dashboard">%s</button>',
            $label('docs.integrator'),
        );
        $buttons[] = sprintf(
            '<button type="button" data-role-documentation-target="onboarding">%s</button>',
            $label('docs.setup'),
        );

        return sprintf(
            '<details class="role-docs" id="roleDocumentation"><summary>%s</summary><nav aria-label="%s">%s</nav></details>',
            $label('docs.roles'),
            $label('docs.roles'),
            implode('', $buttons),
        );
    }

    private function nonceAttribute(?string $nonce): string
    {
        if ($nonce === null || $nonce === '') {
            return '';
        }

        return sprintf(' nonce="%s"', htmlspecialchars($nonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    private function previewStyleNonce(): string
    {
        $nonce = $this->styleNonce ?? $this->scriptNonce;
        if (is_string($nonce) && preg_match('/^[A-Za-z0-9+\/_=-]{16,256}$/D', $nonce) === 1) {
            return $nonce;
        }

        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }

    /**
     * @throws JsonException
     */
    private function encodedState(
        PreviewDocumentPolicy $documentPolicy,
        ?string $previewStyleNonce,
        DashboardSnapshot $dashboard,
        OnboardingWorkspace $onboarding,
    ): string
    {
        return json_encode($this->state($documentPolicy, $previewStyleNonce, $dashboard, $onboarding), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array{
     *     previewPath: string,
     *     exportPath: string|null,
     *     scenarioPath: string|null,
     *     initialComponent: string|null,
     *     languageTag: string,
     *     labels: array<string, string>,
     *     backend: array{id: string, capabilities: array<string, bool>, unsupported: list<string>},
     *     dashboard: array<string, mixed>,
     *     onboarding: array<string, mixed>,
     *     components: list<array<string, mixed>>,
     *     previewAssetPolicy: array{scripts: bool},
     *     previewSecurity: array<string, mixed>
     * }
     */
    private function state(
        PreviewDocumentPolicy $documentPolicy,
        ?string $previewStyleNonce,
        DashboardSnapshot $dashboard,
        OnboardingWorkspace $onboarding,
    ): array
    {
        $definitions = $this->renderer->components();
        $componentsByIdentifier = [];
        foreach ($definitions as $definition) {
            $componentsByIdentifier[$definition->identifier] = $definition;
        }

        $components = [];
        foreach ($definitions as $component) {
            $library = $dashboard->libraryForComponent($component->identifier);
            $rootDirectory = explode('/', $component->relativeTemplatePath, 2)[0];
            $baseSchema = $this->renderer->schema($component->identifier);
            $inspectorSchema = $this->inspectorControls?->resolve($component, $baseSchema);
            $localizedDocumentation = $this->localizedDocumentation->resolve($component, $this->documentationLocale);
            $documentationSections = $this->documentationSections($component, $componentsByIdentifier);
            if ($localizedDocumentation->content !== null) {
                $localizedSection = [
                    'identifier' => $component->identifier,
                    'title' => $component->displayName,
                    'role' => $this->labels->label('documentation.component'),
                    'path' => $localizedDocumentation->relativePath,
                    'html' => $this->markdownRenderer->render($localizedDocumentation->content),
                ];
                $replaced = false;
                foreach ($documentationSections as $index => $section) {
                    if ($section['identifier'] === $component->identifier) {
                        $documentationSections[$index] = $localizedSection;
                        $replaced = true;
                        break;
                    }
                }
                if (!$replaced) {
                    array_unshift($documentationSections, $localizedSection);
                }
            }
            $componentState = [
                'identifier' => $component->identifier,
                'scopeToken' => bin2hex($component->identifier),
                'displayName' => $component->displayName,
                'library' => [
                    'id' => $library?->id ?? 'default',
                    'alias' => $library?->alias ?? 'fr',
                    'label' => $library?->label ?? 'Default components',
                ],
                'relativeTemplatePath' => $component->relativeTemplatePath,
                'relativeDocumentationPath' => $component->relativeDocumentationPath,
                'documentationHtml' => $localizedDocumentation->content !== null ? $this->markdownRenderer->render($localizedDocumentation->content) : null,
                'documentationSections' => $documentationSections,
                'documentationLocale' => $localizedDocumentation->toArray(),
                'contextComponentIdentifiers' => $this->contextComponentIdentifiers($component, $componentsByIdentifier),
                'structure' => [
                    'key' => strtolower($rootDirectory),
                    'label' => match (strtolower($rootDirectory)) {
                        'atom' => $this->labels->label('navigation.atoms'),
                        'molecule' => $this->labels->label('navigation.molecules'),
                        'organism' => $this->labels->label('navigation.organisms'),
                        'page' => $this->labels->label('navigation.pages'),
                        default => ucfirst($rootDirectory),
                    },
                ],
                'variant' => $component->isVariant() ? [
                    'name' => $component->variantName,
                    'displayName' => $component->variantDisplayName,
                    'componentIdentifier' => $component->componentIdentifier(),
                    'componentDisplayName' => $component->componentDisplayName(),
                ] : null,
                'schema' => $inspectorSchema?->schema ?? $baseSchema->toArray(),
                'authoring' => $this->scenarioPath !== null
                    ? $this->scenarioAuthoringState->forComponent($component)
                    : null,
                'lifecycle' => $component->lifecycle !== null ? [
                    ...$component->lifecycle->toArray(),
                    'inherited' => $component->lifecycleMetadataInherited,
                ] : null,
            ];
            if ($inspectorSchema !== null) {
                $componentState['controlProviders'] = $inspectorSchema->providers;
                $componentState['controlDiagnostics'] = $inspectorSchema->diagnostics;
            }
            $components[] = $componentState;
        }

        return [
            'languageTag' => $this->labels->languageTag,
            'labels' => $this->labels->all(),
            'backend' => [
                'id' => $this->renderer->backendId(),
                'capabilities' => $this->renderer->capabilities()->toArray(),
                'unsupported' => $this->renderer->capabilities()->unsupported(),
            ],
            'dashboard' => $dashboard->toArray(),
            'onboarding' => $onboarding->toArray(),
            'previewPath' => $this->previewPath,
            'exportPath' => $this->renderer->capabilities()->supportsExportEndpoint ? $this->exportPath : null,
            'scenarioPath' => $this->scenarioPath,
            'previewAssetPolicy' => ['scripts' => $documentPolicy->mode === 'interactive'],
            'previewSecurity' => [
                ...$documentPolicy->toArray(),
                'csp' => $documentPolicy->metaContentSecurityPolicy((string)$previewStyleNonce),
            ],
            'initialComponent' => isset($componentsByIdentifier[$this->initialComponent ?? ''])
                ? $this->initialComponent
                : ($components[0]['identifier'] ?? null),
            'components' => $components,
            'reviewSelection' => $this->reviewSelection?->toArray(),
        ];
    }

    private function reviewSelectionMarkup(): string
    {
        if (!$this->reviewSelection instanceof ReviewSelection) {
            return '';
        }
        $escape = static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $fields = [];
        foreach ($this->reviewSelection->dimensions as $dimension) {
            if (count($dimension->options) < 2) {
                continue;
            }
            $options = [];
            foreach ($dimension->options as $option) {
                $options[] = sprintf(
                    '<option value="%s"%s%s%s>%s%s</option>',
                    $escape($option->value),
                    $option->selected ? ' selected' : '',
                    $option->compatible ? '' : ' disabled',
                    $option->reason !== null ? ' title="' . $escape($option->reason) . '"' : '',
                    $escape($option->label),
                    !$option->compatible && $option->reason !== null ? ' — ' . $escape($option->reason) : '',
                );
            }
            $source = $dimension->source !== null
                ? sprintf(
                    '<span class="selection-source">%s</span>',
                    $escape($dimension->inherited
                        ? $this->labels->format('review.inherited', ['source' => $dimension->source])
                        : $dimension->source),
                )
                : '';
            $fields[] = sprintf(
                '<div class="review-selection-field"><label for="review-selection-%1$s">%2$s</label><select id="review-selection-%1$s" name="%1$s" data-review-selection>%3$s</select>%4$s</div>',
                $escape($dimension->key),
                $escape($dimension->label),
                implode('', $options),
                $source,
            );
        }

        $adapters = [];
        foreach ($this->reviewSelection->adapters as $adapter) {
            $adapters[] = $this->adapterChoiceMarkup($adapter, $escape);
        }
        $advanced = $this->labels->label(
            $this->reviewSelection->hasAdvancedChoices() ? 'review.advancedContext' : 'review.currentContext',
        );

        return sprintf(
            '<details class="review-selection" id="reviewSelection"><summary class="backend-summary"><span class="backend-summary-label">%s</span><code>%s</code></summary><div class="review-selection-popover"><div><p class="backend-kicker">%s</p><p class="security-description">%s</p></div>%s%s<a class="secondary-button review-share" id="reviewShareLink" href="#">%s</a></div></details>',
            $escape($this->labels->label('review.context')),
            $escape($advanced),
            $escape($this->labels->label('review.shareableContext')),
            $escape($this->labels->label('review.requestLocal')),
            $fields !== [] ? '<div class="review-selection-grid">' . implode('', $fields) . '</div>' : '',
            $adapters !== [] ? '<div><p class="backend-limitations-title">' . $escape($this->labels->label('review.adapters')) . '</p><div class="adapter-choice-grid">' . implode('', $adapters) . '</div></div>' : '',
            $escape($this->labels->label('review.share')),
        );
    }

    /** @param callable(string): string $escape */
    private function adapterChoiceMarkup(AdapterChoice $adapter, callable $escape): string
    {
        $capabilities = $adapter->capabilities === []
            ? $this->labels->label('adapter.noneDeclared')
            : implode(', ', $adapter->capabilities);
        $options = $adapter->requiredOptions === []
            ? $this->labels->label('adapter.none')
            : implode(', ', $adapter->requiredOptions);
        $compatibility = $this->labels->format('adapter.compatibilityValue', [
            'php' => $adapter->supportedPhp,
            'typo3' => $adapter->supportedTypo3 === []
                ? $this->labels->label('adapter.noneDeclared')
                : implode(', ', $adapter->supportedTypo3),
        ]);
        $reason = !$adapter->compatible && $adapter->reason !== null
            ? '<p class="control-error">' . $escape($adapter->reason) . '</p>'
            : '';

        return sprintf(
            '<article class="adapter-choice" data-compatible="%s"><div class="adapter-choice-heading"><strong>%s</strong><span class="adapter-choice-badge">%s</span></div><p>%s</p><dl><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%d</dd><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd></dl>%s<details><summary>%s</summary><code>%s</code></details></article>',
            $adapter->compatible ? 'true' : 'false',
            $escape($adapter->label),
            $escape($this->labels->label(
                $adapter->selected ? 'adapter.selected' : ($adapter->compatible ? 'adapter.compatible' : 'adapter.unavailable'),
            )),
            $escape($adapter->description),
            $escape($this->labels->label('adapter.package')),
            $escape($adapter->packageVersion),
            $escape($this->labels->label('adapter.api')),
            $adapter->apiVersion,
            $escape($this->labels->label('adapter.capabilities')),
            $escape($capabilities),
            $escape($this->labels->label('adapter.requiredOptions')),
            $escape($options),
            $escape($this->labels->label('adapter.trust')),
            $escape($adapter->trust),
            $escape($this->labels->label('adapter.compatibility')),
            $escape($compatibility),
            $reason,
            $escape($this->labels->label('adapter.technicalId')),
            $escape($adapter->id),
        );
    }

    private function backendStatusMarkup(): string
    {
        $backendId = $this->renderer->backendId();
        $unsupported = $this->renderer->capabilities()->unsupported();
        $limitationLabel = match (count($unsupported)) {
            0 => $this->labels->label('renderer.noLimitations'),
            1 => $this->labels->label('renderer.oneLimitation'),
            default => $this->labels->format('renderer.manyLimitations', ['count' => count($unsupported)]),
        };
        $summaryLabel = $this->labels->format('renderer.summary', [
            'backend' => $backendId,
            'limitations' => $limitationLabel,
        ]);

        $capabilityMarkup = sprintf(
            '<p class="backend-complete">%s</p>',
            htmlspecialchars($this->labels->label('renderer.noLimitations'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        );
        if ($unsupported !== []) {
            $items = [];
            foreach ($unsupported as $capability) {
                $items[] = sprintf(
                    '<li>%s</li>',
                    htmlspecialchars($this->labels->label('capability.' . $capability), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                );
            }
            $capabilityMarkup = '<ul class="backend-capability-list">' . implode('', $items) . '</ul>';
        }

        return sprintf(
            '<details class="backend-status" id="backendStatus"><summary class="backend-summary" aria-label="%s"><span class="backend-summary-label">%s</span><code>%s</code><span class="backend-count">%s</span></summary><div class="backend-popover"><p class="backend-kicker">%s</p><p class="backend-name"><code>%s</code></p><p class="backend-limitations-title">%s</p>%s</div></details>',
            htmlspecialchars($summaryLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->labels->label('renderer.label'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($backendId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($limitationLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->labels->label('renderer.active'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($backendId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->labels->label('renderer.unsupported'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $capabilityMarkup,
        );
    }

    private function securityStatusMarkup(PreviewDocumentPolicy $policy): string
    {
        $modeLabel = $this->labels->label('security.mode.' . $policy->mode);
        $items = [];
        foreach (array_keys(array_filter($policy->denials())) as $denial) {
            $items[] = '<li>' . htmlspecialchars(
                $this->labels->label('security.blocked.' . $denial),
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8',
            ) . '</li>';
        }

        return sprintf(
            '<details class="backend-status security-status" id="previewSecurityStatus"><summary class="backend-summary security-summary" aria-label="%s"><span class="backend-summary-label">%s</span><code data-preview-security-mode="%s">%s</code></summary><div class="backend-popover security-popover"><p class="backend-kicker">%s</p><p class="security-description">%s</p><p class="backend-limitations-title">%s</p><ul class="backend-capability-list">%s</ul></div></details>',
            htmlspecialchars($this->labels->format('security.summary', ['mode' => $modeLabel]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->labels->label('security.label'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($policy->mode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($modeLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->labels->label('security.active'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->labels->label('security.description.' . $policy->mode), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($this->labels->label('security.blocked'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            implode('', $items),
        );
    }

    private function effectiveConfigurationMarkup(): string
    {
        if (!$this->resolvedConfiguration instanceof ResolvedFractalConfiguration) {
            return '';
        }

        $escape = static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $rows = [];
        foreach ($this->resolvedConfiguration->values() as $resolvedValue) {
            $encodedValue = json_encode(
                $resolvedValue->value,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
            $conflicts = $resolvedValue->conflicts === []
                ? $this->labels->label('configuration.none')
                : implode(', ', array_map(static fn ($origin): string => $origin->label, $resolvedValue->conflicts));
            $rows[] = sprintf(
                '<tr><th scope="row"><code>%s</code></th><td><code>%s</code></td><td>%s</td><td><span class="configuration-status">%s</span></td><td>%s</td></tr>',
                $escape($resolvedValue->pointer),
                $escape($encodedValue),
                $escape($resolvedValue->origin->label),
                $escape($resolvedValue->status),
                $escape($conflicts),
            );
        }

        $download = $this->configurationSnapshotPath !== null
            ? sprintf(
                '<a class="configuration-download" href="%s" download>%s</a>',
                $escape($this->configurationSnapshotPath),
                $escape($this->labels->label('configuration.downloadSnapshot')),
            )
            : '';
        $sourceSite = $this->resolvedConfiguration->sourceSite ?? $this->labels->label('configuration.none');

        return sprintf(
            '<details class="backend-status" id="effectiveConfiguration"><summary class="backend-summary" aria-label="%s"><span class="backend-summary-label">%s</span><code>%s</code></summary><div class="backend-popover configuration-popover"><p class="backend-kicker">%s</p><div class="configuration-meta"><span>%s: <code>%s</code></span><span>%s: <code>%s</code></span></div><div class="configuration-table-wrap"><table class="configuration-table"><caption class="sr-only">%s</caption><thead><tr><th>%s</th><th>%s</th><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>%s</tbody></table></div>%s</div></details>',
            $escape($this->labels->label('configuration.effective')),
            $escape($this->labels->label('configuration.label')),
            $escape($this->resolvedConfiguration->runtime),
            $escape($this->labels->label('configuration.effective')),
            $escape($this->labels->label('configuration.site')),
            $escape($sourceSite),
            $escape($this->labels->label('configuration.fingerprint')),
            $escape($this->resolvedConfiguration->settingsFingerprint()),
            $escape($this->labels->label('configuration.effective')),
            $escape($this->labels->label('configuration.value')),
            $escape($this->labels->label('configuration.currentValue')),
            $escape($this->labels->label('configuration.source')),
            $escape($this->labels->label('configuration.status')),
            $escape($this->labels->label('configuration.conflicts')),
            implode('', $rows),
            $download,
        );
    }

    /**
     * @param array<string, ComponentDefinition> $componentsByIdentifier
     * @return list<string>
     */
    private function contextComponentIdentifiers(ComponentDefinition $component, array $componentsByIdentifier): array
    {
        $identifiers = [$component->identifier];
        $seen = [$component->identifier => true];
        $this->appendDependencyContextIdentifiers($component, $componentsByIdentifier, $identifiers, $seen);

        return $identifiers;
    }

    /**
     * @param array<string, ComponentDefinition> $componentsByIdentifier
     * @param list<string> $identifiers
     * @param array<string, true> $seen
     */
    private function appendDependencyContextIdentifiers(
        ComponentDefinition $component,
        array $componentsByIdentifier,
        array &$identifiers,
        array &$seen,
    ): void {
        foreach ($component->dependencies as $dependencyIdentifier) {
            if (isset($seen[$dependencyIdentifier])) {
                continue;
            }

            $dependency = $componentsByIdentifier[$dependencyIdentifier] ?? null;
            if (!$dependency instanceof ComponentDefinition) {
                continue;
            }

            $seen[$dependencyIdentifier] = true;
            $identifiers[] = $dependencyIdentifier;
            $this->appendDependencyContextIdentifiers($dependency, $componentsByIdentifier, $identifiers, $seen);
        }
    }

    /**
     * @param array<string, ComponentDefinition> $componentsByIdentifier
     * @return list<array{identifier: string, title: string, role: string, path: string|null, html: string}>
     */
    private function documentationSections(ComponentDefinition $component, array $componentsByIdentifier): array
    {
        $sections = [];
        $seen = [];

        if ($component->isVariant()) {
            $hasDedicatedVariantDocumentation = $component->relativeDocumentationPath !== null
                && str_contains(basename($component->relativeDocumentationPath), '--');
            if ($hasDedicatedVariantDocumentation && $component->documentation !== null) {
                $sections[] = $this->documentationSection($component, $this->labels->label('documentation.variant'));
                $seen[$component->identifier] = true;
            } else {
                $variantName = $component->variantDisplayName ?? $this->labels->label('documentation.variant');
                $componentName = $component->componentDisplayName();
                $sections[] = [
                    'identifier' => $component->identifier,
                    'title' => $component->displayName,
                    'role' => $this->labels->label('documentation.variant'),
                    'path' => $component->relativeTemplatePath,
                    'html' => sprintf(
                        '<h1>%s</h1><p>%s</p>',
                        htmlspecialchars($variantName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        htmlspecialchars(
                            $this->labels->format('documentation.variantDescription', [
                                'variant' => $variantName,
                                'component' => $componentName,
                            ]),
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8',
                        ),
                    ),
                ];
                $seen[$component->identifier] = true;
            }

            $baseComponent = $componentsByIdentifier[$component->componentIdentifier()] ?? null;
            if ($baseComponent instanceof ComponentDefinition && $baseComponent->documentation !== null) {
                $sections[] = $this->documentationSection($baseComponent, $this->labels->label('documentation.base'));
                $seen[$baseComponent->identifier] = true;
            }
        } elseif ($component->documentation !== null) {
            $sections[] = $this->documentationSection($component, $this->labels->label('documentation.component'));
            $seen[$component->identifier] = true;
        }

        $seen[$component->identifier] = true;
        $this->appendDependencyDocumentation($component, $componentsByIdentifier, $sections, $seen);

        return $sections;
    }

    /**
     * @param array<string, ComponentDefinition> $componentsByIdentifier
     * @param list<array{identifier: string, title: string, role: string, path: string|null, html: string}> $sections
     * @param array<string, true> $seen
     */
    private function appendDependencyDocumentation(
        ComponentDefinition $component,
        array $componentsByIdentifier,
        array &$sections,
        array &$seen,
    ): void {
        foreach ($component->dependencies as $dependencyIdentifier) {
            if (isset($seen[$dependencyIdentifier])) {
                continue;
            }

            $dependency = $componentsByIdentifier[$dependencyIdentifier] ?? null;
            if (!$dependency instanceof ComponentDefinition) {
                continue;
            }

            $seen[$dependencyIdentifier] = true;
            if ($dependency->documentation !== null) {
                $sections[] = $this->documentationSection($dependency, $this->labels->label('documentation.composed'));
            }
            $this->appendDependencyDocumentation($dependency, $componentsByIdentifier, $sections, $seen);
        }
    }

    /**
     * @return array{identifier: string, title: string, role: string, path: string|null, html: string}
     */
    private function documentationSection(ComponentDefinition $component, string $role): array
    {
        return [
            'identifier' => $component->identifier,
            'title' => $component->displayName,
            'role' => $role,
            'path' => $component->relativeDocumentationPath,
            'html' => $this->markdownRenderer->render($component->documentation ?? ''),
        ];
    }
}
