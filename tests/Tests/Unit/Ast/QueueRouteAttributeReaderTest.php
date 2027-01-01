<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Unit\Ast;

use PhpParser\Node\Expr;
use PhpParser\PrettyPrinter\Standard;
use Sindri\Ast\Data\QueueRouteData;
use Sindri\Ast\Data\Result\QueueRouteAttributeResult;
use Sindri\Ast\QueueRouteAttributeReader;
use Sindri\Tests\Fixtures\Queue\Controller\HandlerArgumentControllerFixture;
use Sindri\Tests\Unit\Abstract\TestCase;
use Valkyrja\Attribute\Collector\Collector;
use Valkyrja\Queue\Routing\Collector\AttributeRouteCollector;
use Valkyrja\Reflection\Reflector\Reflector;

use function file_put_contents;
use function realpath;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class QueueRouteAttributeReaderTest extends TestCase
{
    private static string $fixtureFile;
    private static string $richFixtureFile;

    public static function setUpBeforeClass(): void
    {
        /** @var non-empty-string $path */
        $path = realpath(__DIR__ . '/../../Fixtures/Queue/Controller/TestQueueControllerFixture.php');

        self::$fixtureFile = $path;

        /** @var non-empty-string $richPath */
        $richPath = realpath(__DIR__ . '/../../Fixtures/Queue/Controller/TestRichQueueControllerFixture.php');

        self::$richFixtureFile = $richPath;
    }

    public function testReadFileExtractsRouteByJobName(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$fixtureFile);

        self::assertArrayHasKey('SendWelcomeEmail', $result->routes);
        self::assertCount(1, $result->routes);
    }

    public function testTheGeneratedExpressionBuildsTheFrameworkRoute(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$fixtureFile);
        $php    = new Standard()->prettyPrintExpr($result->routes['SendWelcomeEmail']);

        self::assertStringContainsString('new \Valkyrja\Queue\Routing\Data\Route(', $php);
        self::assertStringContainsString("name: 'SendWelcomeEmail'", $php);
        self::assertStringContainsString("description: 'Send the welcome email'", $php);
    }

    public function testAMethodNameAttributeOverridesTheJobName(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);

        self::assertArrayHasKey('ChargeCard.v2', $result->routes);
        self::assertArrayNotHasKey('ChargeCard', $result->routes);
    }

    public function testAHandlerAttributeIsUsedAsTheHandler(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);
        $php    = new Standard()->prettyPrintExpr($result->routes['ChargeCard.v2']);

        self::assertStringContainsString('handler:', $php);
        self::assertStringContainsString('TestRichQueueControllerFixture', $php);
    }

    public function testMiddlewareIsClassifiedIntoEveryStageItImplements(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);
        $php    = new Standard()->prettyPrintExpr($result->routes['ChargeCard.v2']);

        // One attribute, five lists — the reader mirrors the runtime collector
        self::assertStringContainsString('routeMatchedMiddleware:', $php);
        self::assertStringContainsString('routeDispatchedMiddleware:', $php);
        self::assertStringContainsString('throwableCaughtMiddleware:', $php);
        self::assertStringContainsString('settlingResultMiddleware:', $php);
        self::assertStringContainsString('resultSettledMiddleware:', $php);
    }

    public function testARouteWithNoMiddlewareOmitsEveryMiddlewareArgument(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$fixtureFile);
        $php    = new Standard()->prettyPrintExpr($result->routes['SendWelcomeEmail']);

        self::assertStringNotContainsString('Middleware:', $php);
    }

    public function testARouteMissingItsNameIsSkipped(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);

        self::assertArrayNotHasKey('', $result->routes);
    }

    public function testARouteMissingItsDescriptionIsSkipped(): void
    {
        // A route is keyed by both, so neither half may be empty
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);

        self::assertArrayNotHasKey('Undescribed', $result->routes);
    }

    public function testAnEmptyNameOverrideLeavesTheDeclaredName(): void
    {
        // The override only replaces a name it actually carries
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);

        self::assertArrayHasKey('KeptName', $result->routes);
    }

    public function testANonStringNameOverrideLeavesTheDeclaredName(): void
    {
        // The reader never instantiates the attribute, so the value it reads
        // off the tree can be any literal the signature would have refused
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);

        self::assertArrayHasKey('NonStringName', $result->routes);
    }

    public function testANonStringMiddlewareNameIsSkipped(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);
        $php    = new Standard()->prettyPrintExpr($result->routes['NonStringMiddleware']);

        self::assertStringNotContainsString('Middleware:', $php);
    }

    public function testMiddlewareServingOneStageIsListedOnlyThere(): void
    {
        $result = new QueueRouteAttributeReader()->readFile(self::$richFixtureFile);
        $php    = new Standard()->prettyPrintExpr($result->routes['SingleStage']);

        self::assertStringContainsString('routeMatchedMiddleware:', $php);
        self::assertStringNotContainsString('routeDispatchedMiddleware:', $php);
        self::assertStringNotContainsString('throwableCaughtMiddleware:', $php);
        self::assertStringNotContainsString('settlingResultMiddleware:', $php);
        self::assertStringNotContainsString('resultSettledMiddleware:', $php);
    }

    public function testAnUnparsableFileYieldsNoRoutes(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'queue-reader');

        file_put_contents($file, "<?php\n\n// no class here\n");

        $result = new QueueRouteAttributeReader()->readFile($file);

        unlink($file);

        self::assertInstanceOf(QueueRouteAttributeResult::class, $result);
        self::assertSame([], $result->routes);
    }

    public function testBuildRouteExprOmitsTheHandlerWhenThereIsNone(): void
    {
        // A read route always carries a handler, so the omission is reachable
        // only by building the data directly
        $reader = new class extends QueueRouteAttributeReader {
            public function callBuildRouteExpr(QueueRouteData $data): Expr
            {
                return $this->buildRouteExpr($data);
            }
        };

        $expr = $reader->callBuildRouteExpr(
            new QueueRouteData(name: 'NoHandler', description: 'Carries no handler')
        );

        self::assertStringNotContainsString('handler:', new Standard()->prettyPrintExpr($expr));
    }

    public function testTheHandlerIsTheOneThatTheFrameworkCollects(): void
    {
        /** @var non-empty-string $file */
        $file   = realpath(__DIR__ . '/../../Fixtures/Queue/Controller/HandlerArgumentControllerFixture.php');
        $result = new QueueRouteAttributeReader()->readFile($file);
        $routes = new AttributeRouteCollector(new Collector(), new Reflector())->getRoutes(HandlerArgumentControllerFixture::class);

        self::assertCount(3, $routes);

        foreach ($routes as $route) {
            [$class, $method] = $route->getHandler();

            self::assertStringContainsString(
                "handler: [\\$class::class, '$method']",
                new Standard()->prettyPrintExpr($result->routes[$route->getName()]),
            );
        }
    }
}
