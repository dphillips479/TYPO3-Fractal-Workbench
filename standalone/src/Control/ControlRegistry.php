<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\ControlDescriptor;
use Typo3Fractal\Component\ComponentArgument;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Registry\CompiledAdapterRegistry;
use Typo3Fractal\Value\ValueProviderRegistry;

final class ControlRegistry
{
    /** @var array<string, ControlProviderRegistration> */
    private array $registrations = [];

    /** @param list<ControlProviderRegistration> $registrations */
    public function __construct(
        array $registrations = [],
        private readonly ?AdapterContext $context = null,
    ) {
        foreach ($registrations as $registration) {
            if (!$registration instanceof ControlProviderRegistration) {
                throw new InvalidArgumentException('Control registries accept only typed provider registrations.');
            }
            $id = $registration->provider->adapterDescriptor()->id;
            if (isset($this->registrations[$id])) {
                $this->fail(
                    'control.duplicate_provider',
                    sprintf('Control provider "%s" is registered more than once.', $id),
                    'Remove the duplicate registration; registration order never resolves provider conflicts.',
                    $id,
                );
            }
            $this->registrations[$id] = $registration;
        }
        ksort($this->registrations, SORT_STRING);
    }

    /** @param array<string, ControlProviderMatcher> $matchers */
    public static function fromCompiledRegistry(
        CompiledAdapterRegistry $registry,
        AdapterContext $context,
        array $matchers = [],
        ?ValueProviderRegistry $values = null,
    ): self {
        $registrations = [];
        $usedMatchers = [];
        foreach ($registry->registrations as $registration) {
            if (!$registration->adapter instanceof \Typo3Fractal\Adapter\Provider\InspectorControlProviderInterface) {
                continue;
            }
            $id = $registration->descriptor->id;
            $matcher = $matchers[$id] ?? new ControlProviderMatcher();
            if (!$matcher instanceof ControlProviderMatcher) {
                throw new InvalidArgumentException('Compiled control-provider matchers must be typed.');
            }
            $usedMatchers[$id] = true;
            $registrations[] = new ControlProviderRegistration($registration->adapter, $matcher);
        }
        if ($values !== null) {
            foreach ($values->providerIds() as $providerId) {
                $registrations[] = new ControlProviderRegistration(
                    new ValueProviderControlAdapter($providerId, $values),
                );
            }
        }
        $unknownMatchers = array_diff(array_keys($matchers), array_keys($usedMatchers));
        if ($unknownMatchers !== []) {
            throw new InvalidArgumentException('A control-provider matcher names an inactive provider.');
        }

        return new self($registrations, $context);
    }

    public function hasProviders(): bool
    {
        return $this->registrations !== [];
    }

    public function resolve(ComponentArgument $argument, ?ControlMetadata $metadata = null): ControlDefinition
    {
        if ($metadata !== null && $metadata->controlProvider === null) {
            return $metadata->definition();
        }
        if ($metadata?->controlProvider !== null) {
            $registration = $this->registrations[$metadata->controlProvider] ?? null;
            if ($registration === null) {
                $this->fail(
                    'control.provider_unavailable',
                    sprintf('Configured control provider "%s" is unavailable.', $metadata->controlProvider),
                    'Register and enable the provider or remove it from trusted component metadata.',
                    $metadata->controlProvider,
                );
            }
            if (!$registration->matcher->matches($argument)) {
                $this->fail(
                    'control.provider_not_applicable',
                    sprintf('Configured control provider "%s" does not support argument "%s".', $metadata->controlProvider, $argument->name),
                    'Correct the provider matcher or select an applicable provider.',
                    $metadata->controlProvider,
                );
            }
            $definition = $this->claim($registration, $argument);
            if ($definition === null) {
                $this->fail(
                    'control.provider_declined',
                    sprintf('Configured control provider "%s" declined argument "%s".', $metadata->controlProvider, $argument->name),
                    'Correct the trusted metadata or provider implementation.',
                    $metadata->controlProvider,
                );
            }
            if ($definition->type !== $metadata->type) {
                $this->fail(
                    'control.provider_type_mismatch',
                    sprintf('Control provider "%s" returned a different control type than declared metadata.', $metadata->controlProvider),
                    'Align the provider output with the versioned control metadata.',
                    $metadata->controlProvider,
                );
            }

            return $definition;
        }

        $claims = [];
        foreach ($this->registrations as $id => $registration) {
            if (!$registration->matcher->matches($argument)) {
                continue;
            }
            $definition = $this->claim($registration, $argument);
            if ($definition === null) {
                continue;
            }
            $claims[] = [
                'id' => $id,
                'priority' => $registration->provider->adapterDescriptor()->priority,
                'specificity' => $registration->matcher->specificity(),
                'definition' => $definition,
            ];
        }
        usort($claims, static function (array $left, array $right): int {
            $priority = $right['priority'] <=> $left['priority'];
            if ($priority !== 0) {
                return $priority;
            }
            $specificity = $right['specificity'] <=> $left['specificity'];
            if ($specificity !== 0) {
                return $specificity;
            }
            return $left['id'] <=> $right['id'];
        });
        if (count($claims) > 1
            && $claims[0]['priority'] === $claims[1]['priority']
            && $claims[0]['specificity'] === $claims[1]['specificity']
        ) {
            $ids = [$claims[0]['id'], $claims[1]['id']];
            sort($ids, SORT_STRING);
            $this->fail(
                'control.provider_ambiguous',
                sprintf('Control providers "%s" and "%s" have equal priority and specificity for argument "%s".', $ids[0], $ids[1], $argument->name),
                'Set an explicit trusted provider, change matcher specificity, or assign distinct priorities.',
            );
        }
        if ($claims !== []) {
            return $claims[0]['definition'];
        }

        return $this->legacyCoreDefinition($argument);
    }

