<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Authoring;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Control\ControlMetadataDocument;
use Typo3Fractal\Control\ControlRegistry;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Schema\ComponentContextSchema;
use Typo3Fractal\Schema\ComponentContextSchemaFactory;
use Typo3Fractal\Value\ValueProviderRegistry;

final readonly class InspectorControlCatalog
{
    /** @var array<string, ControlMetadataDocument> */
    private array $metadata;

    /**
     * @param array<string, ControlMetadataDocument> $metadata
     */
    public function __construct(
        array $metadata,
        private ControlRegistry $controls,
        private ValueProviderRegistry $values,
        private AdapterContext $context,
    ) {
        foreach ($metadata as $componentIdentifier => $document) {
            if (!is_string($componentIdentifier)
                || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $componentIdentifier) !== 1
                || !$document instanceof ControlMetadataDocument
            ) {
                throw new InvalidArgumentException('Inspector metadata must map stable component IDs to typed documents.');
            }
        }
        ksort($metadata, SORT_STRING);
        $this->metadata = $metadata;
    }

    public function resolve(ComponentDefinition $component, ComponentContextSchema $fallback): InspectorControlSchema
    {
        $providerStatus = [];
        $diagnostics = [];
        try {
            $schema = (new ComponentContextSchemaFactory($this->controls))->create(
                $component,
                $this->metadata[$component->identifier] ?? null,
            );
        } catch (DiagnosticException $exception) {
            return new InspectorControlSchema(
                schema: $fallback->toArray(),
                providers: [],
                diagnostics: array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $exception->diagnostics()),
            );
        } catch (Throwable $exception) {
            $diagnostic = $this->diagnostic(
                'control.metadata_invalid',
                'Configured inspector metadata is invalid.',
                'Correct or disable the component control metadata; legacy controls remain active.',
            );
            return new InspectorControlSchema(
                schema: $fallback->toArray(),
                diagnostics: [$diagnostic->toArray()],
            );
        }

        $serialized = $schema->toArray();
        $fallbackSerialized = $fallback->toArray();
        $arguments = $component->argumentsByName();
        foreach ($schema->argumentControls() as $name => $control) {
            $definition = $control->definition;
            if ($definition?->providerId !== null) {
                $providerStatus[] = [
                    'argument' => $name,
                    'kind' => 'control',
                    'id' => $definition->providerId,
                    'available' => true,
                    'diagnostics' => [],
                ];
            }
            if ($definition?->valueProvider === null || !isset($arguments[$name])) {
                continue;
            }
            try {
                $result = $this->values->values(
                    $definition->valueProvider,
                    new PreviewValueRequest($this->context, $arguments[$name]),
                    $definition,
                );
                $choices = [];
                foreach ($result->values as $value) {
                    $choices[] = ['value' => $value, 'label' => $this->choiceLabel($value)];
                }
                $serialized['controls']['arguments'][$name]['control']['choices'] = $choices;
                $providerStatus[] = [
                    'argument' => $name,
                    'kind' => 'value',
                    'id' => $definition->valueProvider,
                    'available' => true,
                    'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $result->diagnostics),
                ];
            } catch (DiagnosticException $exception) {
                $providerDiagnostics = array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $exception->diagnostics());
                $diagnostics = [...$diagnostics, ...$providerDiagnostics];
                $serialized['controls']['arguments'][$name] = $fallbackSerialized['controls']['arguments'][$name]
                    ?? $serialized['controls']['arguments'][$name];
                $providerStatus[] = [
                    'argument' => $name,
                    'kind' => 'value',
                    'id' => $definition->valueProvider,
                    'available' => false,
                    'diagnostics' => $providerDiagnostics,
                ];
            }
        }

        return new InspectorControlSchema($serialized, $providerStatus, $diagnostics);
    }

    private function choiceLabel(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if ($value === true) {
            return 'true';
        }
        if ($value === false) {
            return 'false';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return is_string($value) ? $value : (string)$value;
    }

    private function diagnostic(string $code, string $message, string $remediation): Diagnostic
    {
        return new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'control',
            message: $message,
            remediation: $remediation,
        );
    }
}
