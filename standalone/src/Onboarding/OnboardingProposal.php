<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use InvalidArgumentException;
use JsonSerializable;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

final readonly class OnboardingProposal implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;
    public const SAMPLE_DIRECTORY = 'Atom/FractalHello';

    /** @var non-empty-list<OnboardingFileProposal> */
    public array $files;

    public string $digest;

    /**
     * @param non-empty-list<OnboardingFileProposal> $files
     */
    public function __construct(
        public string $libraryId,
        public string $libraryAlias,
        public string $rendererId,
        public string $componentIdentifier,
        array $files,
    ) {
        foreach ([$libraryId, $libraryAlias, $rendererId] as $id) {
            if (strlen($id) > 64 || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1) {
                throw new InvalidArgumentException('Onboarding plans require stable public IDs.');
            }
        }
        if (preg_match('/^(?:[a-z][a-z0-9_-]*:)?atom\.fractalHello$/D', $componentIdentifier) !== 1) {
            throw new InvalidArgumentException('Onboarding plans use the fixed sample component identity.');
        }
        if ($files === []) {
            throw new InvalidArgumentException('Onboarding plans require proposed files.');
        }
        $paths = [];
        foreach ($files as $file) {
            if (!$file instanceof OnboardingFileProposal || isset($paths[$file->path])) {
                throw new InvalidArgumentException('Onboarding plans require unique typed file proposals.');
            }
            $paths[$file->path] = true;
        }
        $required = [
            self::SAMPLE_DIRECTORY . '/FractalHello.fluid.html',
            self::SAMPLE_DIRECTORY . '/FractalHello.scenarios.json',
            self::SAMPLE_DIRECTORY . '/FractalHello.md',
        ];
        if (array_keys($paths) !== $required) {
            throw new InvalidArgumentException('Onboarding plans require the exact minimal sample file set in canonical order.');
        }
        $this->files = array_values($files);
        $this->digest = hash('sha256', json_encode([
            'schemaVersion' => self::SCHEMA_VERSION,
            'libraryId' => $libraryId,
            'libraryAlias' => $libraryAlias,
            'rendererId' => $rendererId,
            'componentIdentifier' => $componentIdentifier,
            'files' => array_map(
                static fn (OnboardingFileProposal $file): array => ['path' => $file->path, 'sha256' => $file->sha256],
                $this->files,
            ),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public static function minimal(
        string $libraryId,
        string $libraryAlias,
        string $rendererId,
        bool $qualifiedIdentifier = false,
    ): self {
        $localIdentifier = 'atom.fractalHello';
        $template = <<<'FLUID'
<f:argument name="label" type="string" optional="{true}" default="Fractal onboarding sample" description="Visible sample label" />

<article class="fractal-hello" data-t3f-onboarding-sample="verified">
    <strong>{label}</strong>
</article>
FLUID;
        $template .= "\n";
        $scenario = json_encode([
            'schemaVersion' => 1,
            'component' => $localIdentifier,
            'scenarios' => [[
                'id' => 'welcome',
                'label' => 'Welcome sample',
                'arguments' => ['label' => 'Fractal is rendering this project'],
                'slots' => (object)[],
            ]],
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        $documentation = <<<'MARKDOWN'
# Fractal Hello

This deliberately small generated component proves that the selected project library and renderer are connected. It is product-owned sample text, not a copy of the repository fixture catalogue.

## Argument

`label` is an optional string. The `welcome` scenario supplies a project-local example value.

## Next experiment

Add a `--compact` variant beside this template, then document the visual difference. Add slot policy metadata only when the component accepts nested content.
MARKDOWN;
        $documentation .= "\n";

        return new self(
            libraryId: $libraryId,
            libraryAlias: $libraryAlias,
            rendererId: $rendererId,
            componentIdentifier: $qualifiedIdentifier ? $libraryAlias . ':' . $localIdentifier : $localIdentifier,
            files: [
                new OnboardingFileProposal(
                    self::SAMPLE_DIRECTORY . '/FractalHello.fluid.html',
                    $template,
                    'Declares one optional argument and renders an inert visible marker.',
                ),
                new OnboardingFileProposal(
                    self::SAMPLE_DIRECTORY . '/FractalHello.scenarios.json',
                    $scenario,
                    'Defines one deterministic project-local scenario.',
                ),
                new OnboardingFileProposal(
                    self::SAMPLE_DIRECTORY . '/FractalHello.md',
                    $documentation,
                    'Explains the sample argument, scenario, variant, and policy next steps.',
                ),
            ],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'libraryId' => $this->libraryId,
            'libraryAlias' => $this->libraryAlias,
            'rendererId' => $this->rendererId,
            'componentIdentifier' => $this->componentIdentifier,
            'digest' => $this->digest,
            'files' => array_map(
                static fn (OnboardingFileProposal $file): array => $file->toArray(),
                $this->files,
            ),
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
