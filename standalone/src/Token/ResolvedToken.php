<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Validation\JsonValueNormalizer;

final readonly class ResolvedToken implements JsonSerializable
{
    public mixed $resolvedValue;

    /** @var list<string> */
    public array $aliasChain;

    /** @var list<Diagnostic> */
    public array $diagnostics;

    /**
     * @param list<string> $aliasChain
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public TokenDefinition $definition,
        mixed $resolvedValue,
        public ?string $resolvedType,
        public string $status,
        array $aliasChain = [],
        array $diagnostics = [],
    ) {
        if (!in_array($status, ['resolved', 'missing', 'cycle'], true)) {
            throw new InvalidArgumentException('Resolved token status is invalid.');
        }
        if ($resolvedType !== null && !in_array($resolvedType, TokenDefinition::TYPES, true)) {
            throw new InvalidArgumentException('Resolved token types must use supported token types.');
        }
        foreach ($aliasChain as $id) {
            TokenDefinition::assertTokenId($id);
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Resolved tokens accept only shared diagnostics.');
            }
        }
        $this->resolvedValue = JsonValueNormalizer::normalize($resolvedValue);
        $this->aliasChain = array_values($aliasChain);
        $this->diagnostics = array_values($diagnostics);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            ...$this->definition->toArray(),
            'resolvedType' => $this->resolvedType,
            'resolvedValue' => $this->resolvedValue,
            'status' => $this->status,
            'aliasChain' => $this->aliasChain,
            'preview' => TokenPreview::for($this->resolvedType, $this->resolvedValue),
            'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
