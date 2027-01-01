<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Unit\Generate;

use Override;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use Sindri\Ast\ConfigReader;
use Sindri\Ast\Data\Result\ComponentProviderResult;
use Sindri\Ast\Data\Result\ConfigResult;
use Sindri\Generate\Abstract\GenerateDataFromAst;
use Sindri\Generator\Enum\GenerateStatus;
use Sindri\Tests\Fixtures\Cli\Controller\ParameterCastControllerFixture;
use Sindri\Tests\Fixtures\Cli\Provider\ManualRouteProviderFixture;
use Sindri\Tests\Fixtures\Cli\Provider\ParameterCastRouteProviderFixture;
use Sindri\Tests\Fixtures\Cli\Provider\TestMissingControllerProviderFixture;
use Sindri\Tests\Fixtures\Cli\Provider\TestRouteProviderFixture;
use Sindri\Tests\Fixtures\Cli\Provider\UnsupportedRouteProviderFixture;
use Sindri\Tests\Fixtures\Event\Provider\TestListenerProviderFixture;
use Sindri\Tests\Fixtures\Event\Provider\TestMissingListenerProviderFixture;
use Sindri\Tests\Fixtures\Grpc\Provider\TestGrpcRouteProviderFixture;
use Sindri\Tests\Fixtures\Grpc\Provider\TestMissingControllerProviderFixture as GrpcTestMissingControllerProviderClass;
use Sindri\Tests\Fixtures\Http\Controller\ParameterValueControllerFixture;
use Sindri\Tests\Fixtures\Http\Provider\ManualDynamicRouteProviderFixture;
use Sindri\Tests\Fixtures\Http\Provider\ManualRouteProviderFixture as HttpManualRouteProviderClass;
use Sindri\Tests\Fixtures\Http\Provider\MissingPlaceholderRouteProviderFixture;
use Sindri\Tests\Fixtures\Http\Provider\ParameterValueRouteProviderFixture;
use Sindri\Tests\Fixtures\Http\Provider\TestMissingControllerProviderFixture as HttpTestMissingControllerProviderClass;
use Sindri\Tests\Fixtures\Http\Provider\TestRouteProviderFixture as HttpTestRouteProviderClass;
use Sindri\Tests\Fixtures\Http\Provider\UnsupportedRouteProviderFixture as HttpUnsupportedRouteProviderClass;
use Sindri\Tests\Fixtures\Provider\Cycle\TestCycleEndComponentProviderFixture;
use Sindri\Tests\Fixtures\Provider\Cycle\TestCycleStartComponentProviderFixture;
use Sindri\Tests\Fixtures\Provider\Sub\TestServiceProviderFixture;
use Sindri\Tests\Fixtures\Provider\Sub\TestSubComponentProviderFixture;
use Sindri\Tests\Fixtures\Provider\TestComponentProviderFixture;
use Sindri\Tests\Fixtures\Provider\TestDiamondComponentProviderFixture;
use Sindri\Tests\Fixtures\Queue\Provider\ManualQueueRouteProviderFixture;
use Sindri\Tests\Fixtures\Queue\Provider\TestMissingControllerProviderFixture as QueueMissingControllerProviderFixture;
use Sindri\Tests\Fixtures\Queue\Provider\TestQueueRouteProviderFixture;
use Sindri\Tests\Fixtures\Queue\Provider\UnsupportedQueueRouteProviderFixture;
use Sindri\Tests\Unit\Abstract\TestCase;
use Sindri\Throwable\Exception\SindriProviderCycleException;
use Valkyrja\Attribute\Collector\Collector;
use Valkyrja\Cli\Interaction\Output\Contract\OutputContract;
use Valkyrja\Cli\Interaction\Output\Factory\Contract\OutputFactoryContract;
use Valkyrja\Cli\Routing\Collection\RouteCollection as CliRouteCollection;
use Valkyrja\Cli\Routing\Collector\AttributeRouteCollector as CliAttributeRouteCollector;
use Valkyrja\Cli\Routing\Data\Contract\ArgumentParameterContract;
use Valkyrja\Cli\Routing\Data\Contract\OptionParameterContract;
use Valkyrja\Cli\Routing\Data\Contract\RouteContract;
use Valkyrja\Container\Manager\Container;
use Valkyrja\Http\Message\Enum\RequestMethod;
use Valkyrja\Http\Routing\Collection\RouteCollection;
use Valkyrja\Http\Routing\Collector\AttributeRouteCollector;
use Valkyrja\Http\Routing\Data\Contract\DynamicRouteContract;
use Valkyrja\Http\Routing\Data\Contract\ParameterContract;
use Valkyrja\Http\Routing\Data\Route;
use Valkyrja\Http\Routing\Matcher\Matcher;
use Valkyrja\Http\Routing\Processor\Processor;
use Valkyrja\Http\Routing\Throwable\Exception\HttpRoutingInvalidRoutePathException;
use Valkyrja\Reflection\Reflector\Reflector;

