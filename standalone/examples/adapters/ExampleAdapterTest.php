<?php

declare(strict_types=1);

namespace Example\Typo3Fractal\Tests;

use Example\Typo3Fractal\ExampleAssetProvider;
use Example\Typo3Fractal\ExampleProjectAdapter;
use Example\Typo3Fractal\ExampleStandaloneAdapterFactory;
use PHPUnit\Framework\TestCase;
use Typo3Fractal\Adapter\TestKit\AdapterDescriptorTestTrait;
use Typo3Fractal\Adapter\TestKit\ProjectAdapterTestTrait;
use Typo3Fractal\Adapter\TestKit\StandaloneAdapterFactoryTestTrait;

final class ExampleAdapterTest extends TestCase
{
    use AdapterDescriptorTestTrait;
    use ProjectAdapterTestTrait;
    use StandaloneAdapterFactoryTestTrait;

    public function testAdapterApiV1Contracts(): void
    {
        $this->assertAdapterDescriptorContract(new ExampleAssetProvider());
        $this->assertProjectAdapterContract(new ExampleProjectAdapter());
        $this->assertStandaloneAdapterFactoryContract(new ExampleStandaloneAdapterFactory());
    }
}
