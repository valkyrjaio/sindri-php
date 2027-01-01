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
 * The cast field is stored as a "FQN::CASE" string so the file generator can
 * write it verbatim without evaluating it. The two expression fields hold fully
 * qualified names for the same reason.
 */
readonly class HttpParameterData implements HttpParameterDataContract
{
    /**
     * @param non-empty-string $name          Parameter name
     * @param non-empty-string $regex         Regex pattern for the parameter
     * @param string|null      $cast          "FQN::CASE" of the Cast value, or null
     * @param bool             $isOptional    Whether the parameter is optional
     * @param bool             $shouldCapture Whether the parameter value should be captured
     * @param Expr|null        $castExpr      The Cast construction, which takes precedence over $cast, or null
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
