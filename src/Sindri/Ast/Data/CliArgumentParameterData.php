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
use Sindri\Ast\Data\Contract\CliArgumentParameterDataContract;

/**
 * Portable intermediate representation of a CLI argument parameter extracted
 * from #[ArgumentParameter] attributes.
 *
 * Enum values (mode, valueMode) are stored as "FQN::CASE" strings so the
 * file generator can write them verbatim without evaluating them.
 */
readonly class CliArgumentParameterData implements CliArgumentParameterDataContract
{
    /**
     * @param string      $name        Parameter name
     * @param string      $description Parameter description
     * @param string|null $cast        The class name of the cast, which the generated data does not hold, or null
     * @param string      $mode        "FQN::CASE" of the ArgumentMode enum value
     * @param string      $valueMode   "FQN::CASE" of the ArgumentValueMode enum value
     * @param Expr|null   $castExpr    The Cast construction, or null
     */
    public function __construct(
        public string $name,
        public string $description,
        public string|null $cast = null,
        public string $mode = 'Valkyrja\\Cli\\Routing\\Enum\\ArgumentMode::OPTIONAL',
        public string $valueMode = 'Valkyrja\\Cli\\Routing\\Enum\\ArgumentValueMode::DEFAULT',
        public Expr|null $castExpr = null,
    ) {
    }
}
