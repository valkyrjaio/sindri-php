<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Tests\Fixtures\Ast;

use Valkyrja\Http\Message\Enum\RequestMethod;

/**
 * A class with a constant of each visibility.
 */
final class ScopedConstantFixture extends ScopedConstantParentFixture
{
    public const string VALUE = 'child';

    protected const RequestMethod PROTECTED_CASE = RequestMethod::GET;

    private const array PRIVATE_LIST = ['a', 'b'];
}
