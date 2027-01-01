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
use PhpParser\BuilderFactory;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\MagicConst;
use PhpParser\NodeVisitorAbstract;
use ReflectionClassConstant;
use ReflectionException;
use Sindri\Ast\Throwable\Exception\AstMagicConstantException;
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
     */
    #[Override]
    public function leaveNode(Node $node): Expr|null
    {
        // The generated file is another class in another namespace, so it cannot name each constant.
        if ($node instanceof ConstFetch) {
            return $this->inlineNamespacedConstant($node);
        }

        if ($node instanceof ClassConstFetch && $node->class instanceof Name && $node->name instanceof Identifier) {
            return $this->inlineClassConstant($node->class, $node->name);
        }

        if ($node instanceof MagicConst) {
            throw new AstMagicConstantException("The cached data of $this->class cannot hold {$node->getName()}");
        }

        return null;
    }

    /**
     * Get the value of a constant that the namespace declares, or null for a global one.
     */
    protected function inlineNamespacedConstant(ConstFetch $node): Expr|null
    {
        $name = $node->name->getAttribute('namespacedName');

        if (! $name instanceof Name) {
            return null;
        }

        if (defined($name->toString())) {
            return $this->buildValue(constant($name->toString()));
        }

        if (defined($node->name->toString())) {
            return null;
        }

        // Only the application loads the constant, so the generated file looks it up as PHP does.
        return new Ternary(
            new BuilderFactory()->funcCall('\defined', [$name->toString()]),
            new ConstFetch(new FullyQualified($name)),
            new ConstFetch(new FullyQualified($node->name)),
        );
    }

    /**
     * Get the value of a class constant that another class cannot name, or null for any other one.
     */
    protected function inlineClassConstant(Name $className, Identifier $name): Expr|null
    {
        $isParent = $className->toLowerString() === 'parent';
        /** @var class-string $class */
        $class    = $isParent ? get_parent_class($this->class) : $className->toString();

        if ($name->toString() === 'class') {
            return $isParent ? $this->buildValue($class) : null;
        }

        try {
            $constant = new ReflectionClassConstant($class, $name->toString());
        } catch (ReflectionException) {
            // Only the application can load the class, so the generated file names the constant.
            return null;
        }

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
        return new BuilderFactory()->val($value);
    }
}
