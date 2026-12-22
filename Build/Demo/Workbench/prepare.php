<?php

declare(strict_types=1);

use Typo3Fractal\Preview\ComponentPreviewFactory;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
umask(0077);
$directory = $argv[1] ?? '';
if (!$directory || file_exists($directory) || !mkdir($directory, 0700)) {
    throw new RuntimeException('Provide a fresh private build directory.');
}
define('KLANGWERK_STUDIO', true);
ob_start();
require dirname(__DIR__) . '/build.php';
file_put_contents($directory . '/studio.html', ob_get_clean());

$root = $directory . '/Components';
mkdir($root . '/Klangwerk', 0700, true);
$names = ['saegezahn' => 'Sägezahn', 'leer' => 'Leeres Raster', 'langtext' => 'Langer Text'];
$variants = ['sequencer' => 'akkorde', 'preset' => 'nachtzug', 'synth' => 'dreieck'];
$styles = file_get_contents(dirname(__DIR__) . "/style.css") . file_get_contents(__DIR__ . '/component.css');
// Expose the actual studio properties in Fractal's native CSS variables tab.
$styles = preg_replace('/--([a-z][a-z-]*)/', '--t3f-klangwerk-$1', $styles);
foreach (require dirname(__DIR__) . '/catalogue.php' as $id => $entry) {
    [$title, $intro, $parameters, $usage, $keys, $scenarios] = $entry;
    $name = ucfirst($id);
    $source = file_get_contents(dirname(__DIR__) . "/Components/$name.fluid.html");
    if ($id === 'studio') {
        $source = studioIntroduction($source);
    }
    $source = str_replace(
        ['<fr:', 'review/index.html#', 'Fractal Styleguide'],
        ['<fr:klangwerk.', '/?component=klangwerk.', 'Fractal Workbench'],
        $source,
    );
    $source = preg_replace('~<noscript>.*?</noscript>~', '', $source);
    $source = preg_replace('~<p id="hint">[^<]+</p>~', '<p id="hint">Im Studio spielbar mit Pfeiltasten und Leertaste.</p>', $source);
    // Keep argument declarations before the first output. Nested studio components inherit its CSS.
    preg_match('/^(?:<f:argument [^\n]+\n)*/', $source, $matches);
    $declarations = $matches[0];
    $body = substr($source, strlen($declarations));
    if ($id === 'studio') {
        $body = preg_replace('/<fr:klangwerk\.([a-z]+)/', '<fr:klangwerk.$1 embedded="{true}"', $body);
    }
    $template = $declarations . '<f:argument name="embedded" type="boolean" optional="{true}" default="{false}" />' . "\n"
        . '<f:if condition="!{embedded}"><style>' . $styles . '</style></f:if>' . "\n" . $body;
    $docs = "# $title\n\n$intro\n\n**Im Studio spielbar.** In der Workbench zeigt das Szenario die statische Vorschau.\n\n$usage\n\n$keys\n\n";
    if ($parameters) {
        $docs .= "## Parameter\n\n";
        foreach ($parameters as $key => $description) {
            $docs .= "- `$key` · $description\n";
        }
    }
    $docs .= "\n## Szenarien\n\n";
    $items = [];
    foreach ($scenarios as $scenario => [$arguments, $hint]) {
        if ($id === 'sequencer' && $arguments === []) {
            $arguments = ['active' => []];
        }
        $label = $names[$scenario] ?? ucfirst($scenario);
        $items[$scenario] = ['id' => $scenario, 'label' => $label, 'arguments' => (object)$arguments, 'slots' => (object)[]];
        $docs .= "- **$label** · $hint\n";
    }
    $docs .= "\n## Gestaltung\n\nAktiv #FF6B39 · Papier #F6F5F0 · Text #20211F · Kurve #D7FC8D. "
        . "Titel und Bedienelemente in Helvetica oder Arial, Noten und Tempo in Monospace.\n\n"
        . "## Fluid\n\n```html\n<fr:klangwerk.$id />\n```\n";
    // Named variants also work when rendered directly without the scenario selector.
    $files = ['' => [$template, array_values($items)]];
    if (isset($variants[$id])) {
        $variant = $variants[$id];
        $call = '<fr:klangwerk.' . $id;
        foreach ($scenarios[$variant][0] as $key => $value) {
            $literal = is_array($value)
                ? preg_replace('/"([A-Z0-9]+)":/', '$1: ', json_encode($value, JSON_THROW_ON_ERROR))
                : htmlspecialchars((string)$value, ENT_QUOTES);
            $call .= " $key=\"$literal\"";
        }
        $files['--' . ucfirst($variant)] = [$call . ' />', [['id' => $variant, 'label' => ucfirst($variant), 'arguments' => (object)[], 'slots' => (object)[]]]];
    }
    foreach ($files as $suffix => [$fluid, $states]) {
        $path = "$root/Klangwerk/$name$suffix";
        $document = ['schemaVersion' => 1, 'component' => 'klangwerk.' . $id . strtolower($suffix), 'scenarios' => $states];
        file_put_contents($path . '.fluid.html', $fluid);
        file_put_contents($path . '.scenarios.json', json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        file_put_contents($path . '.md', $suffix === '' ? $docs : "# $title · " . ucfirst($variant) . "\n\n" . $scenarios[$variant][1] . "\n\n```html\n$fluid\n```\n");
    }
}
$renderer = (new ComponentPreviewFactory())->forComponentsRoot(realpath($root));
foreach ($renderer->components() as $component) {
    echo $component->identifier, "\n";
}
