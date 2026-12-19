<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Unit\Ast\Result;

use Sindri\Ast\Data\Result\ComponentProviderResult;
use Sindri\Tests\Unit\Abstract\TestCase;

final class ComponentProviderResultTest extends TestCase
{
    public function testDefaultConstructorHasEmptyArrays(): void
    {
        $result = new ComponentProviderResult();

        self::assertSame([], $result->componentProviders);
        self::assertSame([], $result->serviceProviders);
        self::assertSame([], $result->listenerProviders);
        self::assertSame([], $result->cliRouteProviders);
        self::assertSame([], $result->httpRouteProviders);
    }

    public function testMergeAppendsEachListAndKeepsRepeats(): void
    {
        $a = new ComponentProviderResult(
            componentProviders: ['CompA', 'CompB'],
            serviceProviders: ['SvcA'],
            listenerProviders: ['LstA'],
            cliRouteProviders: ['CliA'],
            httpRouteProviders: ['HttpA'],
        );

        $b = new ComponentProviderResult(
            componentProviders: ['CompB', 'CompC'],
            serviceProviders: ['SvcA', 'SvcB'],
            listenerProviders: ['LstA', 'LstB'],
            cliRouteProviders: ['CliA', 'CliB'],
            httpRouteProviders: ['HttpA', 'HttpB'],
        );

        $merged = $a->merge($b);

        self::assertSame(['CompA', 'CompB', 'CompB', 'CompC'], $merged->componentProviders);
        self::assertSame(['SvcA', 'SvcA', 'SvcB'], $merged->serviceProviders);
        self::assertSame(['LstA', 'LstA', 'LstB'], $merged->listenerProviders);
        self::assertSame(['CliA', 'CliA', 'CliB'], $merged->cliRouteProviders);
        self::assertSame(['HttpA', 'HttpA', 'HttpB'], $merged->httpRouteProviders);
    }
}