use function array_map;
use function array_values;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function mkdir;
use function realpath;
use function rmdir;
use function str_replace;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class GenerateDataFromAstTest extends TestCase
{
    // -----------------------------------------------------------------------
    // fqnToFilePath
    // -----------------------------------------------------------------------

    public function testFqnToFilePathForInNamespaceClass(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        $result = $walker->callFqnToFilePath('App\\Provider\\SomeProvider', 'App', '/var/www/src');

        self::assertSame('/var/www/src/Provider/SomeProvider.php', $result);
    }

    public function testFqnToFilePathForOutOfNamespaceInternalClassReturnsEmpty(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        // stdClass is a built-in — ReflectionClass::getFileName() returns false.
        $result = $walker->callFqnToFilePath('stdClass', 'App', '/var/www/src');

        self::assertSame('', $result);
    }

    public function testFqnToFilePathForNonExistentClassReturnsEmptyString(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        $result = $walker->callFqnToFilePath('NonExistent\\Class\\DoesNotExist', 'Other', '/var/www/src');

        self::assertSame('', $result);
    }

    public function testFqnToFilePathForOutOfNamespaceUserClassReturnsFileName(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        // A real userland class outside the namespace → ReflectionClass::getFileName()
        // returns its real path (the file-not-false ternary arm).
        $result = $walker->callFqnToFilePath(self::class, 'Other', '/var/www/src');

        self::assertSame((string) new ReflectionClass(self::class)->getFileName(), $result);
    }

    // -----------------------------------------------------------------------
    // walkProvider
    // -----------------------------------------------------------------------

    public function testWalkProviderWithMissingFileReturnsEmptyResult(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        $config = new ConfigResult(namespace: 'App', dir: '/nonexistent/dir');
        $result = $walker->callWalkProvider('App\\Provider\\Missing', $config);

        self::assertSame([], $result->serviceProviders);
        self::assertSame([], $result->listenerProviders);
        self::assertSame([], $result->cliRouteProviders);
        self::assertSame([], $result->httpRouteProviders);
    }

    public function testWalkProviderThrowsForAProviderAlreadyOnThePath(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));
        $config = $this->makeFixturesConfig();

        $this->expectException(SindriProviderCycleException::class);
        $this->expectExceptionMessage(
            'Component provider `TestCycleStartComponentProviderFixture` names itself through its dependencies: '
            . 'TestCycleStartComponentProviderFixture -> TestCycleEndComponentProviderFixture -> TestCycleStartComponentProviderFixture. '
            . 'The provider list in `' . $config->dir . '/Provider/Cycle/TestCycleEndComponentProviderFixture.php` closes the cycle.'
        );

        $walker->callWalkProvider(TestCycleEndComponentProviderFixture::class, $config, [TestCycleStartComponentProviderFixture::class => true]);
    }

    public function testWalkProviderThrowsForACycleBetweenTwoProviders(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));
        $config = $this->makeFixturesConfig();

        $this->expectException(SindriProviderCycleException::class);
        $this->expectExceptionMessage(
            'Component provider `TestCycleStartComponentProviderFixture` names itself through its dependencies: '
            . 'TestCycleStartComponentProviderFixture -> TestCycleEndComponentProviderFixture -> TestCycleStartComponentProviderFixture. '
            . 'The provider list in `' . $config->dir . '/Provider/Cycle/TestCycleEndComponentProviderFixture.php` closes the cycle.'
        );

        $walker->callWalkProvider(TestCycleStartComponentProviderFixture::class, $config);
    }

    public function testWalkComponentProvidersRegistersAProviderEachTimeTheTreeNamesIt(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));
        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures',
            dir: $this->makeFixturesConfig()->dir,
            providers: [TestSubComponentProviderFixture::class, TestComponentProviderFixture::class],
        );

        $result = $walker->callWalkComponentProviders($config);

        // The sub provider registers once on its own, once under its parent, and the parent names the service provider too.
        self::assertSame(
            [TestServiceProviderFixture::class, TestServiceProviderFixture::class, TestServiceProviderFixture::class],
            $result->serviceProviders
        );
    }

    public function testWalkComponentProvidersRegistersAProviderTheTreeNamesOnTwoBranches(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));
        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures',
            dir: $this->makeFixturesConfig()->dir,
            providers: [TestDiamondComponentProviderFixture::class],
        );

        $result = $walker->callWalkComponentProviders($config);

        self::assertSame(
            [TestServiceProviderFixture::class, TestServiceProviderFixture::class, TestServiceProviderFixture::class],
            $result->serviceProviders
        );
    }

    public function testWalkProviderExpandsRealProviderAndSubProviders(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        /** @var non-empty-string $dir */
        $dir    = realpath(__DIR__ . '/../../Fixtures');
        $config = new ConfigResult(namespace: 'Sindri\\Tests\\Fixtures', dir: $dir);

        $result = $walker->callWalkProvider(
            'Sindri\\Tests\\Fixtures\\Provider\\TestComponentProviderFixture',
            $config,
        );

        self::assertNotEmpty($result->serviceProviders);
    }

    public function testWalkComponentProvidersExpandsConfiguredProviders(): void
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        /** @var non-empty-string $dir */
        $dir    = realpath(__DIR__ . '/../../Fixtures');
        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures',
            dir: $dir,
            providers: ['Sindri\\Tests\\Fixtures\\Provider\\TestComponentProviderFixture'],
        );

        $result = $walker->callWalkComponentProviders($config);

        self::assertNotEmpty($result->serviceProviders);
    }

    // -----------------------------------------------------------------------
    // addMessagesForGenerateStatus
    // -----------------------------------------------------------------------

    public function testAddMessagesForGenerateStatusSuccess(): void
    {
        $output = $this->buildChainableOutputStub();
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        $result = $walker->callAddMessagesForGenerateStatus($output, GenerateStatus::SUCCESS);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testAddMessagesForGenerateStatusSkipped(): void
    {
        $output = $this->buildChainableOutputStub();
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        $result = $walker->callAddMessagesForGenerateStatus($output, GenerateStatus::SKIPPED);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testAddMessagesForGenerateStatusFailure(): void
    {
        $output = $this->buildChainableOutputStub();
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        $result = $walker->callAddMessagesForGenerateStatus($output, GenerateStatus::FAILURE);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    // -----------------------------------------------------------------------
    // generateData (full pipeline with empty config)
    // -----------------------------------------------------------------------

    public function testGenerateDataRunsFullPipelineAndReturnsOutput(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $outputFactory->method('createOutput')->willReturn($output);

        $config = new ConfigResult(
            namespace: 'App',
            dir: $tmpDir,
            dataPath: $tmpDir,
            dataNamespace: 'App\\Data',
            providers: [],
        );

        $route = $this->createMock(RouteContract::class);
        $route->expects($this->once())->method('getDescription')->willReturn('Generate Data');
        $route->expects($this->once())->method('getName')->willReturn('generate');

        $walker = new class($config, $outputFactory, $route) extends GenerateDataFromAst {
            public function __construct(
                private readonly ConfigResult $staticConfig,
                OutputFactoryContract $outputFactory,
                RouteContract $route,
            ) {
                parent::__construct(outputFactory: $outputFactory, route: $route);
            }

            #[Override]
            protected function getConfigFilePath(): string
            {
                return '';
            }

            #[Override]
            protected function walkComponentProviders(ConfigResult $config): ComponentProviderResult
            {
                return new ComponentProviderResult();
            }

            public function run(): OutputContract
            {
                // Swap config reader for one that returns our pre-built config
                $this->configReader = new class($this->staticConfig) extends ConfigReader {
                    public function __construct(private readonly ConfigResult $result)
                    {
                    }

                    #[Override]
                    public function readFile(string $filePath): ConfigResult
                    {
                        return $this->result;
                    }
                };

                return $this->generateData();
            }
        };

        $result = $walker->run();

        // Clean up generated files
        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    // -----------------------------------------------------------------------
    // generate*Data with real fixture providers
    // -----------------------------------------------------------------------

    public function testGenerateContainerDataWithRealProvider(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $classesDir */
        $classesDir = realpath(__DIR__ . '/../../Fixtures/Provider/Sub');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Provider\\Sub',
            dir: $classesDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Provider\\Sub\\Data',
        );

        $result = $walker->callGenerateContainerData(
            [TestServiceProviderFixture::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateEventDataWithRealProvider(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $eventDir */
        $eventDir = realpath(__DIR__ . '/../../Fixtures/Event');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Event',
            dir: $eventDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Event\\Data',
        );

        $result = $walker->callGenerateEventData(
            [TestListenerProviderFixture::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateCliDataWithRealProvider(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $cliDir */
        $cliDir = realpath(__DIR__ . '/../../Fixtures/Cli');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Cli',
            dir: $cliDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Cli\\Data',
        );

        $result = $walker->callGenerateCliData(
            [TestRouteProviderFixture::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateHttpDataWithRealProvider(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $httpDir */
        $httpDir = realpath(__DIR__ . '/../../Fixtures/Http');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Http',
            dir: $httpDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Http\\Data',
        );

        $result = $walker->callGenerateHttpData(
            [HttpTestRouteProviderClass::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateContainerDataWithMissingProviderFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        $config = new ConfigResult(
            namespace: 'App',
            dir: '/nonexistent',
            dataPath: $tmpDir,
            dataNamespace: 'App\\Data',
        );

        $result = $walker->callGenerateContainerData(
            ['App\\Provider\\Missing'],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateEventDataWithMissingProviderFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        $config = new ConfigResult(
            namespace: 'App',
            dir: '/nonexistent',
            dataPath: $tmpDir,
            dataNamespace: 'App\\Data',
        );

        $result = $walker->callGenerateEventData(
            ['App\\Provider\\Missing'],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateEventDataWithMissingListenerClassFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $eventDir */
        $eventDir = realpath(__DIR__ . '/../../Fixtures/Event');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Event',
            dir: $eventDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Event\\Data',
        );

        $result = $walker->callGenerateEventData(
            [TestMissingListenerProviderFixture::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateQueueDataWithRealProvider(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $queueDir */
        $queueDir = realpath(__DIR__ . '/../../Fixtures/Queue');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Queue',
            dir: $queueDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Queue\\Data',
        );

        $result = $walker->callGenerateQueueData(
            [TestQueueRouteProviderFixture::class],
            $config,
            $output,
        );

        $generated = (string) file_get_contents($tmpDir . '/AppQueueRoutingData.php');

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
        // The provider's handler class was walked and its attributed job collected
        self::assertStringContainsString("'SendWelcomeEmail'", $generated);
    }

    public function testGenerateQueueDataCachesTheManualProviderRoutes(): void
    {
        // A provider may declare a route by hand instead of by attribute, and
        // the cache has to carry those too or the job never resolves
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $queueDir */
        $queueDir = realpath(__DIR__ . '/../../Fixtures/Queue');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Queue',
            dir: $queueDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Queue\\Data',
        );

        $walker->callGenerateQueueData(
            [ManualQueueRouteProviderFixture::class],
            $config,
            $output,
        );

        $generated = (string) file_get_contents($tmpDir . '/AppQueueRoutingData.php');

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertStringContainsString("'manual:named' => static fn ()", $generated);
        self::assertStringContainsString("'manual:positional' => static fn ()", $generated);
        // The attribute route from the same provider's controller survives too
        self::assertStringContainsString("'SendWelcomeEmail'", $generated);
    }

    public function testGenerateQueueDataSkipsTheManualRoutesItCannotKey(): void
    {
        // A construction the cache cannot name is left out rather than guessed
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $queueDir */
        $queueDir = realpath(__DIR__ . '/../../Fixtures/Queue');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Queue',
            dir: $queueDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Queue\\Data',
        );

        $walker->callGenerateQueueData(
            [UnsupportedQueueRouteProviderFixture::class],
            $config,
            $output,
        );

        $generated = (string) file_get_contents($tmpDir . '/AppQueueRoutingData.php');

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertStringNotContainsString('manual:expression-class', $generated);
        self::assertStringNotContainsString('The name argument is absent', $generated);
        self::assertStringNotContainsString('manual:builder', $generated);
    }

    public function testGenerateQueueDataWithMissingProviderFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        $config = new ConfigResult(
            namespace: 'App',
            dir: '/nonexistent',
            dataPath: $tmpDir,
            dataNamespace: 'App\\Data',
        );

        $result = $walker->callGenerateQueueData(
            ['App\\Provider\\Missing'],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateQueueDataWithMissingControllerClassFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $queueDir */
        $queueDir = realpath(__DIR__ . '/../../Fixtures/Queue');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Queue',
            dir: $queueDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Queue\\Data',
        );

        $result = $walker->callGenerateQueueData(
            [QueueMissingControllerProviderFixture::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateCliDataWithMissingProviderFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        $config = new ConfigResult(
            namespace: 'App',
            dir: '/nonexistent',
            dataPath: $tmpDir,
            dataNamespace: 'App\\Data',
        );

        $result = $walker->callGenerateCliData(
            ['App\\Provider\\Missing'],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateCliDataWithMissingControllerClassFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $cliDir */
        $cliDir = realpath(__DIR__ . '/../../Fixtures/Cli');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Cli',
            dir: $cliDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Cli\\Data',
        );

        $result = $walker->callGenerateCliData(
            [TestMissingControllerProviderFixture::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateHttpDataWithMissingProviderFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        $config = new ConfigResult(
            namespace: 'App',
            dir: '/nonexistent',
            dataPath: $tmpDir,
            dataNamespace: 'App\\Data',
        );

        $result = $walker->callGenerateHttpData(
            ['App\\Provider\\Missing'],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateHttpDataWithMissingControllerClassFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $httpDir */
        $httpDir = realpath(__DIR__ . '/../../Fixtures/Http');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Http',
            dir: $httpDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Http\\Data',
        );

        $result = $walker->callGenerateHttpData(
            [HttpTestMissingControllerProviderClass::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateGrpcDataWithRealProvider(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $grpcDir */
        $grpcDir = realpath(__DIR__ . '/../../Fixtures/Grpc');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Grpc',
            dir: $grpcDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Grpc\\Data',
        );

        $result = $walker->callGenerateGrpcData(
            [TestGrpcRouteProviderFixture::class],
            $config,
            $output,
        );

        $generated = (string) file_get_contents($tmpDir . '/AppGrpcRoutingData.php');

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
        self::assertStringContainsString("'/pkg.Greeter/SayHello'", $generated);
        self::assertStringContainsString("'/pkg.Greeter/Chat'", $generated);
    }

    public function testGenerateGrpcDataWithMissingProviderFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        $config = new ConfigResult(
            namespace: 'App',
            dir: '/nonexistent',
            dataPath: $tmpDir,
            dataNamespace: 'App\\Data',
        );

        $result = $walker->callGenerateGrpcData(
            ['App\\Provider\\Missing'],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    public function testGenerateGrpcDataWithMissingControllerClassFileSkips(): void
    {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $output        = $this->buildChainableOutputStub();
        $outputFactory = self::createStub(OutputFactoryContract::class);
        $walker        = $this->makeWalker($outputFactory);

        /** @var non-empty-string $grpcDir */
        $grpcDir = realpath(__DIR__ . '/../../Fixtures/Grpc');

        $config = new ConfigResult(
            namespace: 'Sindri\\Tests\\Fixtures\\Grpc',
            dir: $grpcDir,
            dataPath: $tmpDir,
            dataNamespace: 'Sindri\\Tests\\Fixtures\\Grpc\\Data',
        );

        $result = $walker->callGenerateGrpcData(
            [GrpcTestMissingControllerProviderClass::class],
            $config,
            $output,
        );

        foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
            @unlink($f);
        }

        @rmdir($tmpDir);

        self::assertInstanceOf(OutputContract::class, $result);
    }

    // -----------------------------------------------------------------------
    // Manual provider routes — getRoutes()
    // -----------------------------------------------------------------------

    public function testGenerateCliDataCachesAnAttributeDeclaredRoute(): void
    {
        $contents = $this->generateCliDataContents([TestRouteProviderFixture::class]);

        self::assertStringContainsString("'test:cli-route' => static fn ()", $contents);
        self::assertStringContainsString('A test CLI route', $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateCliDataSkipsAManualBuilderChainRoute(): void
    {
        // A builder chain is not a bare construction, and a CLI route is keyed by the name that
        // `withName` changes, so the chain cannot be keyed from the construction it starts from.
        $contents = $this->generateCliDataContents([UnsupportedRouteProviderFixture::class]);

        self::assertStringNotContainsString('Declared by a builder chain', $contents);
        self::assertStringNotContainsString('manual:renamed', $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateCliDataCachesTheManualProviderRoutes(): void
    {
        $contents = $this->generateCliDataContents([ManualRouteProviderFixture::class]);

        $provider = ManualRouteProviderFixture::class;

        self::assertStringContainsString("'manual:named' => static fn ()", $contents);
        self::assertStringContainsString("'manual:positional' => static fn ()", $contents);
        self::assertStringContainsString(
            "new \\Valkyrja\\Cli\\Routing\\Data\\Route(name: 'manual:named', description: 'Keyed by a named first argument', handler: [\\$provider::class, 'handler'])",
            $contents,
        );
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateCliDataSkipsTheManualRoutesItCannotKey(): void
    {
        $contents = $this->generateCliDataContents([UnsupportedRouteProviderFixture::class]);

        self::assertStringNotContainsString('The name is not a string literal', $contents);
        self::assertStringNotContainsString('manual:expression-class', $contents);
        self::assertStringNotContainsString('manual:builder', $contents);
        self::assertStringNotContainsString('The name argument is absent', $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateCliDataAppliesTheManualRoutesAfterEveryAttributeRoute(): void
    {
        // The routing service provider adds every attribute route first, across every provider,
        // so a manual route wins a name collision whichever provider declares it.
        $contents = $this->generateCliDataContents([
            ManualRouteProviderFixture::class,
            TestRouteProviderFixture::class,
        ]);

        self::assertStringContainsString('Takes the name of an attribute route', $contents);
        self::assertStringNotContainsString('A test CLI route', $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateHttpDataCachesAnAttributeDeclaredRoute(): void
    {
        $contents = $this->generateHttpDataContents([HttpTestRouteProviderClass::class]);

        self::assertStringContainsString("'test.route' => static fn ()", $contents);
        self::assertStringContainsString("'/test' => 'test.route'", $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testACachedCommandParameterKeepsItsCast(): void
    {
        $contents = $this->generateCliDataContents([ParameterCastRouteProviderFixture::class]);
        $file     = sys_get_temp_dir() . '/' . uniqid('sindri-', true) . '.php';
        $class    = uniqid('CachedCliRoutingData');

        file_put_contents($file, str_replace('class AppCliRoutingData', "class $class", $contents));

        require_once $file;

        unlink($file);

        $cached = new CliRouteCollection();
        $cached->setFromData(new ('Sindri\\Tests\\Fixtures\\Cli\\Data\\' . $class)());

        $routes   = new CliAttributeRouteCollector(new Collector(), new Reflector())->getRoutes(ParameterCastControllerFixture::class);
        $describe = static fn (ArgumentParameterContract|OptionParameterContract $parameter): array => [
            $parameter->getName(),
            $parameter->hasCast() ? $parameter->getCast()->jsonSerialize() : null,
        ];

        self::assertCount(1, $routes);

        $cachedRoute = $cached->get('cast');

        self::assertSame(array_map($describe, $routes[0]->getArguments()), array_map($describe, $cachedRoute->getArguments()));
        self::assertSame(array_map($describe, $routes[0]->getOptions()), array_map($describe, $cachedRoute->getOptions()));
    }

    public function testACachedAttributeParameterKeepsItsCastAndItsDefault(): void
    {
        $contents = $this->generateHttpDataContents([ParameterValueRouteProviderFixture::class]);
        $file     = sys_get_temp_dir() . '/' . uniqid('sindri-', true) . '.php';
        $class    = uniqid('CachedHttpRoutingData');

        file_put_contents($file, str_replace('class AppHttpRoutingData', "class $class", $contents));

        require_once $file;

        unlink($file);

        $cached = new RouteCollection();
        $cached->setFromData(new ('Sindri\\Tests\\Fixtures\\Http\\Data\\' . $class)());

        $routes = new AttributeRouteCollector()->getRoutes(ParameterValueControllerFixture::class);

        self::assertCount(5, $routes);

        foreach ($routes as $route) {
            self::assertInstanceOf(DynamicRouteContract::class, $route);

            $cachedRoute = $cached->getByName($route->getName());

            self::assertInstanceOf(DynamicRouteContract::class, $cachedRoute);
            self::assertSame($route->getRegex(), $cachedRoute->getRegex());
            self::assertSame($this->describeParameters($route), $this->describeParameters($cachedRoute));
        }
    }

    public function testGenerateHttpDataSkipsAManualBuilderChainRoute(): void
    {
        // An HTTP route's path, name and request methods each have a builder that changes them,
        // so a chain cannot be keyed from the construction it starts from.
        $contents = $this->generateHttpDataContents([HttpUnsupportedRouteProviderClass::class]);

        self::assertStringNotContainsString('manual.chained', $contents);
        self::assertStringNotContainsString('/manual-chained', $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateHttpDataCachesTheManualProviderRoutes(): void
    {
        $contents = $this->generateHttpDataContents([HttpManualRouteProviderClass::class]);

        self::assertStringContainsString("'manual.default' => static fn ()", $contents);
        self::assertStringContainsString("'manual.put' => static fn ()", $contents);
        self::assertStringContainsString("'manual.any' => static fn ()", $contents);
        self::assertStringContainsString("'manual.none' => static fn ()", $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateHttpDataBuildsThePathsEntryForEachManualRoute(): void
    {
        $contents = $this->generateHttpDataContents([HttpManualRouteProviderClass::class]);

        // An absent requestMethods argument gives HEAD and GET, a listed method gives that
        // method alone, ANY expands to every method, and an empty list gives no entry.
        self::assertStringContainsString(
            "'HEAD' => ['/manual-default' => 'manual.default', '/manual-any' => 'manual.any']",
            $contents,
        );
        self::assertStringContainsString(
            "'GET' => ['/manual-default' => 'manual.default', '/manual-any' => 'manual.any']",
            $contents,
        );
        self::assertStringContainsString(
            "'PUT' => ['/manual-put' => 'manual.put', '/manual-any' => 'manual.any']",
            $contents,
        );
        self::assertStringContainsString("'POST' => ['/manual-any' => 'manual.any']", $contents);
        // The route with an empty requestMethods list is cached, and no path maps to it,
        // which is what the route collection does with it at run time.
        self::assertStringContainsString("'manual.none' => static fn ()", $contents);
        self::assertStringNotContainsString("'/manual-none' =>", $contents);
        $this->assertParsesAsPhp($contents);
    }

    public function testGenerateHttpDataSkipsTheManualRoutesItCannotCache(): void
    {
        $contents = $this->generateHttpDataContents([HttpUnsupportedRouteProviderClass::class]);

        // A dynamic route is matched by its regex, so a regex or a parameter that the reader
        // cannot read leaves the route out.
        self::assertStringNotContainsString('manual.dynamic', $contents);
        self::assertStringNotContainsString('manual.non-literal-path', $contents);
        self::assertStringNotContainsString("'/manual-non-literal-name'", $contents);
        self::assertStringNotContainsString('manual.expression-class', $contents);
        self::assertStringNotContainsString('manual.unreadable-methods', $contents);
        self::assertStringNotContainsString('manual.non-literal-method-list', $contents);
        self::assertStringNotContainsString('manual.method-class', $contents);
        self::assertStringNotContainsString('manual.string-method', $contents);
        self::assertStringNotContainsString('manual.spread', $contents);
        // A constant of the provider is read inside the provider's own scope. The generated
        // file reads it from outside, where a constant that is not public is inaccessible.
        self::assertStringNotContainsString('manual.own-constant', $contents);
        self::assertStringNotContainsString('manual.closure-handler', $contents);
        self::assertStringNotContainsString('manual.property', $contents);
        self::assertStringNotContainsString('manual.call', $contents);
        self::assertStringContainsString('dynamicPaths: [],', $contents);
        self::assertStringContainsString('regexes: [],', $contents);
        $this->assertParsesAsPhp($contents);
    }

    /**
     * @param array<string, string|null>|null $expected The parameter values by name, or null for no match
     */
    #[TestWith(['/users/5', RequestMethod::GET, 'users.show', ['id' => '5']])]
    #[TestWith(['/users/5', RequestMethod::PUT, 'users.update', ['id' => '5']])]
    #[TestWith(['/users/abc', RequestMethod::GET, null, null])]
    #[TestWith(['/users/5', RequestMethod::DELETE, null, null])]
    #[TestWith(['/posts', RequestMethod::GET, 'posts.index', ['page' => '1']])]
    #[TestWith(['/posts/3', RequestMethod::GET, 'posts.index', ['page' => '3']])]
    #[TestWith(['/files/a.txt', RequestMethod::GET, 'files.show', ['name' => 'a']])]
    #[TestWith(['/files/a', RequestMethod::GET, null, null])]
    #[TestWith(['/about', RequestMethod::GET, 'about', []])]
    #[TestWith(['/terms', RequestMethod::GET, 'terms', []])]
    public function testAManualDynamicRouteMatchesTheSameWithAndWithoutTheCache(
        string $path,
        RequestMethod $requestMethod,
        string|null $name,
        array|null $expected,
    ): void {
        $contents = $this->generateHttpDataContents([ManualDynamicRouteProviderFixture::class]);
        $file     = sys_get_temp_dir() . '/' . uniqid('sindri-', true) . '.php';
        $class    = uniqid('CachedHttpRoutingData');

        file_put_contents($file, str_replace('class AppHttpRoutingData', "class $class", $contents));

        require_once $file;

        unlink($file);

        $cached = new RouteCollection();
        $cached->setFromData(new ('Sindri\\Tests\\Fixtures\\Http\\Data\\' . $class)());

        $uncached = new RouteCollection();

        foreach (new ManualDynamicRouteProviderFixture()->getRoutes() as $route) {
            $uncached->add(new Processor()->route($route));
        }

        foreach ([$uncached, $cached] as $collection) {
            $route = new Matcher(collection: $collection, container: new Container())->match($path, $requestMethod);

            self::assertSame($name, $route?->getName());

            if ($route instanceof DynamicRouteContract) {
                $values = [];

                foreach ($route->getParameters() as $parameter) {
                    $values[$parameter->getName()] = $parameter->getValue();
                }

                self::assertSame($expected, $values);
            }
        }
    }

    public function testAManualDynamicRouteStopsTheGenerationWhenItsPathMissesAParameter(): void
    {
        $this->expectException(HttpRoutingInvalidRoutePathException::class);
        $this->expectExceptionMessage('/manual-dynamic/{other} is missing {id}');

        $this->generateHttpDataContents([MissingPlaceholderRouteProviderFixture::class]);
    }

    public function testGetManualRouteRequestMethodsRejectsADynamicCaseName(): void
    {
        // The qualifier drops such a construction, so each guard below stays only for a caller
        // that builds the expression itself.
        self::assertNull($this->readRequestMethods(
            new ClassConstFetch(new FullyQualified(RequestMethod::class), new Variable('case')),
        ));
    }

    public function testGetManualRouteRequestMethodsRejectsACaseFetchedFromAnExpression(): void
    {
        self::assertNull($this->readRequestMethods(
            new ClassConstFetch(
                new New_(new FullyQualified(RequestMethod::class)),
                new Identifier('GET'),
            ),
        ));
    }

    public function testGetManualRouteRequestMethodsRejectsAStaticCall(): void
    {
        // Without the first guard a static call reads as a case, and the cache then holds a
        // request method that no request carries.
        self::assertNull($this->readRequestMethods(
            new StaticCall(new FullyQualified(RequestMethod::class), new Identifier('foo')),
        ));
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Generate the CLI routing data from the given providers and read the generated file back.
     *
     * @param class-string[] $cliRouteProviders
     */
    private function generateCliDataContents(array $cliRouteProviders): string
    {
        /** @var non-empty-string $cliDir */
        $cliDir = realpath(__DIR__ . '/../../Fixtures/Cli');

        return $this->generateDataContents(
            'AppCliRoutingData',
            'Sindri\\Tests\\Fixtures\\Cli',
            $cliDir,
            static fn (object $walker, ConfigResult $config, OutputContract $output): OutputContract => $walker->callGenerateCliData($cliRouteProviders, $config, $output),
        );
    }

    /**
     * Generate the HTTP routing data from the given providers and read the generated file back.
     *
     * @param class-string[] $httpRouteProviders
     */
    private function generateHttpDataContents(array $httpRouteProviders): string
    {
        /** @var non-empty-string $httpDir */
        $httpDir = realpath(__DIR__ . '/../../Fixtures/Http');

        return $this->generateDataContents(
            'AppHttpRoutingData',
            'Sindri\\Tests\\Fixtures\\Http',
            $httpDir,
            static fn (object $walker, ConfigResult $config, OutputContract $output): OutputContract => $walker->callGenerateHttpData($httpRouteProviders, $config, $output),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function describeParameters(DynamicRouteContract $route): array
    {
        return array_map(
            static fn (ParameterContract $parameter): array => [
                'name'          => $parameter->getName(),
                'regex'         => $parameter->getRegex(),
                'cast'          => $parameter->hasCast() ? $parameter->getCast()->jsonSerialize() : null,
                'isOptional'    => $parameter->isOptional(),
                'shouldCapture' => $parameter->shouldCapture(),
                'default'       => $parameter->getDefault(),
            ],
            array_values($route->getParameters()),
        );
    }

    /**
     * Run one generate step into a temporary directory and return the generated source.
     *
     * @param callable(object, ConfigResult, OutputContract): OutputContract $generate
     */
    private function generateDataContents(
        string $className,
        string $namespace,
        string $dir,
        callable $generate,
    ): string {
        $tmpDir = sys_get_temp_dir() . '/' . $this->name();
        mkdir($tmpDir);

        $config = new ConfigResult(
            namespace: $namespace,
            dir: $dir,
            dataPath: $tmpDir,
            dataNamespace: $namespace . '\\Data',
        );

        try {
            $generate(
                $this->makeWalker(self::createStub(OutputFactoryContract::class)),
                $config,
                $this->buildChainableOutputStub(),
            );

            return (string) file_get_contents($tmpDir . '/' . $className . '.php');
        } finally {
            foreach (glob($tmpDir . '/*.php') ?: [] as $f) {
                @unlink($f);
            }

            @rmdir($tmpDir);
        }
    }

    /**
     * Assert the generated source is valid PHP, because an uncompilable cache breaks the boot.
     *
     * A syntax error throws, so this also fails the test through the parser itself.
     */
    private function assertParsesAsPhp(string $contents): void
    {
        self::assertNotSame([], new ParserFactory()->createForNewestSupportedVersion()->parse($contents));
    }

    /**
     * Read the request methods of a route whose requestMethods argument holds the given item.
     *
     * @return string[]|null
     */
    private function readRequestMethods(Expr $item): array|null
    {
        $walker = $this->makeWalker(self::createStub(OutputFactoryContract::class));

        return $walker->callGetManualRouteRequestMethods(new New_(
            new FullyQualified(Route::class),
            [
                new Arg(
                    value: new Array_([new ArrayItem($item)]),
                    name: new Identifier('requestMethods'),
                ),
            ],
        ));
    }

    private function buildChainableOutputStub(): OutputContract
    {
        $output = self::createStub(OutputContract::class);
        $output->method('withAddedMessages')->willReturnSelf();
        $output->method('writeMessages')->willReturnSelf();

        return $output;
    }

    private function makeFixturesConfig(): ConfigResult
    {
        /** @var non-empty-string $dir */
        $dir = realpath(__DIR__ . '/../../Fixtures');

        return new ConfigResult(namespace: 'Sindri\\Tests\\Fixtures', dir: $dir);
    }

    private function makeWalker(OutputFactoryContract $outputFactory): object
    {
        $route = $this->createMock(RouteContract::class);
        $route->expects($this->never())->method('getDescription');
        $route->expects($this->never())->method('getName');

        return new class($outputFactory, $route) extends GenerateDataFromAst {
            #[Override]
            protected function getConfigFilePath(): string
            {
                return '';
            }

            public function callFqnToFilePath(string $fqn, string $namespace, string $srcDir): string
            {
                return $this->fqnToFilePath($fqn, $namespace, $srcDir);
            }

            /**
             * @param array<string, true> $path
             */
            public function callWalkProvider(string $providerClass, ConfigResult $config, array $path = []): ComponentProviderResult
            {
                return $this->walkProvider($providerClass, $config, $path);
            }

            public function callWalkComponentProviders(ConfigResult $config): ComponentProviderResult
            {
                return $this->walkComponentProviders($config);
            }

            public function callAddMessagesForGenerateStatus(
                OutputContract $output,
                GenerateStatus $status,
            ): OutputContract {
                return $this->addMessagesForGenerateStatus($output, $status);
            }

            public function callGenerateContainerData(
                array $serviceProviders,
                ConfigResult $config,
                OutputContract $output,
            ): OutputContract {
                return $this->generateContainerData($serviceProviders, $config, $output);
            }

            public function callGenerateEventData(
                array $listenerProviders,
                ConfigResult $config,
                OutputContract $output,
            ): OutputContract {
                return $this->generateEventData($listenerProviders, $config, $output);
            }

            public function callGenerateCliData(
                array $cliRouteProviders,
                ConfigResult $config,
                OutputContract $output,
            ): OutputContract {
                return $this->generateCliData($cliRouteProviders, $config, $output);
            }

            public function callGenerateHttpData(
                array $httpRouteProviders,
                ConfigResult $config,
                OutputContract $output,
            ): OutputContract {
                return $this->generateHttpData($httpRouteProviders, $config, $output);
            }

            /** @return string[]|null */
            public function callGetManualRouteRequestMethods(New_ $routeExpr): array|null
            {
                return $this->getManualRouteRequestMethods($routeExpr);
            }

            public function callGenerateQueueData(
                array $queueRouteProviders,
                ConfigResult $config,
                OutputContract $output,
            ): OutputContract {
                return $this->generateQueueData($queueRouteProviders, $config, $output);
            }

            public function callGenerateGrpcData(
                array $grpcRouteProviders,
                ConfigResult $config,
                OutputContract $output,
            ): OutputContract {
                return $this->generateGrpcData($grpcRouteProviders, $config, $output);
            }
        };
    }
}
