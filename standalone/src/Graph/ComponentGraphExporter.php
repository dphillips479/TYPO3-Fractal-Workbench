<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use JsonException;

final class ComponentGraphExporter
{
    /** @throws JsonException */
    public function json(ComponentGraph $graph, bool $pretty = true): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return json_encode($graph->toArray(), $flags) . "\n";
    }
}
