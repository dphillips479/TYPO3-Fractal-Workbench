<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\TestKit;

use PHPUnit\Framework\Assert;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\FractalProjectAdapterInterface;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

trait ProjectAdapterTestTrait
{
    protected function assertProjectAdapterContract(
        FractalProjectAdapterInterface $adapter,
        ?CapabilitySet $capabilities = null,
        ?AdapterRegistrationSource $source = null,
    ): CompiledAdapterRegistry {
        $capabilities ??= new CapabilitySet(['fluid.core', 'runtime.standalone']);
        $source ??= new AdapterRegistrationSource(
            AdapterRegistrationSource::PROJECT,
            'test/fixture',
            'Project adapter contract fixture',
        );
        $first = ProjectAdapterBuilder::fromAdapter($adapter, $source);
        $second = ProjectAdapterBuilder::fromAdapter($adapter, $source);
        Assert::assertSame($first->toArray(), $second->toArray(), 'Project adapter plans must be deterministic.');
        $registry = $first->compile($capabilities);
        Assert::assertSame(
            $registry->ids(),
            $second->compile($capabilities)->ids(),
            'Repeated project adapter compilation must keep stable ordering.',
        );

        $public = json_encode($first, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        Assert::assertStringNotContainsString($adapter::class, $public);

        return $registry;
    }
}
