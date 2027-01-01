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
use Valkyrja\Http\Message\Enum\RequestMethod as RequestMethodEnum;
use Valkyrja\Http\Message\Response\Contract\ResponseContract;
use Valkyrja\Http\Message\Response\Response;
use Valkyrja\Http\Routing\Attribute\DynamicRoute;
use Valkyrja\Http\Routing\Attribute\Parameter;
use Valkyrja\Http\Routing\Attribute\Route;
use Valkyrja\Http\Routing\Attribute\Route\Handler;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Any;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Connect;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Delete;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Get;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Head;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Options;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Patch;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Post;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Put;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Trace;
use Valkyrja\Http\Routing\Data\Contract\RouteContract;

/**
 * A controller with a route for each way to declare a request method.
 */
final class RequestMethodControllerFixture
{
    public static function handle(ContainerContract $container, RouteContract $route): ResponseContract
    {
        return new Response();
    }

    #[Route(path: '/plain', name: 'plain')]
    #[Handler([self::class, 'handle'])]
    public function plain(): void
    {
    }

    #[Route(path: '/anyMethod', name: 'anyMethod')]
    #[Handler([self::class, 'handle'])]
    #[Any]
    public function anyMethod(): void
    {
    }

    #[Route(path: '/connectMethod', name: 'connectMethod')]
    #[Handler([self::class, 'handle'])]
    #[Connect]
    public function connectMethod(): void
    {
    }

    #[Route(path: '/deleteMethod', name: 'deleteMethod')]
    #[Handler([self::class, 'handle'])]
    #[Delete]
    public function deleteMethod(): void
    {
    }

    #[Route(path: '/getMethod', name: 'getMethod')]
    #[Handler([self::class, 'handle'])]
    #[Get]
    public function getMethod(): void
    {
    }

    #[Route(path: '/headMethod', name: 'headMethod')]
    #[Handler([self::class, 'handle'])]
    #[Head]
    public function headMethod(): void
    {
    }

    #[Route(path: '/optionsMethod', name: 'optionsMethod')]
    #[Handler([self::class, 'handle'])]
    #[Options]
    public function optionsMethod(): void
    {
    }

    #[Route(path: '/patchMethod', name: 'patchMethod')]
    #[Handler([self::class, 'handle'])]
    #[Patch]
    public function patchMethod(): void
    {
    }

    #[Route(path: '/postMethod', name: 'postMethod')]
    #[Handler([self::class, 'handle'])]
    #[Post]
    public function postMethod(): void
    {
    }

    #[Route(path: '/putMethod', name: 'putMethod')]
    #[Handler([self::class, 'handle'])]
    #[Put]
    public function putMethod(): void
    {
    }

    #[Route(path: '/traceMethod', name: 'traceMethod')]
    #[Handler([self::class, 'handle'])]
    #[Trace]
    public function traceMethod(): void
    {
    }

    #[Route(path: '/requestMethod', name: 'requestMethod')]
    #[Handler([self::class, 'handle'])]
    #[RequestMethod(RequestMethodEnum::PUT, RequestMethodEnum::PATCH)]
    public function requestMethod(): void
    {
    }

    #[Route(path: '/twoAttributes', name: 'twoAttributes')]
    #[Handler([self::class, 'handle'])]
    #[Post]
    #[Put]
    public function twoAttributes(): void
    {
    }

    #[Route(path: '/optionOnly', name: 'optionOnly', requestMethods: [RequestMethodEnum::DELETE])]
    #[Handler([self::class, 'handle'])]
    public function optionOnly(): void
    {
    }

    #[Route(path: '/optionAndAttribute', name: 'optionAndAttribute', requestMethods: [RequestMethodEnum::PUT])]
    #[Handler([self::class, 'handle'])]
    #[Post]
    public function optionAndAttribute(): void
    {
    }

    #[Route(path: '/anyOption', name: 'anyOption', requestMethods: [RequestMethodEnum::ANY])]
    #[Handler([self::class, 'handle'])]
    public function anyOption(): void
    {
    }

    #[Route(path: '/optionEmpty', name: 'optionEmpty', requestMethods: [])]
    #[Handler([self::class, 'handle'])]
    #[Post]
    public function optionEmpty(): void
    {
    }

    #[Route(path: '/optionEmptyAlone', name: 'optionEmptyAlone', requestMethods: [])]
    #[Handler([self::class, 'handle'])]
    public function optionEmptyAlone(): void
    {
    }

    #[DynamicRoute(path: '/dynamic/{id}', name: 'dynamic', parameters: [new Parameter(name: 'id', regex: '[0-9]+')])]
    #[Handler([self::class, 'handle'])]
    #[Post]
    public function dynamic(): void
    {
    }
}
