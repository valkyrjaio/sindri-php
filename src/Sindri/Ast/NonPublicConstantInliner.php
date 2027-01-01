<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Ast;

use Override;
use PhpParser\BuilderHelpers;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\NodeVisitorAbstract;
use ReflectionClassConstant;
use UnitEnum;

class NonPublicConstantInliner extends NodeVisitorAbstract
{
    /**
     * @inheritDoc
     *
     * The generated file is another class, so it can read a public constant only.
     */
    #[Override]
    public function leaveNode(Node $node): Expr|null
    {
        if (
            ! $node instanceof ClassConstFetch
            || ! $node->class instanceof FullyQualified
            || ! $node->name instanceof Identifier
            || $node->name->toString() === 'class'
        ) {
            return null;
        }

        /** @var class-string $class */
        $class    = $node->class->toString();
        $constant = new ReflectionClassConstant($class, $node->name->toString());

        if ($constant->isPublic()) {
            return null;
        }

        /** @var array<array-key, mixed>|bool|float|int|string|UnitEnum|null $value */
        $value = $constant->getValue();

        return BuilderHelpers::normalizeValue($value);
    }
}
