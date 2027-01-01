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

use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\PrettyPrinter\Standard;
use Sindri\Ast\HttpRouteAttributeReader;
use Sindri\Tests\Fixtures\Http\Controller\HandlerArgumentControllerFixture;
use Sindri\Tests\Fixtures\Http\Controller\RequestMethodControllerFixture;
use Sindri\Tests\Fixtures\Http\Controller\TestHttpControllerFixture;
use Sindri\Tests\Fixtures\Http\Middleware\TestHttpMiddlewareFixture;
use Sindri\Tests\Unit\Abstract\TestCase;
use Valkyrja\Http\Message\Enum\RequestMethod;
use Valkyrja\Http\Routing\Attribute\Route\Name as RouteName;
use Valkyrja\Http\Routing\Attribute\Route\Path;
use Valkyrja\Http\Routing\Collector\AttributeRouteCollector;
use Valkyrja\Http\Routing\Data\Route;

use function array_map;
use function file_put_contents;
use function realpath;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class HttpRouteAttributeReaderTest extends TestCase
{
    private static string $fixtureFile;
    private static string $richFixtureFile;
    private static string $badFixtureFile;
    private static string $noNsFixtureFile;

    public static function setUpBeforeClass(): void
    {
        /** @var non-empty-string $path */
        $path = realpath(__DIR__ . '/../../Fixtures/Http/Controller/TestHttpControllerFixture.php');

        self::$fixtureFile = $path;

        /** @var non-empty-string $richPath */
        $richPath = realpath(__DIR__ . '/../../Fixtures/Http/Controller/TestRichHttpControllerFixture.php');

        self::$richFixtureFile = $richPath;

        /** @var non-empty-string $badPath */
        $badPath = realpath(__DIR__ . '/../../Fixtures/Http/Controller/TestBadHttpControllerFixture.php');

        self::$badFixtureFile = $badPath;

        /** @var non-empty-string $noNsPath */
        $noNsPath = realpath(__DIR__ . '/../../Fixtures/Http/Controller/TestNoNsHttpControllerFixture.php');

        self::$noNsFixtureFile = $noNsPath;
    }

    // -----------------------------------------------------------------------
    // Basic fixture tests
    // -----------------------------------------------------------------------

    public function testReadFileExtractsStaticRouteByName(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$fixtureFile);

        self::assertArrayHasKey('test.route', $result->routes);
    }

    public function testReadFileExtractsDynamicRouteByName(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$fixtureFile);

        self::assertArrayHasKey('test.dynamic', $result->routes);
    }

    public function testReadFileExtractsRouteDataForStaticRoute(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$fixtureFile);

        self::assertArrayHasKey('test.route', $result->routeData);
        self::assertSame('/test', $result->routeData['test.route']->path);
        self::assertFalse($result->routeData['test.route']->isDynamic);
    }

    public function testReadFileExtractsRouteDataForDynamicRoute(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$fixtureFile);

        self::assertArrayHasKey('test.dynamic', $result->routeData);
        self::assertSame('/test/{id}', $result->routeData['test.dynamic']->path);
        self::assertTrue($result->routeData['test.dynamic']->isDynamic);
    }

    public function testADynamicRouteAttributeWithoutAPlaceholderIsAStaticRoute(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$fixtureFile);
        $route  = $result->routes['test.dynamic-without-placeholder'];

        self::assertFalse($result->routeData['test.dynamic-without-placeholder']->isDynamic);
        self::assertInstanceOf(New_::class, $route);
        self::assertInstanceOf(Name::class, $route->class);
        self::assertSame(Route::class, $route->class->toString());
    }

    public function testReadFileExtractsDynamicRouteParameters(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$fixtureFile);

        self::assertCount(1, $result->routeData['test.dynamic']->parameters);
        self::assertSame('id', $result->routeData['test.dynamic']->parameters[0]->name);
        self::assertSame('[0-9]+', $result->routeData['test.dynamic']->parameters[0]->regex);
    }

    public function testReadFileReturnsEmptyResultForFileWithNoClass(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'sindri_test') . '.php';
        file_put_contents($tmpFile, "<?php\ndeclare(strict_types=1);\nnamespace Test;\n");

        $result = new HttpRouteAttributeReader()->readFile($tmpFile);

        @unlink($tmpFile);

        self::assertSame([], $result->routes);
        self::assertSame([], $result->routeData);
    }

    // -----------------------------------------------------------------------
    // No-namespace fixture — covers the $namespace === '' branch (line 83)
    // -----------------------------------------------------------------------

    public function testReadFileWithNoNamespaceClassExtractsRoutes(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$noNsFixtureFile);

        self::assertArrayHasKey('no-ns.route', $result->routes);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — class-level path/name prefix
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsClassPathPrefix(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        // listUsers has path '/users', class prefix '/api' → '/api/users'
        // then method #[RoutePath('/list')] → '/api/users/list'
        self::assertArrayHasKey('api.users.list.paginated', $result->routeData);
        self::assertStringContainsString('/api', $result->routeData['api.users.list.paginated']->path);
    }

    public function testReadRichFileExtractsClassNamePrefix(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        // Name prefix 'api' + route name 'users.list' + method name 'paginated'
        self::assertArrayHasKey('api.users.list.paginated', $result->routes);
    }

    public function testReadRichFileAppliesMethodLevelPathSuffix(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        // path = '/api/users/list' (class + route + method suffix)
        self::assertSame('/api/users/list', $result->routeData['api.users.list.paginated']->path);
    }

    public function testReadRichFileAppliesMethodLevelNameSuffix(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        // name = 'api.users.list.paginated' (class prefix + route name + method suffix)
        self::assertArrayHasKey('api.users.list.paginated', $result->routeData);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — middleware
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsMiddleware(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.users.create'];

        self::assertContains(TestHttpMiddlewareFixture::class, $data->routeMatchedMiddleware);
        self::assertContains(TestHttpMiddlewareFixture::class, $data->routeDispatchedMiddleware);
        self::assertContains(TestHttpMiddlewareFixture::class, $data->throwableCaughtMiddleware);
        self::assertContains(TestHttpMiddlewareFixture::class, $data->sendingResponseMiddleware);
        self::assertContains(TestHttpMiddlewareFixture::class, $data->responseSentMiddleware);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — request/response struct
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsRequestStruct(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.users.update'];

        self::assertSame(TestHttpMiddlewareFixture::class, $data->requestStruct);
    }

    public function testReadRichFileExtractsResponseStruct(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.users.update'];

        self::assertSame(TestHttpMiddlewareFixture::class, $data->responseStruct);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — inline request methods via RouteRequestMethod attr
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsRequestMethodAttribute(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.orders.post'];

        self::assertNotEmpty($data->requestMethods);
        self::assertContains('Valkyrja\\Http\\Message\\Enum\\RequestMethod::POST', $data->requestMethods);
    }

    /**
     * The framework collects the same controller at runtime, and the two agree on each route.
     */
    public function testReadFileReadsTheRequestMethodsThatTheFrameworkCollects(): void
    {
        /** @var non-empty-string $file */
        $file = realpath(__DIR__ . '/../../Fixtures/Http/Controller/RequestMethodControllerFixture.php');

        $collected = [];
        $read      = [];

        foreach (new AttributeRouteCollector()->getRoutes(RequestMethodControllerFixture::class) as $route) {
            $collected[$route->getName()] = array_map(
                static fn (RequestMethod $requestMethod): string => RequestMethod::class . '::' . $requestMethod->name,
                $route->getRequestMethods()
            );
        }

        foreach (new HttpRouteAttributeReader()->readFile($file)->routeData as $name => $data) {
            $read[$name] = $data->requestMethods;
        }

        self::assertCount(19, $collected);
        self::assertSame($collected, $read);
    }

    public function testReadFileWritesAnEmptyListOfRequestMethods(): void
    {
        /** @var non-empty-string $file */
        $file = realpath(__DIR__ . '/../../Fixtures/Http/Controller/RequestMethodControllerFixture.php');

        $routes = new HttpRouteAttributeReader()->readFile($file)->routes;

        self::assertStringContainsString('requestMethods: []', new Standard()->prettyPrintExpr($routes['optionEmptyAlone']));
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — inline DynamicRoute parameters
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsInlineDynamicRouteParameters(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.items.show'];

        self::assertCount(1, $data->parameters);
        self::assertSame('id', $data->parameters[0]->name);
        self::assertSame('[0-9]+', $data->parameters[0]->regex);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — PHP method-parameter-level #[Parameter]
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsPhpParamLevelParameter(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.products.show'];

        self::assertCount(1, $data->parameters);
        self::assertSame('slug', $data->parameters[0]->name);
        self::assertSame('[a-z-]+', $data->parameters[0]->regex);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — inline middleware arrays in #[Route] (lines 204-220)
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsInlineRouteMatchedMiddleware(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.inline.middleware'];

        self::assertContains(TestHttpMiddlewareFixture::class, $data->routeMatchedMiddleware);
    }

    public function testReadRichFileExtractsInlineRouteDispatchedMiddleware(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.inline.middleware'];

        self::assertContains(TestHttpMiddlewareFixture::class, $data->routeDispatchedMiddleware);
    }

    public function testReadRichFileExtractsInlineThrowableCaughtMiddleware(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.inline.middleware'];

        self::assertContains(TestHttpMiddlewareFixture::class, $data->throwableCaughtMiddleware);
    }

    public function testReadRichFileExtractsInlineSendingResponseMiddleware(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.inline.middleware'];

        self::assertContains(TestHttpMiddlewareFixture::class, $data->sendingResponseMiddleware);
    }

    public function testReadRichFileExtractsInlineResponseSentMiddleware(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.inline.middleware'];

        self::assertContains(TestHttpMiddlewareFixture::class, $data->responseSentMiddleware);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — Handler attribute (lines 330-333)
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsCustomHandlerFromHandlerAttr(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.custom.handler'];

        self::assertSame(TestHttpControllerFixture::class, $data->handler->class);
        self::assertSame('staticAction', $data->handler->method);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — inline requestMethods in #[Route] (line 357)
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsInlineRequestMethodsFromRouteAttr(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.inline.methods'];

        self::assertContains('Valkyrja\\Http\\Message\\Enum\\RequestMethod::POST', $data->requestMethods);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — enum-case regex in Parameter (line 693)
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsParameterWithEnumCaseRegex(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.enum.method'];

        self::assertCount(1, $data->parameters);
        self::assertStringContainsString('::', $data->parameters[0]->regex);
    }

    // -----------------------------------------------------------------------
    // Rich fixture tests — Parameter with non-null cast (line 702)
    // -----------------------------------------------------------------------

    public function testReadRichFileExtractsParameterWithCast(): void
    {
        $result = new HttpRouteAttributeReader()->readFile(self::$richFixtureFile);

        $data = $result->routeData['api.cast.param'];

        self::assertCount(1, $data->parameters);
        self::assertNotNull($data->parameters[0]->cast);
    }

    // -----------------------------------------------------------------------
    // Bad fixture tests — skip/continue branches
    // -----------------------------------------------------------------------

    public function testReadBadFileSkipsNonStringMiddlewareWithContinue(): void
    {
        // #[Middleware(true)] resolves to bool true (not a string) → triggers continue branch
        $result = new HttpRouteAttributeReader()->readFile(self::$badFixtureFile);

        // The route itself is valid; only the middleware arg is bad and gets skipped
        self::assertArrayHasKey('bad.non-string-middleware', $result->routes);
    }

    public function testReadBadFileSkipsRouteWithEmptyName(): void
    {
        // #[Route(name: '')] causes buildRouteData to return null (line 179)
        $result = new HttpRouteAttributeReader()->readFile(self::$badFixtureFile);

        self::assertArrayNotHasKey('', $result->routes);
    }

    public function testReadBadFileSkipsNonNewExpressionInInlineParameters(): void
    {
        // parameters: ['not-a-parameter'] — a String_ node (not New_) → buildParameterFromExpr returns null (line 574)
        $result = new HttpRouteAttributeReader()->readFile(self::$badFixtureFile);

        self::assertArrayHasKey('bad.non-new', $result->routes);
        self::assertSame([], $result->routeData['bad.non-new']->parameters);
        // DynamicRoute requires the argument, so the generated route holds the empty list.
        self::assertStringContainsString('parameters: []', new Standard()->prettyPrintExpr($result->routes['bad.non-new']));
    }

    public function testReadBadFileSkipsParameterWithEmptyName(): void
    {
        // #[Parameter(name: '')] → buildParameterData returns null (line 598)
        $result = new HttpRouteAttributeReader()->readFile(self::$badFixtureFile);

        self::assertArrayHasKey('bad.empty-param', $result->routes);
        self::assertSame([], $result->routeData['bad.empty-param']->parameters);
    }

    // -----------------------------------------------------------------------
    // Direct AST test — null item in inline parameters array (line 528)
    // -----------------------------------------------------------------------

    public function testUpdateParametersSkipsNullItemsInInlineArray(): void
    {
        $reader = new class extends HttpRouteAttributeReader {
            /** @return array<mixed> */
            public function callUpdateParameters(array $args, ClassMethod $method, array $useMap, string $namespace, string $currentClass): array
            {
                return $this->updateParameters($args, $method, $useMap, $namespace, $currentClass);
            }
        };

        $method         = new ClassMethod(new Identifier('testAction'));
        $method->stmts  = [];
        $method->params = [];

        // Inline parameters array containing a null item (as PHP-Parser may produce internally)
        $nullItemArray = new Array_([null]);
        $args          = [new Arg(value: $nullItemArray, name: new Identifier('parameters'))];

        $result = $reader->callUpdateParameters($args, $method, [], 'Test', 'Test\\TestClass');

        self::assertSame([], $result);
    }

    // -----------------------------------------------------------------------
    // Class-prefix foreach fall-through — attribute present but value empty
    // (extractClassPathPrefix line 90, extractClassNamePrefix line 112)
    // -----------------------------------------------------------------------

    public function testExtractClassPathPrefixReturnsEmptyWhenAttributeValueIsEmpty(): void
    {
        $reader = new class extends HttpRouteAttributeReader {
            /** @param array<string, string> $useMap */
            public function callExtractClassPathPrefix(Class_ $class, array $useMap, string $namespace, string $currentClass): string
            {
                return $this->extractClassPathPrefix($class, $useMap, $namespace, $currentClass);
            }
        };

        $attr  = new Attribute(new Name('Path'), [new Arg(new String_(''))]);
        $class = new Class_(new Identifier('C'), ['attrGroups' => [new AttributeGroup([$attr])]]);

        // Attribute present but value resolves to '' → loop iterates, inner `if` is false → return ''.
        self::assertSame('', $reader->callExtractClassPathPrefix($class, ['Path' => Path::class], 'Test', 'Test\\C'));
    }

    public function testExtractClassNamePrefixReturnsEmptyWhenAttributeValueIsEmpty(): void
    {
        $reader = new class extends HttpRouteAttributeReader {
            /** @param array<string, string> $useMap */
            public function callExtractClassNamePrefix(Class_ $class, array $useMap, string $namespace, string $currentClass): string
            {
                return $this->extractClassNamePrefix($class, $useMap, $namespace, $currentClass);
            }
        };

        $attr  = new Attribute(new Name('Name'), [new Arg(new String_(''))]);
        $class = new Class_(new Identifier('C'), ['attrGroups' => [new AttributeGroup([$attr])]]);

        // Attribute present but value resolves to '' → loop iterates, inner `if` is false → return ''.
        self::assertSame('', $reader->callExtractClassNamePrefix($class, ['Name' => RouteName::class], 'Test', 'Test\\C'));
    }

    public function testTheHandlerIsTheOneThatTheFrameworkCollects(): void
    {
        /** @var non-empty-string $file */
        $file   = realpath(__DIR__ . '/../../Fixtures/Http/Controller/HandlerArgumentControllerFixture.php');
        $result = new HttpRouteAttributeReader()->readFile($file);
        $routes = new AttributeRouteCollector()->getRoutes(HandlerArgumentControllerFixture::class);

        self::assertCount(4, $routes);

        foreach ($routes as $route) {
            $handler = $result->routeData[$route->getName()]->handler;

            self::assertSame($route->getHandler(), [$handler->class, $handler->method]);
        }
    }
}
