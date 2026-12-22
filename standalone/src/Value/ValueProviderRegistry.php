<?php

declare(strict_types=1);

namespace Typo3Fractal\Value;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Adapter\Provider\PreviewValueResult;
use Typo3Fractal\Control\ControlDefinition;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

final class ValueProviderRegistry
{
    /** @var array<string, PreviewValueProviderInterface> */
    private array $providers = [];

    /** @var array<string, PreviewValueResult> */
    private array $requestCache = [];

    /** @param list<PreviewValueProviderInterface> $providers */
    public function __construct(array $providers = [], private readonly ScenarioValueNormalizer $normalizer = new ScenarioValueNormalizer())
    {
        foreach ($providers as $provider) {
            if (!$provider instanceof PreviewValueProviderInterface) {
                throw new InvalidArgumentException('Value-provider registries accept only immutable provider contracts.');
            }
            $id = $provider->descriptor()->id;
            if (isset($this->providers[$id])) {
                $this->fail(
                    'value.duplicate_provider',
                    sprintf('Value provider "%s" is registered more than once.', $id),
                    'Remove the duplicate registration; registration order never resolves conflicts.',
                    $id,
                );
            }
            $this->providers[$id] = $provider;
        }
        ksort($this->providers, SORT_STRING);
    }

    public static function fromCompiledRegistry(
        CompiledAdapterRegistry $registry,
        ?ScenarioValueNormalizer $normalizer = null,
    ): self {
        $providers = [];
        foreach ($registry->registrations as $registration) {
            if ($registration->adapter instanceof PreviewValueProviderInterface) {
                $providers[] = $registration->adapter;
            }
        }

        return new self($providers, $normalizer ?? new ScenarioValueNormalizer());
    }

    public function values(string $providerId, PreviewValueRequest $request, ControlDefinition $control): PreviewValueResult
    {
        $provider = $this->providers[$providerId] ?? null;
        if ($provider === null) {
            $this->fail(
                'value.provider_unavailable',
                sprintf('Configured value provider "%s" is unavailable.', $providerId),
                'Register and enable the provider or remove it from trusted control metadata.',
                $providerId,
            );
        }
        $descriptor = $provider->descriptor();
        if (!$descriptor->requirements->isSatisfiedBy($request->context->capabilities)) {
            $this->fail(
                'value.provider_capability_missing',
                sprintf('Value provider "%s" is unavailable in the current runtime.', $providerId),
                'Use a capable backend or select a provider whose requirements are satisfied.',
                $providerId,
            );
        }
        try {
            $cacheKey = hash('sha256', serialize([
                $providerId,
                $request->context->toArray(),
                $request->argument->name,
                $request->argument->type,
                $request->argument->optional,
                $request->argument->default,
                $request->argument->description,
            ]));
            $result = $this->requestCache[$cacheKey] ??= $provider->values($request);
            $errors = array_values(array_filter($result->diagnostics, static fn (Diagnostic $diagnostic): bool => $diagnostic->isError()));
            if ($errors !== []) {
                throw new DiagnosticException($errors);
            }
            $values = array_map(fn (mixed $value): mixed => $this->normalizer->normalize($value, $control), $result->values);
            return new PreviewValueResult($values, $result->diagnostics);
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->fail(
                'value.provider_failed',
                sprintf('Value provider "%s" returned invalid or unsafe values.', $providerId),
                'Correct or disable the provider; unsafe values are never returned or persisted.',
                $providerId,
                $exception,
            );
        }
    }

    /** @return list<string> */
    public function providerIds(): array
    {
        return array_keys($this->providers);
    }

    /**
     * Resolve providers that explicitly claim an argument by returning at least
     * one value. Empty results are a provider's deterministic decline signal.
     *
     * @return array<string, PreviewValueResult>
     */
    public function matchingValues(PreviewValueRequest $request): array
    {
        $matches = [];
        $safeValue = new ControlDefinition(\Typo3Fractal\Control\ControlType::READONLY);
        foreach ($this->providers as $id => $provider) {
            $result = $this->values($id, $request, $safeValue);
            if ($result->values !== []) {
                $matches[$id] = $result;
            }
        }

        return $matches;
    }

    private function fail(
        string $code,
        string $message,
        string $remediation,
        string $adapterId,
        ?Throwable $previous = null,
    ): never {
        throw new DiagnosticException([new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'value',
            message: $message,
            remediation: $remediation,
            adapterId: $adapterId,
        )], $previous);
    }
}
