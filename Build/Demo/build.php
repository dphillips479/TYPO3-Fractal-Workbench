<?php

declare(strict_types=1);

use Typo3Fractal\Renderer\StandaloneFluidRenderer;

require dirname(__DIR__, 2) . '/standalone/vendor/autoload.php';

$renderer = StandaloneFluidRenderer::forComponentsRoot(__DIR__ . '/Components');
$studio = $renderer->renderByIdentifier('studio');
$css = file_get_contents(__DIR__ . '/style.css');
$js = file_get_contents(__DIR__ . '/studio.js');
if (defined('KLANGWERK_STUDIO')) {
    require_once __DIR__ . '/Workbench/presentation.php';
    $studio = studioIntroduction($studio);
    $css .= '
.intro p { max-width: 62ch } .intro .guide { flex-shrink: 0 }';
    $studio = str_replace(
        ['review/index.html#', 'Fractal Styleguide', 'mit Varianten, Gestaltungsregeln und Fluid-Code'],
        ['/?component=klangwerk.', 'Fractal Workbench', 'mit Szenarien, HTML und Styles'],
        $studio,
    );
    $examples = [];
    foreach (require __DIR__ . '/catalogue.php' as $type => $entry) {
        if (in_array($type, ['sequencer', 'preset', 'synth'], true)) {
            foreach ($entry[5] as $id => [$args]) {
                $examples["$type.$id"] = compact('type', 'args');
            }
        }
    }
    $audition = 'const examples = ' . json_encode($examples, JSON_THROW_ON_ERROR | JSON_HEX_TAG)
        . ";\n" . file_get_contents(__DIR__ . '/Workbench/audition.js');
    $js = strtr($js, [
        'a[href^="review/"]' => 'a[href^="/?component=klangwerk."]',
        'volume.oninput();' => 'volume.oninput();' . "\n" . $audition,
    ]);
}
if (defined('KLANGWERK_PAGES')) {
    $studio = str_replace(['/?component=', 'Private Vorschau'], ['workbench.html?component=', 'Interaktive Demo'], $studio);
    $studio = preg_replace('~<span class="private">.*?</span>~s', '<a class="private" href="https://github.com/dphillips479/TYPO3-Fractal-Workbench">Quellcode auf GitHub ↗</a>', $studio);
    $js = str_replace('/?component=', 'workbench.html?component=', $js);
}
if (!$css || !$js || !trim($studio)) {
    throw new RuntimeException('Incomplete demo.');
}
$hash = static fn(string $text): string => "'sha256-" . base64_encode(hash('sha256', $text, true)) . "'";
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src <?= $hash($js) ?>; style-src <?= $hash($css) ?>; base-uri 'none'; form-action 'none'">
<title>Klangwerk · TYPO3 Fractal</title>
<style><?= $css ?></style>
</head>
<body>
<?= $studio ?>
<script><?= $js ?></script>
</body>
</html>
