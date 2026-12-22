<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Runtime;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\AuditRequest;
use Typo3Fractal\Adapter\Provider\AuditResult;
use Typo3Fractal\Adapter\Provider\ExportContribution;
use Typo3Fractal\Adapter\Provider\ExportContributionProviderInterface;
use Typo3Fractal\Adapter\Provider\ExportRequest;
use Typo3Fractal\Adapter\Provider\InspectorControlProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewContextProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewContextRequest;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderInterface;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Adapter\Provider\ScenarioAuditAdapterInterface;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Control\ControlMetadataDocument;
use Typo3Fractal\Control\ControlProviderMatcher;
use Typo3Fractal\Control\ControlRegistry;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Preview\Authoring\InspectorControlCatalog;
use Typo3Fractal\Registry\CompiledAdapterRegistry;
use Typo3Fractal\Renderer\PreviewRenderRequest;
use Typo3Fractal\Value\PreviewRequestNormalizer;
use Typo3Fractal\Value\ScenarioValueNormalizer;
use Typo3Fractal\Value\ValueProviderRegistry;

/**
 * Request-local execution assembly for specialist providers selected by the
 * trusted compiled registry. Merely compiling a provider never executes it.
 */
final readonly class CompiledAdapterRuntime
{
    /** @var list<PreviewContextProviderInterface> */
    private array $contextProviders;

    /** @var list<ScenarioAuditAdapterInterface> */
    private array $auditAdapters;

    /** @var list<ExportContributionProviderInterface> */
    private array $exportProviders;

    private InspectorControlCatalog $inspectorControls;
    private PreviewRequestNormalizer $previewNormalizer;

    /**
     * @param list<PreviewContextProviderInterface> $contextProviders
     * @param list<ScenarioAuditAdapterInterface> $auditAdapters
     * @param list<ExportContributionProviderInterface> $exportProviders
     * @param array<string, ControlMetadataDocument> $controlMetadata
     */
    private function __construct(
        private AdapterContext $context,
        array $contextProviders,
        array $auditAdapters,
        array $exportProviders,
        array $controlMetadata,
        ControlRegistry $controls,
        ValueProviderRegistry $values,
    ) {
        $this->contextProviders = $contextProviders;
        $this->auditAdapters = $auditAdapters;
        $this->exportProviders = $exportProviders;
        $this->inspectorControls = new InspectorControlCatalog($controlMetadata, $controls, $values, $context);
        $this->previewNormalizer = new PreviewRequestNormalizer(
            $controlMetadata,
            $controls,
            $values,
            $context,
            new ScenarioValueNormalizer(),
        );
    }

    /**
     * @param array<string, ControlMetadataDocument> $controlMetadata
     * @param array<string, ControlProviderMatcher> $controlMatchers
     */
    public static function fromCompiledRegistry(
        CompiledAdapterRegistry $registry,
        AdapterContext $context,
        array $controlMetadata = [],
        array $controlMatchers = [],
    ): self {
        self::assertContextMatchesRegistry($registry, $context);
        $context = new AdapterContext(
            $context->runtime,
            $registry->capabilities,
            $context->siteIdentifier,
            $context->language,
        );
        $contextProviders = [];
        $auditAdapters = [];
        $exportProviders = [];
        foreach ($registry->registrations as $registration) {
            self::assertExecutableRegistration($registration);
            match ($registration->descriptor->kind) {
                ProviderKind::CONTEXT => $contextProviders[] = $registration->adapter,
                ProviderKind::AUDIT => $auditAdapters[] = $registration->adapter,
                ProviderKind::EXPORT => $exportProviders[] = $registration->adapter,
                default => null,
            };
        }

        $normalizer = new ScenarioValueNormalizer();
        $values = ValueProviderRegistry::fromCompiledRegistry($registry, $normalizer);
        $controls = ControlRegistry::fromCompiledRegistry($registry, $context, $controlMatchers, $values);

        return new self(
            $context,
            $contextProviders,
            $auditAdapters,
            $exportProviders,
            $controlMetadata,
            $controls,
            $values,
        );
    }

    public function inspectorControls(): InspectorControlCatalog
    {
        return $this->inspectorControls;
    }

    public function context(): AdapterContext
    {
        return $this->context;
    }

    /** @param array<string, ComponentDefinition> $componentsByIdentifier */
    public function preparePreviewRequest(
        PreviewRenderRequest $request,
        array $componentsByIdentifier,
    ): PreviewRenderRequest {
        $request = $this->previewNormalizer->normalize($request, $componentsByIdentifier);
        $arguments = $request->arguments;
        foreach ($this->contextProviders as $provider) {
            $id = $provider->adapterDescriptor()->id;
            try {
                $contribution = $provider->provide(new PreviewContextRequest($this->context, $request));
                if ($contribution->providerId !== $id) {
                    throw new InvalidArgumentException('A context contribution returned mismatched provider identity.');
                }
                if ($contribution->nativeContext !== null) {
                    $this->fail(
                        'adapter.context_native_unsupported',
                        sprintf('Context provider "%s" returned native context that this render contract cannot consume.', $id),
                        'Return serializable context values or use a native render surface that consumes the provider contribution explicitly.',
                        $id,
                    );
                }
                foreach ($contribution->values as $name => $value) {
                    if (array_key_exists($name, $arguments)) {
                        $this->fail(
                            'adapter.context_conflict',
                            sprintf('Context provider "%s" conflicts on render value "%s".', $id, $name),
                            'Use unique contribution keys or remove the conflicting preview argument.',
                            $id,
                        );
                    }
                    $arguments[$name] = $value;
                }
                $request = new PreviewRenderRequest(
                    $request->componentIdentifier,
                    $arguments,
                    $request->slots,
                    $request->componentContexts,
                    $request->instrumentComponentScopes,
                    $request->instanceOverrides,
                    $request->instanceScope,
                );
            } catch (DiagnosticException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $this->fail(
                    'adapter.context_failed',
                    sprintf('Context provider "%s" failed.', $id),
                    'Correct or disable the selected context provider.',
                    $id,
                    $exception,
                );
            }
        }
        ksort($arguments, SORT_STRING);

        return new PreviewRenderRequest(
            $request->componentIdentifier,
            $arguments,
            $request->slots,
            $request->componentContexts,
            $request->instrumentComponentScopes,
            $request->instanceOverrides,
            $request->instanceScope,
        );
    }

    /**
     * Explicit audit surface. Preview preparation and inspector discovery never
     * invoke audit adapters.
     *
     * @return list<AuditResult>
     */
    public function audit(AuditRequest $request): array
    {
        $this->assertRequestContext($request->context);
        $results = [];
        foreach ($this->auditAdapters as $adapter) {
            $id = $adapter->adapterDescriptor()->id;
            try {
                $descriptor = $adapter->descriptor();
                if ($descriptor->id !== $id) {
                    throw new InvalidArgumentException('An audit descriptor returned mismatched provider identity.');
                }
                if (!$descriptor->requirements->isSatisfiedBy($this->context->capabilities)) {
                    $results[] = new AuditResult('unavailable', [new Diagnostic(
                        'audit.capability_missing',
                        DiagnosticSeverity::WARNING,
                        'audit',
                        'The selected audit adapter is unavailable in this runtime.',
                        remediation: 'Enable its declared capabilities or disable the optional adapter.',
                        adapterId: $id,
                    )]);
                    continue;
                }
                $results[] = $adapter->audit($request);
            } catch (Throwable $exception) {
                $this->fail(
                    'audit.adapter_failed',
                    sprintf('Audit adapter "%s" failed.', $id),
                    'Correct or disable the selected audit adapter and rerun the explicit audit.',
                    $id,
                    $exception,
                );
            }
        }

        return $results;
    }

    /** @return list<ExportContribution> */
    public function exportContributions(ExportRequest $request): array
    {
        $this->assertRequestContext($request->context);
        $contributions = [];
        foreach ($this->exportProviders as $provider) {
            $id = $provider->adapterDescriptor()->id;
            try {
                $contributions[] = $provider->contribute($request);
            } catch (Throwable $exception) {
                $this->fail(
                    'export.provider_failed',
                    sprintf('Export provider "%s" failed.', $id),
                    'Correct or disable the selected export provider before exporting again.',
                    $id,
                    $exception,
                );
            }
        }

        return $contributions;
    }

    private static function assertExecutableRegistration(AdapterRegistration $registration): void
    {
        $kind = $registration->descriptor->kind;
        $expected = match ($kind) {
            ProviderKind::CONTEXT => PreviewContextProviderInterface::class,
            ProviderKind::VALUE => PreviewValueProviderInterface::class,
            ProviderKind::CONTROL => InspectorControlProviderInterface::class,
            ProviderKind::AUDIT => ScenarioAuditAdapterInterface::class,
            ProviderKind::EXPORT => ExportContributionProviderInterface::class,
            ProviderKind::LIBRARY, ProviderKind::ASSET => null,
            default => false,
        };
        if ($expected === null) {
            return;
        }
        if ($expected === false || !$registration->adapter instanceof $expected) {
            self::staticFail(
                'adapter.runtime_kind_unsupported',
                sprintf('Active adapter "%s" cannot execute provider kind "%s".', $registration->descriptor->id, $kind),
                'Register the documented provider interface for this kind or remove the adapter from trusted configuration.',
                $registration->descriptor->id,
            );
        }
        $declared = $registration->adapter->adapterDescriptor();
        if ($declared->id !== $registration->descriptor->id || $declared->kind !== $kind) {
            self::staticFail(
                'adapter.runtime_identity_mismatch',
                sprintf('Active adapter "%s" returned mismatched runtime identity.', $registration->descriptor->id),
                'Use the same stable provider ID and kind during registration and execution.',
                $registration->descriptor->id,
            );
        }
        if ($registration->adapter instanceof PreviewValueProviderInterface
            && $registration->adapter->descriptor()->id !== $registration->descriptor->id
        ) {
            self::staticFail(
                'adapter.runtime_identity_mismatch',
                sprintf('Active value provider "%s" returned mismatched value identity.', $registration->descriptor->id),
                'Use the registered stable provider ID in the value descriptor.',
                $registration->descriptor->id,
            );
        }
    }

    private static function assertContextMatchesRegistry(CompiledAdapterRegistry $registry, AdapterContext $context): void
    {
        if (array_diff($context->capabilities->ids(), $registry->capabilities->ids()) !== []) {
            self::staticFail(
                'adapter.runtime_context_mismatch',
                'The adapter runtime context does not match the compiled registry capabilities.',
                'Build the runtime assembly from the request-local registry and its exact adapter context.',
            );
        }
    }

    private function assertRequestContext(AdapterContext $context): void
    {
        if ($context->runtime !== $this->context->runtime
            || $context->siteIdentifier !== $this->context->siteIdentifier
            || $context->language !== $this->context->language
            || array_diff($context->capabilities->ids(), $this->context->capabilities->ids()) !== []
        ) {
            throw new InvalidArgumentException('Provider requests must use the adapter assembly context.');
        }
    }

    private static function staticFail(
        string $code,
        string $message,
        string $remediation,
        ?string $adapterId = null,
    ): never {
        throw new DiagnosticException([new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'adapter',
            message: $message,
            remediation: $remediation,
            adapterId: $adapterId,
        )]);
    }

    private function fail(
        string $code,
        string $message,
        string $remediation,
        ?string $adapterId = null,
        ?Throwable $previous = null,
    ): never {
        throw new DiagnosticException([new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'adapter',
            message: $message,
            remediation: $remediation,
            adapterId: $adapterId,
        )], $previous);
    }
}
