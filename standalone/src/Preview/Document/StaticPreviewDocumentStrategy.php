<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Document;

use InvalidArgumentException;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Configuration\PreviewSecurityConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final readonly class StaticPreviewDocumentStrategy implements PreviewDocumentStrategyInterface
{
    private PreviewSecurityConfiguration $configuration;

    public function __construct(?PreviewSecurityConfiguration $configuration = null)
    {
        $configuration ??= PreviewSecurityConfiguration::disabled();
        if ($configuration->isInteractive()) {
            throw new InvalidArgumentException('Static preview strategy requires static configuration.');
        }
        $this->configuration = $configuration;
    }

    public function policy(PreviewAssetCollection $assets): PreviewDocumentPolicy
    {
        $directives = PreviewAssetDirectiveSet::fromCollection($assets, $this->configuration->parentOrigin);
        $diagnostics = $directives->scriptAssetIds === [] ? [] : [new Diagnostic(
            'preview.scripts-disabled-static',
            DiagnosticSeverity::WARNING,
            'preview-security',
            'Declared component scripts are disabled in static preview mode.',
            remediation: 'Keep static mode or explicitly configure development-only interactive preview.',
        )];

        return new PreviewDocumentPolicy(
            mode: PreviewSecurityConfiguration::STATIC,
            originMode: 'static',
            parentOrigin: $this->configuration->parentOrigin,
            previewOrigin: $this->configuration->parentOrigin,
            sandboxTokens: ['allow-same-origin'],
            assetIds: $directives->assetIds,
            executableAssetIds: [],
            styleSources: $directives->styleSources,
            scriptSources: [],
            fontSources: $directives->fontSources,
            imageSources: $directives->imageSources,
            mediaSources: $directives->mediaSources,
            messages: new PreviewMessagePolicy(false),
            diagnostics: $diagnostics,
        );
    }
}
