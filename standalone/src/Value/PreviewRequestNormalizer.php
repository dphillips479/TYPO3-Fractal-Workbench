<?php

declare(strict_types=1);

namespace Typo3Fractal\Value;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Control\ControlDefinition;
use Typo3Fractal\Control\ControlMetadataDocument;
use Typo3Fractal\Control\ControlRegistry;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Renderer\ComponentInstanceOverride;
use Typo3Fractal\Renderer\ComponentInstanceState;
use Typo3Fractal\Renderer\PreviewRenderRequest;
use Typo3Fractal\Schema\ComponentContextSchemaFactory;

final readonly class PreviewRequestNormalizer
{
    /** @var array<string, ControlMetadataDocument> */
    private array $metadata;

    /** @param array<string, ControlMetadataDocument> $metadata */
    public function __construct(
        array $metadata,
        private ControlRegistry $controls,
        private ValueProviderRegistry $values,
        private AdapterContext $context,
        private ScenarioValueNormalizer $normalizer = new ScenarioValueNormalizer(),
    ) {
        foreach ($metadata as $componentIdentifier => $document) {
            if (!is_string($componentIdentifier) || !$document instanceof ControlMetadataDocument) {
                throw new InvalidArgumentException('Preview normalization metadata must map component IDs to typed documents.');
            }
        }
        ksort($metadata, SORT_STRING);
        $this->metadata = $metadata;
    }

    /** @param array<string, ComponentDefinition> $componentsByIdentifier */
    public function normalize(PreviewRenderRequest $request, array $componentsByIdentifier): PreviewRenderRequest
    {
        $component = $this->component($request->componentIdentifier, $componentsByIdentifier);
        $arguments = $this->arguments($component, $request->arguments);
        $componentContexts = [];
        foreach ($request->componentContexts as $identifier => $componentContext) {
            $nested = $this->component($identifier, $componentsByIdentifier);
            $componentContexts[$identifier] = [
                'arguments' => $this->arguments($nested, $componentContext['arguments']),
                'slots' => $componentContext['slots'],
            ];
        }
        $instanceOverrides = [];
        foreach ($request->instanceOverrides as $token => $override) {
            $nested = $componentsByIdentifier[$override->componentIdentifier] ?? null;
            if (!$nested instanceof ComponentDefinition) {
                ComponentInstanceState::invalid('Unknown component identity in instance override.');
            }
            $instanceOverrides[$token] = new ComponentInstanceOverride(
                $override->componentIdentifier,
                $this->arguments($nested, $override->arguments),
                $override->slots,
            );
        }

        return new PreviewRenderRequest(
            $request->componentIdentifier,
            $arguments,
            $request->slots,
            $componentContexts,
            $request->instrumentComponentScopes,
            $instanceOverrides,
            $request->instanceScope,
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function arguments(ComponentDefinition $component, array $arguments): array
    {
        $schema = (new ComponentContextSchemaFactory($this->controls))->create(
            $component,
            $this->metadata[$component->identifier] ?? null,
        );
        $controls = $schema->argumentControls();
        $definitions = $component->argumentsByName();
        $normalized = [];
        foreach ($arguments as $name => $value) {
            try {
                $control = $controls[$name] ?? null;
                $argument = $definitions[$name] ?? null;
                if ($control === null || $argument === null) {
                    $items = 0;
                    $normalized[$name] = $this->normalizer->scenarioSafe($value, items: $items);
                    continue;
                }
                $definition = $control->definition ?? new ControlDefinition($control->controlType);
                if ($definition->valueProvider !== null) {
                    $result = $this->values->values(
                        $definition->valueProvider,
                        new PreviewValueRequest($this->context, $argument),
                        $definition,
                    );
                    $this->assertProviderChoice($value, $result->values, $definition->valueProvider, $name);
                    $normalized[$name] = $this->normalizer->normalize($value, $definition);
                    continue;
                }

                $matches = $this->values->matchingValues(new PreviewValueRequest($this->context, $argument));
                if (count($matches) > 1) {
                    $this->fail(
                        'value.provider_ambiguous',
                        sprintf('Multiple value providers claim argument "%s".', $name),
                        'Select one value provider in trusted configuration or make provider argument matching disjoint.',
                    );
                }
                if ($matches !== []) {
                    $providerId = array_key_first($matches);
                    $this->assertProviderChoice($value, $matches[$providerId]->values, $providerId, $name);
                    $items = 0;
                    $normalized[$name] = $this->normalizer->scenarioSafe($value, items: $items);
                    continue;
                }
                $normalized[$name] = $this->normalizer->normalize($value, $definition);
            } catch (DiagnosticException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $this->fail(
                    'value.argument_invalid',
                    sprintf('Preview argument "%s" is invalid for its inspector control.', $name),
                    'Submit a value accepted by the declared typed control.',
                    previous: $exception,
                );
            }
        }
        ksort($normalized, SORT_STRING);

        return $normalized;
    }

    /** @param list<mixed> $choices */
    private function assertProviderChoice(mixed $value, array $choices, string $providerId, string $argumentName): void
    {
        foreach ($choices as $choice) {
            if ($choice === $value) {
                return;
            }
        }
        $this->fail(
            'value.provider_choice_invalid',
            sprintf('Preview argument "%s" is not supplied by value provider "%s".', $argumentName, $providerId),
            'Select one of the current provider values from the inspector.',
            $providerId,
        );
    }

    /** @param array<string, ComponentDefinition> $componentsByIdentifier */
    private function component(string $identifier, array $componentsByIdentifier): ComponentDefinition
    {
        $component = $componentsByIdentifier[$identifier] ?? null;
        if (!$component instanceof ComponentDefinition) {
            throw new InvalidArgumentException(sprintf('Unknown preview component "%s".', $identifier));
        }

        return $component;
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
            scope: 'value',
            message: $message,
            remediation: $remediation,
            adapterId: $adapterId,
        )], $previous);
    }
}
