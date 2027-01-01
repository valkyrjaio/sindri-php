<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Fixtures;

use Valkyrja\Http\Message\Enum\RequestMethod;
use Valkyrja\Http\Routing\Data\Contract\ParameterContract;

/**
 * Public constants a route provider can read, for the route arguments a reader cannot read.
 */
final class TestRouteConstantsFixture
{
    /** @var non-empty-string */
    public const string CLI_NAME = 'manual:foreign-constant';

    /** @var non-empty-string */
    public const string HTTP_NAME = 'manual.foreign-constant';

    /** @var non-empty-string */
    public const string HTTP_PATH = '/manual-foreign-constant';

    /** @var RequestMethod[] */
    public const array REQUEST_METHODS = [RequestMethod::OPTIONS];

    public const bool FLAG = true;

    public const ParameterContract|null PARAMETER = null;

    /** @var array{non-empty-string} */
    public const array PARAMETER_ARGUMENTS = ['[0-9]+'];

    /** @var ParameterContract[] */
    public const array PARAMETERS = [];

    /** @var array{RequestMethod[]} */
    public const array SPREAD_ARGUMENTS = [[RequestMethod::OPTIONS]];
}
