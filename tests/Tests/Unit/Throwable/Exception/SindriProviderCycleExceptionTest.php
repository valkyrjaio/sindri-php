<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Unit\Throwable\Exception;

use RuntimeException;
use Sindri\Tests\Unit\Abstract\TestCase;
use Sindri\Throwable\Contract\SindriThrowable;
use Sindri\Throwable\Exception\Abstract\SindriInvalidArgumentException;
use Sindri\Throwable\Exception\SindriProviderCycleException;

final class SindriProviderCycleExceptionTest extends TestCase
{
    public function testExtendsSindriInvalidArgumentException(): void
    {
        self::assertInstanceOf(SindriInvalidArgumentException::class, new SindriProviderCycleException('C', ['A', 'B'], 'B.php'));
    }

    public function testImplementsSindriThrowable(): void
    {
        self::assertInstanceOf(SindriThrowable::class, new SindriProviderCycleException('C', ['A', 'B'], 'B.php'));
    }

    public function testMessageNamesTheProviderThePathAndTheFile(): void
    {
        $exception = new SindriProviderCycleException('App\\First\\A', ['App\\First\\A', 'App\\Second\\B'], '/app/Second/B.php');

        self::assertSame(
            'Component provider `A` names itself through its dependencies: A -> B -> A. '
            . 'The provider list in `/app/Second/B.php` closes the cycle.',
            $exception->getMessage()
        );
    }

    public function testCodeAndPreviousArePreserved(): void
    {
        $previous  = new RuntimeException(__FUNCTION__);
        $exception = new SindriProviderCycleException('A', [], 'A.php', 3, $previous);

        self::assertSame(3, $exception->getCode());
        self::assertSame($previous, $exception->getPrevious());
    }

    public function testCanBeThrown(): void
    {
        $this->expectException(SindriProviderCycleException::class);

        throw new SindriProviderCycleException('A', ['A'], 'A.php');
    }
}
