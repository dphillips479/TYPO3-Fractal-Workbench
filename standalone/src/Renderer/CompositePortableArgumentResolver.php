<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;

/** Compose trusted native bindings while reversing their objects before public inspection. */
final readonly class CompositePortableArgumentResolver implements PortableArgumentResolverInterface
{
    /** @param list<PortableArgumentResolverInterface> $resolvers */
    public function __construct(private array $resolvers)
    {
        if (!array_is_list($resolvers)) throw new InvalidArgumentException('Argument resolvers must be an ordered list.');
        foreach ($resolvers as $resolver) {
            if (!$resolver instanceof PortableArgumentResolverInterface) throw new InvalidArgumentException('Native argument bindings must support portable round trips.');
        }
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function resolve(string $componentIdentifier, array $arguments): array
    {
        foreach ($this->resolvers as $resolver) $arguments = $resolver->resolve($componentIdentifier, $arguments);
        return $arguments;
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    public function portable(array $arguments): array
    {
        foreach (array_reverse($this->resolvers) as $resolver) $arguments = $resolver->portable($arguments);
        return $arguments;
    }
}
