<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;

final readonly class Typo3ComponentCollectionConfiguration
{
    /**
     * @param non-empty-string $collectionNamespace
     * @param array<int, non-empty-string> $templatePaths
     */
    public function __construct(
        private string $collectionNamespace,
        private array $templatePaths,
        private ?string $templateNamePattern = null,
        private bool $additionalArgumentsAllowed = false,
    ) {
        if (trim($collectionNamespace) === '') {
            throw new InvalidArgumentException('The component collection namespace must not be empty.');
        }
        if ($templatePaths === []) {
            throw new InvalidArgumentException('At least one component template path must be configured.');
        }
        foreach ($templatePaths as $templatePath) {
            if (trim($templatePath) === '') {
                throw new InvalidArgumentException('Component template paths must not be empty.');
            }
        }
    }

    public static function forExtension(
        string $collectionNamespace,
        string $extensionKey,
        string $relativeComponentsPath = 'Resources/Private/Components',
        int $priority = 10,
        ?string $templateNamePattern = null,
        bool $additionalArgumentsAllowed = false,
    ): self {
        $extensionKey = trim($extensionKey);
        if ($extensionKey === '') {
            throw new InvalidArgumentException('The TYPO3 extension key must not be empty.');
        }

        $relativeComponentsPath = trim($relativeComponentsPath, '/');
        if ($relativeComponentsPath === '') {
            throw new InvalidArgumentException('The component path inside the extension must not be empty.');
        }

        return new self(
            $collectionNamespace,
            [$priority => sprintf('EXT:%s/%s', $extensionKey, $relativeComponentsPath)],
            $templateNamePattern,
            $additionalArgumentsAllowed,
        );
    }

    /**
     * @return array<string, array{
     *     templatePaths: array<int, non-empty-string>,
     *     templateNamePattern?: string,
     *     additionalArgumentsAllowed?: true
     * }>
     */
    public function toArray(): array
    {
        $templatePaths = $this->templatePaths;
        ksort($templatePaths);

        $configuration = [
            'templatePaths' => $templatePaths,
        ];

        if ($this->templateNamePattern !== null) {
            $configuration['templateNamePattern'] = $this->templateNamePattern;
        }

        if ($this->additionalArgumentsAllowed) {
            $configuration['additionalArgumentsAllowed'] = true;
        }

        return [
            $this->collectionNamespace => $configuration,
        ];
    }

    public function toPhpFile(): string
    {
        return "<?php\n\n"
            . "declare(strict_types=1);\n\n"
            . 'return ' . var_export($this->toArray(), true) . ";\n";
    }
}
