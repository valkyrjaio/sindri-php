<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Fixtures\Queue\Controller;

use Valkyrja\Queue\Routing\Attribute\Route;
use Valkyrja\Queue\Routing\Attribute\Route\Handler;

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

    #[Route(name: 'named', description: 'A route', handler: [self::class, 'handle'])]
    public function named(): void
    {
    }

    #[Route('positional', 'A route', [self::class, 'handle'])]
    public function positional(): void
    {
    }

    #[Route(name: 'both', description: 'A route', handler: [self::class, 'handle'])]
    #[Handler([self::class, 'handleAttributed'])]
    public function both(): void
    {
    }
}
