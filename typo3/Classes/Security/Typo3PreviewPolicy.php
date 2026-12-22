<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Security;

use Psr\Http\Message\ServerRequestInterface;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetDescriptor;
use Typo3Fractal\Configuration\PreviewSecurityConfiguration;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Preview\Document\InteractivePreviewDocumentStrategy;
use Typo3Fractal\Preview\Document\PreviewDocumentStrategyInterface;
use Typo3Fractal\Preview\Document\StaticPreviewDocumentStrategy;

/** Trusted, request-scoped TYPO3 bridge to the neutral preview policy. */
final readonly class Typo3PreviewPolicy
{
    public const ASSET_COLLECTOR = 'typo3.asset-collector';

    /**
     * @param list<string> $allowedAssetProviders
     * @param list<string> $allowedOrigins
     */
    private function __construct(
        public bool $interactive,
        public string $parentOrigin,
        public array $allowedAssetProviders,
        public array $allowedOrigins,
        public PreviewDocumentStrategyInterface $strategy,
    ) {}

    public static function fromRequest(
        ServerRequestInterface $request,
        ResolvedFractalConfiguration $configuration,
    ): self {
        $effective = $configuration->effective;
        $origin = self::requestOrigin($request);
        if ($effective->previewMode === PreviewSecurityConfiguration::STATIC) {
            return new self(
                false,
                $origin,
                [],
                [],
                new StaticPreviewDocumentStrategy(PreviewSecurityConfiguration::disabled(
                    self::isSafePolicyOrigin($origin) ? $origin : null,
                )),
            );
        }
        if (!$effective->previewInteractiveEnabled) {
            throw self::failure(
                'preview.interactive-disabled',
                'Interactive TYPO3 preview is disabled.',
                'Enable the explicit interactive gate and retain the required allowlists, or select static mode.',
            );
        }
        if ($effective->previewProfile === null
            || !in_array($effective->previewProfile, $effective->previewAllowedProfiles, true)
        ) {
            throw self::failure(
                'preview.profile-not-allowed',
                'The selected interactive preview profile is not allowlisted.',
                'Select a profile that is explicitly listed in the Site or Extension security settings.',
            );
        }
        if ($effective->previewAllowedAssetProviders === []) {
            throw self::failure(
                'preview.asset-provider-allowlist-empty',
                'Interactive preview has no allowed asset providers.',
                'Allow only the trusted provider IDs needed by this preview profile.',
            );
        }
        if (!in_array($origin, $effective->previewAllowedOrigins, true)) {
            throw self::failure(
                'preview.parent-origin-not-allowed',
                'The exact TYPO3 workbench origin is not allowlisted for interactive preview.',
                'Add the current exact HTTPS origin to the trusted Site or Extension allowlist.',
            );
        }
        if ($effective->previewAssetOrigin !== null && !in_array($effective->previewAssetOrigin, $effective->previewAllowedOrigins, true)) {
            throw self::failure(
                'preview.asset-origin-not-allowed',
                'The interactive asset host is not allowlisted.',
                'Add the configured exact asset origin to the trusted Site or Extension origin allowlist.',
            );
        }
        $security = PreviewSecurityConfiguration::fromArray([
            'mode' => PreviewSecurityConfiguration::INTERACTIVE,
            'development' => true,
            'parentOrigin' => $origin,
            'interactiveOrigin' => $effective->previewAssetOrigin,
        ]);

        $strategy = new InteractivePreviewDocumentStrategy($security);
        $documentPolicy = $strategy->policy(new PreviewAssetCollection([]));
        if (!in_array($documentPolicy->previewOrigin, $effective->previewAllowedOrigins, true)) {
            throw self::failure(
                'preview.asset-origin-not-allowed',
                'The resolved interactive asset host is not allowlisted.',
                'Add the exact separate asset origin to the trusted Site or Extension origin allowlist.',
            );
        }

        return new self(
            true,
            $origin,
            $effective->previewAllowedAssetProviders,
            $effective->previewAllowedOrigins,
            $strategy,
        );
    }

    public function allowsProvider(string $providerId): bool
    {
        return !$this->interactive || in_array($providerId, $this->allowedAssetProviders, true);
    }

    public function allowsAssetCollector(): bool
    {
        return $this->allowsProvider(self::ASSET_COLLECTOR);
    }

    public function authorizeAssetCollector(PreviewAssetCollection $assets): PreviewAssetCollection
    {
        if ($this->interactive && $assets->assets !== [] && !$this->allowsAssetCollector()) {
            throw self::failure(
                'preview.asset-collector-not-allowed',
                'A component registered native TYPO3 assets outside the interactive provider allowlist.',
                'Allow typo3.asset-collector for the selected profile or remove the component assets.',
            );
        }

        return $this->authorizeAssets($assets);
    }

    public function authorizeAssets(PreviewAssetCollection $assets): PreviewAssetCollection
    {
        if (!$this->interactive) {
            return $assets;
        }
        return $assets->transform(function (PreviewAssetCollection $selected): PreviewAssetCollection {
            $authorized = [];
            foreach ($selected->assets as $asset) {
                $origin = $asset->uri === null ? null : self::assetOrigin($asset->uri, $this->parentOrigin);
                if ($origin !== null && !in_array($origin, $this->allowedOrigins, true)) {
                    throw self::failure(
                        'preview.asset-origin-not-allowed',
                        'A declared interactive preview asset uses a foreign origin.',
                        'Allow the exact trusted origin or remove the asset from the selected provider.',
                    );
                }
                if ($asset->crossOrigin === 'use-credentials') {
                    throw self::failure(
                        'preview.asset-credentials-forbidden',
                        'Interactive preview assets cannot request credentials.',
                        'Use anonymous CORS and a public development asset endpoint.',
                    );
                }
                $authorized[] = self::credentialFree($asset);
            }

            return PreviewAssetCollection::fromCandidates($authorized);
        });
    }

    private static function credentialFree(PreviewAssetDescriptor $asset): PreviewAssetDescriptor
    {
        if ($asset->uri === null || $asset->crossOrigin === 'anonymous') {
            return $asset;
        }

        return new PreviewAssetDescriptor(
            id: $asset->id,
            type: $asset->type,
            uri: $asset->uri,
            integrity: $asset->integrity,
            attributes: $asset->attributes,
            media: $asset->media,
            mimeType: $asset->mimeType,
            crossOrigin: 'anonymous',
            dependencies: $asset->dependencies,
            order: $asset->order,
            inlineContent: $asset->inlineContent,
            provenance: $asset->provenance,
            localSource: $asset->localSource,
            inject: $asset->inject,
        );
    }

    private static function requestOrigin(ServerRequestInterface $request): string
    {
        $uri = $request->getUri();
        $scheme = strtolower($uri->getScheme());
        $host = strtolower($uri->getHost());
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw self::failure(
                'preview.parent-origin-invalid',
                'The TYPO3 request does not expose a safe HTTP(S) origin.',
                'Use a correctly normalized HTTPS backend request.',
            );
        }
        $port = $uri->getPort();

        return $scheme . '://' . $host . ($port !== null ? ':' . $port : '');
    }

    private static function assetOrigin(string $uri, string $parentOrigin): string
    {
        if (!preg_match('~^[a-z][a-z0-9+.-]*:~i', $uri)) {
            return $parentOrigin;
        }
        $parts = parse_url($uri);
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || !isset($parts['host'])) {
            throw self::failure(
                'preview.asset-origin-invalid',
                'An interactive preview asset origin is invalid.',
                'Use a relative URI or an exact allowlisted HTTPS origin.',
            );
        }

        return 'https://' . strtolower((string)$parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private static function isSafePolicyOrigin(string $origin): bool
    {
        $parts = parse_url($origin);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        return strtolower((string)$parts['scheme']) === 'https'
            || in_array(strtolower((string)$parts['host']), ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }

    private static function failure(string $code, string $message, string $remediation): DiagnosticException
    {
        return new DiagnosticException([new Diagnostic(
            $code,
            DiagnosticSeverity::ERROR,
            'preview-security',
            $message,
            remediation: $remediation,
        )]);
    }
}
