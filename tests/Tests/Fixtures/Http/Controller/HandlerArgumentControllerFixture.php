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

use Valkyrja\Http\Routing\Attribute\DynamicRoute;
use Valkyrja\Http\Routing\Attribute\Parameter;
use Valkyrja\Http\Routing\Attribute\Route;
use Valkyrja\Http\Routing\Attribute\Route\Handler;

/**
 * A controller that names each handler through the route attribute's own argument.
 */
final class HandlerArgumentControllerFixture
{
    public static function handle(): void
    {
    }

    public static function handleAttributed(): void
    {
    }

    #[Route(path: '/named', name: 'named', handler: [self::class, 'handle'])]
    public function named(): void
    {
    }

    #[Route('/positional', 'positional', [self::class, 'handle'])]
    public function positional(): void
    {
    }

    #[Route(path: '/both', name: 'both', handler: [self::class, 'handle'])]
    #[Handler([self::class, 'handleAttributed'])]
    public function both(): void
    {
    }

    #[DynamicRoute('/dynamic/{id}', 'dynamic', [new Parameter('id', '[0-9]+')], [self::class, 'handle'])]
    public function dynamic(): void
    {
    }
}
