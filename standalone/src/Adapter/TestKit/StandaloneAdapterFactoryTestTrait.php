<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\TestKit;

use PHPUnit\Framework\Assert;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterFactoryInterface;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

trait StandaloneAdapterFactoryTestTrait
{
    protected function assertStandaloneAdapterFactoryContract(
        StandaloneAdapterFactoryInterface $factory,
        ?CapabilitySet $capabilities = null,
        ?AdapterRegistrationSource $source = null,
    ): CompiledAdapterRegistry {
        $capabilities ??= new CapabilitySet(['fluid.core', 'runtime.standalone']);
        $source ??= new AdapterRegistrationSource(
            AdapterRegistrationSource::COMPOSER,
            'test/fixture',
            'Standalone factory contract fixture',
        );
        $first = $factory->create($source);
        $second = $factory->create($source);
        Assert::assertSame($first->toArray(), $second->toArray(), 'Standalone factories must return deterministic plans.');
        $registry = $first->compile($capabilities);
        Assert::assertSame(
            $registry->ids(),
            $second->compile($capabilities)->ids(),
            'Repeated factory compilation must keep stable ordering.',
        );

        $public = json_encode($first, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        Assert::assertStringNotContainsString($factory::class, $public);

        return $registry;
    }
}
