<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Fixtures\Http\Controller;

use Valkyrja\Container\Manager\Contract\ContainerContract;
use Valkyrja\Http\Message\Enum\RequestMethod;
use Valkyrja\Http\Message\Response\Contract\ResponseContract;
use Valkyrja\Http\Message\Response\Response;
use Valkyrja\Http\Routing\Attribute\DynamicRoute;
use Valkyrja\Http\Routing\Attribute\Parameter;
use Valkyrja\Http\Routing\Attribute\Route;
use Valkyrja\Http\Routing\Attribute\Route\Handler;
use Valkyrja\Http\Routing\Data\Contract\RouteContract;
use Valkyrja\Type\Data\Cast;
use Valkyrja\Type\Enum\CastType;

/**
 * A controller whose route parameters declare a cast and a default.
 */
final class ParameterValueControllerFixture
{
    public const string DEFAULT_SORT = 'name';

    private const int PRIVATE_PAGE = 2;

    private const array PRIVATE_SORTS = ['name', 'date'];

    public static function handle(ContainerContract $container, RouteContract $route): ResponseContract
    {
        return new Response();
    }

    #[DynamicRoute(
        path: '/posts/{page?}',
        name: 'posts',
        parameters: [new Parameter(name: 'page', regex: '[0-9]+', cast: new Cast(CastType::int), isOptional: true, default: '1')],
    )]
    #[Handler([self::class, 'handle'])]
    public function posts(): void
    {
    }

    #[Route(path: '/users/{sort?}', name: 'users')]
    #[Parameter('sort', '[a-z]+', null, true, true, self::DEFAULT_SORT)]
    #[Handler([self::class, 'handle'])]
    public function users(): void
    {
    }

    #[Route(path: '/private/{page?}', name: 'private')]
    #[Parameter(name: 'page', regex: '[0-9]+', isOptional: true, default: self::PRIVATE_PAGE)]
    #[Handler([self::class, 'handle'])]
    public function privateConstant(): void
    {
    }

    #[Route(path: '/nested/{page?}', name: 'nested')]
    #[Parameter(name: 'page', regex: '[0-9]+', isOptional: true, default: ['page' => self::PRIVATE_PAGE, 'sorts' => self::PRIVATE_SORTS, 'type' => RequestMethod::class])]
    #[Handler([self::class, 'handle'])]
    public function nestedConstant(): void
    {
    }

    #[Route(path: '/files/{method?}', name: 'files')]
    #[Parameter(name: 'method', regex: '[a-z]+', isOptional: true, default: RequestMethod::GET)]
    #[Handler([self::class, 'handle'])]
    public function files(): void
    {
    }
}
