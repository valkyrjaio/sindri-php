<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Ast\Data;

use PhpParser\Node\Expr;
use Sindri\Ast\Data\Contract\HttpParameterDataContract;

/**
 * Portable intermediate representation of an HTTP route parameter extracted
 * from #[Parameter] attributes.
 *
 * The two expression fields hold fully qualified names, so the file generator
 * can write each one verbatim without evaluating it.
 */
readonly class HttpParameterData implements HttpParameterDataContract
{
    /**
     * @param non-empty-string $name          Parameter name
     * @param non-empty-string $regex         Regex pattern for the parameter
     * @param string|null      $cast          The class name of the cast, which the generated data does not hold, or null
     * @param bool             $isOptional    Whether the parameter is optional
     * @param bool             $shouldCapture Whether the parameter value should be captured
     * @param Expr|null        $castExpr      The Cast construction, or null
     * @param Expr|null        $defaultExpr   The default value expression, or null
     */
    public function __construct(
        public string $name,
        public string $regex,
        public string|null $cast = null,
        public bool $isOptional = false,
        public bool $shouldCapture = true,
        public Expr|null $castExpr = null,
        public Expr|null $defaultExpr = null,
    ) {
    }
}
