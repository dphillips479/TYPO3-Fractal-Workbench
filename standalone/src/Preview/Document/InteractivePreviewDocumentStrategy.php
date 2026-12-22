<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Document;

use InvalidArgumentException;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Configuration\PreviewSecurityConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final readonly class InteractivePreviewDocumentStrategy implements PreviewDocumentStrategyInterface
{
    public function __construct(private PreviewSecurityConfiguration $configuration)
    {
        if (!$configuration->isInteractive()) {
            throw new InvalidArgumentException('Interactive preview strategy requires explicit interactive configuration.');
        }
    }

    public function policy(PreviewAssetCollection $assets): PreviewDocumentPolicy
    {
        $assetOrigin = $this->configuration->isolatedAssetOrigin();
        if ($assetOrigin === null) {
            throw new DiagnosticException([new Diagnostic(
                'preview.asset-origin-required', DiagnosticSeverity::ERROR, 'preview-security',
                'Interactive resources require a separate cookie-free asset host.',
                remediation: 'Configure interactiveOrigin with a different hostname and public CORS assets, or select static mode.',
            )]);
        }
        $directives = PreviewAssetDirectiveSet::fromCollection(
            $assets,
            $assetOrigin ?? $this->configuration->assetBaseOrigin(),
            $this->configuration->parentOrigin,
        );

        return new PreviewDocumentPolicy(
            mode: PreviewSecurityConfiguration::INTERACTIVE,
            originMode: $assetOrigin !== null && $this->configuration->interactiveOrigin === null ? 'loopback-assets' : $this->configuration->originMode(),
            parentOrigin: $this->configuration->parentOrigin,
            previewOrigin: $assetOrigin,
            sandboxTokens: ['allow-scripts'],
            assetIds: $directives->assetIds,
            executableAssetIds: $directives->scriptAssetIds,
            styleSources: $directives->styleSources,
            scriptSources: $directives->scriptSources,
            fontSources: $directives->fontSources,
            imageSources: $directives->imageSources,
            mediaSources: $directives->mediaSources,
            messages: new PreviewMessagePolicy(true),
        );
    }
}
