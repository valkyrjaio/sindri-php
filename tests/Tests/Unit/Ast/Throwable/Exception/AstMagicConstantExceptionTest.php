<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Unit\Ast\Throwable\Exception;

use Sindri\Ast\Throwable\Contract\AstThrowable;
use Sindri\Ast\Throwable\Exception\Abstract\AstInvalidArgumentException;
use Sindri\Ast\Throwable\Exception\AstMagicConstantException;
use Sindri\Tests\Unit\Abstract\TestCase;

final class AstMagicConstantExceptionTest extends TestCase
{
    public function testExtendsAstInvalidArgumentException(): void
    {
        self::assertInstanceOf(AstInvalidArgumentException::class, new AstMagicConstantException(__FUNCTION__));
    }

    public function testImplementsAstThrowable(): void
    {
        self::assertInstanceOf(AstThrowable::class, new AstMagicConstantException(__FUNCTION__));
    }

    public function testMessageIsPreserved(): void
    {
        $exception = new AstMagicConstantException(__FUNCTION__);

        self::assertSame(__FUNCTION__, $exception->getMessage());
    }

    public function testCanBeThrown(): void
    {
        $this->expectException(AstMagicConstantException::class);
        $this->expectExceptionMessage(__FUNCTION__);

        throw new AstMagicConstantException(__FUNCTION__);
    }
}
