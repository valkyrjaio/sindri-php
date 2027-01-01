<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Fixtures\Cli\Controller;

use Valkyrja\Cli\Routing\Attribute\ArgumentParameter;
use Valkyrja\Cli\Routing\Attribute\OptionParameter;
use Valkyrja\Cli\Routing\Attribute\Route;
use Valkyrja\Cli\Routing\Attribute\Route\Handler;
use Valkyrja\Type\Data\Cast;
use Valkyrja\Type\Enum\CastType;

/**
 * A controller whose command parameters declare a cast.
 */
final class ParameterCastControllerFixture
{
    public static function handle(): void
    {
    }

    #[Route(name: 'cast', description: 'A command with casts')]
    #[Handler([self::class, 'handle'])]
    #[ArgumentParameter(name: 'count', description: 'A count', cast: new Cast(CastType::int))]
    #[ArgumentParameter('page', 'A page', new Cast(CastType::int))]
    #[ArgumentParameter(name: 'plain', description: 'No cast')]
    #[OptionParameter(name: 'limit', description: 'A limit', cast: new Cast(CastType::float, convert: false))]
    #[OptionParameter('ratio', 'A ratio', 'number', new Cast(CastType::float))]
    #[OptionParameter(name: 'quiet', description: 'No cast')]
    public function command(): void
    {
    }
}
