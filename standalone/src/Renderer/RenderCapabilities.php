<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

/**
 * @phpstan-type RenderCapabilityMap array{
 *     coreFluidRendering: bool,
 *     componentComposition: bool,
 *     customNamespaces: bool,
 *     typo3RequestContext: bool,
 *     typo3ViewHelpers: bool,
 *     templatePartialLayoutPaths: bool,
 *     assetCollection: bool,
 *     interactiveScripts: bool,
 *     structuredSlots: bool,
 *     canRenderForExport: bool,
 *     exportIsSelfContained: bool,
 *     supportsExportEndpoint: bool,
 *     staticExport: bool
 * }
 */
final readonly class RenderCapabilities implements JsonSerializable
{
    public const CORE_FLUID_RENDERING = 'coreFluidRendering';
    public const COMPONENT_COMPOSITION = 'componentComposition';
    public const CUSTOM_NAMESPACES = 'customNamespaces';
    public const TYPO3_REQUEST_CONTEXT = 'typo3RequestContext';
    public const TYPO3_VIEW_HELPERS = 'typo3ViewHelpers';
    public const TEMPLATE_PARTIAL_LAYOUT_PATHS = 'templatePartialLayoutPaths';
    public const ASSET_COLLECTION = 'assetCollection';
    public const INTERACTIVE_SCRIPTS = 'interactiveScripts';
    public const STRUCTURED_SLOTS = 'structuredSlots';
    public const CAN_RENDER_FOR_EXPORT = 'canRenderForExport';
    public const EXPORT_IS_SELF_CONTAINED = 'exportIsSelfContained';
    public const SUPPORTS_EXPORT_ENDPOINT = 'supportsExportEndpoint';
    /** @deprecated Adapter API v1 compatibility only; use the three precise export capabilities. */
    public const STATIC_EXPORT = 'staticExport';

    public bool $canRenderForExport;
    public bool $exportIsSelfContained;
    public bool $supportsExportEndpoint;
    public bool $usesLegacyStaticExport;

    public function __construct(
        public bool $coreFluidRendering,
        public bool $componentComposition,
        public bool $customNamespaces,
        public bool $typo3RequestContext,
        public bool $typo3ViewHelpers,
        public bool $templatePartialLayoutPaths,
        public bool $assetCollection,
        public bool $interactiveScripts,
        public bool $structuredSlots,
        public bool $staticExport,
        ?bool $canRenderForExport = null,
        ?bool $exportIsSelfContained = null,
        ?bool $supportsExportEndpoint = null,
    ) {
        $this->usesLegacyStaticExport = $canRenderForExport === null
            || $exportIsSelfContained === null
            || $supportsExportEndpoint === null;
        $this->canRenderForExport = $canRenderForExport ?? $staticExport;
        $this->exportIsSelfContained = $exportIsSelfContained ?? $staticExport;
        $this->supportsExportEndpoint = $supportsExportEndpoint ?? $staticExport;
    }

    public static function standalone(): self
    {
        return new self(
            coreFluidRendering: true,
            componentComposition: true,
            customNamespaces: false,
            typo3RequestContext: false,
            typo3ViewHelpers: false,
            templatePartialLayoutPaths: false,
            assetCollection: false,
            interactiveScripts: false,
            structuredSlots: true,
            staticExport: true,
            canRenderForExport: true,
            exportIsSelfContained: true,
            supportsExportEndpoint: true,
        );
    }

    /**
     * @return RenderCapabilityMap
     */
    public function toArray(): array
    {
        return [
            self::CORE_FLUID_RENDERING => $this->coreFluidRendering,
            self::COMPONENT_COMPOSITION => $this->componentComposition,
            self::CUSTOM_NAMESPACES => $this->customNamespaces,
            self::TYPO3_REQUEST_CONTEXT => $this->typo3RequestContext,
            self::TYPO3_VIEW_HELPERS => $this->typo3ViewHelpers,
            self::TEMPLATE_PARTIAL_LAYOUT_PATHS => $this->templatePartialLayoutPaths,
            self::ASSET_COLLECTION => $this->assetCollection,
            self::INTERACTIVE_SCRIPTS => $this->interactiveScripts,
            self::STRUCTURED_SLOTS => $this->structuredSlots,
            self::CAN_RENDER_FOR_EXPORT => $this->canRenderForExport,
            self::EXPORT_IS_SELF_CONTAINED => $this->exportIsSelfContained,
            self::SUPPORTS_EXPORT_ENDPOINT => $this->supportsExportEndpoint,
            self::STATIC_EXPORT => $this->staticExport,
        ];
    }

    /** @return array<string, bool> */
    public function canonical(): array
    {
        $capabilities = $this->toArray();
        unset($capabilities[self::STATIC_EXPORT]);

        return $capabilities;
    }

    /**
     * @return list<string>
     */
    public function supported(): array
    {
        return array_keys(array_filter($this->canonical()));
    }

    /**
     * @return list<string>
     */
    public function unsupported(): array
    {
        return array_keys(array_filter($this->canonical(), static fn (bool $supported): bool => !$supported));
    }

    /** @return list<Diagnostic> */
    public function migrationDiagnostics(): array
    {
        if (!$this->usesLegacyStaticExport) {
            return [];
        }

        return [new Diagnostic(
            code: 'capability.static_export_deprecated',
            severity: DiagnosticSeverity::WARNING,
            scope: 'renderer',
            message: 'A version-1 renderer reports only the deprecated staticExport capability.',
            detail: 'The legacy value was mapped to all three precise export capabilities.',
            remediation: 'Declare canRenderForExport, exportIsSelfContained, and supportsExportEndpoint explicitly.',
        )];
    }

    /**
     * @return RenderCapabilityMap
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
