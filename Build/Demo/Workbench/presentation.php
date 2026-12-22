<?php

declare(strict_types=1);

function studioIntroduction(string $markup): string
{
    return str_replace(
        [
            'Baue deinen eigenen Loop aus fünf Tönen und acht Schritten.',
            '<a class="guide" href="#doku">So funktioniert Fractal <span aria-hidden="true">↓</span></a>',
            'Im <a href="review/index.html#studio">Fractal Styleguide</a>',
        ],
        [
            'Baue deinen Loop aus fünf Tönen. Im Fractal-Styleguide vergleichst du Klangkarten, HTML und CSS in verschiedenen Breiten.',
            '<a class="guide" href="review/index.html#preset">Klangkarten im Styleguide <span aria-hidden="true">↗</span></a>',
            'In der <a href="review/index.html#studio">Fractal Workbench</a>',
        ],
        $markup,
    );
}

// Keep the QA component links, category filter and hierarchy on both surfaces.
function decorateWorkbench(string $html): string
{
    // The four visible labels already identify the filter. Keep the native values.
    $html = preg_replace(
        '~(<select id="(?:library|category|lifecycle|tag)Filter"><option value="(?:workspace|all)">)[^<]*(</option>)~',
        '${1}Alle${2}',
        $html,
    );
    return strtr($html, [
        "button.className = 'component-button';" =>
            "button.className = 'component-button'; button.dataset.qaComponent = component.identifier;",
        'component.structure.key === activeCategoryFilter;' =>
            "component.structure.key === activeCategoryFilter || (activeCategoryFilter === 'basis' && component.structure.key !== 'klangwerk');",
        '</head>' => '<style>' . file_get_contents(__DIR__ . '/workbench.css') . '</style></head>',
        '<div class="component-search-wrap">' => file_get_contents(__DIR__ . '/entry.html') . '<div class="component-search-wrap">',
        '</body>' => '<script>' . file_get_contents(__DIR__ . '/workbench.js')
            . file_get_contents(__DIR__ . '/navigation.js') . '</script></body>',
    ]);
}
