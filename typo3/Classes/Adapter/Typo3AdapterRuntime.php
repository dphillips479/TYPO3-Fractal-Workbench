<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Adapter;

use DPhillips\Typo3Fractal\Configuration\Typo3FractalConfigurationResolver;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Registry\AdapterSelection;

final readonly class Typo3AdapterRuntime implements Typo3AdapterRuntimeInterface
{
    public const SETTING_PREFIX = 'typo3Fractal.adapters.';

    public function __construct(private Typo3FractalConfigurationResolver $configurationResolver) {}

    public function context(?ServerRequestInterface $request = null): AdapterContext
    {
        $request = $this->request($request);
        $site = $request?->getAttribute('site');
        $language = $request?->getAttribute('language');
        $capabilities = ['fluid.core', 'runtime.typo3'];
        if ($request !== null) {
            $capabilities[] = 'typo3.request';
        }
        if ($site instanceof Site) {
            $capabilities[] = 'typo3.site';
        }

        return new AdapterContext(
            'typo3',
            new CapabilitySet($capabilities),
            $site instanceof Site ? $site->getIdentifier() : null,
            $language instanceof SiteLanguage ? (string)$language->getLanguageId() : null,
        );
    }

    public function selection(?ServerRequestInterface $request = null): AdapterSelection
    {
        $request = $this->request($request);
        if (!$request instanceof ServerRequestInterface) {
            return AdapterSelection::none();
        }

        try {
            $selection = $this->configurationResolver->resolve($request)->effective->adapterSelection;

            // Keep the TYPO3 runtime boundary explicit: even configuration
            // produced by the shared resolver is reconstituted as trusted
            // bootstrap input before it reaches the registry compiler.
            return AdapterSelection::fromBootstrapConfiguration($selection->toArray());
        } catch (\Throwable $exception) {
            throw new DiagnosticException([new Diagnostic(
                'adapter.settings-invalid',
                DiagnosticSeverity::ERROR,
                'adapter',
                'TYPO3 adapter selection settings are invalid.',
                remediation: 'Select registered adapters by stable ID in trusted Site Settings.',
            )], $exception);
        }
    }

    private function request(?ServerRequestInterface $request): ?ServerRequestInterface
    {
        return $request;
    }
}
