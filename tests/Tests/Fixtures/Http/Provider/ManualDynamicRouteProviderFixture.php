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
use Valkyrja\Container\Manager\Contract\ContainerContract;
use Valkyrja\Http\Message\Enum\RequestMethod;
use Valkyrja\Http\Message\Response\Contract\ResponseContract;
use Valkyrja\Http\Message\Response\Response;
use Valkyrja\Http\Routing\Constant\Regex;
use Valkyrja\Http\Routing\Data\DynamicRoute;
use Valkyrja\Http\Routing\Data\Parameter;
use Valkyrja\Http\Routing\Provider\Contract\HttpRouteProviderContract;

/**
 * An HTTP route provider whose getRoutes() returns cacheable dynamic routes.
 */
final class ManualDynamicRouteProviderFixture implements HttpRouteProviderContract
{
    /**
     * @param array<array-key, mixed> $arguments
     */
    public static function handler(ContainerContract $container, array $arguments = []): ResponseContract
    {
        return new Response();
    }

    #[Override]
    public function getControllerClasses(): array
    {
        return [];
    }

    #[Override]
    public function getRoutes(): array
    {
        return [
            new DynamicRoute(
                path: '/users/{id}',
                name: 'users.show',
                regex: '',
                parameters: [new Parameter(name: 'id', regex: '[0-9]+')],
                handler: [self::class, 'handler'],
            ),
            new DynamicRoute(
                '/users/{id}',
                'users.update',
                '',
                [new Parameter('id', Regex::NUM)],
                [self::class, 'handler'],
                [RequestMethod::PUT],
            ),
            new DynamicRoute(
                '/posts/{page?}',
                'posts.index',
                '',
                [new Parameter(name: 'page', regex: Regex::NUM, isOptional: true, default: '1')],
                [self::class, 'handler'],
            ),
            new DynamicRoute(
                '/files/{name}',
                'files.show',
                '/^\/files\/(?<name>[a-z]+)\.txt$/',
                [new Parameter(name: 'name', regex: '[a-z]+')],
                [self::class, 'handler'],
            ),
            new DynamicRoute('/about', 'about', '', [], [self::class, 'handler']),
            new DynamicRoute('/terms', 'terms', '/^\/terms$/', [], [self::class, 'handler']),
        ];
    }
}
