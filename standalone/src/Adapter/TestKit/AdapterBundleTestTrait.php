<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\TestKit;

use PHPUnit\Framework\Assert;
use Typo3Fractal\Adapter\AdapterApi;
use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\FractalAdapterBundleInterface;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\DiagnosticException;

trait AdapterBundleTestTrait
{
    protected function assertAdapterBundleContract(
        FractalAdapterBundleInterface $bundle,
        ?CapabilitySet $capabilities = null,
    ): void {
        $metadata = $bundle->metadata();
        Assert::assertSame(AdapterApi::CURRENT, $metadata->apiVersion);
        Assert::assertSame(['13.4', '14'], $metadata->metadata->supportedTypo3);
        Assert::assertSame($metadata->toArray(), $bundle->metadata()->toArray());
        $source = new AdapterRegistrationSource(
            AdapterRegistrationSource::PROJECT,
            'test/generated-bundle',
            'Generated bundle contract test',
        );
        $first = ProjectAdapterBuilder::fromBundle($bundle, $source);
        $second = ProjectAdapterBuilder::fromBundle($bundle, $source);
        Assert::assertSame($first->toArray(), $second->toArray());
        $capabilities ??= new CapabilitySet(['fluid.core', 'runtime.standalone', 'runtime.typo3']);
        $compiled = $first->compile($capabilities);
        Assert::assertSame($compiled->toArray(), $second->compile($capabilities)->toArray());

        $public = json_encode($compiled, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        Assert::assertStringNotContainsString($bundle::class, $public);
        Assert::assertStringNotContainsString('/home/', $public);
        Assert::assertStringNotContainsString('/var/www/', $public);

        if ($metadata->requirements->allOf !== []) {
            try {
                $first->compile(new CapabilitySet());
                Assert::fail('Missing declared bundle dependencies must fail.');
            } catch (DiagnosticException $exception) {
                Assert::assertSame('bundle.requirements_missing', $exception->diagnostics()[0]->code);
            }
        }
    }
}