    private function claim(ControlProviderRegistration $registration, ComponentArgument $argument): ?ControlDefinition
    {
        $id = $registration->provider->adapterDescriptor()->id;
        if ($this->context === null) {
            $this->fail(
                'control.provider_context_missing',
                sprintf('Control provider "%s" requires an adapter context.', $id),
                'Supply the current runtime capability context before resolving providers.',
                $id,
            );
        }
        $requirements = $registration->provider->adapterDescriptor()->requirements;
        if (!$requirements->isSatisfiedBy($this->context->capabilities)) {
            $this->fail(
                'control.provider_capability_missing',
                sprintf('Control provider "%s" is unavailable in the current runtime.', $id),
                'Use a capable backend or disable the provider in trusted configuration.',
                $id,
            );
        }
        try {
            $descriptor = $registration->provider->control($argument, $this->context);
            return $descriptor === null ? null : $this->fromProviderDescriptor($descriptor, $id);
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->fail(
                'control.provider_failed',
                sprintf('Control provider "%s" failed.', $id),
                'Correct or disable the failing provider; no fallback is selected after a provider failure.',
                $id,
                $exception,
            );
        }
    }

    private function fromProviderDescriptor(ControlDescriptor $descriptor, string $providerId): ControlDefinition
    {
        $options = $descriptor->options;
        $allowed = ['help', 'placeholder', 'choices', 'constraints', 'serialization', 'valueProvider'];
        if (array_diff(array_keys($options), $allowed) !== []) {
            $this->fail(
                'control.provider_options_invalid',
                sprintf('Control provider "%s" returned unsupported options.', $providerId),
                'Return only documented serializable control option fields.',
                $providerId,
            );
        }
        try {
            $metadata = ControlMetadata::fromArray([
                'type' => $descriptor->type,
                'label' => $descriptor->label,
                ...$options,
                'controlProvider' => $providerId,
            ]);

            return $metadata->definition($providerId);
        } catch (Throwable $exception) {
            $this->fail(
                'control.provider_definition_invalid',
                sprintf('Control provider "%s" returned an invalid definition.', $providerId),
                'Return a valid bounded serializable control definition.',
                $providerId,
                $exception,
            );
        }
    }

    private function legacyCoreDefinition(ComponentArgument $argument): ControlDefinition
    {
        if (\Typo3Fractal\Renderer\PortableComponentDefinition::type($argument->type) === 'mixed') {
            return new ControlDefinition(ControlType::JSON, serialization: 'object');
        }
        $type = strtolower(ltrim(trim($argument->type ?? ''), '?'));
        if (str_starts_with($type, 'array<') || str_ends_with($type, '[]')) {
            $type = 'array';
        }
        $controlType = match ($type) {
            'bool', 'boolean' => ControlType::BOOLEAN,
            'int', 'integer', 'float', 'double' => ControlType::NUMBER,
            'array' => ControlType::JSON,
            'object' => 'object',
            default => ControlType::TEXT,
        };

        return new ControlDefinition($controlType);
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
            scope: 'control',
            message: $message,
            remediation: $remediation,
            adapterId: $adapterId,
        )], $previous);
    }
}
