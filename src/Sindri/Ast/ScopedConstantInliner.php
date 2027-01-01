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
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeVisitorAbstract;
use ReflectionClassConstant;
use UnitEnum;

use function constant;
use function defined;
use function get_parent_class;

class ScopedConstantInliner extends NodeVisitorAbstract
{
    /**
     * @param class-string $class The class that `parent` refers to the parent of
     */
    public function __construct(
        protected string $class,
    ) {
    }

    /**
     * @inheritDoc
     *
     * The generated file is another class in another namespace. A constant that only the declaring
     * class or its namespace can name is replaced by its value.
     */
    #[Override]
    public function leaveNode(Node $node): Expr|null
    {
        if ($node instanceof ConstFetch) {
            return $this->inlineNamespacedConstant($node);
        }

        if ($node instanceof ClassConstFetch && $node->class instanceof Name && $node->name instanceof Identifier) {
            return $this->inlineClassConstant($node->class, $node->name);
        }

        return null;
    }

    /**
     * Get the value of a constant that the namespace declares, or null for a global one.
     */
    protected function inlineNamespacedConstant(ConstFetch $node): Expr|null
    {
        $name = $node->name->getAttribute('namespacedName');

        if (! $name instanceof Name || ! defined($name->toString())) {
            return null;
        }

        return $this->buildValue(constant($name->toString()));
    }

    /**
     * Get the value of a class constant that another class cannot name, or null for any other one.
     */
    protected function inlineClassConstant(Name $className, Identifier $name): Expr|null
    {
        if ($name->toString() === 'class') {
            return null;
        }

        $isParent = $className->toLowerString() === 'parent';
        /** @var class-string $class */
        $class    = $isParent ? get_parent_class($this->class) : $className->toString();
        $constant = new ReflectionClassConstant($class, $name->toString());

        if ($constant->isPublic() && ! $isParent) {
            return null;
        }

        return $this->buildValue($constant->getValue());
    }

    /**
     * Build the expression for a constant's value.
     */
    protected function buildValue(mixed $value): Expr
    {
        /** @var array<array-key, mixed>|bool|float|int|string|UnitEnum|null $value */
        return BuilderHelpers::normalizeValue($value);
    }
}
