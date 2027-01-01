<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Fixtures\Http\Provider;

use Override;
use Valkyrja\Http\Message\Response\Contract\ResponseContract;
use Valkyrja\Http\Message\Response\Response;
use Valkyrja\Http\Routing\Data\DynamicRoute;
use Valkyrja\Http\Routing\Data\Parameter;
use Valkyrja\Http\Routing\Provider\Contract\HttpRouteProviderContract;

/**
 * An HTTP route provider whose dynamic route declares a parameter that its path does not hold.
 */
final class MissingPlaceholderRouteProviderFixture implements HttpRouteProviderContract
{
    #[Override]
    public static function getControllerClasses(): array
    {
        return [];
    }

    #[Override]
    public static function getRoutes(): array
    {
        return [
            new DynamicRoute('/manual-dynamic/{other}', 'manual.missing', '', [new Parameter('id', '[0-9]+')], [self::class, 'handler']),
        ];
    }

    public static function handler(): ResponseContract
    {
        return new Response();
    }
}
