<?php

declare(strict_types=1);

use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewPage;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;

if (PHP_SAPI !== 'cli' || $argc !== 2 || file_exists($argv[1])) {
    throw new RuntimeException('Run with a new output directory.');
}
ini_set('pcre.backtrack_limit', '64000000');
$destination = $argv[1];
$stage = dirname($destination) . '/.fractal-' . bin2hex(random_bytes(6));
$argv[1] = $stage;
define('KLANGWERK_PAGES', true);
require dirname(__DIR__) . '/Workbench/prepare.php';

function encodePublic(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// Adapt only the generated client. Abort if the expected renderer changes.
function replaceBlock(string $source, string $start, string $end, string $replacement = ''): string
{
    $from = strpos($source, $start);
    $to = $from === false ? false : strpos($source, $end, $from + strlen($start));
    if ($to === false) {
        throw new RuntimeException("Workbench hook missing: $start");
    }
    return substr_replace($source, $replacement . "\n", $from, $to - $from);
}

$library = new ComponentLibraryDescriptor('default', 'fr', [
    realpath(__DIR__ . '/../../Fixtures/ComponentLibrary'), realpath($stage . '/Components'),
]);
$renderer = (new ComponentPreviewFactory())->forLibrary($library);
$examples = $styles = [];
$total = 0;
foreach ($renderer->components() as $component) {
    $id = $component->identifier;
    $document = $component->scenarioDocument?->toArray() ?? ['schemaVersion' => 1, 'component' => $id, 'scenarios' => []];
    $examples[$id] = ['document' => $document, 'views' => []];
    foreach ($document['scenarios'] ?: [['id' => 'default', 'arguments' => [], 'slots' => []]] as $scenario) {
        $request = new ComponentPreviewRequest($id, $scenario['arguments'], $scenario['slots'], instrumentComponentScopes: true);
        $result = $renderer->render($request);
        if ($result->renderResult->assets || $result->renderResult->diagnostics
            || preg_match('~<(?:script|iframe|object|embed|base)\b|\son[a-z]+=|@import|\bjavascript:~i', $result->html)) {
            throw new RuntimeException("Review unexpected content for $id");
        }
        // Identical design-system style blocks are shared across the catalogue.
        $content = preg_replace_callback(
            '~ style="--t3f-icon-size: ([0-9.]+px);"~',
            static fn ($m) => ' width="' . $m[1] . '" height="' . $m[1] . '"',
            $result->html,
        );
        $markup = preg_replace_callback('~<style\b[^>]*>.*?</style>~is', function ($match) use (&$styles) {
            $key = hash('sha256', $match[0]);
            $styles[$key] = $match[0];
            return "<!--css:$key-->";
        }, $content);
        $instances = $result->renderResult->instances;
        // The live renderer scopes tokens to absolute paths. Only the read-only
        // snapshot needs portable identities, shared by HTML and the context tree.
        $tokens = [];
        foreach ($instances as $index => $instance) {
            $tokens[$instance['token']] = 'i' . hash('sha256', encodePublic([
                $id, $scenario['id'], $index, $instance['component'],
            ]));
        }
        $markup = strtr($markup, $tokens);
        foreach ($instances as &$instance) {
            $instance['token'] = $tokens[$instance['token']];
            if ($instance['parent'] !== null) {
                $instance['parent'] = $tokens[$instance['parent']] ?? throw new RuntimeException('Unknown parent');
            }
            // Nested HTML is already in the rendered document.
            $instance['slots'] = [];
        }
        unset($instance);
        $examples[$id]['views'][$scenario['id']] = ['html' => $markup, 'instances' => $instances];
        ++$total;
    }
}
if (count($examples) !== 100 || $total !== 107) {
    throw new RuntimeException('Unexpected catalogue size: ' . count($examples) . " / $total");
}
$page = new ComponentPreviewPage(
    renderer: $renderer, previewPath: '', scenarioPath: 'static',
    labels: PreviewLabelCatalog::german(), initialComponent: 'klangwerk.sequencer',
    documentationLocale: 'de',
);
$html = decorateWorkbench($page->render());
$html = replaceBlock($html, '<div class="topbar-actions">', '<button class="theme-toggle"',
    '<div class="topbar-actions"><strong>Styleguide · Nur Lesen</strong><a class="secondary-button" href="index.html">Zum Studio</a>');
$html = replaceBlock($html, '<section class="onboarding-panel"', '<main class="shell">');
$html = replaceBlock($html, 'const onboarding = state.onboarding;', 'const libraryFilter =',
    'const dashboardData = state.dashboard; const dashboardScope = document.createElement("select");');
$html = replaceBlock($html, 'let dashboardReturnFocus', 'function dashboardElement(');
$html = replaceBlock($html, 'function dashboardStatus(', 'function titleCase(');
$html = replaceBlock($html, 'function renderDashboardHealth()', 'function populateDashboardFilters()');
$html = replaceBlock($html, 'function openDashboard()', "libraryFilter.addEventListener('change'");
$html = replaceBlock($html, "dashboardValidateButton.addEventListener('click'", 'scenarioAuthoring = (() =>', 'populateDashboardFilters();');
$html = replaceBlock($html, 'for (const roleButton of document.querySelectorAll(', "renderComponentList();\n            renderControls();");
$html = replaceBlock($html, 'async function exportPreview()', 'function scheduleRender(');
$html = replaceBlock($html, "controlsForm.addEventListener('input'", "renderButton.addEventListener('click'");
$html = replaceBlock($html, "exportButton.addEventListener('click'", 'const reviewSelectionControls');
$html = replaceBlock($html, 'async function save() {', 'function openCreateForm()', 'function save() {}');
$html = replaceBlock($html, 'function resourceUrl(identifier)', 'function selectedScenarioIndex()');
$html = replaceBlock($html, 'const response = await fetch(resourceUrl(identifier)', 'applyResource(payload, false);',
    'const payload = {component: identifier, document: snapshots[identifier].document, writable: false};');
$html = replaceBlock($html, 'const response = await fetch(state.previewPath', "if (typeof payload.html", <<<'JS'
    const sample = scenarioAuthoring?.inspect().selectedId || snapshots[currentIdentifier].document.scenarios[0]?.id || 'default';
    const view = snapshots[currentIdentifier].views[sample];
    const payload = {...view, html: view.html.replace(/<!--css:([a-f0-9]+)-->/g, (_, key) => sheets[key])};
    JS);
$html = strtr($html, [
    'renderControls();' => 'renderControls(); controlsForm.querySelectorAll("input,textarea,select").forEach(field => field.disabled = true);',
    'previewDocument.head.prepend(securityMeta);' => 'previewDocument.head.prepend(securityMeta); previewDocument.body.inert = true;',
    'let currentIdentifier = state.initialComponent;' => <<<'JS'
        const requested = new URL(location.href).searchParams.get('component');
        let currentIdentifier = state.components.some(c => c.identifier === requested) ? requested : state.initialComponent;
        JS,
    '/?component=klangwerk.' => 'workbench.html?component=klangwerk.',
    '/klangwerk#beispiel=' => 'index.html#beispiel=',
    'href="/klangwerk"' => 'href="index.html"',
    'Private Vorschau' => 'Interaktive Demo',
    'Szenario bearbeiten' => 'Szenario ansehen',
    'id="renderButton"' => 'hidden id="renderButton"',
    'id="controlsForm"' => 'id="controlsForm" aria-label="Kontext · Nur Lesen"',
    '<title>' => '<link rel="icon" href="data:,"><title>',
]);
// No machine-specific diagnostics, local sessions or generated QA configuration.
$statePattern = '~(<script type="application/json" id="dphillips-state">)(.*?)(</script>)~s';
if (!preg_match($statePattern, $html, $match)) {
    throw new RuntimeException('Missing workbench state');
}
$state = json_decode($match[2], false, flags: JSON_THROW_ON_ERROR);
unset($state->onboarding);
$state->dashboard = ['workspace' => ['libraries' => [['id' => 'default', 'alias' => 'fr', 'label' => 'Fractal']], 'scopes' => []]];
$html = substr_replace($html, encodePublic($state), strpos($html, $match[1]) + strlen($match[1]), strlen($match[2]));
// Issue a fresh preview style nonce in each browser, not a build-time secret.
$html = replaceBlock($html, 'const previewStyleNonce = ', 'function uiLabel(', <<<'JS'
    const previewStyleNonce = btoa(String.fromCharCode(...crypto.getRandomValues(new Uint8Array(24))));
    state.previewSecurity.csp = state.previewSecurity.csp.replace('snapshot-style', previewStyleNonce);
    JS);
$html = preg_replace("~'nonce-[A-Za-z0-9_+/=-]+'~", "'nonce-snapshot-style'", $html);
$html = str_replace('const state = JSON.parse(document.getElementById(\'dphillips-state\').textContent);',
    'const state = JSON.parse(document.getElementById(\'dphillips-state\').textContent);'
    . 'const snapshots = ' . encodePublic($examples) . ';const sheets = ' . encodePublic($styles) . ';', $html);

preg_match_all('~<script>(.*?)</script>~s', $html, $scripts);
if (count($scripts[1]) !== 2 || !str_contains($html, 'const snapshots = ')
    || preg_match('~fetch\s*\(|/var/www/|/home/|\.ddev\.site|sourceMappingURL|\.agents/|localhost:|127\.0\.0\.1~i', $html)) {
    throw new RuntimeException('Unexpected runtime code or private reference');
}
$hashes = implode(' ', array_map($hash, $scripts[1]));
$csp = "default-src 'none'; script-src $hashes; style-src 'unsafe-inline'; frame-src 'self'; img-src data:; connect-src 'none'; base-uri 'none'; form-action 'none'";
$html = str_replace('<head>', '<head><meta http-equiv="Content-Security-Policy" content="' . $csp . '">', $html);
mkdir($destination, 0700);
file_put_contents($destination . '/workbench.html', $html);
copy($stage . '/studio.html', $destination . '/index.html');
touch($destination . '/.nojekyll');
echo "100 components, $total snapshots.\n";
