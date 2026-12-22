<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\TestKit;

use PHPUnit\Framework\Assert;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\AdapterApi;
use Typo3Fractal\Adapter\Provider\SpecialistProviderInterface;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Registry\AdapterRegistryCompiler;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

trait AdapterDescriptorTestTrait
{
    protected function assertAdapterDescriptorContract(
        SpecialistProviderInterface $provider,
        ?CapabilitySet $capabilities = null,
        ?AdapterRegistrationSource $source = null,
    ): CompiledAdapterRegistry {
        $capabilities ??= new CapabilitySet(['fluid.core', 'runtime.standalone']);
        $source ??= new AdapterRegistrationSource(
            AdapterRegistrationSource::PROJECT,
            'test/fixture',
            'Adapter contract fixture',
        );
        $descriptor = $provider->adapterDescriptor();
        Assert::assertSame(AdapterApi::CURRENT, $descriptor->apiVersion);
        Assert::assertContains('13.4', $descriptor->metadata->supportedTypo3);
        Assert::assertContains('14', $descriptor->metadata->supportedTypo3);
        Assert::assertSame(
            $descriptor->toArray(),
            $provider->adapterDescriptor()->toArray(),
            'Adapter descriptors must be deterministic.',
        );
        $registry = (new AdapterRegistryCompiler())->compile([
            new AdapterRegistration($descriptor, $provider, $source),
        ], $capabilities);
        Assert::assertTrue($registry->has($descriptor->id), 'The supplied capabilities must activate the adapter.');
        Assert::assertSame($provider, $registry->adapter($descriptor->id));

        $public = json_encode($registry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        Assert::assertStringNotContainsString($provider::class, $public);
        Assert::assertStringNotContainsString('/home/', $public);
        Assert::assertStringNotContainsString('/var/www/', $public);

        return $registry;
    }

    protected function assertMissingDependencyDiagnostic(SpecialistProviderInterface $provider): void
    {
        $descriptor = $provider->adapterDescriptor();
        Assert::assertNotSame([], $descriptor->requirements->allOf, 'The negative dependency suite needs a required capability.');
        try {
            (new AdapterRegistryCompiler())->compile([
                new AdapterRegistration(
                    $descriptor,
                    $provider,
                    new AdapterRegistrationSource(
                        AdapterRegistrationSource::PROJECT,
                        'test/missing-dependency',
                        'Missing dependency contract fixture',
                    ),
                ),
            ], new CapabilitySet());
            Assert::fail('Missing declared provider dependencies must fail.');
        } catch (\Typo3Fractal\Diagnostic\DiagnosticException $exception) {
            Assert::assertSame('adapter.requirements_missing', $exception->diagnostics()[0]->code);
        }
    }
}
