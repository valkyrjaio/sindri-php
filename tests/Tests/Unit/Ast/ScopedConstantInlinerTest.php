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

use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PHPUnit\Framework\Attributes\TestWith;
use Sindri\Ast\RouteExpressionQualifier;
use Sindri\Ast\ScopedConstantInliner;
use Sindri\Ast\Throwable\Exception\AstMagicConstantException;
use Sindri\Tests\Fixtures\Ast\ScopedConstantFixture;
use Sindri\Tests\Unit\Abstract\TestCase;

use function define;
use function defined;

final class ScopedConstantInlinerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (! defined('Sindri\\Tests\\Fixtures\\Ast\\LIMIT')) {
            define('Sindri\\Tests\\Fixtures\\Ast\\LIMIT', 10);
        }
    }

    #[TestWith(['self::PRIVATE_LIST', "['a', 'b']"])]
    #[TestWith(['self::PROTECTED_CASE', '\\Valkyrja\\Http\\Message\\Enum\\RequestMethod::GET'])]
    #[TestWith(['parent::VALUE', "'parent'"])]
    #[TestWith(['self::VALUE', '\\Sindri\\Tests\\Fixtures\\Ast\\ScopedConstantFixture::VALUE'])]
    #[TestWith(['self::class', '\\Sindri\\Tests\\Fixtures\\Ast\\ScopedConstantFixture::class'])]
    #[TestWith(['NotLoaded::VALUE', '\\Sindri\\Tests\\Fixtures\\Ast\\NotLoaded::VALUE'])]
    #[TestWith(['self::MISSING', '\\Sindri\\Tests\\Fixtures\\Ast\\ScopedConstantFixture::MISSING'])]
    #[TestWith(['parent::class', "'Sindri\\Tests\\Fixtures\\Ast\\ScopedConstantParentFixture'"])]
    #[TestWith(['LIMIT', '10'])]
    #[TestWith(['NOT_LOADED', '\\defined(\'Sindri\\Tests\\Fixtures\\Ast\\NOT_LOADED\') ? \\Sindri\\Tests\\Fixtures\\Ast\\NOT_LOADED : \\NOT_LOADED'])]
    #[TestWith(['PHP_INT_SIZE', 'PHP_INT_SIZE'])]
    #[TestWith(['true', 'true'])]
    #[TestWith(["['limit' => LIMIT, 'list' => self::PRIVATE_LIST]", "['limit' => 10, 'list' => ['a', 'b']]"])]
    public function testAConstantThatAnotherClassCannotNameBecomesItsValue(string $expression, string $expected): void
    {
        self::assertSame("return $expected;", $this->inline($expression, 'Sindri\\Tests\\Fixtures\\Ast'));
    }

    public function testAConstantInAFileWithNoNamespaceKeepsItsName(): void
    {
        self::assertSame('return \\PHP_INT_SIZE;', $this->inline('PHP_INT_SIZE', ''));
    }

    public function testAMagicConstantStopsTheGeneration(): void
    {
        $this->expectException(AstMagicConstantException::class);
        $this->expectExceptionMessage('The cached data of ' . ScopedConstantFixture::class . ' cannot hold __CLASS__');

        $this->inline('[__CLASS__]', 'Sindri\\Tests\\Fixtures\\Ast');
    }

    private function inline(string $expression, string $namespace): string
    {
        $statements = new ParserFactory()->createForNewestSupportedVersion()->parse("<?php return $expression;");

        new NodeTraverser(
            new RouteExpressionQualifier([], $namespace, ScopedConstantFixture::class, ''),
            new ScopedConstantInliner(ScopedConstantFixture::class),
        )->traverse($statements ?? []);

        return new Standard()->prettyPrint($statements ?? []);
    }
}
