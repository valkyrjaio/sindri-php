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
use Sindri\Ast\Data\Contract\CliOptionParameterDataContract;

/**
 * Portable intermediate representation of a CLI option parameter extracted
 * from #[OptionParameter] attributes.
 *
 * Enum values (mode, valueMode) are stored as "FQN::CASE" strings.
 */
readonly class CliOptionParameterData implements CliOptionParameterDataContract
{
    /**
     * @param string      $name             Option name
     * @param string      $description      Option description
     * @param string      $valueDisplayName Display name shown in help text
     * @param string|null $cast             The class name of the cast, which the generated data does not hold, or null
     * @param string      $defaultValue     Default value string
     * @param string[]    $shortNames       Short name aliases
     * @param string[]    $validValues      Allowed values
     * @param string      $mode             "FQN::CASE" of the OptionMode enum value
     * @param string      $valueMode        "FQN::CASE" of the OptionValueMode enum value
     * @param Expr|null   $castExpr         The Cast construction, or null
     */
    public function __construct(
        public string $name,
        public string $description,
        public string $valueDisplayName = '',
        public string|null $cast = null,
        public string $defaultValue = '',
        public array $shortNames = [],
        public array $validValues = [],
        public string $mode = 'Valkyrja\\Cli\\Routing\\Enum\\OptionMode::OPTIONAL',
        public string $valueMode = 'Valkyrja\\Cli\\Routing\\Enum\\OptionValueMode::DEFAULT',
        public Expr|null $castExpr = null,
    ) {
    }
}
